import { useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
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

const SESSION_BADGE = {
    proposed: 'warning',
    published: 'success',
    cancelled: 'danger',
    rescheduled: 'neutral',
};

const RESCHEDULE_BADGE = {
    pending: 'warning',
    approved: 'success',
    rejected: 'danger',
};

export default function SchedulingIndex({
    portalRole,
    sessions,
    reschedules,
    enrollments,
    instructors,
    vehicles,
}) {
    const { flash } = usePage().props;
    const Layout = portalRole === 'admin' ? AdminLayout : InstructorLayout;
    const basePath = portalRole === 'admin' ? '/admin' : '/instructor';

    const [proposeOpen, setProposeOpen] = useState(false);
    const [cancelTarget, setCancelTarget] = useState(null);
    const [rejectTarget, setRejectTarget] = useState(null);

    const firstEnrollment = enrollments[0];
    const form = useForm({
        course_enrollment_id: firstEnrollment?.id || '',
        enrollment_component_id: firstEnrollment?.components?.[0]?.id || '',
        instructor_profile_id: instructors[0]?.id || '',
        vehicle_id: vehicles[0]?.id || '',
        session_date: '',
        start_time: '09:00',
        end_time: '09:45',
        notes: '',
    });

    const cancelForm = useForm({ reason: '' });
    const rejectForm = useForm({ review_notes: '' });

    const activeEnrollment = enrollments.find((e) => Number(e.id) === Number(form.data.course_enrollment_id));

    const handleEnrollmentChange = (enrollmentId) => {
        const found = enrollments.find((e) => Number(e.id) === Number(enrollmentId));
        form.setData({
            ...form.data,
            course_enrollment_id: enrollmentId,
            enrollment_component_id: found?.components?.[0]?.id || '',
        });
    };

    const sessionColumns = [
        { key: 'registration_number', label: 'Reg. No', numeric: true },
        { key: 'student_name', label: 'Student' },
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
            label: 'Actions',
            align: 'right',
            render: (s) => (
                <div className="inline-flex gap-1.5">
                    {s.status === 'proposed' && (
                        <Button
                            size="sm"
                            onClick={() => router.patch(`${basePath}/scheduling/${s.id}/publish`)}
                        >
                            Publish
                        </Button>
                    )}
                    {(s.status === 'proposed' || s.status === 'published') && (
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => {
                                setCancelTarget(s);
                                cancelForm.reset();
                            }}
                        >
                            Cancel
                        </Button>
                    )}
                </div>
            ),
        },
    ];

    const rescheduleColumns = [
        { key: 'registration_number', label: 'Reg. No', numeric: true },
        { key: 'student_name', label: 'Student' },
        { key: 'current_slot', label: 'Original Slot', numeric: true },
        {
            key: 'requested',
            label: 'Preferred Slot',
            numeric: true,
            render: (r) => `${r.requested_date_label} ${r.requested_start_time}–${r.requested_end_time}`,
        },
        { key: 'reason', label: 'Reason' },
        {
            key: 'status',
            label: 'Status',
            render: (r) => (
                <Badge variant={RESCHEDULE_BADGE[r.status] || 'neutral'} dot>
                    {r.status_label}
                </Badge>
            ),
        },
        {
            key: 'actions',
            label: 'Review',
            align: 'right',
            render: (r) =>
                r.status === 'pending' ? (
                    <div className="inline-flex gap-1.5">
                        <Button
                            size="sm"
                            onClick={() => router.patch(`${basePath}/reschedules/${r.id}/approve`)}
                        >
                            Approve
                        </Button>
                        <Button
                            variant="danger"
                            size="sm"
                            onClick={() => {
                                setRejectTarget(r);
                                rejectForm.reset();
                            }}
                        >
                            Reject
                        </Button>
                    </div>
                ) : (
                    <span className="text-xs text-[var(--color-ink-muted)]">{r.review_notes || 'Reviewed'}</span>
                ),
        },
    ];

    return (
        <Layout
            activeKey={portalRole === 'admin' ? 'scheduling' : 'calendar'}
            breadcrumbs={[{ label: portalRole === 'admin' ? 'Admin' : 'Instructor', href: `${basePath}/dashboard` }, { label: 'Scheduling' }]}
        >
            <Head title="Training Schedule" />
            <PageHeader
                title="Training Schedule & Reschedule Review"
                subtitle="Propose sessions inside enrollment validity, prevent conflicts, and publish appointments to students."
                actions={
                    <Button size="sm" onClick={() => setProposeOpen(true)} disabled={!enrollments.length || !instructors.length}>
                        <Plus className="h-4 w-4" aria-hidden="true" />
                        Propose Session
                    </Button>
                }
            />

            {flash?.success && <Alert variant="success" className="mb-4">{flash.success}</Alert>}

            <Tabs
                tabs={[
                    {
                        id: 'sessions',
                        label: 'Training Sessions',
                        badge: sessions.length,
                        content: (
                            <Card>
                                <Table
                                    columns={sessionColumns}
                                    rows={sessions}
                                    emptyTitle="No training sessions scheduled"
                                    emptyDescription="Propose a session to validate instructor, vehicle, maintenance, and enrollment validity."
                                    caption="Training sessions"
                                />
                            </Card>
                        ),
                    },
                    {
                        id: 'reschedules',
                        label: 'Reschedule Requests',
                        badge: reschedules.filter((r) => r.status === 'pending').length,
                        content: (
                            <Card>
                                <Table
                                    columns={rescheduleColumns}
                                    rows={reschedules}
                                    emptyTitle="No reschedule requests"
                                    emptyDescription="Student reschedule requests will appear here for review."
                                    caption="Reschedule requests"
                                />
                            </Card>
                        ),
                    },
                ]}
            />

            {/* Propose Session Dialog */}
            <Dialog
                open={proposeOpen}
                onClose={() => setProposeOpen(false)}
                title="Propose Training Session"
                description="Validates instructor availability, vehicle status, maintenance blocks, and enrollment validity."
                footer={
                    <>
                        <Button variant="outline" size="sm" onClick={() => setProposeOpen(false)}>Cancel</Button>
                        <Button
                            size="sm"
                            loading={form.processing}
                            onClick={() =>
                                form.post(`${basePath}/scheduling/propose`, {
                                    onSuccess: () => setProposeOpen(false),
                                })
                            }
                        >
                            Propose Session
                        </Button>
                    </>
                }
            >
                <div className="space-y-4">
                    <Select
                        label="Enrollment"
                        required
                        value={form.data.course_enrollment_id}
                        onChange={(e) => handleEnrollmentChange(e.target.value)}
                        error={form.errors.course_enrollment_id}
                        options={enrollments.map((e) => ({ value: e.id, label: e.label }))}
                    />
                    <Select
                        label="Applicable Component"
                        required
                        value={form.data.enrollment_component_id}
                        onChange={(e) => form.setData('enrollment_component_id', e.target.value)}
                        error={form.errors.enrollment_component_id}
                        options={(activeEnrollment?.components || []).map((c) => ({ value: c.id, label: c.name }))}
                    />
                    <Select
                        label="Instructor"
                        required
                        value={form.data.instructor_profile_id}
                        onChange={(e) => form.setData('instructor_profile_id', e.target.value)}
                        error={form.errors.instructor_profile_id}
                        options={instructors.map((i) => ({ value: i.id, label: i.name }))}
                    />
                    <Select
                        label="Vehicle (Required for Practical)"
                        value={form.data.vehicle_id}
                        onChange={(e) => form.setData('vehicle_id', e.target.value)}
                        error={form.errors.vehicle_id}
                        options={[{ value: '', label: 'None / Not Applicable' }, ...vehicles.map((v) => ({ value: v.id, label: v.label }))]}
                    />
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <Input
                            label="Date (IST)"
                            type="date"
                            required
                            value={form.data.session_date}
                            onChange={(e) => form.setData('session_date', e.target.value)}
                            error={form.errors.session_date}
                        />
                        <Input
                            label="Start"
                            type="time"
                            required
                            value={form.data.start_time}
                            onChange={(e) => form.setData('start_time', e.target.value)}
                            error={form.errors.start_time}
                        />
                        <Input
                            label="End"
                            type="time"
                            required
                            value={form.data.end_time}
                            onChange={(e) => form.setData('end_time', e.target.value)}
                            error={form.errors.end_time}
                        />
                    </div>
                    <Textarea
                        label="Notes"
                        rows={2}
                        value={form.data.notes}
                        onChange={(e) => form.setData('notes', e.target.value)}
                    />
                </div>
            </Dialog>

            {/* Cancel Session Dialog */}
            <Dialog
                open={Boolean(cancelTarget)}
                onClose={() => setCancelTarget(null)}
                title="Cancel Training Session"
                footer={
                    <>
                        <Button variant="outline" size="sm" onClick={() => setCancelTarget(null)}>Keep</Button>
                        <Button
                            variant="danger"
                            size="sm"
                            loading={cancelForm.processing}
                            onClick={() =>
                                cancelForm.patch(`${basePath}/scheduling/${cancelTarget.id}/cancel`, {
                                    onSuccess: () => setCancelTarget(null),
                                })
                            }
                        >
                            Confirm Cancellation
                        </Button>
                    </>
                }
            >
                <Input
                    label="Cancellation Reason"
                    required
                    value={cancelForm.data.reason}
                    onChange={(e) => cancelForm.setData('reason', e.target.value)}
                    error={cancelForm.errors.reason}
                />
            </Dialog>

            {/* Reject Reschedule Dialog */}
            <Dialog
                open={Boolean(rejectTarget)}
                onClose={() => setRejectTarget(null)}
                title="Reject Reschedule Request"
                footer={
                    <>
                        <Button variant="outline" size="sm" onClick={() => setRejectTarget(null)}>Cancel</Button>
                        <Button
                            variant="danger"
                            size="sm"
                            loading={rejectForm.processing}
                            onClick={() =>
                                rejectForm.patch(`${basePath}/reschedules/${rejectTarget.id}/reject`, {
                                    onSuccess: () => setRejectTarget(null),
                                })
                            }
                        >
                            Reject Request
                        </Button>
                    </>
                }
            >
                <Input
                    label="Review Notes"
                    required
                    value={rejectForm.data.review_notes}
                    onChange={(e) => rejectForm.setData('review_notes', e.target.value)}
                    error={rejectForm.errors.review_notes}
                />
            </Dialog>
        </Layout>
    );
}
