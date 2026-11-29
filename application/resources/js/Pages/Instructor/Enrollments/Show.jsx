import { Head, Link } from '@inertiajs/react';
import InstructorLayout from '../../../Layouts/InstructorLayout';
import PageHeader from '../../../Layouts/PageHeader';
import { Badge, Button, Card, CardBody, CardHeader, Table } from '../../../Components/UI';

export default function InstructorEnrollmentShow({ enrollment }) {
    const componentColumns = [
        { key: 'name', label: 'Component' },
        { key: 'component_type', label: 'Type' },
        {
            key: 'is_applicable',
            label: 'Applicability',
            render: (c) => (
                <Badge variant={c.is_applicable ? 'success' : 'neutral'}>
                    {c.is_applicable ? 'Applicable' : 'Not Applicable'}
                </Badge>
            ),
        },
        { key: 'required_sessions', label: 'Req. Sessions', align: 'right' },
        { key: 'required_minutes', label: 'Req. Minutes', align: 'right' },
    ];

    return (
        <InstructorLayout
            activeKey="enrollments"
            breadcrumbs={[
                { label: 'Instructor', href: '/instructor/dashboard' },
                { label: 'Enrollments', href: '/instructor/enrollments' },
                { label: enrollment.registration_number },
            ]}
        >
            <Head title={`Enrollment ${enrollment.registration_number}`} />
            <PageHeader
                title={enrollment.registration_number}
                subtitle={`${enrollment.student_name} — ${enrollment.course_name_snapshot}`}
                actions={
                    <Link href="/instructor/enrollments">
                        <Button variant="outline" size="sm">Back</Button>
                    </Link>
                }
            />

            <div className="space-y-6">
                <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    <Card>
                        <CardHeader title="Enrollment Snapshot" action={<Badge variant="info">{enrollment.status_label}</Badge>} />
                        <CardBody className="space-y-2.5 text-sm">
                            <div className="flex justify-between"><span className="text-[var(--color-ink-secondary)]">Course</span><span className="font-medium">{enrollment.course_code_snapshot} — {enrollment.course_name_snapshot}</span></div>
                            <div className="flex justify-between"><span className="text-[var(--color-ink-secondary)]">Category / Transmission</span><span>{enrollment.category_snapshot} ({enrollment.transmission_type_snapshot})</span></div>
                            <div className="flex justify-between"><span className="text-[var(--color-ink-secondary)]">Snapshotted Fee</span><span className="tabular-nums font-medium">₹{enrollment.fee_snapshot}</span></div>
                            <div className="flex justify-between"><span className="text-[var(--color-ink-secondary)]">Simulator Included</span><span>{enrollment.simulator_included ? 'Yes' : 'No (Not Applicable)'}</span></div>
                            <div className="flex justify-between"><span className="text-[var(--color-ink-secondary)]">Enrolled At (IST)</span><span className="tabular-nums">{enrollment.enrolled_at}</span></div>
                        </CardBody>
                    </Card>

                    <Card>
                        <CardHeader title="Course Validity" />
                        <CardBody className="space-y-2.5 text-sm">
                            <div className="flex justify-between"><span className="text-[var(--color-ink-secondary)]">Validity Window</span><span className="tabular-nums">{enrollment.validity_days_snapshot} calendar days</span></div>
                            <div className="flex justify-between"><span className="text-[var(--color-ink-secondary)]">Commencement Date</span><span>{enrollment.commencement_date || 'Starts on first verified attended lesson'}</span></div>
                            <div className="flex justify-between"><span className="text-[var(--color-ink-secondary)]">Calculated Expiry</span><span>{enrollment.expiry_date || 'Pending commencement'}</span></div>
                        </CardBody>
                    </Card>
                </div>

                <Card>
                    <CardHeader title="Snapshotted Requirements" />
                    <Table columns={componentColumns} rows={enrollment.components} caption="Enrollment requirements" />
                </Card>
            </div>
        </InstructorLayout>
    );
}
