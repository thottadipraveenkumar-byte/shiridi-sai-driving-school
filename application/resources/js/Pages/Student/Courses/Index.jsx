import { Head, Link } from '@inertiajs/react';
import StudentLayout from '../../../Layouts/StudentLayout';
import PageHeader from '../../../Layouts/PageHeader';
import { Badge, Button, Card, CardBody, CardHeader, EmptyState } from '../../../Components/UI';

const STATUS_BADGE = {
    pending_commencement: 'warning',
    active: 'info',
    expired_incomplete: 'danger',
    completed: 'success',
    cancelled: 'neutral',
};

export default function StudentCoursesIndex({ enrollments }) {
    return (
        <StudentLayout activeKey="course" breadcrumbs={[{ label: 'My Course & Validity' }]}>
            <Head title="My Course & Validity" />
            <PageHeader
                title="My Course Enrollments"
                subtitle="Your historical and active driving school enrollments, requirements, and validity dates."
            />

            {!enrollments.length ? (
                <Card>
                    <EmptyState
                        title="No course enrollments yet"
                        description="Once you are enrolled by the driving school, your course details and validity will appear here."
                    />
                </Card>
            ) : (
                <div className="space-y-4">
                    {enrollments.map((e) => (
                        <Card key={e.id}>
                            <CardHeader
                                title={`${e.course_name} (${e.registration_number})`}
                                description={`${e.category} • ${e.transmission_type}`}
                                action={
                                    <div className="flex items-center gap-2">
                                        <Badge variant={STATUS_BADGE[e.status] || 'neutral'} dot>
                                            {e.status_label}
                                        </Badge>
                                        <Link href={`/student/courses/${e.id}`}>
                                            <Button variant="outline" size="sm">View Details</Button>
                                        </Link>
                                    </div>
                                }
                            />
                            <CardBody className="grid grid-cols-1 gap-4 text-sm sm:grid-cols-4">
                                <div>
                                    <span className="block text-xs text-[var(--color-ink-muted)]">Course Fee</span>
                                    <span className="font-medium tabular-nums">₹{e.fee_snapshot}</span>
                                </div>
                                <div>
                                    <span className="block text-xs text-[var(--color-ink-muted)]">Simulator</span>
                                    <span className="font-medium">{e.simulator_included ? 'Included' : 'Not Applicable'}</span>
                                </div>
                                <div>
                                    <span className="block text-xs text-[var(--color-ink-muted)]">Commencement</span>
                                    <span className="tabular-nums">{e.commencement_date || 'Pending 1st lesson'}</span>
                                </div>
                                <div>
                                    <span className="block text-xs text-[var(--color-ink-muted)]">Validity Expiry</span>
                                    <span className="tabular-nums">{e.expiry_date || `${e.validity_days} days from start`}</span>
                                </div>
                            </CardBody>
                        </Card>
                    ))}
                </div>
            )}
        </StudentLayout>
    );
}
