
import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Card, CardBody, CardHeader, Tabs, Table, Pagination, Button } from '@/Components/UI';

const reportCategories = [
    {
        id: 'enrollment',
        label: 'Enrollment',
    },
    {
        id: 'training',
        label: 'Training Progress',
    },
    {
        id: 'attendance',
        label: 'Attendance',
    },
    {
        id: 'finance',
        label: 'Financial',
    },
    {
        id: 'vehicles',
        label: 'Vehicle Utilization',
    },
    {
        id: 'instructors',
        label: 'Instructor',
    },
    {
        id: 'courses',
        label: 'Course Analysis',
    },
];

const initialFilters = {
    from: '',
    to: '',
    course_id: '',
    student_profile_id: '',
    registration_number: '',
    status: '',
    instructor_profile_id: '',
    vehicle_id: '',
    component_type: '',
    attendance_status: '',
    payment_status: '',
    vehicle_category: '',
    vehicle_status: '',
    session_status: '',
    maintenance_status: '',
    instructor_status: '',
    course_status: '',
};

export default function Index({
    enrollmentReport,
    trainingProgressReport,
    attendanceReport,
    financeReport,
    vehicleUtilizationReport,
    vehicleMaintenanceReport,
    instructorReport,
    instructorSummary = {},
    courseReport,
    courseSummary = {},
    activeTab = 'enrollment',
    filters = {},
    courses = [],
    students = [],
    instructors = [],
    vehicles = [],
    componentTypes = [],
    statuses = [],
    attendanceStatuses = [],
    paymentStatuses = [],
    vehicleCategories = [],
    vehicleStatuses = [],
    sessionStatuses = [],
    maintenanceStatuses = [],
    instructorStatuses = [],
    courseStatuses = [],
}) {
    const [currentTab, setCurrentTab] = useState(activeTab || 'enrollment');
    const [form, setForm] = useState({
        ...initialFilters,
        ...filters,
    });

    const updateFilter = (key, value) => {
        setForm((previous) => ({
            ...previous,
            [key]: value,
        }));
    };

    const applyFilters = (event) => {
        event.preventDefault();

        router.get(
            '/admin/reports',
            { ...form, tab: currentTab },
            {
                preserveState: true,
                preserveScroll: true,
            }
        );
    };

    const resetFilters = () => {
        setForm(initialFilters);

        router.get(
            '/admin/reports',
            { ...initialFilters, tab: currentTab },
            {
                preserveState: true,
                preserveScroll: true,
            }
        );
    };

    const changePage = (page) => {
        router.get(
            '/admin/reports',
            { ...form, tab: currentTab, page },
            {
                preserveState: true,
                preserveScroll: true,
            }
        );
    };

    const changeTrainingPage = (trainingPage) => {
        router.get(
            '/admin/reports',
            { ...form, tab: currentTab, training_page: trainingPage },
            {
                preserveState: true,
                preserveScroll: true,
            }
        );
    };

    const changeAttendancePage = (attendancePage) => {
        router.get(
            '/admin/reports',
            { ...form, tab: currentTab, attendance_page: attendancePage },
            {
                preserveState: true,
                preserveScroll: true,
            }
        );
    };

    const changeFinancePage = (financePage) => {
        router.get(
            '/admin/reports',
            { ...form, tab: currentTab, finance_page: financePage },
            {
                preserveState: true,
                preserveScroll: true,
            }
        );
    };

    const changeVehiclePage = (vehiclePage) => {
        router.get(
            '/admin/reports',
            { ...form, tab: currentTab, vehicle_page: vehiclePage },
            {
                preserveState: true,
                preserveScroll: true,
            }
        );
    };

    const changeMaintenancePage = (maintenancePage) => {
        router.get(
            '/admin/reports',
            { ...form, tab: currentTab, maintenance_page: maintenancePage },
            {
                preserveState: true,
                preserveScroll: true,
            }
        );
    };

    const changeInstructorPage = (instructorPage) => {
        router.get(
            '/admin/reports',
            { ...form, tab: currentTab, instructor_page: instructorPage },
            {
                preserveState: true,
                preserveScroll: true,
            }
        );
    };

    const changeCoursePage = (coursePage) => {
        router.get(
            '/admin/reports',
            { ...form, tab: currentTab, course_page: coursePage },
            {
                preserveState: true,
                preserveScroll: true,
            }
        );
    };

    const renderComponentProgress = (component) => {
        if (!component || !component.is_applicable) {
            return <span className="text-xs text-[var(--color-ink-muted)]">N/A</span>;
        }

        return (
            <div className="min-w-[96px]">
                <div className="text-xs font-medium text-[var(--color-ink)]">
                    {component.completed_sessions}/{component.required_sessions} sess
                </div>
                <div className="text-xs text-[var(--color-ink-muted)]">
                    {component.completed_minutes}/{component.required_minutes} min ({component.percentage}%)
                </div>
            </div>
        );
    };

    const enrollmentColumns = [
        {
            key: 'registration_number',
            label: 'Registration No.',
        },
        {
            key: 'student_name',
            label: 'Student',
        },
        {
            key: 'course_name',
            label: 'Course',
            render: (row) => (
                <div>
                    <div className="font-medium">{row.course_name}</div>
                    <div className="text-xs text-[var(--color-ink-muted)]">
                        {row.course_code || '—'}
                    </div>
                </div>
            ),
        },
        {
            key: 'enrolled_at',
            label: 'Enrollment Date',
        },
        {
            key: 'commencement_date',
            label: 'Commencement',
        },
        {
            key: 'expiry_date',
            label: 'Expiry',
        },
        {
            key: 'status_label',
            label: 'Status',
            render: (row) => (
                <span className="inline-flex rounded-full border border-[var(--color-border)] px-2.5 py-1 text-xs font-medium">
                    {row.status_label}
                </span>
            ),
        },
        {
            key: 'simulator_included',
            label: 'Simulator',
            render: (row) => (row.simulator_included ? 'Included' : 'No'),
        },
    ];

    const trainingProgressColumns = [
        {
            key: 'registration_number',
            label: 'Registration No.',
        },
        {
            key: 'student_name',
            label: 'Student',
        },
        {
            key: 'course_name',
            label: 'Course',
            render: (row) => (
                <div>
                    <div className="font-medium">{row.course_name}</div>
                    <div className="text-xs text-[var(--color-ink-muted)]">
                        {row.course_code || '—'}
                    </div>
                </div>
            ),
        },
        {
            key: 'enrolled_at',
            label: 'Enrollment Date',
            render: (row) => row.enrolled_at || '—',
        },
        {
            key: 'validity',
            label: 'Course Validity',
            render: (row) => (
                <div className="min-w-[130px] text-xs">
                    <div className="font-medium text-[var(--color-ink)]">
                        {row.commencement_date || 'Not commenced'} → {row.expiry_date || '—'}
                    </div>
                    <div className="text-[var(--color-ink-muted)]">
                        {row.validity_days_snapshot ? `${row.validity_days_snapshot} days` : '—'}
                    </div>
                </div>
            ),
        },
        {
            key: 'theory',
            label: 'Theory',
            render: (row) => renderComponentProgress(row.components?.theory),
        },
        {
            key: 'simulator',
            label: 'Simulator',
            render: (row) => renderComponentProgress(row.components?.simulator),
        },
        {
            key: 'practical',
            label: 'Practical',
            render: (row) => renderComponentProgress(row.components?.practical),
        },
        {
            key: 'maintenance',
            label: 'Car Maintenance',
            render: (row) => renderComponentProgress(row.components?.maintenance),
        },
        {
            key: 'practical_minutes',
            label: 'Practical Minutes',
            render: (row) =>
                row.components?.practical?.is_applicable ? (
                    <span className="whitespace-nowrap text-xs font-medium text-[var(--color-ink)]">
                        {row.practical_completed_minutes} / {row.practical_required_minutes} min
                    </span>
                ) : (
                    <span className="text-xs text-[var(--color-ink-muted)]">N/A</span>
                ),
        },
        {
            key: 'overall_percentage',
            label: 'Overall Progress',
            render: (row) => (
                <div className="min-w-[110px]">
                    <div className="flex items-center justify-between text-xs font-semibold text-[var(--color-ink)]">
                        <span>{row.overall_percentage ?? 0}%</span>
                        <span className="font-normal text-[var(--color-ink-muted)]">
                            {row.completed_minutes ?? 0}/{row.required_minutes ?? 0}m
                        </span>
                    </div>
                    <div className="mt-1 h-1.5 w-full overflow-hidden rounded-full bg-[var(--color-border)]">
                        <div
                            className="h-full rounded-full bg-[var(--color-primary,#2563eb)]"
                            style={{ width: `${row.overall_percentage ?? 0}%` }}
                        />
                    </div>
                </div>
            ),
        },
        {
            key: 'status_label',
            label: 'Status',
            render: (row) => (
                <span className="inline-flex whitespace-nowrap rounded-full border border-[var(--color-border)] px-2.5 py-1 text-xs font-medium">
                    {row.status_label}
                </span>
            ),
        },
    ];

    const attendanceColumns = [
        {
            key: 'student_name',
            label: 'Student',
        },
        {
            key: 'registration_number',
            label: 'Registration No.',
        },
        {
            key: 'course_name',
            label: 'Course',
            render: (row) => (
                <div>
                    <div className="font-medium">{row.course_name}</div>
                    <div className="text-xs text-[var(--color-ink-muted)]">
                        {row.course_code || '—'}
                    </div>
                </div>
            ),
        },
        {
            key: 'component_label',
            label: 'Component',
        },
        {
            key: 'session_date',
            label: 'Scheduled Date',
            render: (row) => (
                <span className="whitespace-nowrap">{row.session_date}</span>
            ),
        },
        {
            key: 'scheduled_duration_minutes',
            label: 'Session Duration',
            render: (row) => (
                <span className="whitespace-nowrap">{row.scheduled_duration_minutes} min</span>
            ),
        },
        {
            key: 'actual_duration_minutes',
            label: 'Attended Minutes',
            render: (row) => (
                <span className="whitespace-nowrap font-medium">{row.actual_duration_minutes} min</span>
            ),
        },
        {
            key: 'status_label',
            label: 'Attendance Status',
            render: (row) => (
                <span className="inline-flex whitespace-nowrap rounded-full border border-[var(--color-border)] px-2.5 py-1 text-xs font-medium">
                    {row.status_label}
                </span>
            ),
        },
        {
            key: 'instructor_name',
            label: 'Instructor',
        },
        {
            key: 'vehicle_label',
            label: 'Vehicle',
            render: (row) => row.vehicle_label || '—',
        },
        {
            key: 'remarks',
            label: 'Remarks',
            render: (row) => (
                <span className="text-xs text-[var(--color-ink-secondary)]">
                    {row.remarks || '—'}
                </span>
            ),
        },
    ];

    const financeColumns = [
        {
            key: 'student_name',
            label: 'Student',
        },
        {
            key: 'registration_number',
            label: 'Registration No.',
        },
        {
            key: 'course_name',
            label: 'Course',
            render: (row) => (
                <div>
                    <div className="font-medium">{row.course_name}</div>
                    <div className="text-xs text-[var(--color-ink-muted)]">
                        {row.course_code || '—'}
                    </div>
                </div>
            ),
        },
        {
            key: 'course_fee',
            label: 'Course Fee',
            render: (row) => (
                <span className="whitespace-nowrap tabular-nums">₹{row.course_fee}</span>
            ),
        },
        {
            key: 'total_payable',
            label: 'Net Payable',
            render: (row) => (
                <span className="whitespace-nowrap font-medium tabular-nums">₹{row.total_payable}</span>
            ),
        },
        {
            key: 'total_discount',
            label: 'Discount',
            render: (row) => (
                <span className="whitespace-nowrap tabular-nums">₹{row.total_discount}</span>
            ),
        },
        {
            key: 'total_paid',
            label: 'Total Paid',
            render: (row) => (
                <span className="whitespace-nowrap font-medium tabular-nums text-[var(--color-success)]">
                    ₹{row.total_paid}
                </span>
            ),
        },
        {
            key: 'outstanding_balance',
            label: 'Outstanding',
            render: (row) => (
                <span className="whitespace-nowrap font-medium tabular-nums text-[var(--color-warning)]">
                    ₹{row.outstanding_balance}
                </span>
            ),
        },
        {
            key: 'payment_status_label',
            label: 'Payment Status',
            render: (row) => (
                <span className="inline-flex whitespace-nowrap rounded-full border border-[var(--color-border)] px-2.5 py-1 text-xs font-medium">
                    {row.payment_status_label}
                </span>
            ),
        },
        {
            key: 'enrolled_at',
            label: 'Enrollment Date',
            render: (row) => (
                <span className="whitespace-nowrap">{row.enrolled_at || '—'}</span>
            ),
        },
        {
            key: 'latest_payment_date',
            label: 'Latest Payment',
            render: (row) => (
                <span className="whitespace-nowrap">{row.latest_payment_date || '—'}</span>
            ),
        },
    ];

    const vehicleUtilizationColumns = [
        {
            key: 'name_model',
            label: 'Vehicle',
            render: (row) => (
                <div>
                    <div className="font-medium">{row.name_model}</div>
                    <div className="text-xs text-[var(--color-ink-muted)]">
                        {row.registration_number}
                    </div>
                </div>
            ),
        },
        {
            key: 'category',
            label: 'Category / Type',
            render: (row) => (
                <div>
                    <div className="font-medium">{row.category}</div>
                    <div className="text-xs capitalize text-[var(--color-ink-muted)]">
                        {row.transmission_type || '—'}
                    </div>
                </div>
            ),
        },
        {
            key: 'status_label',
            label: 'Status',
            render: (row) => (
                <span className="inline-flex whitespace-nowrap rounded-full border border-[var(--color-border)] px-2.5 py-1 text-xs font-medium">
                    {row.status_label}
                </span>
            ),
        },
        {
            key: 'assigned_sessions',
            label: 'Assigned Sessions',
            render: (row) => (
                <span className="tabular-nums">{row.assigned_sessions}</span>
            ),
        },
        {
            key: 'completed_sessions',
            label: 'Completed',
            render: (row) => (
                <span className="tabular-nums">{row.completed_sessions}</span>
            ),
        },
        {
            key: 'cancelled_sessions',
            label: 'Cancelled',
            render: (row) => (
                <span className="tabular-nums">{row.cancelled_sessions}</span>
            ),
        },
        {
            key: 'scheduled_hours',
            label: 'Scheduled Hours',
            render: (row) => (
                <div className="whitespace-nowrap text-xs">
                    <div className="font-medium tabular-nums">{row.scheduled_hours} hrs</div>
                    <div className="text-[var(--color-ink-muted)]">{row.scheduled_minutes} min</div>
                </div>
            ),
        },
        {
            key: 'actual_hours',
            label: 'Actual Duration',
            render: (row) => (
                <div className="whitespace-nowrap text-xs">
                    <div className="font-medium tabular-nums">{row.actual_hours} hrs</div>
                    <div className="text-[var(--color-ink-muted)]">{row.actual_minutes} min</div>
                </div>
            ),
        },
        {
            key: 'utilization_percentage',
            label: 'Utilization',
            render: (row) => (
                <div className="min-w-[96px]">
                    <div className="text-xs font-semibold tabular-nums text-[var(--color-ink)]">
                        {row.utilization_percentage}%
                    </div>
                    <div className="mt-1 h-1.5 w-full overflow-hidden rounded-full bg-[var(--color-border)]">
                        <div
                            className="h-full rounded-full bg-[var(--color-primary,#2563eb)]"
                            style={{ width: `${row.utilization_percentage}%` }}
                        />
                    </div>
                </div>
            ),
        },
    ];

    const vehicleMaintenanceColumns = [
        {
            key: 'vehicle_name',
            label: 'Vehicle',
            render: (row) => (
                <div>
                    <div className="font-medium">{row.vehicle_name}</div>
                    <div className="text-xs text-[var(--color-ink-muted)]">
                        {row.registration_number} · {row.vehicle_category}
                    </div>
                </div>
            ),
        },
        {
            key: 'starts_at',
            label: 'Maintenance Window',
            render: (row) => (
                <div className="whitespace-nowrap text-xs">
                    <div className="font-medium">{row.starts_at}</div>
                    <div className="text-[var(--color-ink-muted)]">to {row.ends_at}</div>
                </div>
            ),
        },
        {
            key: 'title',
            label: 'Title',
        },
        {
            key: 'reason',
            label: 'Description / Reason',
            render: (row) => (
                <span className="text-xs text-[var(--color-ink-secondary)]">
                    {row.reason || '—'}
                </span>
            ),
        },
        {
            key: 'status_label',
            label: 'Status',
            render: (row) => (
                <span className="inline-flex whitespace-nowrap rounded-full border border-[var(--color-border)] px-2.5 py-1 text-xs font-medium">
                    {row.status_label}
                </span>
            ),
        },
    ];

    const instructorColumns = [
        {
            key: 'name',
            label: 'Instructor',
            render: (row) => (
                <div>
                    <div className="font-medium">{row.name}</div>
                    <div className="text-xs text-[var(--color-ink-muted)]">
                        {row.employee_code || '—'}
                    </div>
                </div>
            ),
        },
        {
            key: 'status_label',
            label: 'Status',
            render: (row) => (
                <span className="inline-flex whitespace-nowrap rounded-full border border-[var(--color-border)] px-2.5 py-1 text-xs font-medium">
                    {row.status_label}
                </span>
            ),
        },
        {
            key: 'assigned_sessions',
            label: 'Assigned',
            render: (row) => <span className="tabular-nums">{row.assigned_sessions}</span>,
        },
        {
            key: 'completed_sessions',
            label: 'Completed',
            render: (row) => <span className="tabular-nums">{row.completed_sessions}</span>,
        },
        {
            key: 'cancelled_sessions',
            label: 'Cancelled',
            render: (row) => <span className="tabular-nums">{row.cancelled_sessions}</span>,
        },
        {
            key: 'pending_sessions',
            label: 'Pending / Upcoming',
            render: (row) => <span className="tabular-nums">{row.pending_sessions}</span>,
        },
        {
            key: 'scheduled_hours',
            label: 'Scheduled Hours',
            render: (row) => (
                <div className="whitespace-nowrap text-xs">
                    <div className="font-medium tabular-nums">{row.scheduled_hours} hrs</div>
                    <div className="text-[var(--color-ink-muted)]">{row.scheduled_minutes} min</div>
                </div>
            ),
        },
        {
            key: 'actual_hours',
            label: 'Actual Delivered',
            render: (row) => (
                <div className="whitespace-nowrap text-xs">
                    <div className="font-medium tabular-nums">{row.actual_hours} hrs</div>
                    <div className="text-[var(--color-ink-muted)]">{row.actual_minutes} min</div>
                </div>
            ),
        },
        {
            key: 'attendance_records_handled',
            label: 'Attendance Handled',
            render: (row) => (
                <span className="tabular-nums">{row.attendance_records_handled}</span>
            ),
        },
        {
            key: 'components_delivered',
            label: 'Components Delivered',
            render: (row) => {
                const c = row.components_delivered || {};
                const parts = [
                    c.theory ? `Theory: ${c.theory}` : null,
                    c.simulator ? `Sim: ${c.simulator}` : null,
                    c.practical ? `Prac: ${c.practical}` : null,
                    c.maintenance ? `Maint: ${c.maintenance}` : null,
                ].filter(Boolean);

                return (
                    <span className="text-xs text-[var(--color-ink-secondary)]">
                        {parts.length > 0 ? parts.join(' · ') : '—'}
                    </span>
                );
            },
        },
    ];

    const courseColumns = [
        {
            key: 'name',
            label: 'Course',
            render: (row) => (
                <div>
                    <div className="font-medium">{row.name}</div>
                    <div className="text-xs text-[var(--color-ink-muted)]">
                        {row.code}
                    </div>
                </div>
            ),
        },
        {
            key: 'status_label',
            label: 'Course Status',
            render: (row) => (
                <span className="inline-flex whitespace-nowrap rounded-full border border-[var(--color-border)] px-2.5 py-1 text-xs font-medium">
                    {row.status_label}
                </span>
            ),
        },
        {
            key: 'category',
            label: 'Category / Type',
            render: (row) => (
                <div>
                    <div className="font-medium">{row.category || '—'}</div>
                    <div className="text-xs capitalize text-[var(--color-ink-muted)]">
                        {row.transmission_type || '—'}
                    </div>
                </div>
            ),
        },
        {
            key: 'current_fee',
            label: 'Current / Avg Snapshot Fee',
            render: (row) => (
                <div className="whitespace-nowrap text-xs">
                    <div className="font-medium tabular-nums">Catalog: ₹{row.current_fee}</div>
                    <div className="tabular-nums text-[var(--color-ink-muted)]">
                        {row.avg_fee_snapshot ? `Snapshot Avg: ₹${row.avg_fee_snapshot}` : 'Snapshot Avg: —'}
                    </div>
                </div>
            ),
        },
        {
            key: 'enrollments_breakdown',
            label: 'Enrollments',
            render: (row) => (
                <div className="min-w-[140px] text-xs">
                    <div className="font-semibold tabular-nums">
                        Total: {row.total_enrollments}
                    </div>
                    <div className="text-[var(--color-ink-muted)] tabular-nums">
                        Active: {row.active_enrollments} · Done: {row.completed_enrollments} · Canc: {row.cancelled_enrollments}
                    </div>
                    {(row.pending_commencement_enrollments > 0 || row.expired_incomplete_enrollments > 0) && (
                        <div className="text-[var(--color-ink-muted)] tabular-nums">
                            Pending: {row.pending_commencement_enrollments} · Exp: {row.expired_incomplete_enrollments}
                        </div>
                    )}
                </div>
            ),
        },
        {
            key: 'completion_rate',
            label: 'Completion Rate',
            render: (row) => (
                <span className="whitespace-nowrap font-medium tabular-nums">
                    {row.completion_rate}%
                </span>
            ),
        },
        {
            key: 'avg_training_progress',
            label: 'Avg Progress',
            render: (row) => (
                <span className="whitespace-nowrap tabular-nums">
                    {row.avg_training_progress !== null ? `${row.avg_training_progress}%` : '—'}
                </span>
            ),
        },
        {
            key: 'total_invoiced',
            label: 'Invoiced',
            render: (row) => (
                <span className="whitespace-nowrap tabular-nums">₹{row.total_invoiced}</span>
            ),
        },
        {
            key: 'total_discounts',
            label: 'Discounts',
            render: (row) => (
                <span className="whitespace-nowrap tabular-nums">₹{row.total_discounts}</span>
            ),
        },
        {
            key: 'net_payable',
            label: 'Net Payable',
            render: (row) => (
                <span className="whitespace-nowrap font-medium tabular-nums">₹{row.net_payable}</span>
            ),
        },
        {
            key: 'net_collected',
            label: 'Net Collected',
            render: (row) => (
                <span className="whitespace-nowrap font-medium tabular-nums text-[var(--color-success)]">
                    ₹{row.net_collected}
                </span>
            ),
        },
        {
            key: 'outstanding_amount',
            label: 'Outstanding',
            render: (row) => (
                <span className="whitespace-nowrap font-medium tabular-nums text-[var(--color-warning)]">
                    ₹{row.outstanding_amount}
                </span>
            ),
        },
    ];

    const renderFilterForm = (mode = 'enrollment') => (
        <form onSubmit={applyFilters} className="space-y-4">
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <label className="mb-1 block text-sm font-medium">
                        From Date
                    </label>
                    <input
                        type="date"
                        value={form.from || ''}
                        onChange={(e) => updateFilter('from', e.target.value)}
                        className="w-full rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] px-3 py-2 text-sm"
                    />
                </div>

                <div>
                    <label className="mb-1 block text-sm font-medium">
                        To Date
                    </label>
                    <input
                        type="date"
                        value={form.to || ''}
                        onChange={(e) => updateFilter('to', e.target.value)}
                        className="w-full rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] px-3 py-2 text-sm"
                    />
                </div>

                {mode === 'vehicles' ? (
                    <>
                        <div>
                            <label className="mb-1 block text-sm font-medium">
                                Vehicle
                            </label>
                            <select
                                value={form.vehicle_id || ''}
                                onChange={(e) => updateFilter('vehicle_id', e.target.value)}
                                className="w-full rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] px-3 py-2 text-sm"
                            >
                                <option value="">All Vehicles</option>
                                {vehicles.map((vehicle) => (
                                    <option key={vehicle.id} value={vehicle.id}>
                                        {vehicle.registration_number} ({vehicle.name_model})
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div>
                            <label className="mb-1 block text-sm font-medium">
                                Vehicle Category
                            </label>
                            <select
                                value={form.vehicle_category || ''}
                                onChange={(e) => updateFilter('vehicle_category', e.target.value)}
                                className="w-full rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] px-3 py-2 text-sm"
                            >
                                <option value="">All Categories</option>
                                {vehicleCategories.map((category) => (
                                    <option key={category} value={category}>
                                        {category}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div>
                            <label className="mb-1 block text-sm font-medium">
                                Vehicle Status
                            </label>
                            <select
                                value={form.vehicle_status || ''}
                                onChange={(e) => updateFilter('vehicle_status', e.target.value)}
                                className="w-full rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] px-3 py-2 text-sm"
                            >
                                <option value="">All Vehicle Statuses</option>
                                {vehicleStatuses.map((status) => (
                                    <option key={status.value} value={status.value}>
                                        {status.label}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div>
                            <label className="mb-1 block text-sm font-medium">
                                Training Session Status
                            </label>
                            <select
                                value={form.session_status || ''}
                                onChange={(e) => updateFilter('session_status', e.target.value)}
                                className="w-full rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] px-3 py-2 text-sm"
                            >
                                <option value="">All Session Statuses</option>
                                {sessionStatuses.map((status) => (
                                    <option key={status.value} value={status.value}>
                                        {status.label}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div>
                            <label className="mb-1 block text-sm font-medium">
                                Maintenance Status
                            </label>
                            <select
                                value={form.maintenance_status || ''}
                                onChange={(e) => updateFilter('maintenance_status', e.target.value)}
                                className="w-full rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] px-3 py-2 text-sm"
                            >
                                <option value="">All Maintenance Statuses</option>
                                {maintenanceStatuses.map((status) => (
                                    <option key={status.value} value={status.value}>
                                        {status.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                    </>
                ) : mode === 'instructors' ? (
                    <>
                        <div>
                            <label className="mb-1 block text-sm font-medium">
                                Instructor
                            </label>
                            <select
                                value={form.instructor_profile_id || ''}
                                onChange={(e) => updateFilter('instructor_profile_id', e.target.value)}
                                className="w-full rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] px-3 py-2 text-sm"
                            >
                                <option value="">All Instructors</option>
                                {instructors.map((instructor) => (
                                    <option key={instructor.id} value={instructor.id}>
                                        {instructor.name}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div>
                            <label className="mb-1 block text-sm font-medium">
                                Instructor Status
                            </label>
                            <select
                                value={form.instructor_status || ''}
                                onChange={(e) => updateFilter('instructor_status', e.target.value)}
                                className="w-full rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] px-3 py-2 text-sm"
                            >
                                <option value="">All Instructor Statuses</option>
                                {instructorStatuses.map((status) => (
                                    <option key={status.value} value={status.value}>
                                        {status.label}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div>
                            <label className="mb-1 block text-sm font-medium">
                                Training Component
                            </label>
                            <select
                                value={form.component_type || ''}
                                onChange={(e) => updateFilter('component_type', e.target.value)}
                                className="w-full rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] px-3 py-2 text-sm"
                            >
                                <option value="">All Components</option>
                                {componentTypes.map((component) => (
                                    <option key={component.value} value={component.value}>
                                        {component.label}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div>
                            <label className="mb-1 block text-sm font-medium">
                                Training Session Status
                            </label>
                            <select
                                value={form.session_status || ''}
                                onChange={(e) => updateFilter('session_status', e.target.value)}
                                className="w-full rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] px-3 py-2 text-sm"
                            >
                                <option value="">All Session Statuses</option>
                                {sessionStatuses.map((status) => (
                                    <option key={status.value} value={status.value}>
                                        {status.label}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div>
                            <label className="mb-1 block text-sm font-medium">
                                Course
                            </label>
                            <select
                                value={form.course_id || ''}
                                onChange={(e) => updateFilter('course_id', e.target.value)}
                                className="w-full rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] px-3 py-2 text-sm"
                            >
                                <option value="">All Courses</option>
                                {courses.map((course) => (
                                    <option key={course.id} value={course.id}>
                                        {course.name} ({course.code})
                                    </option>
                                ))}
                            </select>
                        </div>
                    </>
                ) : mode === 'courses' ? (
                    <>
                        <div>
                            <label className="mb-1 block text-sm font-medium">
                                Course
                            </label>
                            <select
                                value={form.course_id || ''}
                                onChange={(e) => updateFilter('course_id', e.target.value)}
                                className="w-full rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] px-3 py-2 text-sm"
                            >
                                <option value="">All Courses</option>
                                {courses.map((course) => (
                                    <option key={course.id} value={course.id}>
                                        {course.name} ({course.code})
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div>
                            <label className="mb-1 block text-sm font-medium">
                                Enrollment Status
                            </label>
                            <select
                                value={form.status || ''}
                                onChange={(e) => updateFilter('status', e.target.value)}
                                className="w-full rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] px-3 py-2 text-sm"
                            >
                                <option value="">All Enrollment Statuses</option>
                                {statuses.map((status) => (
                                    <option key={status.value} value={status.value}>
                                        {status.label}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div>
                            <label className="mb-1 block text-sm font-medium">
                                Course Status
                            </label>
                            <select
                                value={form.course_status || ''}
                                onChange={(e) => updateFilter('course_status', e.target.value)}
                                className="w-full rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] px-3 py-2 text-sm"
                            >
                                <option value="">All Course Statuses</option>
                                {courseStatuses.map((status) => (
                                    <option key={status.value} value={status.value}>
                                        {status.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                    </>
                ) : (
                    <>
                        <div>
                            <label className="mb-1 block text-sm font-medium">
                                Course
                            </label>
                            <select
                                value={form.course_id || ''}
                                onChange={(e) => updateFilter('course_id', e.target.value)}
                                className="w-full rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] px-3 py-2 text-sm"
                            >
                                <option value="">All Courses</option>
                                {courses.map((course) => (
                                    <option key={course.id} value={course.id}>
                                        {course.name} ({course.code})
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div>
                            <label className="mb-1 block text-sm font-medium">
                                Student
                            </label>
                            <select
                                value={form.student_profile_id || ''}
                                onChange={(e) => updateFilter('student_profile_id', e.target.value)}
                                className="w-full rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] px-3 py-2 text-sm"
                            >
                                <option value="">All Students</option>
                                {students.map((student) => (
                                    <option key={student.id} value={student.id}>
                                        {student.full_name}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div>
                            <label className="mb-1 block text-sm font-medium">
                                Registration Number
                            </label>
                            <input
                                type="text"
                                value={form.registration_number || ''}
                                onChange={(e) => updateFilter('registration_number', e.target.value)}
                                placeholder="Search registration number"
                                className="w-full rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] px-3 py-2 text-sm"
                            />
                        </div>

                        {mode === 'attendance' ? (
                            <>
                                <div>
                                    <label className="mb-1 block text-sm font-medium">
                                        Instructor
                                    </label>
                                    <select
                                        value={form.instructor_profile_id || ''}
                                        onChange={(e) => updateFilter('instructor_profile_id', e.target.value)}
                                        className="w-full rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] px-3 py-2 text-sm"
                                    >
                                        <option value="">All Instructors</option>
                                        {instructors.map((instructor) => (
                                            <option key={instructor.id} value={instructor.id}>
                                                {instructor.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>

                                <div>
                                    <label className="mb-1 block text-sm font-medium">
                                        Vehicle
                                    </label>
                                    <select
                                        value={form.vehicle_id || ''}
                                        onChange={(e) => updateFilter('vehicle_id', e.target.value)}
                                        className="w-full rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] px-3 py-2 text-sm"
                                    >
                                        <option value="">All Vehicles</option>
                                        {vehicles.map((vehicle) => (
                                            <option key={vehicle.id} value={vehicle.id}>
                                                {vehicle.registration_number} ({vehicle.name_model})
                                            </option>
                                        ))}
                                    </select>
                                </div>

                                <div>
                                    <label className="mb-1 block text-sm font-medium">
                                        Training Component
                                    </label>
                                    <select
                                        value={form.component_type || ''}
                                        onChange={(e) => updateFilter('component_type', e.target.value)}
                                        className="w-full rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] px-3 py-2 text-sm"
                                    >
                                        <option value="">All Components</option>
                                        {componentTypes.map((component) => (
                                            <option key={component.value} value={component.value}>
                                                {component.label}
                                            </option>
                                        ))}
                                    </select>
                                </div>

                                <div>
                                    <label className="mb-1 block text-sm font-medium">
                                        Attendance Status
                                    </label>
                                    <select
                                        value={form.attendance_status || ''}
                                        onChange={(e) => updateFilter('attendance_status', e.target.value)}
                                        className="w-full rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] px-3 py-2 text-sm"
                                    >
                                        <option value="">All Attendance Statuses</option>
                                        {attendanceStatuses.map((status) => (
                                            <option key={status.value} value={status.value}>
                                                {status.label}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                            </>
                        ) : (
                            <>
                                <div>
                                    <label className="mb-1 block text-sm font-medium">
                                        {mode === 'finance' ? 'Enrollment Status' : 'Status'}
                                    </label>
                                    <select
                                        value={form.status || ''}
                                        onChange={(e) => updateFilter('status', e.target.value)}
                                        className="w-full rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] px-3 py-2 text-sm"
                                    >
                                        <option value="">All Statuses</option>
                                        {statuses.map((status) => (
                                            <option key={status.value} value={status.value}>
                                                {status.label}
                                            </option>
                                        ))}
                                    </select>
                                </div>

                                {mode === 'finance' && (
                                    <div>
                                        <label className="mb-1 block text-sm font-medium">
                                            Payment Status
                                        </label>
                                        <select
                                            value={form.payment_status || ''}
                                            onChange={(e) => updateFilter('payment_status', e.target.value)}
                                            className="w-full rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] px-3 py-2 text-sm"
                                        >
                                            <option value="">All Payment Statuses</option>
                                            {paymentStatuses.map((status) => (
                                                <option key={status.value} value={status.value}>
                                                    {status.label}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                )}
                            </>
                        )}
                    </>
                )}
            </div>

            <div className="flex flex-wrap gap-2">
                <Button type="submit">Apply Filters</Button>

                <Button type="button" variant="outline" onClick={resetFilters}>
                    Reset
                </Button>
            </div>
        </form>
    );

    return (
        <AdminLayout activeKey="reports">
            <Head title="Reports" />

            <div className="space-y-6">
                <div>
                    <h1 className="text-2xl font-bold text-[var(--color-ink)]">
                        Reports
                    </h1>

                    <p className="mt-1 text-sm text-[var(--color-ink-secondary)]">
                        Monitor operations, training, attendance and financial performance.
                    </p>
                </div>

                <Card>
                    <CardHeader
                        title="Reports Workspace"
                        description="Select a report category to explore its reporting tools."
                    />

                    <CardBody>
                        <Tabs
                            tabs={reportCategories.map((category) => ({
                                ...category,
                                content: (
                                    <div className="space-y-4">
                                        {category.id === 'enrollment' ? (
                                            <>
                                                <Card>
                                                    <CardHeader
                                                        title="Enrollment Report"
                                                        description="Review student registrations and enrollment details."
                                                    />

                                                    <CardBody>
                                                        {renderFilterForm()}
                                                    </CardBody>
                                                </Card>

                                                <Card>
                                                    <CardHeader
                                                        title="Enrollment Records"
                                                        description={`${enrollmentReport?.total ?? 0} records found`}
                                                    />

                                                    <CardBody className="space-y-4">
                                                        <Table
                                                            columns={enrollmentColumns}
                                                            rows={enrollmentReport?.data || []}
                                                            emptyTitle="No enrollments found"
                                                            emptyDescription="Try adjusting the filters to find enrollment records."
                                                        />

                                                        <Pagination
                                                            currentPage={enrollmentReport?.current_page || 1}
                                                            totalPages={enrollmentReport?.last_page || 1}
                                                            totalItems={enrollmentReport?.total || 0}
                                                            onPageChange={changePage}
                                                        />
                                                    </CardBody>
                                                </Card>
                                            </>
                                        ) : category.id === 'training' ? (
                                            <>
                                                <Card>
                                                    <CardHeader
                                                        title="Training Progress & Completion Report"
                                                        description="Track theory, simulator, practical, car maintenance progress, practical minutes and overall completion percentage."
                                                    />

                                                    <CardBody>
                                                        {renderFilterForm()}
                                                    </CardBody>
                                                </Card>

                                                <Card>
                                                    <CardHeader
                                                        title="Training Progress Records"
                                                        description={`${trainingProgressReport?.total ?? 0} enrollments found`}
                                                    />

                                                    <CardBody className="space-y-4">
                                                        <Table
                                                            columns={trainingProgressColumns}
                                                            rows={trainingProgressReport?.data || []}
                                                            emptyTitle="No training progress records found"
                                                            emptyDescription="Try adjusting the filters to find student training progress."
                                                        />

                                                        <Pagination
                                                            currentPage={trainingProgressReport?.current_page || 1}
                                                            totalPages={trainingProgressReport?.last_page || 1}
                                                            totalItems={trainingProgressReport?.total || 0}
                                                            onPageChange={changeTrainingPage}
                                                        />
                                                    </CardBody>
                                                </Card>
                                            </>
                                        ) : category.id === 'attendance' ? (
                                            <>
                                                <Card>
                                                    <CardHeader
                                                        title="Attendance Report"
                                                        description="Review session attendance records, actual attended minutes, instructors, vehicles and remarks."
                                                    />

                                                    <CardBody>
                                                        {renderFilterForm('attendance')}
                                                    </CardBody>
                                                </Card>

                                                <Card>
                                                    <CardHeader
                                                        title="Attendance Records"
                                                        description={`${attendanceReport?.total ?? 0} attendance records found`}
                                                    />

                                                    <CardBody className="space-y-4">
                                                        <Table
                                                            columns={attendanceColumns}
                                                            rows={attendanceReport?.data || []}
                                                            emptyTitle="No attendance records found"
                                                            emptyDescription="Try adjusting the filters to find session attendance records."
                                                        />

                                                        <Pagination
                                                            currentPage={attendanceReport?.current_page || 1}
                                                            totalPages={attendanceReport?.last_page || 1}
                                                            totalItems={attendanceReport?.total || 0}
                                                            onPageChange={changeAttendancePage}
                                                        />
                                                    </CardBody>
                                                </Card>
                                            </>
                                        ) : category.id === 'finance' ? (
                                            <>
                                                <Card>
                                                    <CardHeader
                                                        title="Finance Report"
                                                        description="Review course fees, discounts, net payable, collections, refunds and outstanding balances."
                                                    />

                                                    <CardBody>
                                                        {renderFilterForm('finance')}
                                                    </CardBody>
                                                </Card>

                                                <Card>
                                                    <CardHeader
                                                        title="Financial Records"
                                                        description={`${financeReport?.total ?? 0} enrollments found`}
                                                    />

                                                    <CardBody className="space-y-4">
                                                        <Table
                                                            columns={financeColumns}
                                                            rows={financeReport?.data || []}
                                                            emptyTitle="No financial records found"
                                                            emptyDescription="Try adjusting the filters to find enrollment financial records."
                                                        />

                                                        <Pagination
                                                            currentPage={financeReport?.current_page || 1}
                                                            totalPages={financeReport?.last_page || 1}
                                                            totalItems={financeReport?.total || 0}
                                                            onPageChange={changeFinancePage}
                                                        />
                                                    </CardBody>
                                                </Card>
                                            </>
                                        ) : category.id === 'vehicles' ? (
                                            <>
                                                <Card>
                                                    <CardHeader
                                                        title="Vehicle Utilization & Maintenance Report"
                                                        description="Monitor fleet session utilization, scheduled vs actual training hours, and maintenance history."
                                                    />

                                                    <CardBody>
                                                        {renderFilterForm('vehicles')}
                                                    </CardBody>
                                                </Card>

                                                <Card>
                                                    <CardHeader
                                                        title="Vehicle Utilization"
                                                        description={`${vehicleUtilizationReport?.total ?? 0} vehicles found`}
                                                    />

                                                    <CardBody className="space-y-4">
                                                        <Table
                                                            columns={vehicleUtilizationColumns}
                                                            rows={vehicleUtilizationReport?.data || []}
                                                            emptyTitle="No vehicles found"
                                                            emptyDescription="Try adjusting the filters to find vehicle utilization records."
                                                        />

                                                        <Pagination
                                                            currentPage={vehicleUtilizationReport?.current_page || 1}
                                                            totalPages={vehicleUtilizationReport?.last_page || 1}
                                                            totalItems={vehicleUtilizationReport?.total || 0}
                                                            onPageChange={changeVehiclePage}
                                                        />
                                                    </CardBody>
                                                </Card>

                                                <Card>
                                                    <CardHeader
                                                        title="Maintenance History"
                                                        description={`${vehicleMaintenanceReport?.total ?? 0} maintenance records found`}
                                                    />

                                                    <CardBody className="space-y-4">
                                                        <Table
                                                            columns={vehicleMaintenanceColumns}
                                                            rows={vehicleMaintenanceReport?.data || []}
                                                            emptyTitle="No maintenance records found"
                                                            emptyDescription="Try adjusting the filters to find vehicle maintenance history."
                                                        />

                                                        <Pagination
                                                            currentPage={vehicleMaintenanceReport?.current_page || 1}
                                                            totalPages={vehicleMaintenanceReport?.last_page || 1}
                                                            totalItems={vehicleMaintenanceReport?.total || 0}
                                                            onPageChange={changeMaintenancePage}
                                                        />
                                                    </CardBody>
                                                </Card>
                                            </>
                                        ) : category.id === 'instructors' ? (
                                            <>
                                                <Card>
                                                    <CardHeader
                                                        title="Instructor Performance & Activity Report"
                                                        description="Review instructor session workload, completed vs cancelled sessions, delivered hours and attendance handling."
                                                    />

                                                    <CardBody>
                                                        {renderFilterForm('instructors')}
                                                    </CardBody>
                                                </Card>

                                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                                    <Card>
                                                        <CardBody>
                                                            <div className="text-xs font-medium text-[var(--color-ink-muted)]">
                                                                Total Instructors
                                                            </div>
                                                            <div className="mt-1 text-2xl font-bold tabular-nums text-[var(--color-ink)]">
                                                                {instructorSummary?.total_instructors ?? 0}
                                                            </div>
                                                        </CardBody>
                                                    </Card>
                                                    <Card>
                                                        <CardBody>
                                                            <div className="text-xs font-medium text-[var(--color-ink-muted)]">
                                                                Total Sessions
                                                            </div>
                                                            <div className="mt-1 text-2xl font-bold tabular-nums text-[var(--color-ink)]">
                                                                {instructorSummary?.total_sessions ?? 0}
                                                            </div>
                                                        </CardBody>
                                                    </Card>
                                                    <Card>
                                                        <CardBody>
                                                            <div className="text-xs font-medium text-[var(--color-ink-muted)]">
                                                                Completed Sessions
                                                            </div>
                                                            <div className="mt-1 text-2xl font-bold tabular-nums text-[var(--color-ink)]">
                                                                {instructorSummary?.completed_sessions ?? 0}
                                                            </div>
                                                        </CardBody>
                                                    </Card>
                                                    <Card>
                                                        <CardBody>
                                                            <div className="text-xs font-medium text-[var(--color-ink-muted)]">
                                                                Actual Training Hours
                                                            </div>
                                                            <div className="mt-1 text-2xl font-bold tabular-nums text-[var(--color-ink)]">
                                                                {instructorSummary?.actual_hours ?? '0.00'} hrs
                                                            </div>
                                                        </CardBody>
                                                    </Card>
                                                </div>

                                                <Card>
                                                    <CardHeader
                                                        title="Instructor Activity & Workload"
                                                        description={`${instructorReport?.total ?? 0} instructors found`}
                                                    />

                                                    <CardBody className="space-y-4">
                                                        <Table
                                                            columns={instructorColumns}
                                                            rows={instructorReport?.data || []}
                                                            emptyTitle="No instructors found"
                                                            emptyDescription="Try adjusting the filters to find instructor activity records."
                                                        />

                                                        <Pagination
                                                            currentPage={instructorReport?.current_page || 1}
                                                            totalPages={instructorReport?.last_page || 1}
                                                            totalItems={instructorReport?.total || 0}
                                                            onPageChange={changeInstructorPage}
                                                        />
                                                    </CardBody>
                                                </Card>
                                            </>
                                        ) : category.id === 'courses' ? (
                                            <>
                                                <Card>
                                                    <CardHeader
                                                        title="Course Performance & Enrollment Analysis"
                                                        description="Analyze course enrollment breakdown, completion rate (completed / non-cancelled enrollments), average training progress and ledger financials."
                                                    />

                                                    <CardBody>
                                                        {renderFilterForm('courses')}
                                                    </CardBody>
                                                </Card>

                                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
                                                    <Card>
                                                        <CardBody>
                                                            <div className="text-xs font-medium text-[var(--color-ink-muted)]">
                                                                Total Courses
                                                            </div>
                                                            <div className="mt-1 text-2xl font-bold tabular-nums text-[var(--color-ink)]">
                                                                {courseSummary?.total_courses ?? 0}
                                                            </div>
                                                        </CardBody>
                                                    </Card>
                                                    <Card>
                                                        <CardBody>
                                                            <div className="text-xs font-medium text-[var(--color-ink-muted)]">
                                                                Total Enrollments
                                                            </div>
                                                            <div className="mt-1 text-2xl font-bold tabular-nums text-[var(--color-ink)]">
                                                                {courseSummary?.total_enrollments ?? 0}
                                                            </div>
                                                        </CardBody>
                                                    </Card>
                                                    <Card>
                                                        <CardBody>
                                                            <div className="text-xs font-medium text-[var(--color-ink-muted)]">
                                                                Completed Enrollments
                                                            </div>
                                                            <div className="mt-1 text-2xl font-bold tabular-nums text-[var(--color-ink)]">
                                                                {courseSummary?.completed_enrollments ?? 0}
                                                            </div>
                                                        </CardBody>
                                                    </Card>
                                                    <Card>
                                                        <CardBody>
                                                            <div className="text-xs font-medium text-[var(--color-ink-muted)]">
                                                                Overall Completion Rate
                                                            </div>
                                                            <div className="mt-1 text-2xl font-bold tabular-nums text-[var(--color-ink)]">
                                                                {courseSummary?.overall_completion_rate ?? 0}%
                                                            </div>
                                                        </CardBody>
                                                    </Card>
                                                    <Card>
                                                        <CardBody>
                                                            <div className="text-xs font-medium text-[var(--color-ink-muted)]">
                                                                Total Net Collected
                                                            </div>
                                                            <div className="mt-1 text-2xl font-bold tabular-nums text-[var(--color-success)]">
                                                                ₹{courseSummary?.total_net_collected ?? '0.00'}
                                                            </div>
                                                        </CardBody>
                                                    </Card>
                                                </div>

                                                <Card>
                                                    <CardHeader
                                                        title="Course Performance Breakdown"
                                                        description={`${courseReport?.total ?? 0} courses found`}
                                                    />

                                                    <CardBody className="space-y-4">
                                                        <Table
                                                            columns={courseColumns}
                                                            rows={courseReport?.data || []}
                                                            emptyTitle="No courses found"
                                                            emptyDescription="Try adjusting the filters to find course performance data."
                                                        />

                                                        <Pagination
                                                            currentPage={courseReport?.current_page || 1}
                                                            totalPages={courseReport?.last_page || 1}
                                                            totalItems={courseReport?.total || 0}
                                                            onPageChange={changeCoursePage}
                                                        />
                                                    </CardBody>
                                                </Card>
                                            </>
                                        ) : (
                                            <div className="space-y-4">
                                                <div className="rounded-xl border border-[var(--color-border)] bg-[var(--color-canvas)] p-5">
                                                    <h3 className="text-lg font-semibold text-[var(--color-ink)]">
                                                        {category.label} Reports
                                                    </h3>

                                                    <p className="mt-2 text-sm text-[var(--color-ink-secondary)]">
                                                        Reporting tools for this category will be implemented in the next stages.
                                                    </p>
                                                </div>

                                                <div className="rounded-xl border border-dashed border-[var(--color-border)] p-8 text-center">
                                                    <p className="font-medium text-[var(--color-ink)]">
                                                        Report module pending implementation
                                                    </p>

                                                    <p className="mt-1 text-sm text-[var(--color-ink-secondary)]">
                                                        Filters, summaries, tables and export tools will be added as this report is developed.
                                                    </p>
                                                </div>
                                            </div>
                                        )}
                                    </div>
                                ),
                            }))}
                            value={currentTab}
                            onChange={setCurrentTab}
                        />
                    </CardBody>
                </Card>
            </div>
        </AdminLayout>
    );
}
