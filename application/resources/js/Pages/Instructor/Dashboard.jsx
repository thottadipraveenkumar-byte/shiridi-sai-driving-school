import { Head, Link } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowRight,
    BookOpen,
    Calendar,
    CheckCircle2,
    Clock,
    ClipboardCheck,
    History,
    Users,
} from 'lucide-react';
import InstructorLayout from '../../Layouts/InstructorLayout';
import PageHeader from '../../Layouts/PageHeader';
import {
    Alert,
    Badge,
    Button,
    Card,
    CardBody,
    CardHeader,
    EmptyState,
    Table,
} from '../../Components/UI';

const SESSION_STATUS_VARIANT = {
    published: 'success',
    proposed: 'warning',
    cancelled: 'danger',
};

const ATTENDANCE_VARIANT = {
    attended: 'success',
    partial: 'warning',
    absent: 'danger',
    cancelled: 'neutral',
};

function StatCard({ label, value, hint, icon: Icon, tone = 'default' }) {
    const toneClass =
        tone === 'warning'
            ? 'bg-[var(--color-warning-50)] text-[var(--color-warning-700)]'
            : tone === 'success'
              ? 'bg-[var(--color-success-50)] text-[var(--color-success-700)]'
              : 'bg-[var(--color-brand-50)] text-[var(--color-brand-700)]';

    return (
        <Card>
            <CardBody className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="text-xs font-medium uppercase tracking-wider text-[var(--color-ink-muted)]">
                        {label}
                    </p>
                    <p className="mt-1.5 text-2xl font-semibold tabular-nums text-[var(--color-ink)]">
                        {value}
                    </p>
                    {hint && (
                        <p className="mt-1 text-xs text-[var(--color-ink-muted)]">{hint}</p>
                    )}
                </div>
                <div className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-lg ${toneClass}`}>
                    <Icon className="h-4 w-4" aria-hidden="true" />
                </div>
            </CardBody>
        </Card>
    );
}

export default function InstructorDashboard({
    hasInstructorProfile = true,
    header = {},
    summaryStats = {},
    todaySessions = [],
    upcomingSessions = [],
    weeklyOverview = [],
    assignedStudents = [],
    pendingActions = {},
    recentRecommendations = [],
    recentActivity = [],
}) {
    const unrecordedAttendance = pendingActions.unrecordedAttendance || [];
    const pendingReschedules = pendingActions.pendingReschedules || [];
    const readyForCompletion = pendingActions.readyForCompletion || [];

    const todayColumns = [
        {
            key: 'time',
            label: 'Time',
            render: (row) => (
                <div className="whitespace-nowrap font-medium tabular-nums text-[var(--color-ink)]">
                    {row.start_time} – {row.end_time}
                    <div className="text-xs font-normal text-[var(--color-ink-muted)]">
                        {row.duration_minutes} min
                    </div>
                </div>
            ),
        },
        {
            key: 'student_name',
            label: 'Student',
            render: (row) => (
                <div>
                    {row.student_profile_id ? (
                        <Link
                            href={`/instructor/students/${row.student_profile_id}`}
                            className="font-medium text-[var(--color-brand-700)] hover:underline"
                        >
                            {row.student_name}
                        </Link>
                    ) : (
                        <span className="font-medium">{row.student_name}</span>
                    )}
                    <div className="text-xs text-[var(--color-ink-muted)] tabular-nums">
                        {row.registration_number}
                    </div>
                </div>
            ),
        },
        {
            key: 'component_name',
            label: 'Component & Vehicle',
            render: (row) => (
                <div>
                    <div className="text-sm text-[var(--color-ink)]">{row.component_name}</div>
                    <div className="text-xs text-[var(--color-ink-muted)]">{row.vehicle_label}</div>
                </div>
            ),
        },
        {
            key: 'status',
            label: 'Session',
            render: (row) => (
                <div className="flex flex-col items-start gap-1">
                    <Badge variant={SESSION_STATUS_VARIANT[row.status] || 'neutral'} dot>
                        {row.status_label}
                    </Badge>
                    {row.attendance_label ? (
                        <Badge variant={ATTENDANCE_VARIANT[row.attendance_status] || 'neutral'}>
                            {row.attendance_label}
                        </Badge>
                    ) : (
                        row.status === 'published' && (
                            <span className="text-xs text-[var(--color-warning-700)]">
                                Attendance pending
                            </span>
                        )
                    )}
                </div>
            ),
        },
        {
            key: 'actions',
            label: '',
            align: 'right',
            render: (row) =>
                row.status === 'published' && !row.attendance_status ? (
                    <Link href="/instructor/attendance">
                        <Button size="sm" variant="outline">
                            Mark Attendance
                        </Button>
                    </Link>
                ) : (
                    <Link href="/instructor/scheduling">
                        <Button size="sm" variant="ghost">
                            Schedule
                        </Button>
                    </Link>
                ),
        },
    ];

    const studentColumns = [
        {
            key: 'full_name',
            label: 'Student',
            render: (row) => (
                <div>
                    <Link
                        href={`/instructor/students/${row.id}`}
                        className="font-medium text-[var(--color-brand-700)] hover:underline"
                    >
                        {row.full_name}
                    </Link>
                    <div className="text-xs text-[var(--color-ink-muted)] tabular-nums">
                        {row.registration_number || 'No active enrollment'}
                    </div>
                </div>
            ),
        },
        {
            key: 'course_name',
            label: 'Course',
            render: (row) => (
                <div>
                    <div className="text-sm text-[var(--color-ink)]">{row.course_name || '—'}</div>
                    {row.enrollment_status_label && (
                        <Badge variant={row.enrollment_status === 'completed' ? 'success' : 'brand'}>
                            {row.enrollment_status_label}
                        </Badge>
                    )}
                </div>
            ),
        },
        {
            key: 'progress',
            label: 'Verified Progress',
            render: (row) => (
                <div className="min-w-[140px]">
                    <div className="flex items-center justify-between text-xs tabular-nums">
                        <span className="font-medium text-[var(--color-ink)]">
                            {row.progress_percentage}%
                        </span>
                        <span className="text-[var(--color-ink-muted)]">
                            {row.completed_minutes}/{row.required_minutes}m
                        </span>
                    </div>
                    <div className="mt-1 h-1.5 w-full overflow-hidden rounded-full bg-[var(--color-surface-muted)]">
                        <div
                            className={`h-full rounded-full ${
                                row.all_requirements_met
                                    ? 'bg-[var(--color-success-600)]'
                                    : 'bg-[var(--color-brand-600)]'
                            }`}
                            style={{ width: `${Math.min(100, row.progress_percentage)}%` }}
                        />
                    </div>
                </div>
            ),
        },
        {
            key: 'next_session_label',
            label: 'Next Session',
            render: (row) => (
                <span className="text-xs text-[var(--color-ink-muted)] tabular-nums">
                    {row.next_session_label || 'None scheduled'}
                </span>
            ),
        },
    ];

    return (
        <InstructorLayout activeKey="dashboard" breadcrumbs={[{ label: 'Instructor Dashboard' }]}>
            <Head title="Instructor Dashboard" />

            <PageHeader
                title={header.greeting || 'Instructor Dashboard'}
                subtitle={`${header.todayLabel || ''} · ${header.timezone || 'Asia/Kolkata'}${
                    header.specialization ? ` · ${header.specialization}` : ''
                }${header.employeeCode ? ` (${header.employeeCode})` : ''}`}
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <Link href="/instructor/scheduling">
                            <Button variant="outline" size="sm">
                                <Calendar className="h-4 w-4" aria-hidden="true" />
                                Training Calendar
                            </Button>
                        </Link>
                        <Link href="/instructor/attendance">
                            <Button size="sm">
                                <ClipboardCheck className="h-4 w-4" aria-hidden="true" />
                                Record Attendance
                            </Button>
                        </Link>
                    </div>
                }
            />

            {!hasInstructorProfile && (
                <Alert variant="warning" className="mb-6">
                    Your account does not have an Instructor Profile linked yet. Ask an Administrator to link your
                    instructor profile so your assigned schedule and students appear here.
                </Alert>
            )}

            {/* Operational Summary Strip */}
            <div className="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard
                    label="Today's Sessions"
                    value={summaryStats.todaySessionsCount ?? 0}
                    hint="Active sessions for today"
                    icon={Clock}
                />
                <StatCard
                    label="Published This Week"
                    value={summaryStats.upcomingWeekCount ?? 0}
                    hint="Next 7 days (IST)"
                    icon={Calendar}
                    tone="success"
                />
                <StatCard
                    label="Assigned Students"
                    value={summaryStats.assignedStudentsCount ?? 0}
                    hint="Students in your roster"
                    icon={Users}
                />
                <StatCard
                    label="Pending Actions"
                    value={summaryStats.pendingActionsCount ?? 0}
                    hint="Attendance, reschedules & completions"
                    icon={AlertCircle}
                    tone={(summaryStats.pendingActionsCount ?? 0) > 0 ? 'warning' : 'success'}
                />
            </div>

            <div className="grid grid-cols-1 gap-6 xl:grid-cols-12">
                {/* Primary Operational Column */}
                <div className="space-y-6 xl:col-span-8">
                    <Card>
                        <CardHeader
                            title="Today's Training Sessions"
                            description="Chronological schedule assigned to you for today."
                            actions={
                                <Link href="/instructor/scheduling">
                                    <Button variant="ghost" size="sm">
                                        Full Schedule
                                        <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" />
                                    </Button>
                                </Link>
                            }
                        />
                        <Table
                            columns={todayColumns}
                            rows={todaySessions}
                            emptyTitle="No sessions scheduled for today"
                            emptyDescription="Sessions assigned to you for today will appear here."
                            caption="Today's training sessions"
                        />
                    </Card>

                    {/* Weekly Schedule Overview */}
                    <Card>
                        <CardHeader
                            title="7-Day Schedule Overview"
                            description="Daily session load across the next seven days."
                        />
                        <CardBody>
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-7">
                                {weeklyOverview.map((day) => (
                                    <div
                                        key={day.date}
                                        className={`rounded-lg border p-3 ${
                                            day.isToday
                                                ? 'border-[var(--color-brand-400)] bg-[var(--color-brand-50)]/60'
                                                : 'border-[var(--color-border)] bg-[var(--color-surface)]'
                                        }`}
                                    >
                                        <div className="flex items-center justify-between">
                                            <span className="text-xs font-semibold uppercase tracking-wide text-[var(--color-ink)]">
                                                {day.dayLabel}
                                            </span>
                                            <Badge variant={day.totalCount > 0 ? 'brand' : 'neutral'}>
                                                {day.totalCount}
                                            </Badge>
                                        </div>
                                        <p className="mt-0.5 text-xs text-[var(--color-ink-muted)] tabular-nums">
                                            {day.shortDate}
                                        </p>
                                        <div className="mt-2 space-y-1">
                                            {day.preview.length === 0 ? (
                                                <p className="text-[11px] text-[var(--color-ink-subtle)]">
                                                    Open
                                                </p>
                                            ) : (
                                                day.preview.map((item) => (
                                                    <div
                                                        key={item.id}
                                                        className="truncate rounded bg-[var(--color-surface-subtle)] px-1.5 py-0.5 text-[11px] text-[var(--color-ink)]"
                                                        title={`${item.time} ${item.student_name}`}
                                                    >
                                                        <span className="font-medium tabular-nums">
                                                            {item.time}
                                                        </span>{' '}
                                                        {item.student_name}
                                                    </div>
                                                ))
                                            )}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </CardBody>
                    </Card>

                    {/* Assigned Students */}
                    <Card>
                        <CardHeader
                            title="Assigned Students & Verified Progress"
                            description="Verified training duration counts attended and partial sessions only."
                            actions={
                                <Link href="/instructor/students">
                                    <Button variant="outline" size="sm">
                                        All Assigned Students
                                        <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" />
                                    </Button>
                                </Link>
                            }
                        />
                        <Table
                            columns={studentColumns}
                            rows={assignedStudents}
                            emptyTitle="No assigned students yet"
                            emptyDescription="Students scheduled with you or added during intake will appear here."
                            caption="Assigned students"
                        />
                    </Card>
                </div>

                {/* Right Operational Rail */}
                <div className="space-y-6 xl:col-span-4">
                    {/* Pending Actions */}
                    <Card>
                        <CardHeader
                            title="Pending Actions"
                            description="Operational items needing your review or recording."
                        />
                        <CardBody className="space-y-4">
                            {unrecordedAttendance.length === 0 &&
                            pendingReschedules.length === 0 &&
                            readyForCompletion.length === 0 ? (
                                <EmptyState
                                    icon={CheckCircle2}
                                    title="All caught up"
                                    description="No pending attendance, reschedule requests, or completion validations."
                                />
                            ) : (
                                <>
                                    {unrecordedAttendance.length > 0 && (
                                        <div>
                                            <div className="mb-2 flex items-center justify-between">
                                                <span className="text-xs font-semibold uppercase tracking-wider text-[var(--color-ink-muted)]">
                                                    Unrecorded Attendance ({unrecordedAttendance.length})
                                                </span>
                                                <Link
                                                    href="/instructor/attendance"
                                                    className="text-xs font-medium text-[var(--color-brand-700)] hover:underline"
                                                >
                                                    Record
                                                </Link>
                                            </div>
                                            <div className="space-y-2">
                                                {unrecordedAttendance.map((item) => (
                                                    <div
                                                        key={item.session_id}
                                                        className="rounded-lg border border-[var(--color-border)] p-2.5 text-xs"
                                                    >
                                                        <div className="font-medium text-[var(--color-ink)]">
                                                            {item.student_name}
                                                        </div>
                                                        <div className="mt-0.5 text-[var(--color-ink-muted)]">
                                                            {item.component_name} · {item.session_date} ({item.start_time})
                                                        </div>
                                                    </div>
                                                ))}
                                            </div>
                                        </div>
                                    )}

                                    {pendingReschedules.length > 0 && (
                                        <div>
                                            <div className="mb-2 flex items-center justify-between">
                                                <span className="text-xs font-semibold uppercase tracking-wider text-[var(--color-ink-muted)]">
                                                    Pending Reschedules ({pendingReschedules.length})
                                                </span>
                                                <Link
                                                    href="/instructor/scheduling"
                                                    className="text-xs font-medium text-[var(--color-brand-700)] hover:underline"
                                                >
                                                    Review
                                                </Link>
                                            </div>
                                            <div className="space-y-2">
                                                {pendingReschedules.map((item) => (
                                                    <div
                                                        key={item.id}
                                                        className="rounded-lg border border-[var(--color-warning-200)] bg-[var(--color-warning-50)]/40 p-2.5 text-xs"
                                                    >
                                                        <div className="font-medium text-[var(--color-ink)]">
                                                            {item.student_name} ({item.registration_number})
                                                        </div>
                                                        <div className="mt-0.5 text-[var(--color-ink-muted)]">
                                                            Requested: {item.requested_slot}
                                                        </div>
                                                    </div>
                                                ))}
                                            </div>
                                        </div>
                                    )}

                                    {readyForCompletion.length > 0 && (
                                        <div>
                                            <div className="mb-2 flex items-center justify-between">
                                                <span className="text-xs font-semibold uppercase tracking-wider text-[var(--color-ink-muted)]">
                                                    Ready for Completion ({readyForCompletion.length})
                                                </span>
                                                <Link
                                                    href="/instructor/attendance"
                                                    className="text-xs font-medium text-[var(--color-brand-700)] hover:underline"
                                                >
                                                    Validate
                                                </Link>
                                            </div>
                                            <div className="space-y-2">
                                                {readyForCompletion.map((item) => (
                                                    <div
                                                        key={item.enrollment_id}
                                                        className="rounded-lg border border-[var(--color-success-200)] bg-[var(--color-success-50)]/40 p-2.5 text-xs"
                                                    >
                                                        <Link
                                                            href={`/instructor/enrollments/${item.enrollment_id}`}
                                                            className="font-medium text-[var(--color-brand-700)] hover:underline"
                                                        >
                                                            {item.student_name} · {item.registration_number}
                                                        </Link>
                                                        <div className="mt-0.5 text-[var(--color-ink-muted)]">
                                                            {item.course_name}
                                                        </div>
                                                    </div>
                                                ))}
                                            </div>
                                        </div>
                                    )}
                                </>
                            )}
                        </CardBody>
                    </Card>

                    {/* Upcoming Sessions */}
                    <Card>
                        <CardHeader
                            title="Upcoming Published Sessions"
                            description="Next scheduled lessons after today."
                        />
                        <CardBody>
                            {upcomingSessions.length === 0 ? (
                                <EmptyState
                                    icon={Calendar}
                                    title="No upcoming sessions"
                                    description="Published sessions for future dates will appear here."
                                />
                            ) : (
                                <div className="space-y-2.5">
                                    {upcomingSessions.map((s) => (
                                        <div
                                            key={s.id}
                                            className="flex items-start justify-between gap-2 rounded-lg border border-[var(--color-border)] p-2.5 text-xs"
                                        >
                                            <div className="min-w-0">
                                                <div className="truncate font-medium text-[var(--color-ink)]">
                                                    {s.student_name}
                                                </div>
                                                <div className="mt-0.5 text-[var(--color-ink-muted)]">
                                                    {s.component_name} · {s.vehicle_label}
                                                </div>
                                            </div>
                                            <div className="shrink-0 text-right tabular-nums">
                                                <div className="font-medium text-[var(--color-ink)]">
                                                    {s.day_name}, {s.session_date}
                                                </div>
                                                <div className="text-[var(--color-ink-muted)]">
                                                    {s.start_time} – {s.end_time}
                                                </div>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </CardBody>
                    </Card>

                    {/* Learning Centre Recommendations */}
                    <Card>
                        <CardHeader
                            title="Learning Centre Recommendations"
                            description="Independent study modules recommended to students."
                            actions={
                                <Link href="/instructor/learning">
                                    <Button variant="ghost" size="sm">
                                        Open
                                    </Button>
                                </Link>
                            }
                        />
                        <CardBody>
                            {recentRecommendations.length === 0 ? (
                                <EmptyState
                                    icon={BookOpen}
                                    title="No recommendations sent"
                                    description="Recommend traffic sign or theory lessons from the Learning Centre."
                                />
                            ) : (
                                <div className="space-y-2.5">
                                    {recentRecommendations.map((rec) => (
                                        <div
                                            key={rec.id}
                                            className="rounded-lg border border-[var(--color-border)] p-2.5 text-xs"
                                        >
                                            <div className="flex items-center justify-between gap-2">
                                                <span className="font-medium text-[var(--color-ink)]">
                                                    {rec.lesson_title}
                                                </span>
                                                <span className="text-[var(--color-ink-muted)] tabular-nums">
                                                    {rec.created_at}
                                                </span>
                                            </div>
                                            <div className="mt-0.5 text-[var(--color-ink-muted)]">
                                                For {rec.student_name} · {rec.category_name}
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </CardBody>
                    </Card>

                    {/* Recent Activity */}
                    <Card>
                        <CardHeader
                            title="Recent Activity"
                            description="Your latest audited operational actions."
                        />
                        <CardBody>
                            {recentActivity.length === 0 ? (
                                <EmptyState
                                    icon={History}
                                    title="No recent activity"
                                    description="Actions you record will appear here."
                                />
                            ) : (
                                <ul className="space-y-2 text-xs">
                                    {recentActivity.map((item) => (
                                        <li
                                            key={item.id}
                                            className="flex items-center justify-between gap-2 border-b border-[var(--color-border)] pb-2 last:border-none last:pb-0"
                                        >
                                            <span className="text-[var(--color-ink)]">{item.label}</span>
                                            <span className="shrink-0 text-[var(--color-ink-muted)] tabular-nums">
                                                {item.created_at}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardBody>
                    </Card>
                </div>
            </div>
        </InstructorLayout>
    );
}
