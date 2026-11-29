import { useState } from 'react';
import { Head, useForm, usePage } from '@inertiajs/react';
import AdminLayout from '../../Layouts/AdminLayout';
import InstructorLayout from '../../Layouts/InstructorLayout';
import PageHeader from '../../Layouts/PageHeader';
import {
    Alert,
    Badge,
    Button,
    Card,
    Dialog,
    Input,
    Select,
    Table,
    Tabs,
    Textarea,
} from '../../Components/UI';

const ATT_BADGE = {
    attended: 'success',
    partial: 'warning',
    absent: 'danger',
    cancelled: 'neutral',
};

export default function AttendanceIndex({ portalRole, sessions, corrections }) {
    const { flash } = usePage().props;
    const Layout = portalRole === 'admin' ? AdminLayout : InstructorLayout;
    const basePath = portalRole === 'admin' ? '/admin' : '/instructor';

    const [recordTarget, setRecordTarget] = useState(null);
    const [correctTarget, setCorrectTarget] = useState(null);

    const recordForm = useForm({
        status: 'attended',
        actual_duration_minutes: 45,
        remarks: '',
    });

    const correctForm = useForm({
        status: 'attended',
        actual_duration_minutes: 45,
        reason: '',
    });

    const openRecord = (s) => {
        setRecordTarget(s);
        recordForm.setData({
            status: 'attended',
            actual_duration_minutes: s.scheduled_duration_minutes,
            remarks: '',
        });
        recordForm.clearErrors();
    };

    const openCorrect = (s) => {
        setCorrectTarget(s);
        correctForm.setData({
            status: s.attendance.status,
            actual_duration_minutes: s.attendance.actual_duration_minutes,
            reason: '',
        });
        correctForm.clearErrors();
    };

    const sessionColumns = [
        { key: 'registration_number', label: 'Reg. No', numeric: true },
        { key: 'student_name', label: 'Student' },
        { key: 'component_name', label: 'Component' },
        {
            key: 'slot',
            label: 'Date & Time (IST)',
            numeric: true,
            render: (s) => `${s.session_date} ${s.time_slot}`,
        },
        {
            key: 'attendance',
            label: 'Attendance',
            render: (s) =>
                s.attendance ? (
                    <Badge variant={ATT_BADGE[s.attendance.status] || 'neutral'} dot>
                        {s.attendance.status_label} ({s.attendance.actual_duration_minutes}m)
                    </Badge>
                ) : (
                    <Badge variant="neutral">Pending</Badge>
                ),
        },
        {
            key: 'actions',
            label: 'Actions',
            align: 'right',
            render: (s) =>
                s.attendance ? (
                    <Button variant="outline" size="sm" onClick={() => openCorrect(s)}>
                        Correct
                    </Button>
                ) : (
                    <Button size="sm" onClick={() => openRecord(s)}>
                        Record
                    </Button>
                ),
        },
    ];

    const correctionColumns = [
        { key: 'created_at', label: 'Timestamp (IST)', numeric: true },
        { key: 'registration_number', label: 'Reg. No', numeric: true },
        {
            key: 'change',
            label: 'Change',
            render: (c) =>
                `${c.previous_status} (${c.previous_duration_minutes}m) → ${c.new_status} (${c.new_duration_minutes}m)`,
        },
        { key: 'reason', label: 'Reason' },
        { key: 'corrected_by', label: 'Corrected By' },
    ];

    return (
        <Layout
            activeKey="attendance"
            breadcrumbs={[
                { label: portalRole === 'admin' ? 'Admin' : 'Instructor', href: `${basePath}/dashboard` },
                { label: 'Attendance & Corrections' },
            ]}
        >
            <Head title="Attendance & Corrections" />
            <PageHeader
                title="Session Attendance & Corrections"
                subtitle="Record actual training durations on published sessions. First verified attended lesson commences 30-day validity."
            />

            {flash?.success && <Alert variant="success" className="mb-4">{flash.success}</Alert>}

            <Tabs
                tabs={[
                    {
                        id: 'sessions',
                        label: 'Published Sessions',
                        badge: sessions.length,
                        content: (
                            <Card>
                                <Table
                                    columns={sessionColumns}
                                    rows={sessions}
                                    emptyTitle="No published sessions"
                                    emptyDescription="Publish training sessions in Scheduling before recording attendance."
                                    caption="Published sessions for attendance"
                                />
                            </Card>
                        ),
                    },
                    {
                        id: 'corrections',
                        label: 'Correction History (Append-Only)',
                        badge: corrections.length,
                        content: (
                            <Card>
                                <Table
                                    columns={correctionColumns}
                                    rows={corrections}
                                    emptyTitle="No attendance corrections recorded"
                                    emptyDescription="All attendance corrections and reasons appear here."
                                    caption="Attendance correction history"
                                />
                            </Card>
                        ),
                    },
                ]}
            />

            <Dialog
                open={Boolean(recordTarget)}
                onClose={() => setRecordTarget(null)}
                title={`Record Attendance — ${recordTarget?.registration_number}`}
                description={`${recordTarget?.student_name} • ${recordTarget?.component_name} (${recordTarget?.session_date})`}
                footer={
                    <>
                        <Button variant="outline" size="sm" onClick={() => setRecordTarget(null)}>Cancel</Button>
                        <Button
                            size="sm"
                            loading={recordForm.processing}
                            onClick={() =>
                                recordForm.post(`${basePath}/attendance/${recordTarget.id}`, {
                                    onSuccess: () => setRecordTarget(null),
                                })
                            }
                        >
                            Save Attendance
                        </Button>
                    </>
                }
            >
                <div className="space-y-4">
                    <Select
                        label="Attendance Status"
                        required
                        value={recordForm.data.status}
                        onChange={(e) => {
                            const nextStatus = e.target.value;
                            recordForm.setData({
                                ...recordForm.data,
                                status: nextStatus,
                                actual_duration_minutes:
                                    nextStatus === 'absent' || nextStatus === 'cancelled'
                                        ? 0
                                        : recordTarget?.scheduled_duration_minutes || 45,
                            });
                        }}
                        error={recordForm.errors.status}
                        options={[
                            { value: 'attended', label: 'Attended (Counts session + duration)' },
                            { value: 'partial', label: 'Attended Partial (Counts duration only)' },
                            { value: 'absent', label: 'Absent (0 min, never counts)' },
                            { value: 'cancelled', label: 'Cancelled (0 min, never counts)' },
                        ]}
                    />
                    <Input
                        label="Actual Training Duration (Minutes)"
                        type="number"
                        required
                        disabled={recordForm.data.status === 'absent' || recordForm.data.status === 'cancelled'}
                        value={recordForm.data.actual_duration_minutes}
                        onChange={(e) => recordForm.setData('actual_duration_minutes', Number(e.target.value))}
                        error={recordForm.errors.actual_duration_minutes}
                    />
                    <Textarea
                        label="Remarks"
                        rows={2}
                        value={recordForm.data.remarks}
                        onChange={(e) => recordForm.setData('remarks', e.target.value)}
                    />
                </div>
            </Dialog>

            <Dialog
                open={Boolean(correctTarget)}
                onClose={() => setCorrectTarget(null)}
                title={`Correct Attendance — ${correctTarget?.registration_number}`}
                description="All corrections are appended to the immutable correction log."
                footer={
                    <>
                        <Button variant="outline" size="sm" onClick={() => setCorrectTarget(null)}>Cancel</Button>
                        <Button
                            size="sm"
                            loading={correctForm.processing}
                            onClick={() =>
                                correctForm.patch(`${basePath}/attendance/${correctTarget.attendance.id}/correct`, {
                                    onSuccess: () => setCorrectTarget(null),
                                })
                            }
                        >
                            Save Correction
                        </Button>
                    </>
                }
            >
                <div className="space-y-4">
                    <Select
                        label="Corrected Status"
                        required
                        value={correctForm.data.status}
                        onChange={(e) => {
                            const nextStatus = e.target.value;
                            correctForm.setData({
                                ...correctForm.data,
                                status: nextStatus,
                                actual_duration_minutes:
                                    nextStatus === 'absent' || nextStatus === 'cancelled'
                                        ? 0
                                        : correctForm.data.actual_duration_minutes || 45,
                            });
                        }}
                        error={correctForm.errors.status}
                        options={[
                            { value: 'attended', label: 'Attended' },
                            { value: 'partial', label: 'Attended (Partial)' },
                            { value: 'absent', label: 'Absent' },
                            { value: 'cancelled', label: 'Cancelled' },
                        ]}
                    />
                    <Input
                        label="Corrected Actual Duration (Minutes)"
                        type="number"
                        required
                        disabled={correctForm.data.status === 'absent' || correctForm.data.status === 'cancelled'}
                        value={correctForm.data.actual_duration_minutes}
                        onChange={(e) => correctForm.setData('actual_duration_minutes', Number(e.target.value))}
                        error={correctForm.errors.actual_duration_minutes}
                    />
                    <Input
                        label="Correction Reason"
                        required
                        value={correctForm.data.reason}
                        onChange={(e) => correctForm.setData('reason', e.target.value)}
                        error={correctForm.errors.reason}
                        placeholder="Mandatory reason for audit log…"
                    />
                </div>
            </Dialog>
        </Layout>
    );
}
