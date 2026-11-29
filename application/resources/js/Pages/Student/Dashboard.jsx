import { Head, Link } from '@inertiajs/react';
import {
    ArrowRight,
    BookOpen,
    Calendar,
    CheckCircle2,
    Clock,
    Download,
    FileText,
    GraduationCap,
    History,
    IndianRupee,
} from 'lucide-react';
import StudentLayout from '../../Layouts/StudentLayout';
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

const ENROLLMENT_VARIANT = {
    pending_commencement: 'warning',
    active: 'brand',
    completed: 'success',
    expired_incomplete: 'danger',
    cancelled: 'neutral',
};

function SummaryCard({ label, value, hint, icon: Icon, tone = 'default' }) {
    const toneClass =
        tone === 'warning'
            ? 'bg-[var(--color-warning-50)] text-[var(--color-warning-700)]'
            : tone === 'success'
              ? 'bg-[var(--color-success-50)] text-[var(--color-success-700)]'
              : tone === 'danger'
                ? 'bg-[var(--color-danger-50)] text-[var(--color-danger-700)]'
                : 'bg-[var(--color-brand-50)] text-[var(--color-brand-700)]';

    return (
        <Card>
            <CardBody className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="text-xs font-medium uppercase tracking-wider text-[var(--color-ink-muted)]">
                        {label}
                    </p>
                    <p className="mt-1.5 truncate text-xl font-semibold tabular-nums text-[var(--color-ink)]">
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

export default function StudentDashboard({
    hasStudentProfile = true,
    header = {},
    currentEnrollment = null,
    upcomingSessions = [],
    financeOverview = {},
    recentDocuments = [],
    learningSummary = {},
    historicalEnrollments = [],
}) {
    const components = currentEnrollment?.progress?.components || [];
    const recommendations = learningSummary.recommendations || [];
    const recentAttempts = learningSummary.recentAttempts || [];
    const recentReceipts = financeOverview.recentReceipts || [];

    const sessionColumns = [
        {
            key: 'session_date',
            label: 'Date & Time',
            render: (row) => (
                <div className="whitespace-nowrap">
                    <div className="font-medium text-[var(--color-ink)]">
                        {row.day_name}, {row.session_date}
                    </div>
                    <div className="text-xs text-[var(--color-ink-muted)] tabular-nums">
                        {row.start_time} – {row.end_time}
                    </div>
                </div>
            ),
        },
        {
            key: 'component_name',
            label: 'Session',
            render: (row) => (
                <div>
                    <div className="text-sm text-[var(--color-ink)]">{row.component_name}</div>
                    <div className="text-xs text-[var(--color-ink-muted)] tabular-nums">
                        {row.registration_number}
                    </div>
                </div>
            ),
        },
        {
            key: 'instructor_name',
            label: 'Instructor & Vehicle',
            render: (row) => (
                <div>
                    <div className="text-sm text-[var(--color-ink)]">{row.instructor_name || '—'}</div>
                    <div className="text-xs text-[var(--color-ink-muted)]">{row.vehicle_label}</div>
                </div>
            ),
        },
        {
            key: 'status_label',
            label: 'Status',
            render: (row) => (
                <Badge variant="success" dot>
                    {row.status_label}
                </Badge>
            ),
        },
    ];

    const outstandingNum = Number(financeOverview.outstanding_balance || 0);

    return (
        <StudentLayout activeKey="dashboard" breadcrumbs={[{ label: 'Student Dashboard' }]}>
            <Head title="Student Dashboard" />

            <PageHeader
                title={header.greeting || 'Student Dashboard'}
                subtitle={`${header.todayLabel || ''} · ${header.timezone || 'Asia/Kolkata'}`}
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <Link href="/student/schedule">
                            <Button variant="outline" size="sm">
                                <Calendar className="h-4 w-4" aria-hidden="true" />
                                Training Schedule
                            </Button>
                        </Link>
                        <Link href="/student/learning">
                            <Button size="sm">
                                <BookOpen className="h-4 w-4" aria-hidden="true" />
                                Learning Centre
                            </Button>
                        </Link>
                    </div>
                }
            />

            {!hasStudentProfile && (
                <Alert variant="warning" className="mb-6">
                    Your student profile is not set up yet. Please contact the driving school office for assistance.
                </Alert>
            )}

            {/* Summary KPI Strip */}
            <div className="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <SummaryCard
                    label="Current Course"
                    value={currentEnrollment ? currentEnrollment.course_name : 'None'}
                    hint={currentEnrollment ? currentEnrollment.registration_number : 'No active enrollment'}
                    icon={GraduationCap}
                />
                <SummaryCard
                    label="Verified Progress"
                    value={currentEnrollment ? `${currentEnrollment.progress?.overall_percentage ?? 0}%` : '—'}
                    hint={
                        currentEnrollment
                            ? `${currentEnrollment.progress?.completed_minutes ?? 0}/${currentEnrollment.progress?.required_minutes ?? 0} verified min`
                            : 'Counts verified attendance only'
                    }
                    icon={CheckCircle2}
                    tone={currentEnrollment?.progress?.all_requirements_met ? 'success' : 'default'}
                />
                <SummaryCard
                    label="Course Validity"
                    value={
                        currentEnrollment
                            ? currentEnrollment.is_expired
                                ? 'Expired'
                                : currentEnrollment.commencement_date
                                  ? `Expires ${currentEnrollment.expiry_date}`
                                  : 'Not Started'
                            : '—'
                    }
                    hint={
                        currentEnrollment
                            ? `${currentEnrollment.validity_days} calendar days inclusive`
                            : 'Starts on first attended lesson'
                    }
                    icon={Clock}
                    tone={currentEnrollment?.is_expired ? 'danger' : 'success'}
                />
                <SummaryCard
                    label="Outstanding Balance"
                    value={`₹${financeOverview.outstanding_balance || '0.00'}`}
                    hint={financeOverview.payment_status || 'No Invoices'}
                    icon={IndianRupee}
                    tone={outstandingNum > 0 ? 'warning' : 'success'}
                />
            </div>

            <div className="grid grid-cols-1 gap-6 xl:grid-cols-12">
                {/* Left Main Column */}
                <div className="space-y-6 xl:col-span-8">
                    {/* A, B, D: My Course, Component Progress & Validity */}
                    <Card>
                        <CardHeader
                            title="My Course & Verified Training Progress"
                            description="Progress reflects verified attended and partial sessions from your enrollment snapshot."
                            actions={
                                currentEnrollment && (
                                    <Link href={`/student/courses/${currentEnrollment.id}`}>
                                        <Button variant="outline" size="sm">
                                            Course Details
                                            <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" />
                                        </Button>
                                    </Link>
                                )
                            }
                        />
                        <CardBody>
                            {!currentEnrollment ? (
                                <EmptyState
                                    icon={GraduationCap}
                                    title="No course enrollment found"
                                    description="Once you enroll in a driving course, your course details, validity, and verified progress will appear here."
                                />
                            ) : (
                                <div className="space-y-5">
                                    <div className="flex flex-wrap items-start justify-between gap-3 rounded-lg border border-[var(--color-border)] bg-[var(--color-surface-subtle)] p-4">
                                        <div className="space-y-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <h3 className="text-base font-semibold text-[var(--color-ink)]">
                                                    {currentEnrollment.course_name}
                                                </h3>
                                                <Badge
                                                    variant={
                                                        ENROLLMENT_VARIANT[currentEnrollment.status] || 'neutral'
                                                    }
                                                >
                                                    {currentEnrollment.status_label}
                                                </Badge>
                                            </div>
                                            <p className="text-xs text-[var(--color-ink-muted)] tabular-nums">
                                                Reg: {currentEnrollment.registration_number} ·{' '}
                                                {currentEnrollment.category} · {currentEnrollment.transmission_type}
                                                {currentEnrollment.instructors?.length > 0 &&
                                                    ` · Instructor(s): ${currentEnrollment.instructors.join(', ')}`}
                                            </p>
                                        </div>
                                        <div className="text-xs text-[var(--color-ink-muted)] sm:text-right">
                                            <div className="font-medium text-[var(--color-ink)]">
                                                {currentEnrollment.validity_summary}
                                            </div>
                                            {currentEnrollment.commencement_date && (
                                                <div className="mt-0.5 tabular-nums">
                                                    Started: {currentEnrollment.commencement_date} · Expiry:{' '}
                                                    {currentEnrollment.expiry_date}
                                                </div>
                                            )}
                                        </div>
                                    </div>

                                    {currentEnrollment.validity_review_required && (
                                        <Alert variant="warning">
                                            This enrollment has reached its validity end date before all requirements were
                                            completed. Contact the school office regarding authorized validity review.
                                        </Alert>
                                    )}

                                    {/* Component-wise Progress */}
                                    <div className="space-y-3">
                                        {components.map((comp) => {
                                            if (!comp.is_applicable) {
                                                return (
                                                    <div
                                                        key={comp.id}
                                                        className="flex items-center justify-between rounded-lg border border-[var(--color-border)] px-3.5 py-2.5 text-xs"
                                                    >
                                                        <span className="font-medium text-[var(--color-ink-muted)]">
                                                            {comp.name}
                                                        </span>
                                                        <Badge variant="neutral">N/A</Badge>
                                                    </div>
                                                );
                                            }

                                            const pct =
                                                comp.required_minutes > 0
                                                    ? Math.min(
                                                          100,
                                                          Math.round(
                                                              (comp.completed_minutes / comp.required_minutes) *
                                                                  100,
                                                          ),
                                                      )
                                                    : 0;

                                            return (
                                                <div
                                                    key={comp.id}
                                                    className="rounded-lg border border-[var(--color-border)] p-3.5"
                                                >
                                                    <div className="flex flex-wrap items-center justify-between gap-2 text-xs">
                                                        <div className="flex items-center gap-2">
                                                            <span className="font-semibold text-[var(--color-ink)]">
                                                                {comp.name}
                                                            </span>
                                                            <Badge variant={comp.met ? 'success' : 'brand'}>
                                                                {comp.met ? 'Requirement Met' : 'In Progress'}
                                                            </Badge>
                                                        </div>
                                                        <span className="text-[var(--color-ink-muted)] tabular-nums">
                                                            {comp.completed_minutes} / {comp.required_minutes} min ·{' '}
                                                            {comp.completed_sessions} / {comp.required_sessions} sessions
                                                        </span>
                                                    </div>
                                                    <div className="mt-2 h-2 w-full overflow-hidden rounded-full bg-[var(--color-surface-muted)]">
                                                        <div
                                                            className={`h-full rounded-full ${
                                                                comp.met
                                                                    ? 'bg-[var(--color-success-600)]'
                                                                    : 'bg-[var(--color-brand-600)]'
                                                            }`}
                                                            style={{ width: `${pct}%` }}
                                                        />
                                                    </div>
                                                </div>
                                            );
                                        })}
                                    </div>
                                </div>
                            )}
                        </CardBody>
                    </Card>

                    {/* C: Upcoming Published Training Sessions */}
                    <Card>
                        <CardHeader
                            title="Upcoming Training Sessions"
                            description="Confirmed published sessions only. Request reschedules from Training Schedule."
                            actions={
                                <Link href="/student/schedule">
                                    <Button variant="ghost" size="sm">
                                        View Schedule
                                        <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" />
                                    </Button>
                                </Link>
                            }
                        />
                        <Table
                            columns={sessionColumns}
                            rows={upcomingSessions}
                            emptyTitle="No upcoming published sessions"
                            emptyDescription="Confirmed sessions published by your instructor will appear here."
                            caption="Upcoming published training sessions"
                        />
                    </Card>

                    {/* H: Historical Enrollments */}
                    {historicalEnrollments.length > 0 && (
                        <Card>
                            <CardHeader
                                title="Previous & Other Enrollments"
                                description="Each enrollment preserves its own snapshot and independent training progress."
                                actions={
                                    <Link href="/student/courses">
                                        <Button variant="ghost" size="sm">
                                            All Enrollments
                                        </Button>
                                    </Link>
                                }
                            />
                            <CardBody className="space-y-3">
                                {historicalEnrollments.map((item) => (
                                    <div
                                        key={item.id}
                                        className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-[var(--color-border)] p-3 text-xs"
                                    >
                                        <div>
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="font-semibold text-[var(--color-ink)]">
                                                    {item.course_name}
                                                </span>
                                                <Badge variant={ENROLLMENT_VARIANT[item.status] || 'neutral'}>
                                                    {item.status_label}
                                                </Badge>
                                            </div>
                                            <div className="mt-0.5 text-[var(--color-ink-muted)] tabular-nums">
                                                Reg: {item.registration_number} · Verified: {item.progress_percentage}% (
                                                {item.completed_minutes}/{item.required_minutes}m)
                                            </div>
                                        </div>
                                        <Link href={`/student/courses/${item.id}`}>
                                            <Button variant="outline" size="sm">
                                                View Record
                                            </Button>
                                        </Link>
                                    </div>
                                ))}
                            </CardBody>
                        </Card>
                    )}
                </div>

                {/* Right Column */}
                <div className="space-y-6 xl:col-span-4">
                    {/* E: Finance Overview */}
                    <Card>
                        <CardHeader
                            title="Fees & Payments"
                            description="Summary from official billing ledger."
                            actions={
                                <Link href="/student/finance">
                                    <Button variant="ghost" size="sm">
                                        Details
                                    </Button>
                                </Link>
                            }
                        />
                        <CardBody className="space-y-4">
                            <dl className="space-y-2 text-xs">
                                <div className="flex items-center justify-between">
                                    <dt className="text-[var(--color-ink-muted)]">Net Payable</dt>
                                    <dd className="font-medium tabular-nums text-[var(--color-ink)]">
                                        ₹{financeOverview.net_payable || '0.00'}
                                    </dd>
                                </div>
                                {Number(financeOverview.discount_total || 0) > 0 && (
                                    <div className="flex items-center justify-between">
                                        <dt className="text-[var(--color-ink-muted)]">Discounts Applied</dt>
                                        <dd className="font-medium tabular-nums text-[var(--color-success-700)]">
                                            -₹{financeOverview.discount_total}
                                        </dd>
                                    </div>
                                )}
                                <div className="flex items-center justify-between">
                                    <dt className="text-[var(--color-ink-muted)]">Amount Paid</dt>
                                    <dd className="font-medium tabular-nums text-[var(--color-ink)]">
                                        ₹{financeOverview.net_collected || '0.00'}
                                    </dd>
                                </div>
                                <div className="flex items-center justify-between border-t border-[var(--color-border)] pt-2">
                                    <dt className="font-semibold text-[var(--color-ink)]">Outstanding</dt>
                                    <dd className="font-semibold tabular-nums text-[var(--color-ink)]">
                                        ₹{financeOverview.outstanding_balance || '0.00'}
                                    </dd>
                                </div>
                            </dl>

                            {recentReceipts.length > 0 && (
                                <div className="space-y-2 border-t border-[var(--color-border)] pt-3">
                                    <p className="text-xs font-semibold uppercase tracking-wider text-[var(--color-ink-muted)]">
                                        Recent Receipts
                                    </p>
                                    {recentReceipts.map((r) => (
                                        <div
                                            key={r.id}
                                            className="flex items-center justify-between gap-2 text-xs"
                                        >
                                            <div className="min-w-0">
                                                <div className="truncate font-medium text-[var(--color-ink)]">
                                                    {r.receipt_number}
                                                </div>
                                                <div className="text-[var(--color-ink-muted)] tabular-nums">
                                                    ₹{r.amount_allocated} · {r.issued_at}
                                                </div>
                                            </div>
                                            <a
                                                href={`/student/finance/receipts/${r.id}`}
                                                className="inline-flex shrink-0 items-center gap-1 rounded border border-[var(--color-border)] px-2 py-1 text-xs font-medium text-[var(--color-brand-700)] hover:bg-[var(--color-brand-50)]"
                                            >
                                                <Download className="h-3 w-3" aria-hidden="true" />
                                                PDF
                                            </a>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </CardBody>
                    </Card>

                    {/* F: My Documents */}
                    <Card>
                        <CardHeader
                            title="My Documents"
                            description="Authorized issued documents and certificates."
                            actions={
                                <Link href="/student/documents">
                                    <Button variant="ghost" size="sm">
                                        All
                                    </Button>
                                </Link>
                            }
                        />
                        <CardBody>
                            {recentDocuments.length === 0 ? (
                                <EmptyState
                                    icon={FileText}
                                    title="No documents issued yet"
                                    description="Issued admission forms, invoices, reports, and certificates will appear here."
                                />
                            ) : (
                                <div className="space-y-2.5">
                                    {recentDocuments.map((doc) => (
                                        <div
                                            key={doc.id}
                                            className="flex items-center justify-between gap-2 rounded-lg border border-[var(--color-border)] p-2.5 text-xs"
                                        >
                                            <div className="min-w-0">
                                                <div className="truncate font-medium text-[var(--color-ink)]">
                                                    {doc.document_type_label}
                                                </div>
                                                <div className="text-[var(--color-ink-muted)] tabular-nums">
                                                    {doc.document_number} v{doc.version_number} · {doc.issued_at}
                                                </div>
                                            </div>
                                            <a
                                                href={`/student/documents/${doc.id}/download`}
                                                className="inline-flex shrink-0 items-center gap-1 rounded border border-[var(--color-border)] px-2 py-1 text-xs font-medium text-[var(--color-brand-700)] hover:bg-[var(--color-brand-50)]"
                                            >
                                                <Download className="h-3 w-3" aria-hidden="true" />
                                                PDF
                                            </a>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </CardBody>
                    </Card>

                    {/* G: Learning Centre */}
                    <Card>
                        <CardHeader
                            title="Learning Centre"
                            description={`Independent study (${learningSummary.completedLessonsCount ?? 0}/${
                                learningSummary.totalLessonsCount ?? 0
                            } lessons completed). Does not affect formal course hours.`}
                            actions={
                                <Link href="/student/learning">
                                    <Button variant="ghost" size="sm">
                                        Open
                                    </Button>
                                </Link>
                            }
                        />
                        <CardBody className="space-y-4">
                            {recommendations.length === 0 && recentAttempts.length === 0 ? (
                                <EmptyState
                                    icon={BookOpen}
                                    title="Start studying traffic rules"
                                    description="Browse Traffic Signs, Signals, and Practice Tests in the Learning Centre."
                                />
                            ) : (
                                <>
                                    {recommendations.length > 0 && (
                                        <div className="space-y-2">
                                            <p className="text-xs font-semibold uppercase tracking-wider text-[var(--color-ink-muted)]">
                                                Recommended for You
                                            </p>
                                            {recommendations.map((rec) => (
                                                <Link
                                                    key={rec.id}
                                                    href={`/student/learning/lessons/${rec.learning_lesson_id}`}
                                                    className="block rounded-lg border border-[var(--color-border)] p-2.5 text-xs hover:bg-[var(--color-surface-subtle)]"
                                                >
                                                    <div className="font-medium text-[var(--color-brand-700)]">
                                                        {rec.lesson_title}
                                                    </div>
                                                    <div className="mt-0.5 text-[var(--color-ink-muted)]">
                                                        {rec.category_name} · By {rec.recommended_by}
                                                    </div>
                                                </Link>
                                            ))}
                                        </div>
                                    )}

                                    {recentAttempts.length > 0 && (
                                        <div className="space-y-2 border-t border-[var(--color-border)] pt-3">
                                            <p className="text-xs font-semibold uppercase tracking-wider text-[var(--color-ink-muted)]">
                                                Recent Practice Quizzes
                                            </p>
                                            {recentAttempts.map((a) => (
                                                <Link
                                                    key={a.id}
                                                    href={`/student/learning/attempts/${a.id}`}
                                                    className="flex items-center justify-between gap-2 rounded-lg border border-[var(--color-border)] p-2.5 text-xs hover:bg-[var(--color-surface-subtle)]"
                                                >
                                                    <span className="truncate font-medium text-[var(--color-ink)]">
                                                        {a.quiz_title}
                                                    </span>
                                                    <Badge variant={a.passed ? 'success' : 'neutral'}>
                                                        {a.status === 'submitted'
                                                            ? `${a.score_percent}%`
                                                            : 'In Progress'}
                                                    </Badge>
                                                </Link>
                                            ))}
                                        </div>
                                    )}
                                </>
                            )}
                        </CardBody>
                    </Card>
                </div>
            </div>
        </StudentLayout>
    );
}
