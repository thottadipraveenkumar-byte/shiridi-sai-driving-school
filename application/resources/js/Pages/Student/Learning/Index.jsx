import { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import StudentLayout from '../../../Layouts/StudentLayout';
import PageHeader from '../../../Layouts/PageHeader';
import { Alert, Badge, Button, Card, CardBody, CardHeader, Table } from '../../../Components/UI';

export default function StudentLearningIndex({ categories, lessons, recommendations, quizzes, attempts }) {
    const [selectedCat, setSelectedCat] = useState('all');

    const visibleLessons = selectedCat === 'all'
        ? lessons
        : lessons.filter((l) => l.category_slug === selectedCat);

    return (
        <StudentLayout activeKey="learning" breadcrumbs={[{ label: 'Learning Centre' }]}>
            <Head title="Learning Centre" />
            <PageHeader
                title="Road Safety & Driving Learning Centre"
                subtitle="Self-paced educational lessons and practice tests. Separate from formal course attendance and completion."
            />

            <div className="space-y-6">
                {recommendations.length > 0 && (
                    <Alert variant="info" title="Recommended by Your Instructor">
                        <ul className="mt-1 space-y-1">
                            {recommendations.map((r) => (
                                <li key={r.id}>
                                    <Link href={`/student/learning/lessons/${r.lesson_id}`} className="font-medium underline">
                                        {r.lesson_title}
                                    </Link>
                                    {r.note ? ` — ${r.note}` : ''}
                                </li>
                            ))}
                        </ul>
                    </Alert>
                )}

                {/* Category Filter */}
                <div className="flex flex-wrap gap-2">
                    <Button size="sm" variant={selectedCat === 'all' ? 'primary' : 'outline'} onClick={() => setSelectedCat('all')}>
                        All Topics
                    </Button>
                    {categories.map((c) => (
                        <Button
                            key={c.id}
                            size="sm"
                            variant={selectedCat === c.slug ? 'primary' : 'outline'}
                            onClick={() => setSelectedCat(c.slug)}
                        >
                            {c.name}
                        </Button>
                    ))}
                </div>

                {/* Lessons Grid */}
                <div className="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                    {visibleLessons.map((l) => (
                        <Card key={l.id}>
                            <CardHeader
                                title={l.title}
                                description={l.sub_group || l.category_name}
                                action={
                                    <Badge variant={l.progress_status === 'completed' ? 'success' : 'neutral'}>
                                        {l.progress_status === 'completed' ? 'Read' : l.progress_status === 'viewed' ? 'Viewed' : 'New'}
                                    </Badge>
                                }
                            />
                            <CardBody className="space-y-3">
                                <p className="text-sm text-[var(--color-ink-secondary)]">{l.summary}</p>
                                <Link href={`/student/learning/lessons/${l.id}`}>
                                    <Button variant="outline" size="sm">Open Lesson</Button>
                                </Link>
                            </CardBody>
                        </Card>
                    ))}
                </div>

                {/* Practice Tests */}
                <Card>
                    <CardHeader title="Practice Tests" description="Randomized questions with instant feedback and explanations." />
                    <CardBody className="space-y-4">
                        {quizzes.map((q) => (
                            <div key={q.id} className="flex flex-wrap items-center justify-between gap-4 rounded-lg border border-[var(--color-border)] p-4">
                                <div>
                                    <h3 className="text-sm font-semibold text-[var(--color-ink)]">{q.title}</h3>
                                    <p className="text-xs text-[var(--color-ink-secondary)] mt-0.5">
                                        {q.question_count} questions • Pass score: {q.passing_score_percent}% • Max attempts: {q.max_attempts ?? 'Unlimited'}
                                    </p>
                                </div>
                                <Button size="sm" onClick={() => router.post(`/student/learning/quizzes/${q.id}/start`)}>
                                    Start Practice Test
                                </Button>
                            </div>
                        ))}
                    </CardBody>
                </Card>

                {/* Attempt History */}
                <Card>
                    <CardHeader title="My Practice Test History" />
                    <Table
                        columns={[
                            { key: 'quiz_title', label: 'Practice Test' },
                            { key: 'attempt_number', label: 'Attempt', align: 'right' },
                            { key: 'score_percent', label: 'Score', align: 'right', render: (a) => a.score_percent !== null ? `${a.score_percent}%` : 'In Progress' },
                            {
                                key: 'passed',
                                label: 'Result',
                                render: (a) => a.status === 'submitted'
                                    ? <Badge variant={a.passed ? 'success' : 'danger'}>{a.passed ? 'Passed' : 'Failed'}</Badge>
                                    : <Badge variant="warning">In Progress</Badge>,
                            },
                            { key: 'submitted_at', label: 'Submitted (IST)', numeric: true, render: (a) => a.submitted_at || '—' },
                            {
                                key: 'action',
                                label: 'Review',
                                align: 'right',
                                render: (a) => (
                                    <Link href={`/student/learning/attempts/${a.id}`}>
                                        <Button variant="outline" size="sm">{a.status === 'submitted' ? 'Review' : 'Resume'}</Button>
                                    </Link>
                                ),
                            },
                        ]}
                        rows={attempts}
                        emptyTitle="No practice test attempts yet"
                        caption="Quiz attempt history"
                    />
                </Card>
            </div>
        </StudentLayout>
    );
}
