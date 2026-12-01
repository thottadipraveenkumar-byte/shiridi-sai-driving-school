<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\InvoiceStatus;
use App\Enums\TrainingSessionStatus;
use App\Enums\VehicleStatus;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\InstructorProfile;
use App\Models\Invoice;
use App\Models\SessionAttendance;
use App\Models\TrainingSession;
use App\Models\Vehicle;
use App\Models\VehicleMaintenance;
use Illuminate\Database\Eloquent\Builder;

class ReportService
{
    public function __construct(
        private readonly InstructorScopeService $scopeService,
        private readonly FinanceLedgerService $ledger,
    ) {}

    /**
     * Build the enrollment report query.
     *
     * Reports are read-only and use enrollment snapshots
     * to preserve historical reporting accuracy.
     */
    public function enrollmentQuery(array $filters = []): Builder
    {
        $query = CourseEnrollment::query()
            ->with(['studentProfile:id,full_name', 'course:id,name,code'])
            ->select([
                'id',
                'registration_number',
                'student_profile_id',
                'course_id',
                'course_code_snapshot',
                'course_name_snapshot',
                'status',
                'enrolled_at',
                'commencement_date',
                'expiry_date',
                'simulator_included',
            ]);

        return $this->applyEnrollmentFilters($query, $filters)->latest('id');
    }

    /**
     * Build the training progress & completion report query.
     *
     * Eager-loads enrollment components and qualifying attendance records
     * (Attended or Partial with actual_duration_minutes > 0) to avoid N+1 queries.
     */
    public function trainingProgressQuery(array $filters = []): Builder
    {
        $query = CourseEnrollment::query()
            ->with([
                'studentProfile:id,full_name',
                'course:id,name,code',
                'components:id,course_enrollment_id,component_type,name,is_applicable,is_required,required_sessions,required_minutes',
                'attendances' => function ($attendanceQuery): void {
                    $attendanceQuery
                        ->select([
                            'id',
                            'course_enrollment_id',
                            'enrollment_component_id',
                            'status',
                            'actual_duration_minutes',
                        ])
                        ->whereIn('status', [
                            AttendanceStatus::Attended->value,
                            AttendanceStatus::Partial->value,
                        ])
                        ->where('actual_duration_minutes', '>', 0);
                },
            ])
            ->select([
                'id',
                'registration_number',
                'student_profile_id',
                'course_id',
                'course_code_snapshot',
                'course_name_snapshot',
                'status',
                'enrolled_at',
                'commencement_date',
                'expiry_date',
                'validity_days_snapshot',
                'simulator_included',
            ]);

        return $this->applyEnrollmentFilters($query, $filters)->latest('id');
    }

    /**
     * Format a CourseEnrollment row for the Training Progress & Completion report
     * using the same component & overall completion rules as CompletionValidator
     * and InstructorScopeService::summarizeProgress().
     *
     * @return array<string, mixed>
     */
    public function formatTrainingProgressRow(CourseEnrollment $enrollment): array
    {
        $attendancesByComponent = $enrollment->attendances->groupBy('enrollment_component_id');

        $componentTypes = ['theory', 'simulator', 'practical', 'maintenance'];
        $byType = [];
        foreach ($componentTypes as $type) {
            $byType[$type] = [
                'is_applicable' => false,
                'required_sessions' => 0,
                'completed_sessions' => 0,
                'required_minutes' => 0,
                'completed_minutes' => 0,
                'percentage' => 0,
                'met' => true,
            ];
        }

        $progressComponents = [];

        foreach ($enrollment->components as $component) {
            if (! $component->is_applicable) {
                $progressComponents[] = [
                    'required_minutes' => 0,
                    'completed_minutes' => 0,
                ];
                continue;
            }

            $records = $attendancesByComponent->get($component->id, collect());
            $completedSessions = $records
                ->filter(fn (SessionAttendance $attendance) => $attendance->status === AttendanceStatus::Attended)
                ->count();
            $completedMinutes = (int) $records->sum('actual_duration_minutes');
            $requiredSessions = (int) $component->required_sessions;
            $requiredMinutes = (int) $component->required_minutes;

            $sessionsMet = $completedSessions >= $requiredSessions;
            $minutesMet = $completedMinutes >= $requiredMinutes;
            $met = $component->is_required ? ($sessionsMet && $minutesMet) : true;

            $progressComponents[] = [
                'required_minutes' => $requiredMinutes,
                'completed_minutes' => $completedMinutes,
            ];

            $type = $component->component_type;
            if (array_key_exists($type, $byType)) {
                $byType[$type]['is_applicable'] = true;
                $byType[$type]['required_sessions'] += $requiredSessions;
                $byType[$type]['completed_sessions'] += $completedSessions;
                $byType[$type]['required_minutes'] += $requiredMinutes;
                $byType[$type]['completed_minutes'] += $completedMinutes;
                $byType[$type]['met'] = $byType[$type]['met'] && $met;
            }
        }

        foreach ($byType as $type => $stats) {
            if (! $stats['is_applicable']) {
                continue;
            }

            if ($stats['required_minutes'] > 0) {
                $byType[$type]['percentage'] = (int) min(100, round(($stats['completed_minutes'] / $stats['required_minutes']) * 100));
            } elseif ($stats['required_sessions'] > 0) {
                $byType[$type]['percentage'] = (int) min(100, round(($stats['completed_sessions'] / $stats['required_sessions']) * 100));
            }
        }

        $summary = $this->scopeService->summarizeProgress([
            'components' => $progressComponents,
            'all_requirements_met' => collect($byType)->every(fn (array $item) => $item['met']),
        ]);

        $statusEnum = $enrollment->status instanceof EnrollmentStatus
            ? $enrollment->status
            : EnrollmentStatus::tryFrom((string) $enrollment->status);

        return [
            'id' => $enrollment->id,
            'registration_number' => $enrollment->registration_number,
            'student_name' => $enrollment->studentProfile?->full_name ?? '—',
            'course_name' => $enrollment->course_name_snapshot ?: ($enrollment->course?->name ?? '—'),
            'course_code' => $enrollment->course_code_snapshot ?: ($enrollment->course?->code ?? '—'),
            'enrolled_at' => $enrollment->enrolled_at?->timezone('Asia/Kolkata')->format('d M Y'),
            'commencement_date' => $enrollment->commencement_date?->format('d M Y'),
            'expiry_date' => $enrollment->expiry_date?->format('d M Y'),
            'validity_days_snapshot' => $enrollment->validity_days_snapshot,
            'status' => $statusEnum?->value ?? (string) $enrollment->status,
            'status_label' => $statusEnum?->label() ?? (string) $enrollment->status,
            'components' => $byType,
            'practical_completed_minutes' => $byType['practical']['completed_minutes'],
            'practical_required_minutes' => $byType['practical']['required_minutes'],
            'completed_minutes' => $summary['completed_minutes'],
            'required_minutes' => $summary['required_minutes'],
            'overall_percentage' => $summary['overall_percentage'],
        ];
    }

    /**
     * Build the attendance report query.
     *
     * Reports are read-only and eager-load session, enrollment, component,
     * instructor and vehicle relationships to avoid N+1 queries.
     */
    public function attendanceQuery(array $filters = []): Builder
    {
        $query = SessionAttendance::query()
            ->with([
                'trainingSession:id,course_enrollment_id,enrollment_component_id,instructor_profile_id,vehicle_id,session_date,start_time,end_time,scheduled_duration_minutes',
                'trainingSession.instructorProfile:id,user_id,employee_code',
                'trainingSession.instructorProfile.user:id,name',
                'trainingSession.vehicle:id,registration_number,name_model',
                'enrollment:id,registration_number,student_profile_id,course_id,course_code_snapshot,course_name_snapshot',
                'enrollment.studentProfile:id,full_name',
                'enrollment.course:id,name,code',
                'component:id,component_type,name',
            ])
            ->select([
                'id',
                'training_session_id',
                'course_enrollment_id',
                'enrollment_component_id',
                'instructor_profile_id',
                'status',
                'actual_duration_minutes',
                'remarks',
                'recorded_at',
            ]);

        if (! empty($filters['from']) || ! empty($filters['to']) || ! empty($filters['instructor_profile_id']) || ! empty($filters['vehicle_id'])) {
            $query->whereHas('trainingSession', function (Builder $sessionQuery) use ($filters): void {
                if (! empty($filters['from'])) {
                    $sessionQuery->whereDate('session_date', '>=', $filters['from']);
                }

                if (! empty($filters['to'])) {
                    $sessionQuery->whereDate('session_date', '<=', $filters['to']);
                }

                if (! empty($filters['instructor_profile_id'])) {
                    $sessionQuery->where('instructor_profile_id', $filters['instructor_profile_id']);
                }

                if (! empty($filters['vehicle_id'])) {
                    $sessionQuery->where('vehicle_id', $filters['vehicle_id']);
                }
            });
        }

        if (! empty($filters['course_id']) || ! empty($filters['student_profile_id']) || ! empty($filters['registration_number'])) {
            $query->whereHas('enrollment', function (Builder $enrollmentQuery) use ($filters): void {
                if (! empty($filters['course_id'])) {
                    $enrollmentQuery->where('course_id', $filters['course_id']);
                }

                if (! empty($filters['student_profile_id'])) {
                    $enrollmentQuery->where('student_profile_id', $filters['student_profile_id']);
                }

                if (! empty($filters['registration_number'])) {
                    $enrollmentQuery->where('registration_number', 'like', '%' . $filters['registration_number'] . '%');
                }
            });
        }

        if (! empty($filters['component_type'])) {
            $query->whereHas('component', function (Builder $componentQuery) use ($filters): void {
                $componentQuery->where('component_type', $filters['component_type']);
            });
        }

        if (! empty($filters['attendance_status'])) {
            $query->where('status', $filters['attendance_status']);
        }

        return $query->latest('id');
    }

    /**
     * Format a SessionAttendance row for the Attendance Report.
     *
     * @return array<string, mixed>
     */
    public function formatAttendanceRow(SessionAttendance $attendance): array
    {
        $session = $attendance->trainingSession;
        $enrollment = $attendance->enrollment;
        $component = $attendance->component;
        $instructor = $session?->instructorProfile;
        $vehicle = $session?->vehicle;

        $statusEnum = $attendance->status instanceof AttendanceStatus
            ? $attendance->status
            : AttendanceStatus::tryFrom((string) $attendance->status);

        $componentType = $component?->component_type;
        $componentLabel = match ($componentType) {
            'theory' => 'Theory',
            'simulator' => 'Simulator',
            'practical' => 'Practical',
            'maintenance' => 'Maintenance',
            default => $component?->name ?? '—',
        };

        $actualMinutes = ($statusEnum && $statusEnum->countsTowardDuration())
            ? (int) $attendance->actual_duration_minutes
            : 0;

        return [
            'id' => $attendance->id,
            'student_name' => $enrollment?->studentProfile?->full_name ?? '—',
            'registration_number' => $enrollment?->registration_number ?? '—',
            'course_name' => $enrollment?->course_name_snapshot ?: ($enrollment?->course?->name ?? '—'),
            'course_code' => $enrollment?->course_code_snapshot ?: ($enrollment?->course?->code ?? '—'),
            'component_type' => $componentType,
            'component_label' => $componentLabel,
            'session_date' => $session?->session_date?->format('d M Y') ?? '—',
            'scheduled_duration_minutes' => (int) ($session?->scheduled_duration_minutes ?? 0),
            'actual_duration_minutes' => $actualMinutes,
            'status' => $statusEnum?->value ?? (string) $attendance->status,
            'status_label' => $statusEnum?->label() ?? (string) $attendance->status,
            'instructor_name' => $instructor?->user?->name ?? $instructor?->employee_code ?? '—',
            'vehicle_label' => $vehicle
                ? trim("{$vehicle->registration_number} ({$vehicle->name_model})")
                : null,
            'remarks' => $attendance->remarks,
        ];
    }

    /**
     * Build the finance report query.
     *
     * Reuses enrollment filters and adds payment status filtering via invoices.
     */
    public function financeQuery(array $filters = []): Builder
    {
        $query = CourseEnrollment::query()
            ->with([
                'studentProfile:id,full_name',
                'course:id,name,code',
                'invoices:id,course_enrollment_id,original_amount,status',
                'payments:id,course_enrollment_id,payment_date',
            ])
            ->select([
                'id',
                'registration_number',
                'student_profile_id',
                'course_id',
                'course_code_snapshot',
                'course_name_snapshot',
                'fee_snapshot',
                'status',
                'enrolled_at',
            ]);

        $this->applyEnrollmentFilters($query, $filters);

        if (! empty($filters['payment_status'])) {
            $query->whereHas('invoices', function (Builder $invoiceQuery) use ($filters): void {
                $invoiceQuery->where('status', $filters['payment_status']);
            });
        }

        return $query->latest('id');
    }

    /**
     * Format a CourseEnrollment row for the Finance Report using FinanceLedgerService.
     *
     * @return array<string, mixed>
     */
    public function formatFinanceRow(CourseEnrollment $enrollment): array
    {
        $allInvoices = $enrollment->invoices;
        $activeInvoices = $allInvoices->filter(
            fn (Invoice $invoice): bool => $invoice->status !== InvoiceStatus::Cancelled
        );

        $summaries = $activeInvoices->map(fn (Invoice $invoice): array => $this->ledger->summarizeInvoice($invoice));

        $totalPayable = (float) $summaries->sum(fn (array $s): float => (float) ($s['net_payable'] ?? 0));
        $totalDiscount = (float) $summaries->sum(fn (array $s): float => (float) ($s['discount_total'] ?? 0));
        $totalPaid = (float) $summaries->sum(fn (array $s): float => (float) ($s['net_collected'] ?? 0));
        $outstandingBalance = (float) $summaries->sum(fn (array $s): float => (float) ($s['outstanding_balance'] ?? 0));

        $paymentStatusEnum = null;
        if ($activeInvoices->isNotEmpty()) {
            $paymentStatusEnum = match (true) {
                $outstandingBalance <= 0.0 && $activeInvoices->contains(fn (Invoice $i): bool => $i->status !== InvoiceStatus::Draft) => InvoiceStatus::Paid,
                $totalPaid > 0.0 && $outstandingBalance > 0.0 => InvoiceStatus::PartiallyPaid,
                $activeInvoices->contains(fn (Invoice $i): bool => $i->status === InvoiceStatus::Issued) => InvoiceStatus::Issued,
                default => InvoiceStatus::Draft,
            };
        } elseif ($allInvoices->isNotEmpty()) {
            $paymentStatusEnum = InvoiceStatus::Cancelled;
        }

        $enrollmentStatusEnum = $enrollment->status instanceof EnrollmentStatus
            ? $enrollment->status
            : EnrollmentStatus::tryFrom((string) $enrollment->status);

        $latestPayment = $enrollment->payments->first();

        return [
            'id' => $enrollment->id,
            'student_name' => $enrollment->studentProfile?->full_name ?? '—',
            'registration_number' => $enrollment->registration_number,
            'course_name' => $enrollment->course_name_snapshot ?: ($enrollment->course?->name ?? '—'),
            'course_code' => $enrollment->course_code_snapshot ?: ($enrollment->course?->code ?? '—'),
            'course_fee' => number_format((float) $enrollment->fee_snapshot, 2, '.', ''),
            'total_payable' => number_format($totalPayable, 2, '.', ''),
            'total_discount' => number_format($totalDiscount, 2, '.', ''),
            'total_paid' => number_format($totalPaid, 2, '.', ''),
            'outstanding_balance' => number_format($outstandingBalance, 2, '.', ''),
            'payment_status' => $paymentStatusEnum?->value,
            'payment_status_label' => $paymentStatusEnum?->label() ?? 'No Invoice',
            'enrollment_status' => $enrollmentStatusEnum?->value ?? (string) $enrollment->status,
            'enrollment_status_label' => $enrollmentStatusEnum?->label() ?? (string) $enrollment->status,
            'enrolled_at' => $enrollment->enrolled_at?->timezone('Asia/Kolkata')->format('d M Y'),
            'latest_payment_date' => $latestPayment?->payment_date?->format('d M Y'),
        ];
    }

    /**
     * Build the vehicle utilization report query.
     *
     * Filters vehicles by vehicle_id, vehicle_category, vehicle_status,
     * and eager-loads training sessions filtered by date range and session_status.
     */
    public function vehicleUtilizationQuery(array $filters = []): Builder
    {
        $sessionFilter = function ($sessionQuery) use ($filters): void {
            $sessionQuery->select([
                'id',
                'vehicle_id',
                'session_date',
                'scheduled_duration_minutes',
                'status',
            ]);

            if (! empty($filters['from'])) {
                $sessionQuery->whereDate('session_date', '>=', $filters['from']);
            }

            if (! empty($filters['to'])) {
                $sessionQuery->whereDate('session_date', '<=', $filters['to']);
            }

            if (! empty($filters['session_status'])) {
                $sessionQuery->where('status', $filters['session_status']);
            }
        };

        $query = Vehicle::query()
            ->with([
                'trainingSessions' => $sessionFilter,
                'trainingSessions.attendance:id,training_session_id,status,actual_duration_minutes',
            ])
            ->select([
                'id',
                'registration_number',
                'name_model',
                'category',
                'transmission_type',
                'status',
            ]);

        if (! empty($filters['vehicle_id'])) {
            $query->where('id', $filters['vehicle_id']);
        }

        if (! empty($filters['vehicle_category'])) {
            $query->where('category', $filters['vehicle_category']);
        }

        if (! empty($filters['vehicle_status'])) {
            $query->where('status', $filters['vehicle_status']);
        }

        if (! empty($filters['session_status'])) {
            $query->whereHas('trainingSessions', function (Builder $sessionQuery) use ($filters): void {
                $sessionQuery->where('status', $filters['session_status']);

                if (! empty($filters['from'])) {
                    $sessionQuery->whereDate('session_date', '>=', $filters['from']);
                }

                if (! empty($filters['to'])) {
                    $sessionQuery->whereDate('session_date', '<=', $filters['to']);
                }
            });
        }

        return $query->orderBy('registration_number');
    }

    /**
     * Format a Vehicle row for the Vehicle Utilization report.
     *
     * @return array<string, mixed>
     */
    public function formatVehicleUtilizationRow(Vehicle $vehicle): array
    {
        $sessions = $vehicle->trainingSessions;

        $assignedCount = $sessions->count();
        $cancelledCount = $sessions->filter(
            fn (TrainingSession $s): bool => $s->status === TrainingSessionStatus::Cancelled
        )->count();

        $completedCount = $sessions->filter(function (TrainingSession $s): bool {
            if ($s->status === TrainingSessionStatus::Cancelled) {
                return false;
            }

            $attendanceStatus = $s->attendance?->status;
            return $attendanceStatus instanceof AttendanceStatus
                && $attendanceStatus->countsAsCompletedSession();
        })->count();

        $scheduledMinutes = (int) $sessions
            ->filter(fn (TrainingSession $s): bool => $s->status !== TrainingSessionStatus::Cancelled)
            ->sum('scheduled_duration_minutes');

        $actualMinutes = (int) $sessions->sum(function (TrainingSession $s): int {
            if ($s->status === TrainingSessionStatus::Cancelled) {
                return 0;
            }

            $attendance = $s->attendance;
            if (! $attendance || ! ($attendance->status instanceof AttendanceStatus)) {
                return 0;
            }

            return $attendance->status->countsTowardDuration()
                ? (int) $attendance->actual_duration_minutes
                : 0;
        });

        $utilizationPercentage = $scheduledMinutes > 0
            ? (int) min(100, round(($actualMinutes / $scheduledMinutes) * 100))
            : 0;

        $statusEnum = $vehicle->status instanceof VehicleStatus
            ? $vehicle->status
            : VehicleStatus::tryFrom((string) $vehicle->status);

        return [
            'id' => $vehicle->id,
            'name_model' => $vehicle->name_model,
            'registration_number' => $vehicle->registration_number,
            'category' => $vehicle->category,
            'transmission_type' => $vehicle->transmission_type,
            'status' => $statusEnum?->value ?? (string) $vehicle->status,
            'status_label' => $statusEnum?->label() ?? (string) $vehicle->status,
            'assigned_sessions' => $assignedCount,
            'completed_sessions' => $completedCount,
            'cancelled_sessions' => $cancelledCount,
            'scheduled_minutes' => $scheduledMinutes,
            'scheduled_hours' => number_format($scheduledMinutes / 60, 2, '.', ''),
            'actual_minutes' => $actualMinutes,
            'actual_hours' => number_format($actualMinutes / 60, 2, '.', ''),
            'utilization_percentage' => $utilizationPercentage,
        ];
    }

    /**
     * Build the vehicle maintenance history report query.
     */
    public function vehicleMaintenanceQuery(array $filters = []): Builder
    {
        $query = VehicleMaintenance::query()
            ->with(['vehicle:id,registration_number,name_model,category,status'])
            ->select([
                'id',
                'vehicle_id',
                'title',
                'reason',
                'starts_at',
                'ends_at',
                'status',
            ]);

        if (! empty($filters['from'])) {
            $query->whereDate('starts_at', '>=', $filters['from']);
        }

        if (! empty($filters['to'])) {
            $query->whereDate('starts_at', '<=', $filters['to']);
        }

        if (! empty($filters['vehicle_id'])) {
            $query->where('vehicle_id', $filters['vehicle_id']);
        }

        if (! empty($filters['vehicle_category']) || ! empty($filters['vehicle_status'])) {
            $query->whereHas('vehicle', function (Builder $vehicleQuery) use ($filters): void {
                if (! empty($filters['vehicle_category'])) {
                    $vehicleQuery->where('category', $filters['vehicle_category']);
                }

                if (! empty($filters['vehicle_status'])) {
                    $vehicleQuery->where('status', $filters['vehicle_status']);
                }
            });
        }

        if (! empty($filters['maintenance_status'])) {
            $query->where('status', $filters['maintenance_status']);
        }

        return $query->latest('starts_at')->latest('id');
    }

    /**
     * Format a VehicleMaintenance row for the Maintenance History report.
     *
     * @return array<string, mixed>
     */
    public function formatVehicleMaintenanceRow(VehicleMaintenance $maintenance): array
    {
        $vehicle = $maintenance->vehicle;
        $statusLabel = match ($maintenance->status) {
            'scheduled' => 'Scheduled',
            'in_progress' => 'In Progress',
            'completed' => 'Completed',
            'cancelled' => 'Cancelled',
            default => ucfirst((string) $maintenance->status),
        };

        return [
            'id' => $maintenance->id,
            'vehicle_name' => $vehicle?->name_model ?? '—',
            'registration_number' => $vehicle?->registration_number ?? '—',
            'vehicle_category' => $vehicle?->category ?? '—',
            'title' => $maintenance->title,
            'reason' => $maintenance->reason,
            'starts_at' => $maintenance->starts_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') ?? '—',
            'ends_at' => $maintenance->ends_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') ?? '—',
            'status' => (string) $maintenance->status,
            'status_label' => $statusLabel,
        ];
    }

    /**
     * Build the instructor performance & activity report query.
     */
    public function instructorActivityQuery(array $filters = []): Builder
    {
        $sessionScope = function ($sessionQuery) use ($filters): void {
            if (! empty($filters['from'])) {
                $sessionQuery->whereDate('session_date', '>=', $filters['from']);
            }

            if (! empty($filters['to'])) {
                $sessionQuery->whereDate('session_date', '<=', $filters['to']);
            }

            if (! empty($filters['session_status'])) {
                $sessionQuery->where('status', $filters['session_status']);
            }

            if (! empty($filters['component_type'])) {
                $sessionQuery->whereHas('component', function (Builder $componentQuery) use ($filters): void {
                    $componentQuery->where('component_type', $filters['component_type']);
                });
            }

            if (! empty($filters['course_id'])) {
                $sessionQuery->whereHas('enrollment', function (Builder $enrollmentQuery) use ($filters): void {
                    $enrollmentQuery->where('course_id', $filters['course_id']);
                });
            }
        };

        $query = InstructorProfile::query()
            ->with([
                'user:id,name,is_active',
                'trainingSessions' => function ($sessionQuery) use ($sessionScope): void {
                    $sessionQuery->select([
                        'id',
                        'course_enrollment_id',
                        'enrollment_component_id',
                        'instructor_profile_id',
                        'session_date',
                        'scheduled_duration_minutes',
                        'status',
                    ]);
                    $sessionScope($sessionQuery);
                },
                'trainingSessions.attendance:id,training_session_id,status,actual_duration_minutes',
                'trainingSessions.component:id,component_type',
                'attendances' => function ($attendanceQuery) use ($filters): void {
                    $attendanceQuery->select([
                        'id',
                        'training_session_id',
                        'course_enrollment_id',
                        'enrollment_component_id',
                        'instructor_profile_id',
                        'status',
                        'actual_duration_minutes',
                    ]);

                    if (! empty($filters['from']) || ! empty($filters['to']) || ! empty($filters['session_status'])) {
                        $attendanceQuery->whereHas('trainingSession', function (Builder $sq) use ($filters): void {
                            if (! empty($filters['from'])) {
                                $sq->whereDate('session_date', '>=', $filters['from']);
                            }
                            if (! empty($filters['to'])) {
                                $sq->whereDate('session_date', '<=', $filters['to']);
                            }
                            if (! empty($filters['session_status'])) {
                                $sq->where('status', $filters['session_status']);
                            }
                        });
                    }

                    if (! empty($filters['component_type'])) {
                        $attendanceQuery->whereHas('component', function (Builder $cq) use ($filters): void {
                            $cq->where('component_type', $filters['component_type']);
                        });
                    }

                    if (! empty($filters['course_id'])) {
                        $attendanceQuery->whereHas('enrollment', function (Builder $eq) use ($filters): void {
                            $eq->where('course_id', $filters['course_id']);
                        });
                    }
                },
            ])
            ->select([
                'id',
                'user_id',
                'employee_code',
                'is_available_for_scheduling',
            ]);

        if (! empty($filters['instructor_profile_id'])) {
            $query->where('id', $filters['instructor_profile_id']);
        }

        if (! empty($filters['instructor_status'])) {
            match ($filters['instructor_status']) {
                'available' => $query
                    ->where('is_available_for_scheduling', true)
                    ->whereHas('user', fn (Builder $uq) => $uq->where('is_active', true)),
                'unavailable' => $query
                    ->where('is_available_for_scheduling', false)
                    ->whereHas('user', fn (Builder $uq) => $uq->where('is_active', true)),
                'inactive' => $query
                    ->whereHas('user', fn (Builder $uq) => $uq->where('is_active', false)),
                default => null,
            };
        }

        if (! empty($filters['component_type']) || ! empty($filters['session_status']) || ! empty($filters['course_id'])) {
            $query->whereHas('trainingSessions', function (Builder $sessionQuery) use ($sessionScope): void {
                $sessionScope($sessionQuery);
            });
        }

        return $query->orderBy('id');
    }

    /**
     * Format an InstructorProfile row for the Instructor Performance & Activity Report.
     *
     * @return array<string, mixed>
     */
    public function formatInstructorActivityRow(InstructorProfile $instructor): array
    {
        $sessions = $instructor->trainingSessions;

        $assignedCount = $sessions->count();
        $cancelledCount = $sessions->filter(
            fn (TrainingSession $s): bool => $s->status === TrainingSessionStatus::Cancelled
        )->count();

        $completedCount = $sessions->filter(function (TrainingSession $s): bool {
            if ($s->status === TrainingSessionStatus::Cancelled) {
                return false;
            }
            $attendanceStatus = $s->attendance?->status;
            return $attendanceStatus instanceof AttendanceStatus
                && $attendanceStatus->countsAsCompletedSession();
        })->count();

        $pendingCount = $sessions->filter(function (TrainingSession $s): bool {
            return in_array($s->status, [TrainingSessionStatus::Proposed, TrainingSessionStatus::Published], true)
                && $s->attendance === null;
        })->count();

        $scheduledMinutes = (int) $sessions
            ->filter(fn (TrainingSession $s): bool => $s->status !== TrainingSessionStatus::Cancelled)
            ->sum('scheduled_duration_minutes');

        $actualMinutes = (int) $sessions->sum(function (TrainingSession $s): int {
            if ($s->status === TrainingSessionStatus::Cancelled) {
                return 0;
            }
            $attendance = $s->attendance;
            if (! $attendance || ! ($attendance->status instanceof AttendanceStatus)) {
                return 0;
            }

            return $attendance->status->countsTowardDuration()
                ? (int) $attendance->actual_duration_minutes
                : 0;
        });

        $componentsDelivered = [
            'theory' => 0,
            'simulator' => 0,
            'practical' => 0,
            'maintenance' => 0,
        ];

        foreach ($sessions as $session) {
            if ($session->status === TrainingSessionStatus::Cancelled) {
                continue;
            }
            $attendanceStatus = $session->attendance?->status;
            if (! ($attendanceStatus instanceof AttendanceStatus) || ! $attendanceStatus->countsTowardDuration()) {
                continue;
            }
            $type = $session->component?->component_type;
            if ($type !== null && array_key_exists($type, $componentsDelivered)) {
                $componentsDelivered[$type]++;
            }
        }

        $isUserActive = (bool) ($instructor->user?->is_active ?? true);
        $statusLabel = ! $isUserActive
            ? 'Inactive'
            : ($instructor->is_available_for_scheduling ? 'Available' : 'Unavailable');

        return [
            'id' => $instructor->id,
            'name' => $instructor->user?->name ?? $instructor->employee_code ?? "Instructor #{$instructor->id}",
            'employee_code' => $instructor->employee_code,
            'status_label' => $statusLabel,
            'assigned_sessions' => $assignedCount,
            'completed_sessions' => $completedCount,
            'cancelled_sessions' => $cancelledCount,
            'pending_sessions' => $pendingCount,
            'scheduled_minutes' => $scheduledMinutes,
            'scheduled_hours' => number_format($scheduledMinutes / 60, 2, '.', ''),
            'actual_minutes' => $actualMinutes,
            'actual_hours' => number_format($actualMinutes / 60, 2, '.', ''),
            'attendance_records_handled' => $instructor->attendances->count(),
            'components_delivered' => $componentsDelivered,
        ];
    }

    /**
     * Summarize instructor activity metrics across all instructors matching filters.
     *
     * @return array<string, mixed>
     */
    public function summarizeInstructorActivity(Builder $query): array
    {
        $rows = (clone $query)->get()->map(fn (InstructorProfile $i): array => $this->formatInstructorActivityRow($i));

        $totalActualMinutes = (int) $rows->sum('actual_minutes');

        return [
            'total_instructors' => $rows->count(),
            'total_sessions' => (int) $rows->sum('assigned_sessions'),
            'completed_sessions' => (int) $rows->sum('completed_sessions'),
            'actual_hours' => number_format($totalActualMinutes / 60, 2, '.', ''),
        ];
    }

    /**
     * Build the course performance & enrollment analysis report query.
     */
    public function coursePerformanceQuery(array $filters = []): Builder
    {
        $enrollmentScope = function ($enrollmentQuery) use ($filters): void {
            if (! empty($filters['from'])) {
                $enrollmentQuery->whereDate('enrolled_at', '>=', $filters['from']);
            }

            if (! empty($filters['to'])) {
                $enrollmentQuery->whereDate('enrolled_at', '<=', $filters['to']);
            }

            if (! empty($filters['status'])) {
                $enrollmentQuery->where('status', $filters['status']);
            }
        };

        $query = Course::query()
            ->with([
                'enrollments' => function ($enrollmentQuery) use ($enrollmentScope): void {
                    $enrollmentQuery->select([
                        'id',
                        'course_id',
                        'student_profile_id',
                        'registration_number',
                        'course_code_snapshot',
                        'course_name_snapshot',
                        'fee_snapshot',
                        'validity_days_snapshot',
                        'status',
                        'enrolled_at',
                        'commencement_date',
                        'expiry_date',
                    ]);
                    $enrollmentScope($enrollmentQuery);
                },
                'enrollments.components:id,course_enrollment_id,component_type,name,is_applicable,is_required,required_sessions,required_minutes',
                'enrollments.attendances' => function ($attendanceQuery): void {
                    $attendanceQuery
                        ->select([
                            'id',
                            'course_enrollment_id',
                            'enrollment_component_id',
                            'status',
                            'actual_duration_minutes',
                        ])
                        ->whereIn('status', [
                            AttendanceStatus::Attended->value,
                            AttendanceStatus::Partial->value,
                        ])
                        ->where('actual_duration_minutes', '>', 0);
                },
                'enrollments.invoices:id,course_enrollment_id,original_amount,status',
            ])
            ->select([
                'id',
                'code',
                'name',
                'category',
                'transmission_type',
                'base_fee',
                'is_active',
            ]);

        if (! empty($filters['course_id'])) {
            $query->where('id', $filters['course_id']);
        }

        if (! empty($filters['course_status'])) {
            $query->where('is_active', $filters['course_status'] === 'active');
        }

        if (! empty($filters['status'])) {
            $query->whereHas('enrollments', function (Builder $enrollmentQuery) use ($enrollmentScope): void {
                $enrollmentScope($enrollmentQuery);
            });
        }

        return $query->orderBy('name');
    }

    /**
     * Format a Course row for the Course Performance & Enrollment Analysis report.
     *
     * Reuses formatTrainingProgressRow() for training progress and
     * FinanceLedgerService::summarizeInvoice() for ledger-accurate financials.
     *
     * @return array<string, mixed>
     */
    public function formatCoursePerformanceRow(Course $course): array
    {
        $enrollments = $course->enrollments;

        $total = $enrollments->count();
        $active = $enrollments->filter(fn (CourseEnrollment $e): bool => $e->status === EnrollmentStatus::Active)->count();
        $completed = $enrollments->filter(fn (CourseEnrollment $e): bool => $e->status === EnrollmentStatus::Completed)->count();
        $cancelled = $enrollments->filter(fn (CourseEnrollment $e): bool => $e->status === EnrollmentStatus::Cancelled)->count();
        $pendingCommencement = $enrollments->filter(fn (CourseEnrollment $e): bool => $e->status === EnrollmentStatus::PendingCommencement)->count();
        $expiredIncomplete = $enrollments->filter(fn (CourseEnrollment $e): bool => $e->status === EnrollmentStatus::ExpiredIncomplete)->count();

        $eligibleForCompletion = max(0, $total - $cancelled);
        $completionRate = $eligibleForCompletion > 0
            ? round(($completed / $eligibleForCompletion) * 100, 1)
            : 0.0;

        $nonCancelledEnrollments = $enrollments->filter(
            fn (CourseEnrollment $e): bool => $e->status !== EnrollmentStatus::Cancelled
        );

        $avgProgress = $nonCancelledEnrollments->isNotEmpty()
            ? round((float) $nonCancelledEnrollments->avg(
                fn (CourseEnrollment $e): int => (int) ($this->formatTrainingProgressRow($e)['overall_percentage'] ?? 0)
            ), 1)
            : null;

        $activeInvoices = $enrollments
            ->flatMap(fn (CourseEnrollment $e) => $e->invoices)
            ->filter(fn (Invoice $inv): bool => $inv->status !== InvoiceStatus::Cancelled);

        $invoiceSummaries = $activeInvoices->map(
            fn (Invoice $inv): array => $this->ledger->summarizeInvoice($inv)
        );

        $totalInvoiced = (float) $invoiceSummaries->sum(fn (array $s): float => (float) ($s['original_amount'] ?? 0));
        $totalDiscounts = (float) $invoiceSummaries->sum(fn (array $s): float => (float) ($s['discount_total'] ?? 0));
        $netPayable = (float) $invoiceSummaries->sum(fn (array $s): float => (float) ($s['net_payable'] ?? 0));
        $netCollected = (float) $invoiceSummaries->sum(fn (array $s): float => (float) ($s['net_collected'] ?? 0));
        $outstanding = (float) $invoiceSummaries->sum(fn (array $s): float => (float) ($s['outstanding_balance'] ?? 0));

        $avgFeeSnapshot = $enrollments->isNotEmpty()
            ? number_format((float) $enrollments->avg('fee_snapshot'), 2, '.', '')
            : null;

        return [
            'id' => $course->id,
            'name' => $course->name,
            'code' => $course->code,
            'category' => $course->category,
            'transmission_type' => $course->transmission_type,
            'is_active' => (bool) $course->is_active,
            'status_label' => $course->is_active ? 'Active' : 'Inactive',
            'current_fee' => number_format((float) $course->base_fee, 2, '.', ''),
            'avg_fee_snapshot' => $avgFeeSnapshot,
            'total_enrollments' => $total,
            'active_enrollments' => $active,
            'completed_enrollments' => $completed,
            'cancelled_enrollments' => $cancelled,
            'pending_commencement_enrollments' => $pendingCommencement,
            'expired_incomplete_enrollments' => $expiredIncomplete,
            'completion_rate' => $completionRate,
            'avg_training_progress' => $avgProgress,
            'total_invoiced' => number_format($totalInvoiced, 2, '.', ''),
            'total_discounts' => number_format($totalDiscounts, 2, '.', ''),
            'net_payable' => number_format($netPayable, 2, '.', ''),
            'net_collected' => number_format($netCollected, 2, '.', ''),
            'outstanding_amount' => number_format($outstanding, 2, '.', ''),
        ];
    }

    /**
     * Summarize course performance metrics across all courses matching filters.
     *
     * @return array<string, mixed>
     */
    public function summarizeCoursePerformance(Builder $query): array
    {
        $rows = (clone $query)->get()->map(
            fn (Course $course): array => $this->formatCoursePerformanceRow($course)
        );

        $totalEnrollments = (int) $rows->sum('total_enrollments');
        $completedEnrollments = (int) $rows->sum('completed_enrollments');
        $cancelledEnrollments = (int) $rows->sum('cancelled_enrollments');
        $eligible = max(0, $totalEnrollments - $cancelledEnrollments);

        return [
            'total_courses' => $rows->count(),
            'total_enrollments' => $totalEnrollments,
            'completed_enrollments' => $completedEnrollments,
            'overall_completion_rate' => $eligible > 0 ? round(($completedEnrollments / $eligible) * 100, 1) : 0.0,
            'total_net_collected' => number_format((float) $rows->sum(fn (array $r): float => (float) $r['net_collected']), 2, '.', ''),
        ];
    }

    private function applyEnrollmentFilters(Builder $query, array $filters): Builder
    {
        if (! empty($filters['from'])) {
            $query->whereDate('enrolled_at', '>=', $filters['from']);
        }

        if (! empty($filters['to'])) {
            $query->whereDate('enrolled_at', '<=', $filters['to']);
        }

        if (! empty($filters['course_id'])) {
            $query->where('course_id', $filters['course_id']);
        }

        if (! empty($filters['student_profile_id'])) {
            $query->where('student_profile_id', $filters['student_profile_id']);
        }

        if (! empty($filters['registration_number'])) {
            $query->where('registration_number', 'like', '%' . $filters['registration_number'] . '%');
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return $query;
    }
}