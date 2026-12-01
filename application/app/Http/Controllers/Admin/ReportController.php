<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\InvoiceStatus;
use App\Enums\TrainingSessionStatus;
use App\Enums\VehicleStatus;
use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\InstructorProfile;
use App\Models\StudentProfile;
use App\Models\Vehicle;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function index(Request $request, ReportService $reportService): Response
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'course_id' => ['nullable', 'integer', 'exists:courses,id'],
            'student_profile_id' => ['nullable', 'integer', 'exists:student_profiles,id'],
            'registration_number' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:' . implode(',', array_column(EnrollmentStatus::cases(), 'value'))],
            'instructor_profile_id' => ['nullable', 'integer', 'exists:instructor_profiles,id'],
            'vehicle_id' => ['nullable', 'integer', 'exists:vehicles,id'],
            'component_type' => ['nullable', 'in:theory,simulator,practical,maintenance'],
            'attendance_status' => ['nullable', 'in:' . implode(',', array_column(AttendanceStatus::cases(), 'value'))],
            'payment_status' => ['nullable', 'in:' . implode(',', array_column(InvoiceStatus::cases(), 'value'))],
            'vehicle_category' => ['nullable', 'string', 'max:50'],
            'vehicle_status' => ['nullable', 'in:' . implode(',', array_column(VehicleStatus::cases(), 'value'))],
            'session_status' => ['nullable', 'in:' . implode(',', array_column(TrainingSessionStatus::cases(), 'value'))],
            'maintenance_status' => ['nullable', 'in:scheduled,in_progress,completed,cancelled'],
            'instructor_status' => ['nullable', 'in:available,unavailable,inactive'],
            'course_status' => ['nullable', 'in:active,inactive'],
            'page' => ['nullable', 'integer', 'min:1'],
            'training_page' => ['nullable', 'integer', 'min:1'],
            'attendance_page' => ['nullable', 'integer', 'min:1'],
            'finance_page' => ['nullable', 'integer', 'min:1'],
            'vehicle_page' => ['nullable', 'integer', 'min:1'],
            'maintenance_page' => ['nullable', 'integer', 'min:1'],
            'instructor_page' => ['nullable', 'integer', 'min:1'],
            'course_page' => ['nullable', 'integer', 'min:1'],
            'tab' => ['nullable', 'in:enrollment,training,attendance,finance,vehicles,instructors,courses'],
        ]);

        $enrollments = $reportService
            ->enrollmentQuery($filters)
            ->paginate(25, ['*'], 'page')
            ->withQueryString()
            ->through(fn ($enrollment) => [
                'id' => $enrollment->id,
                'registration_number' => $enrollment->registration_number,
                'student_name' => $enrollment->studentProfile?->full_name,
                'course_name' => $enrollment->course_name_snapshot,
                'course_code' => $enrollment->course_code_snapshot,
                'status' => $enrollment->status->value,
                'status_label' => $enrollment->status->label(),
                'enrolled_at' => $enrollment->enrolled_at?->timezone('Asia/Kolkata')->format('d M Y'),
                'commencement_date' => $enrollment->commencement_date?->format('d M Y'),
                'expiry_date' => $enrollment->expiry_date?->format('d M Y'),
                'simulator_included' => $enrollment->simulator_included,
            ]);

        $trainingProgress = $reportService
            ->trainingProgressQuery($filters)
            ->paginate(25, ['*'], 'training_page')
            ->withQueryString()
            ->through(fn ($enrollment) => $reportService->formatTrainingProgressRow($enrollment));

        $attendanceReport = $reportService
            ->attendanceQuery($filters)
            ->paginate(25, ['*'], 'attendance_page')
            ->withQueryString()
            ->through(fn ($attendance) => $reportService->formatAttendanceRow($attendance));

        $financeReport = $reportService
            ->financeQuery($filters)
            ->paginate(25, ['*'], 'finance_page')
            ->withQueryString()
            ->through(fn ($enrollment) => $reportService->formatFinanceRow($enrollment));

        $vehicleUtilizationReport = $reportService
            ->vehicleUtilizationQuery($filters)
            ->paginate(25, ['*'], 'vehicle_page')
            ->withQueryString()
            ->through(fn ($vehicle) => $reportService->formatVehicleUtilizationRow($vehicle));

        $vehicleMaintenanceReport = $reportService
            ->vehicleMaintenanceQuery($filters)
            ->paginate(25, ['*'], 'maintenance_page')
            ->withQueryString()
            ->through(fn ($maintenance) => $reportService->formatVehicleMaintenanceRow($maintenance));

        $instructorQuery = $reportService->instructorActivityQuery($filters);
        $instructorReport = (clone $instructorQuery)
            ->paginate(25, ['*'], 'instructor_page')
            ->withQueryString()
            ->through(fn ($instructor) => $reportService->formatInstructorActivityRow($instructor));
        $instructorSummary = $reportService->summarizeInstructorActivity($instructorQuery);

        $courseQuery = $reportService->coursePerformanceQuery($filters);
        $courseReport = (clone $courseQuery)
            ->paginate(25, ['*'], 'course_page')
            ->withQueryString()
            ->through(fn ($course) => $reportService->formatCoursePerformanceRow($course));
        $courseSummary = $reportService->summarizeCoursePerformance($courseQuery);

        return Inertia::render('Admin/Reports/Index', [
            'reports' => [],
            'enrollmentReport' => $enrollments,
            'trainingProgressReport' => $trainingProgress,
            'attendanceReport' => $attendanceReport,
            'financeReport' => $financeReport,
            'vehicleUtilizationReport' => $vehicleUtilizationReport,
            'vehicleMaintenanceReport' => $vehicleMaintenanceReport,
            'instructorReport' => $instructorReport,
            'instructorSummary' => $instructorSummary,
            'courseReport' => $courseReport,
            'courseSummary' => $courseSummary,
            'activeTab' => $filters['tab'] ?? 'enrollment',
            'filters' => $filters,
            'courses' => Course::orderBy('name')->get(['id', 'name', 'code']),
            'students' => StudentProfile::orderBy('full_name')->get(['id', 'full_name']),
            'instructors' => InstructorProfile::with('user:id,name')
                ->get(['id', 'user_id', 'employee_code'])
                ->map(fn (InstructorProfile $instructor) => [
                    'id' => $instructor->id,
                    'name' => $instructor->user?->name ?? $instructor->employee_code ?? "Instructor #{$instructor->id}",
                ])
                ->sortBy('name')
                ->values(),
            'vehicles' => Vehicle::orderBy('registration_number')->get(['id', 'registration_number', 'name_model']),
            'componentTypes' => [
                ['value' => 'theory', 'label' => 'Theory'],
                ['value' => 'simulator', 'label' => 'Simulator'],
                ['value' => 'practical', 'label' => 'Practical'],
                ['value' => 'maintenance', 'label' => 'Maintenance'],
            ],
            'statuses' => collect(EnrollmentStatus::cases())->map(fn ($status) => [
                'value' => $status->value,
                'label' => $status->label(),
            ])->values(),
            'attendanceStatuses' => collect(AttendanceStatus::cases())->map(fn ($status) => [
                'value' => $status->value,
                'label' => $status->label(),
            ])->values(),
            'paymentStatuses' => collect(InvoiceStatus::cases())->map(fn ($status) => [
                'value' => $status->value,
                'label' => $status->label(),
            ])->values(),
            'vehicleCategories' => Vehicle::query()
                ->select('category')
                ->whereNotNull('category')
                ->distinct()
                ->orderBy('category')
                ->pluck('category')
                ->values(),
            'vehicleStatuses' => collect(VehicleStatus::cases())->map(fn ($status) => [
                'value' => $status->value,
                'label' => $status->label(),
            ])->values(),
            'sessionStatuses' => collect(TrainingSessionStatus::cases())->map(fn ($status) => [
                'value' => $status->value,
                'label' => $status->label(),
            ])->values(),
            'maintenanceStatuses' => [
                ['value' => 'scheduled', 'label' => 'Scheduled'],
                ['value' => 'in_progress', 'label' => 'In Progress'],
                ['value' => 'completed', 'label' => 'Completed'],
                ['value' => 'cancelled', 'label' => 'Cancelled'],
            ],
            'instructorStatuses' => [
                ['value' => 'available', 'label' => 'Available'],
                ['value' => 'unavailable', 'label' => 'Unavailable'],
                ['value' => 'inactive', 'label' => 'Inactive'],
            ],
            'courseStatuses' => [
                ['value' => 'active', 'label' => 'Active'],
                ['value' => 'inactive', 'label' => 'Inactive'],
            ],
        ]);
    }
}