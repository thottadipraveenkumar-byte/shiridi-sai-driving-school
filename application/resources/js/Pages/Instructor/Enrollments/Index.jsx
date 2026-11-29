import { useState } from 'react';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import InstructorLayout from '../../../Layouts/InstructorLayout';
import PageHeader from '../../../Layouts/PageHeader';
import {
    Alert,
    Badge,
    Button,
    Card,
    Checkbox,
    Dialog,
    Select,
    Table,
    Textarea,
} from '../../../Components/UI';

const STATUS_BADGE = {
    pending_commencement: 'warning',
    active: 'info',
    expired_incomplete: 'danger',
    completed: 'success',
    cancelled: 'neutral',
};

export default function InstructorEnrollmentsIndex({ enrollments, students, courses }) {
    const { flash } = usePage().props;
    const [open, setOpen] = useState(false);

    const form = useForm({
        student_profile_id: students[0]?.id || '',
        course_id: courses[0]?.id || '',
        simulator_included: Boolean(courses[0]?.simulator_supported),
        notes: '',
    });

    const selectedCourse = courses.find((c) => Number(c.id) === Number(form.data.course_id));

    const handleCourseChange = (courseId) => {
        const c = courses.find((item) => Number(item.id) === Number(courseId));
        form.setData({
            ...form.data,
            course_id: courseId,
            simulator_included: Boolean(c?.simulator_supported),
        });
    };

    const columns = [
        { key: 'registration_number', label: 'Reg. No', numeric: true },
        { key: 'student_name', label: 'Student' },
        { key: 'course_name', label: 'Course Snapshot' },
        { key: 'fee_snapshot', label: 'Fee', align: 'right', render: (e) => `₹${e.fee_snapshot}` },
        {
            key: 'simulator_included',
            label: 'Simulator',
            render: (e) => (
                <Badge variant={e.simulator_included ? 'info' : 'neutral'}>
                    {e.simulator_included ? 'Yes' : 'N/A'}
                </Badge>
            ),
        },
        {
            key: 'status',
            label: 'Status',
            render: (e) => (
                <Badge variant={STATUS_BADGE[e.status] || 'neutral'} dot>
                    {e.status_label}
                </Badge>
            ),
        },
        {
            key: 'actions',
            label: 'Details',
            align: 'right',
            render: (e) => (
                <Link href={`/instructor/enrollments/${e.id}`}>
                    <Button variant="outline" size="sm">View</Button>
                </Link>
            ),
        },
    ];

    return (
        <InstructorLayout
            activeKey="enrollments"
            breadcrumbs={[{ label: 'Instructor', href: '/instructor/dashboard' }, { label: 'Enrollments' }]}
        >
            <Head title="Course Enrollments" />
            <PageHeader
                title="Course Enrollments"
                subtitle="Enroll students into active courses and capture simulator applicability."
                actions={
                    <Button size="sm" onClick={() => setOpen(true)} disabled={!students.length || !courses.length}>
                        <Plus className="h-4 w-4" aria-hidden="true" />
                        New Enrollment
                    </Button>
                }
            />

            {flash?.success && <Alert variant="success" className="mb-4">{flash.success}</Alert>}

            <Card>
                <Table columns={columns} rows={enrollments} caption="Course enrollments" />
            </Card>

            <Dialog
                open={open}
                onClose={() => setOpen(false)}
                title="Create Course Enrollment"
                description="Generates a unique registration number and snapshots the course configuration."
                footer={
                    <>
                        <Button variant="outline" size="sm" onClick={() => setOpen(false)}>Cancel</Button>
                        <Button
                            size="sm"
                            loading={form.processing}
                            onClick={() =>
                                form.post('/instructor/enrollments', {
                                    onSuccess: () => setOpen(false),
                                })
                            }
                        >
                            Create Enrollment
                        </Button>
                    </>
                }
            >
                <div className="space-y-4">
                    <Select
                        label="Student"
                        required
                        value={form.data.student_profile_id}
                        onChange={(e) => form.setData('student_profile_id', e.target.value)}
                        error={form.errors.student_profile_id}
                        options={students.map((s) => ({ value: s.id, label: `${s.full_name} (${s.phone || 'No phone'})` }))}
                    />
                    <Select
                        label="Active Course"
                        required
                        value={form.data.course_id}
                        onChange={(e) => handleCourseChange(e.target.value)}
                        error={form.errors.course_id}
                        options={courses.map((c) => ({
                            value: c.id,
                            label: `${c.code} — ${c.name} (₹${c.base_fee})`,
                        }))}
                    />
                    <Checkbox
                        label="Include Simulator Training"
                        description={
                            selectedCourse?.simulator_supported
                                ? 'Uncheck to mark simulator as Not Applicable.'
                                : 'Selected course does not support simulator training.'
                        }
                        disabled={!selectedCourse?.simulator_supported}
                        checked={form.data.simulator_included}
                        onChange={(e) => form.setData('simulator_included', e.target.checked)}
                        error={form.errors.simulator_included}
                    />
                    <Textarea
                        label="Notes"
                        rows={2}
                        value={form.data.notes}
                        onChange={(e) => form.setData('notes', e.target.value)}
                    />
                </div>
            </Dialog>
        </InstructorLayout>
    );
}
