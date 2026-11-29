import { useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import AdminLayout from '../../../Layouts/AdminLayout';
import PageHeader from '../../../Layouts/PageHeader';
import { Alert, Badge, Button, Card, CardBody, CardHeader, Dialog, Input, Table } from '../../../Components/UI';

export default function AdminEnrollmentShow({ enrollment, progress }) {
    const { flash } = usePage().props;
    const [cancelOpen, setCancelOpen] = useState(false);
    const cancelForm = useForm({ reason: '' });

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
        {
            key: 'met',
            label: 'Requirement',
            render: (c) =>
                !c.is_applicable ? (
                    <Badge variant="neutral">Excluded</Badge>
                ) : (
                    <Badge variant={c.met ? 'success' : 'warning'}>{c.met ? 'Met' : 'In Progress'}</Badge>
                ),
        },
    ];

    return (
        <AdminLayout
            activeKey="enrollments"
            breadcrumbs={[
                { label: 'Admin', href: '/admin/dashboard' },
                { label: 'Enrollments', href: '/admin/enrollments' },
                { label: enrollment.registration_number },
            ]}
        >
            <Head title={`Enrollment ${enrollment.registration_number}`} />
            <PageHeader
                title={enrollment.registration_number}
                subtitle={`${enrollment.student_name} — ${enrollment.course_name_snapshot}`}
                actions={
                    <div className="flex gap-2">
                        <Link href="/admin/enrollments">
                            <Button variant="outline" size="sm">Back</Button>
                        </Link>
                        {progress?.all_requirements_met && enrollment.status === 'active' && (
                            <Button size="sm" onClick={() => router.post(`/admin/enrollments/${enrollment.id}/complete`)}>
                                Validate Completion
                            </Button>
                        )}
                        {enrollment.status !== 'cancelled' && enrollment.status !== 'completed' && (
                            <Button variant="danger" size="sm" onClick={() => setCancelOpen(true)}>
                                Cancel Enrollment
                            </Button>
                        )}
                    </div>
                }
            />

            {flash?.success && <Alert variant="success" className="mb-4">{flash.success}</Alert>}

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
                        <CardHeader title="Course Validity (30 Calendar Days)" />
                        <CardBody className="space-y-2.5 text-sm">
                            <div className="flex justify-between"><span className="text-[var(--color-ink-secondary)]">Validity Window</span><span className="tabular-nums">{enrollment.validity_days_snapshot} calendar days</span></div>
                            <div className="flex justify-between"><span className="text-[var(--color-ink-secondary)]">Commencement Date</span><span>{enrollment.commencement_date || 'Starts on first verified attended lesson'}</span></div>
                            <div className="flex justify-between"><span className="text-[var(--color-ink-secondary)]">Calculated Expiry</span><span>{enrollment.expiry_date || 'Pending commencement'}</span></div>
                        </CardBody>
                    </Card>
                </div>

                <Card>
                    <CardHeader title="Verified Component Progress" description="Based strictly on verified attended training and actual durations." />
                    <Table columns={componentColumns} rows={progress?.components || enrollment.components} caption="Enrollment requirements" />
                </Card>
            </div>

            <Dialog
                open={cancelOpen}
                onClose={() => setCancelOpen(false)}
                title="Cancel Enrollment"
                description="Cancellation preserves the historical record and logs an audit entry."
                footer={
                    <>
                        <Button variant="outline" size="sm" onClick={() => setCancelOpen(false)}>Keep</Button>
                        <Button
                            variant="danger"
                            size="sm"
                            loading={cancelForm.processing}
                            onClick={() =>
                                cancelForm.patch(`/admin/enrollments/${enrollment.id}/cancel`, {
                                    onSuccess: () => setCancelOpen(false),
                                })
                            }
                        >
                            Confirm Cancellation
                        </Button>
                    </>
                }
            >
                <Input
                    label="Audit Reason"
                    required
                    value={cancelForm.data.reason}
                    onChange={(e) => cancelForm.setData('reason', e.target.value)}
                    error={cancelForm.errors.reason}
                />
            </Dialog>
        </AdminLayout>
    );
}
