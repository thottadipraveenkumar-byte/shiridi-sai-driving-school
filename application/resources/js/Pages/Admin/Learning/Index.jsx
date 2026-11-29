import { useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import AdminLayout from '../../../Layouts/AdminLayout';
import PageHeader from '../../../Layouts/PageHeader';
import {
    Alert,
    Badge,
    Button,
    Card,
    Checkbox,
    Dialog,
    Input,
    Select,
    Table,
    Tabs,
    Textarea,
} from '../../../Components/UI';

export default function AdminLearningIndex({ categories, lessons, quizSets }) {
    const { flash } = usePage().props;
    const [lessonOpen, setLessonOpen] = useState(false);
    const [editingLesson, setEditingLesson] = useState(null);
    const [catOpen, setCatOpen] = useState(false);
    const [quizOpen, setQuizOpen] = useState(false);
    const [questionQuiz, setQuestionQuiz] = useState(null);

    const catForm = useForm({ name: '', description: '', sort_order: 10 });
    const lessonForm = useForm({
        learning_category_id: categories[0]?.id || '',
        title: '',
        sub_group: '',
        summary: '',
        content_body: '',
        driving_response: '',
        image_url: '',
        video_url: '',
        sort_order: 1,
        is_published: true,
    });
    const quizForm = useForm({
        learning_category_id: categories.find((c) => c.slug === 'practice-tests')?.id || categories[0]?.id || '',
        title: '',
        description: '',
        question_count: 5,
        passing_score_percent: 70,
        max_attempts: 5,
        reattempt_cooldown_minutes: 0,
        randomize_questions: true,
        randomize_options: true,
        is_published: true,
    });
    const qForm = useForm({
        question_text: '',
        difficulty: 'medium',
        explanation: '',
        options: [
            { option_text: '' },
            { option_text: '' },
            { option_text: '' },
            { option_text: '' },
        ],
        correct_index: 0,
    });

    const openEditLesson = (l) => {
        setEditingLesson(l);
        lessonForm.setData({
            learning_category_id: l.learning_category_id,
            title: l.title,
            sub_group: l.sub_group || '',
            summary: l.summary || '',
            content_body: l.content_body || '',
            driving_response: l.driving_response || '',
            image_url: l.image_url || '',
            video_url: l.video_url || '',
            sort_order: l.sort_order,
            is_published: l.is_published,
        });
        setLessonOpen(true);
    };

    const submitLesson = () => {
        if (editingLesson) {
            lessonForm.put(`/admin/learning/lessons/${editingLesson.id}`, { onSuccess: () => setLessonOpen(false) });
        } else {
            lessonForm.post('/admin/learning/lessons', { onSuccess: () => setLessonOpen(false) });
        }
    };

    const lessonColumns = [
        { key: 'category_name', label: 'Category' },
        { key: 'title', label: 'Lesson Title' },
        { key: 'version', label: 'Ver', render: (l) => `v${l.version}` },
        {
            key: 'is_published',
            label: 'Status',
            render: (l) => (
                <Badge variant={l.is_published ? 'success' : 'neutral'} dot>
                    {l.is_published ? 'Published' : 'Draft'}
                </Badge>
            ),
        },
        {
            key: 'actions',
            label: 'Actions',
            align: 'right',
            render: (l) => (
                <div className="inline-flex gap-1.5">
                    <Button variant="outline" size="sm" onClick={() => openEditLesson(l)}>Edit</Button>
                    <Button variant="outline" size="sm" onClick={() => router.patch(`/admin/learning/lessons/${l.id}/publish`)}>
                        {l.is_published ? 'Unpublish' : 'Publish'}
                    </Button>
                </div>
            ),
        },
    ];

    const quizColumns = [
        { key: 'title', label: 'Practice Test' },
        { key: 'question_count', label: 'Draw / Bank', render: (q) => `${q.question_count} / ${q.total_bank_questions}` },
        { key: 'passing_score_percent', label: 'Pass %', align: 'right', render: (q) => `${q.passing_score_percent}%` },
        { key: 'max_attempts', label: 'Max Attempts', align: 'right', render: (q) => q.max_attempts ?? 'Unlimited' },
        {
            key: 'actions',
            label: 'Question Bank',
            align: 'right',
            render: (q) => (
                <Button variant="outline" size="sm" onClick={() => { setQuestionQuiz(q); qForm.reset(); }}>
                    + Add Question
                </Button>
            ),
        },
    ];

    return (
        <AdminLayout
            activeKey="learning"
            breadcrumbs={[{ label: 'Admin', href: '/admin/dashboard' }, { label: 'Learning Centre' }]}
        >
            <Head title="Learning Centre Management" />
            <PageHeader
                title="Learning Centre Management"
                subtitle="Manage educational categories, road-safety lessons, and randomized practice test banks."
                actions={
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" size="sm" onClick={() => setCatOpen(true)}>+ Category</Button>
                        <Button variant="outline" size="sm" onClick={() => setQuizOpen(true)}>+ Practice Test</Button>
                        <Button size="sm" onClick={() => { setEditingLesson(null); lessonForm.reset(); setLessonOpen(true); }}>
                            <Plus className="h-4 w-4" aria-hidden="true" />
                            New Lesson
                        </Button>
                    </div>
                }
            />

            {flash?.success && <Alert variant="success" className="mb-4">{flash.success}</Alert>}

            <Tabs
                tabs={[
                    { id: 'lessons', label: 'Lessons', badge: lessons.length, content: <Card><Table columns={lessonColumns} rows={lessons} caption="Learning lessons" /></Card> },
                    { id: 'quizzes', label: 'Practice Tests & Questions', badge: quizSets.length, content: <Card><Table columns={quizColumns} rows={quizSets} caption="Practice tests" /></Card> },
                    {
                        id: 'categories',
                        label: 'Categories',
                        badge: categories.length,
                        content: (
                            <Card>
                                <Table
                                    columns={[
                                        { key: 'sort_order', label: 'Order', numeric: true },
                                        { key: 'name', label: 'Category' },
                                        { key: 'description', label: 'Description' },
                                    ]}
                                    rows={categories}
                                    caption="Learning categories"
                                />
                            </Card>
                        ),
                    },
                ]}
            />

            {/* Category Dialog */}
            <Dialog open={catOpen} onClose={() => setCatOpen(false)} title="Create Category" footer={<><Button variant="outline" size="sm" onClick={() => setCatOpen(false)}>Cancel</Button><Button size="sm" loading={catForm.processing} onClick={() => catForm.post('/admin/learning/categories', { onSuccess: () => setCatOpen(false) })}>Save</Button></>}>
                <div className="space-y-4">
                    <Input label="Category Name" required value={catForm.data.name} onChange={(e) => catForm.setData('name', e.target.value)} error={catForm.errors.name} />
                    <Textarea label="Description" rows={2} value={catForm.data.description} onChange={(e) => catForm.setData('description', e.target.value)} />
                    <Input label="Sort Order" type="number" value={catForm.data.sort_order} onChange={(e) => catForm.setData('sort_order', Number(e.target.value))} />
                </div>
            </Dialog>

            {/* Lesson Dialog */}
            <Dialog open={lessonOpen} onClose={() => setLessonOpen(false)} title={editingLesson ? 'Edit Lesson' : 'Create Lesson'} size="lg" footer={<><Button variant="outline" size="sm" onClick={() => setLessonOpen(false)}>Cancel</Button><Button size="sm" loading={lessonForm.processing} onClick={submitLesson}>Save Lesson</Button></>}>
                <div className="space-y-3 max-h-[70vh] overflow-y-auto pr-1">
                    <Select label="Category" required value={lessonForm.data.learning_category_id} onChange={(e) => lessonForm.setData('learning_category_id', e.target.value)} options={categories.map((c) => ({ value: c.id, label: c.name }))} />
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <Input label="Title" required value={lessonForm.data.title} onChange={(e) => lessonForm.setData('title', e.target.value)} error={lessonForm.errors.title} />
                        <Input label="Sub-Group" value={lessonForm.data.sub_group} onChange={(e) => lessonForm.setData('sub_group', e.target.value)} placeholder="e.g. Warning Signs" />
                    </div>
                    <Input label="Summary" value={lessonForm.data.summary} onChange={(e) => lessonForm.setData('summary', e.target.value)} />
                    <Textarea label="Lesson Content" required rows={4} value={lessonForm.data.content_body} onChange={(e) => lessonForm.setData('content_body', e.target.value)} error={lessonForm.errors.content_body} />
                    <Textarea label="Safe Driving Response" rows={2} value={lessonForm.data.driving_response} onChange={(e) => lessonForm.setData('driving_response', e.target.value)} />
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <Input label="Image URL (Optional)" value={lessonForm.data.image_url} onChange={(e) => lessonForm.setData('image_url', e.target.value)} />
                        <Input label="Video Embed URL (Optional)" value={lessonForm.data.video_url} onChange={(e) => lessonForm.setData('video_url', e.target.value)} />
                    </div>
                    <Checkbox label="Published to Students" checked={lessonForm.data.is_published} onChange={(e) => lessonForm.setData('is_published', e.target.checked)} />
                </div>
            </Dialog>

            {/* Quiz Set Dialog */}
            <Dialog open={quizOpen} onClose={() => setQuizOpen(false)} title="Create Practice Test" footer={<><Button variant="outline" size="sm" onClick={() => setQuizOpen(false)}>Cancel</Button><Button size="sm" loading={quizForm.processing} onClick={() => quizForm.post('/admin/learning/quizzes', { onSuccess: () => setQuizOpen(false) })}>Create Test</Button></>}>
                <div className="space-y-3">
                    <Input label="Title" required value={quizForm.data.title} onChange={(e) => quizForm.setData('title', e.target.value)} error={quizForm.errors.title} />
                    <div className="grid grid-cols-2 gap-3">
                        <Input label="Questions Drawn" type="number" required value={quizForm.data.question_count} onChange={(e) => quizForm.setData('question_count', Number(e.target.value))} />
                        <Input label="Passing Score (%)" type="number" required value={quizForm.data.passing_score_percent} onChange={(e) => quizForm.setData('passing_score_percent', Number(e.target.value))} />
                        <Input label="Max Attempts" type="number" value={quizForm.data.max_attempts} onChange={(e) => quizForm.setData('max_attempts', e.target.value)} />
                        <Input label="Cooldown (Min)" type="number" value={quizForm.data.reattempt_cooldown_minutes} onChange={(e) => quizForm.setData('reattempt_cooldown_minutes', Number(e.target.value))} />
                    </div>
                    <Checkbox label="Randomize Questions" checked={quizForm.data.randomize_questions} onChange={(e) => quizForm.setData('randomize_questions', e.target.checked)} />
                    <Checkbox label="Randomize Options" checked={quizForm.data.randomize_options} onChange={(e) => quizForm.setData('randomize_options', e.target.checked)} />
                    <Checkbox label="Published" checked={quizForm.data.is_published} onChange={(e) => quizForm.setData('is_published', e.target.checked)} />
                </div>
            </Dialog>

            {/* Add Question Dialog */}
            <Dialog open={Boolean(questionQuiz)} onClose={() => setQuestionQuiz(null)} title={`Add Question — ${questionQuiz?.title}`} footer={<><Button variant="outline" size="sm" onClick={() => setQuestionQuiz(null)}>Cancel</Button><Button size="sm" loading={qForm.processing} onClick={() => qForm.post(`/admin/learning/quizzes/${questionQuiz.id}/questions`, { onSuccess: () => setQuestionQuiz(null) })}>Save Question</Button></>}>
                <div className="space-y-3">
                    <Textarea label="Question Text" required rows={2} value={qForm.data.question_text} onChange={(e) => qForm.setData('question_text', e.target.value)} error={qForm.errors.question_text} />
                    {qForm.data.options.map((opt, idx) => (
                        <Input
                            key={idx}
                            label={`Option ${idx + 1}`}
                            required
                            value={opt.option_text}
                            onChange={(e) => {
                                const next = qForm.data.options.map((o, i) => (i === idx ? { option_text: e.target.value } : o));
                                qForm.setData('options', next);
                            }}
                        />
                    ))}
                    <Select label="Correct Option" value={qForm.data.correct_index} onChange={(e) => qForm.setData('correct_index', Number(e.target.value))} options={qForm.data.options.map((_, i) => ({ value: i, label: `Option ${i + 1}` }))} />
                    <Textarea label="Explanation (Shown after submission)" required rows={2} value={qForm.data.explanation} onChange={(e) => qForm.setData('explanation', e.target.value)} error={qForm.errors.explanation} />
                </div>
            </Dialog>
        </AdminLayout>
    );
}
