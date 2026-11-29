import { useState } from 'react';
import { Head, useForm, usePage } from '@inertiajs/react';
import StudentLayout from '../../../Layouts/StudentLayout';
import PageHeader from '../../../Layouts/PageHeader';
import {
    Alert,
    Badge,
    Button,
    Card,
    CardHeader,
    Dialog,
    Input,
    Table,
    Textarea,
} from '../../../Components/UI';

const SESSION_BADGE = {
    published: 'success',
    cancelled: 'danger',
    rescheduled: 'neutral',
};

const REQ_BADGE = {
    pending: 'warning',
    approved: 'success',
    rejected: 'danger',
};

export default function StudentScheduleIndex({ sessions, rescheduleRequests }) {
    const { flash } = usePage().props;
    const [targetSession, setTargetSession] = useState(null);

    const form = useForm({
        requested_date: '',
        requested_start_time: '10:00',
        requested_end_time: '10:45',
        reason: '',
    });

    const columns = [
        { key: 'registration_number', label: 'Reg. No', numeric: true },
        { key: 'component_name', label: 'Component' },
        { key: 'instructor_name', label: 'Instructor' },
        { key: 'vehicle_label', label: 'Vehicle', numeric: true },
        {
            key: 'slot',
            label: 'Date & Time (IST)',
            numeric: true,
            render: (s) => `${s.session_date} ${s.start_time}–${s.end_time}`,
        },
        {
            key: 'status',
            label: 'Status',
            render: (s) => (
                <Badge variant={SESSION_BADGE[s.status] || 'neutral'} dot>
                    {s.status_label}
                </Badge>
            ),
        },
        {
            key: 'actions',
            label: 'Reschedule',
            align: 'right',
            render: (s) =>
                s.status === 'published' ? (
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => {
                            setTargetSession(s);
                            form.reset();
                            form.clearErrors();
                        }}
                    >
                        Request Reschedule
                    </Button>
                ) : (
                    <span className="text-xs text-[var(--color-ink-muted)]">—</span>
                ),
        },
    ];

    const reqColumns = [
        { key: 'requested_date', label: 'Preferred Date', numeric: true },
        { key: 'requested_time', label: 'Preferred Time', numeric: true },
        { key: 'reason', label: 'Reason' },
        {
            key: 'status',
            label: 'Status',
            render: (r) => (
                <Badge variant={REQ_BADGE[r.status] || 'neutral'} dot>
                    {r.status_label}
                </Badge>
            ),
        },
        { key: 'review_notes', label: 'Instructor Notes', render: (r) => r.review_notes || '—' },
    ];

    return (
        <StudentLayout activeKey="schedule" breadcrumbs={[{ label: 'Training Schedule' }]}>
            <Head title="Training Schedule" />
            <PageHeader
                title="My Training Schedule"
                subtitle="Published appointments in Asia/Kolkata timezone. Rescheduling never extends course validity."
            />

            {flash?.success && <Alert variant="success" className="mb-4">{flash.success}</Alert>}

            <div className="space-y-6">
                <Card>
                    <CardHeader title="Published Appointments" />
                    <Table
                        columns={columns}
                        rows={sessions}
                        emptyTitle="No published appointments yet"
                        emptyDescription="Published sessions from your instructor will appear here."
                        caption="Published training schedule"
                    />
                </Card>

                <Card>
                    <CardHeader title="My Reschedule Requests" />
                    <Table
                        columns={reqColumns}
                        rows={rescheduleRequests}
                        emptyTitle="No reschedule requests"
                        emptyDescription="You can request a reschedule on any published appointment."
                        caption="Reschedule requests"
                    />
                </Card>
            </div>

            <Dialog
                open={Boolean(targetSession)}
                onClose={() => setTargetSession(null)}
                title="Request Reschedule"
                description="Your instructor will review your preferred slot. Rescheduling does not extend course validity."
                footer={
                    <>
                        <Button variant="outline" size="sm" onClick={() => setTargetSession(null)}>Cancel</Button>
                        <Button
                            size="sm"
                            loading={form.processing}
                            onClick={() =>
                                form.post(`/student/schedule/${targetSession.id}/reschedule`, {
                                    onSuccess: () => setTargetSession(null),
                                })
                            }
                        >
                            Submit Request
                        </Button>
                    </>
                }
            >
                <div className="space-y-4">
                    <Input
                        label="Preferred Date (IST)"
                        type="date"
                        required
                        value={form.data.requested_date}
                        onChange={(e) => form.setData('requested_date', e.target.value)}
                        error={form.errors.requested_date}
                    />
                    <div className="grid grid-cols-2 gap-3">
                        <Input
                            label="Preferred Start"
                            type="time"
                            required
                            value={form.data.requested_start_time}
                            onChange={(e) => form.setData('requested_start_time', e.target.value)}
                            error={form.errors.requested_start_time}
                        />
                        <Input
                            label="Preferred End"
                            type="time"
                            required
                            value={form.data.requested_end_time}
                            onChange={(e) => form.setData('requested_end_time', e.target.value)}
                            error={form.errors.requested_end_time}
                        />
                    </div>
                    <Textarea
                        label="Reason"
                        required
                        rows={3}
                        value={form.data.reason}
                        onChange={(e) => form.setData('reason', e.target.value)}
                        error={form.errors.reason}
                    />
                </div>
            </Dialog>
        </StudentLayout>
    );
}
