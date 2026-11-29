import { Head, Link } from '@inertiajs/react';
import StudentLayout from '../../../Layouts/StudentLayout';
import PageHeader from '../../../Layouts/PageHeader';
import { Badge, Button, Card, CardBody, CardHeader, Table } from '../../../Components/UI';

export default function StudentCourseShow({ enrollment, progress }) {
    const columns = [
        { key: 'name', label: 'Training Component' },
        {
            key: 'is_applicable',
            label: 'Applicability',
            render: (c) => (
                <Badge variant={c.is_applicable ? 'success' : 'neutral'}>
                    {c.is_applicable ? 'Applicable' : 'Not Applicable'}
                </Badge>
            ),
        },
        {
            key: 'sessions',
            label: 'Sessions',
            align: 'right',
            render: (c) => (c.is_applicable ? `${c.completed_sessions} / ${c.required_sessions}` : '—'),
        },
        {
            key: 'minutes',
            label: 'Actual Duration',
            align: 'right',
            render: (c) => (c.is_applicable ? `${c.completed_minutes} / ${c.required_minutes}m` : '—'),
        },
    ];

    return (
        <StudentLayout
            activeKey="course"
            breadcrumbs={[
                { label: 'My Courses', href: '/student/courses' },
                { label: enrollment.registration_number },
            ]}
        >
            <Head title={`Course ${enrollment.registration_number}`} />
            <PageHeader
                title={enrollment.course_name}
                subtitle={`Registration: ${enrollment.registration_number}`}
                actions={
                    <Link href="/student/courses">
                        <Button variant="outline" size="sm">Back to My Courses</Button>
                    </Link>
                }
            />

            <div className="space-y-6">
                <Card>
                    <CardHeader title="Enrollment & Validity Summary" action={<Badge variant="info">{enrollment.status_label}</Badge>} />
                    <CardBody className="grid grid-cols-1 gap-4 text-sm sm:grid-cols-3">
                        <div>
                            <span className="block text-xs text-[var(--color-ink-muted)]">Snapshotted Fee</span>
                            <span className="font-medium tabular-nums">₹{enrollment.fee_snapshot}</span>
                        </div>
                        <div>
                            <span className="block text-xs text-[var(--color-ink-muted)]">Commencement Date</span>
                            <span className="tabular-nums">{enrollment.commencement_date || 'Starts on first verified attended lesson'}</span>
                        </div>
                        <div>
                            <span className="block text-xs text-[var(--color-ink-muted)]">Expiry Date</span>
                            <span className="tabular-nums">{enrollment.expiry_date || `${enrollment.validity_days} calendar days`}</span>
                        </div>
                    </CardBody>
                </Card>

                <Card>
                    <CardHeader title="Verified Training Progress" />
                    <Table columns={columns} rows={progress?.components || enrollment.components} caption="Course requirements" />
                </Card>
            </div>
        </StudentLayout>
    );
}
