import { Head, Link, useForm, usePage } from '@inertiajs/react';
import InstructorLayout from '../../../Layouts/InstructorLayout';
import PageHeader from '../../../Layouts/PageHeader';
import {
    Alert,
    Badge,
    Button,
    Card,
    CardBody,
    CardHeader,
    EmptyState,
    Input,
    Table,
    Textarea,
} from '../../../Components/UI';

const SESSION_VARIANT = {
    published: 'success',
    proposed: 'warning',
    cancelled: 'danger',
};

export default function InstructorStudentShow({
    profile,
    enrollments = [],
    learningSummary = {},
}) {
    const { flash } = usePage().props;
    const { data, setData, patch, processing, errors } = useForm({
        full_name: profile.full_name || '',
        phone: profile.phone || '',
        address: profile.address || '',
        emergency_contact_name: profile.emergency_contact_name || '',
        emergency_contact_phone: profile.emergency_contact_phone || '',
        date_of_birth: profile.date_of_birth || '',
        notes: profile.notes || '',
    });

    const submit = (e) => {
        e.preventDefault();
        patch(`/instructor/students/${profile.id}`);
    };

    const recommendations = learningSummary.recommendations || [];

    return (
        <InstructorLayout
            activeKey="students"
            breadcrumbs={[
                { label: 'Instructor', href: '/instructor/dashboard' },
                { label: 'Assigned Students', href: '/instructor/students' },
                { label: profile.full_name },
            ]}
        >
            <Head title={profile.full_name} />
            <PageHeader
                title={profile.full_name}
                subtitle={`Email: ${profile.email || '—'}${profile.phone ? ` · Phone: ${profile.phone}` : ''}`}
                actions={
                    <Link href="/instructor/students">
                        <Button variant="outline" size="sm">Back to List</Button>
                    </Link>
                }
            />

            {flash?.success && <Alert variant="success" className="mb-4">{flash.success}</Alert>}

            <div className="space-y-6">
                {/* Enrollments & Verified Progress */}
                <Card>
                    <CardHeader
                        title="Enrollments & Verified Progress"
                        description="Snapshot course details, verified attendance progress, and your assigned sessions."
                    />
                    <CardBody className="space-y-4">
                        {enrollments.length === 0 ? (
                            <EmptyState
                                title="No enrollments yet"
                                description="This student has not been enrolled in a course yet."
                            />
                        ) : (
                            enrollments.map((enrollment) => (
                                <div
                                    key={enrollment.id}
                                    className="rounded-lg border border-[var(--color-border)] p-4 space-y-4"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div>
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="font-semibold text-[var(--color-ink)]">
                                                    {enrollment.course_name}
                                                </span>
                                                <Badge variant={enrollment.status === 'completed' ? 'success' : 'brand'}>
                                                    {enrollment.status_label}
                                                </Badge>
                                            </div>
                                            <p className="mt-1 text-xs text-[var(--color-ink-muted)] tabular-nums">
                                                Reg: {enrollment.registration_number} · {enrollment.category} ·{' '}
                                                {enrollment.transmission}
                                                {enrollment.commencement_date
                                                    ? ` · Valid: ${enrollment.commencement_date} – ${enrollment.expiry_date || '—'}`
                                                    : ' · Validity starts on first attended lesson'}
                                            </p>
                                        </div>
                                        <Link href={`/instructor/enrollments/${enrollment.id}`}>
                                            <Button variant="outline" size="sm">
                                                Enrollment Details
                                            </Button>
                                        </Link>
                                    </div>

                                    {/* Overall Verified Progress */}
                                    <div>
                                        <div className="flex items-center justify-between text-xs tabular-nums">
                                            <span className="font-medium text-[var(--color-ink)]">
                                                Overall Verified Progress: {enrollment.progress?.overall_percentage ?? 0}%
                                            </span>
                                            <span className="text-[var(--color-ink-muted)]">
                                                {enrollment.progress?.completed_minutes ?? 0} /{' '}
                                                {enrollment.progress?.required_minutes ?? 0} min
                                            </span>
                                        </div>
                                        <div className="mt-1.5 h-2 w-full overflow-hidden rounded-full bg-[var(--color-surface-muted)]">
                                            <div
                                                className={`h-full rounded-full ${
                                                    enrollment.progress?.all_requirements_met
                                                        ? 'bg-[var(--color-success-600)]'
                                                        : 'bg-[var(--color-brand-600)]'
                                                }`}
                                                style={{
                                                    width: `${Math.min(100, enrollment.progress?.overall_percentage ?? 0)}%`,
                                                }}
                                            />
                                        </div>
                                    </div>

                                    {/* Assigned Sessions */}
                                    <Table
                                        caption={`Sessions for ${enrollment.registration_number}`}
                                        columns={[
                                            { key: 'session_date', label: 'Date' },
                                            { key: 'time_slot', label: 'Time' },
                                            { key: 'component_name', label: 'Component' },
                                            { key: 'vehicle_label', label: 'Vehicle' },
                                            {
                                                key: 'status',
                                                label: 'Status',
                                                render: (s) => (
                                                    <Badge variant={SESSION_VARIANT[s.status] || 'neutral'}>
                                                        {s.status_label}
                                                    </Badge>
                                                ),
                                            },
                                            {
                                                key: 'attendance_label',
                                                label: 'Attendance',
                                                render: (s) =>
                                                    s.attendance_label
                                                        ? `${s.attendance_label} (${s.actual_duration_minutes}m)`
                                                        : 'Not recorded',
                                            },
                                        ]}
                                        rows={enrollment.sessions || []}
                                        emptyTitle="No sessions with you yet"
                                        emptyDescription="Training sessions assigned to you for this enrollment will appear here."
                                    />

                                    {/* Permitted Documents */}
                                    {enrollment.documents?.length > 0 && (
                                        <div>
                                            <p className="mb-2 text-xs font-semibold uppercase tracking-wider text-[var(--color-ink-muted)]">
                                                Issued Documents
                                            </p>
                                            <div className="flex flex-wrap gap-2">
                                                {enrollment.documents.map((doc) => (
                                                    <a
                                                        key={doc.id}
                                                        href={`/instructor/documents/${doc.id}/download`}
                                                        className="inline-flex items-center gap-1.5 rounded-md border border-[var(--color-border)] bg-[var(--color-surface-subtle)] px-2.5 py-1 text-xs font-medium text-[var(--color-brand-700)] hover:bg-[var(--color-brand-50)]"
                                                    >
                                                        {doc.document_label} ({doc.document_number} v{doc.version_number})
                                                    </a>
                                                ))}
                                            </div>
                                        </div>
                                    )}
                                </div>
                            ))
                        )}
                    </CardBody>
                </Card>

                {/* Learning Centre Summary */}
                <Card>
                    <CardHeader
                        title="Learning Centre Summary"
                        description={`Independent study progress (${learningSummary.completedLessonsCount ?? 0} lessons completed). Does not affect formal course hours.`}
                        actions={
                            <Link href="/instructor/learning">
                                <Button variant="outline" size="sm">Recommend Lesson</Button>
                            </Link>
                        }
                    />
                    <CardBody>
                        {recommendations.length === 0 ? (
                            <EmptyState
                                title="No lesson recommendations yet"
                                description="Recommend traffic signs or theory lessons from the Learning Centre."
                            />
                        ) : (
                            <div className="space-y-2">
                                {recommendations.map((rec) => (
                                    <div
                                        key={rec.id}
                                        className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-[var(--color-border)] p-2.5 text-xs"
                                    >
                                        <div>
                                            <span className="font-medium text-[var(--color-ink)]">
                                                {rec.lesson_title}
                                            </span>{' '}
                                            <span className="text-[var(--color-ink-muted)]">
                                                ({rec.category_name})
                                            </span>
                                        </div>
                                        <span className="text-[var(--color-ink-muted)] tabular-nums">
                                            {rec.recommended_by} · {rec.created_at}
                                        </span>
                                    </div>
                                ))}
                            </div>
                        )}
                    </CardBody>
                </Card>

                {/* Student Intake Profile Edit Form */}
                <Card>
                    <CardHeader
                        title="Student Intake Profile"
                        description="All updates are recorded in the audit log."
                    />
                    <CardBody>
                        <form onSubmit={submit} className="grid grid-cols-1 gap-4 md:grid-cols-2">
                            <Input
                                label="Full Name"
                                required
                                value={data.full_name}
                                onChange={(e) => setData('full_name', e.target.value)}
                                error={errors.full_name}
                            />
                            <Input
                                label="Phone"
                                value={data.phone}
                                onChange={(e) => setData('phone', e.target.value)}
                                error={errors.phone}
                            />
                            <Input
                                label="Date of Birth"
                                type="date"
                                value={data.date_of_birth}
                                onChange={(e) => setData('date_of_birth', e.target.value)}
                                error={errors.date_of_birth}
                            />
                            <Input
                                label="Emergency Contact Name"
                                value={data.emergency_contact_name}
                                onChange={(e) => setData('emergency_contact_name', e.target.value)}
                                error={errors.emergency_contact_name}
                            />
                            <Input
                                label="Emergency Contact Phone"
                                value={data.emergency_contact_phone}
                                onChange={(e) => setData('emergency_contact_phone', e.target.value)}
                                error={errors.emergency_contact_phone}
                            />
                            <Textarea
                                label="Address"
                                value={data.address}
                                onChange={(e) => setData('address', e.target.value)}
                                error={errors.address}
                            />
                            <Textarea
                                label="Internal Staff Notes"
                                hint="Visible to Admin and Instructors only; hidden from Student Portal."
                                value={data.notes}
                                onChange={(e) => setData('notes', e.target.value)}
                                error={errors.notes}
                                wrapperClassName="md:col-span-2"
                            />
                            <div className="md:col-span-2">
                                <Button type="submit" loading={processing}>Save Student Profile</Button>
                            </div>
                        </form>
                    </CardBody>
                </Card>
            </div>
        </InstructorLayout>
    );
}
