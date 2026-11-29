import { useState } from 'react';
import { Head, useForm, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import InstructorLayout from '../../../Layouts/InstructorLayout';
import PageHeader from '../../../Layouts/PageHeader';
import {
    Alert,
    Badge,
    Button,
    Card,
    Dialog,
    Select,
    Table,
    Tabs,
    Textarea,
} from '../../../Components/UI';

export default function InstructorLearningIndex({ lessons, students, recommendations, recentAttempts }) {
    const { flash } = usePage().props;
    const [open, setOpen] = useState(false);

    const form = useForm({
        student_profile_id: students[0]?.id || '',
        learning_lesson_id: lessons[0]?.id || '',
        note: '',
    });

    return (
        <InstructorLayout
            activeKey="learning"
            breadcrumbs={[{ label: 'Instructor', href: '/instructor/dashboard' }, { label: 'Learning Centre' }]}
        >
            <Head title="Learning Centre" />
            <PageHeader
                title="Learning Centre & Recommendations"
                subtitle="Recommend road-safety lessons to students and monitor practice test progress (informational only)."
                actions={
                    <Button size="sm" onClick={() => setOpen(true)} disabled={!students.length || !lessons.length}>
                        <Plus className="h-4 w-4" aria-hidden="true" />
                        Recommend Lesson
                    </Button>
                }
            />

            {flash?.success && <Alert variant="success" className="mb-4">{flash.success}</Alert>}

            <Tabs
                tabs={[
                    {
                        id: 'recs',
                        label: 'Lesson Recommendations',
                        badge: recommendations.length,
                        content: (
                            <Card>
                                <Table
                                    columns={[
                                        { key: 'student_name', label: 'Student' },
                                        { key: 'lesson_title', label: 'Recommended Lesson' },
                                        { key: 'note', label: 'Note', render: (r) => r.note || '—' },
                                        { key: 'created_at', label: 'Date', numeric: true },
                                    ]}
                                    rows={recommendations}
                                    emptyTitle="No recommendations yet"
                                    caption="Lesson recommendations"
                                />
                            </Card>
                        ),
                    },
                    {
                        id: 'attempts',
                        label: 'Student Practice Test Results',
                        badge: recentAttempts.length,
                        content: (
                            <Card>
                                <Table
                                    columns={[
                                        { key: 'student_name', label: 'Student' },
                                        { key: 'quiz_title', label: 'Practice Test' },
                                        { key: 'attempt_number', label: 'Attempt', align: 'right' },
                                        { key: 'score_percent', label: 'Score', align: 'right', render: (a) => `${a.score_percent}%` },
                                        { key: 'passed', label: 'Result', render: (a) => <Badge variant={a.passed ? 'success' : 'danger'}>{a.passed ? 'Passed' : 'Needs Review'}</Badge> },
                                        { key: 'submitted_at', label: 'Submitted', numeric: true },
                                    ]}
                                    rows={recentAttempts}
                                    emptyTitle="No test attempts yet"
                                    caption="Practice test attempts"
                                />
                            </Card>
                        ),
                    },
                ]}
            />

            <Dialog
                open={open}
                onClose={() => setOpen(false)}
                title="Recommend Lesson"
                description="Recommendations help students study; they do not enroll or schedule formal training."
                footer={
                    <>
                        <Button variant="outline" size="sm" onClick={() => setOpen(false)}>Cancel</Button>
                        <Button size="sm" loading={form.processing} onClick={() => form.post('/instructor/learning/recommend', { onSuccess: () => setOpen(false) })}>
                            Send Recommendation
                        </Button>
                    </>
                }
            >
                <div className="space-y-4">
                    <Select label="Student" required value={form.data.student_profile_id} onChange={(e) => form.setData('student_profile_id', e.target.value)} options={students.map((s) => ({ value: s.id, label: s.full_name }))} />
                    <Select label="Lesson" required value={form.data.learning_lesson_id} onChange={(e) => form.setData('learning_lesson_id', e.target.value)} options={lessons.map((l) => ({ value: l.id, label: `${l.category_name} — ${l.title}` }))} />
                    <Textarea label="Instructor Note" rows={2} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
                </div>
            </Dialog>
        </InstructorLayout>
    );
}
