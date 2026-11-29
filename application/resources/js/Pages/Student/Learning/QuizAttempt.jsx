import { Head, Link, useForm, usePage } from '@inertiajs/react';
import StudentLayout from '../../../Layouts/StudentLayout';
import PageHeader from '../../../Layouts/PageHeader';
import { Alert, Badge, Button, Card, CardBody, CardHeader, RadioGroup } from '../../../Components/UI';

export default function QuizAttemptPage({ attempt }) {
    const { flash } = usePage().props;
    const isSubmitted = attempt.status === 'submitted';

    const { data, setData, post, processing } = useForm({
        answers: {},
    });

    const selectOption = (questionId, optionId) => {
        setData('answers', { ...data.answers, [questionId]: optionId });
    };

    const submit = (e) => {
        e.preventDefault();
        post(`/student/learning/attempts/${attempt.id}/submit`);
    };

    return (
        <StudentLayout
            activeKey="learning"
            breadcrumbs={[
                { label: 'Learning Centre', href: '/student/learning' },
                { label: attempt.quiz_title },
            ]}
        >
            <Head title={attempt.quiz_title} />
            <PageHeader
                title={attempt.quiz_title}
                subtitle={`Attempt #${attempt.attempt_number} • Passing score: ${attempt.passing_score_percent}%`}
                actions={<Link href="/student/learning"><Button variant="outline" size="sm">Back to Learning Centre</Button></Link>}
            />

            {flash?.success && <Alert variant="success" className="mb-4">{flash.success}</Alert>}

            {isSubmitted && (
                <Alert variant={attempt.passed ? 'success' : 'warning'} title={attempt.passed ? 'Practice Test Passed' : 'Practice Test Not Passed'} className="mb-6">
                    Score: <strong>{attempt.score_percent}%</strong> ({attempt.correct_count} / {attempt.total_questions} correct) • Submitted: {attempt.submitted_at}
                </Alert>
            )}

            <form onSubmit={submit} className="space-y-4">
                {attempt.questions.map((q, idx) => (
                    <Card key={q.id}>
                        <CardHeader
                            title={`Q${idx + 1}. ${q.question_text}`}
                            action={
                                isSubmitted && (
                                    <Badge variant={q.is_correct ? 'success' : 'danger'}>
                                        {q.is_correct ? 'Correct' : 'Incorrect'}
                                    </Badge>
                                )
                            }
                        />
                        <CardBody className="space-y-3">
                            {isSubmitted ? (
                                <div className="space-y-2 text-sm">
                                    {q.options.map((opt) => {
                                        const isSelected = opt.id === q.selected_option_id;
                                        return (
                                            <div
                                                key={opt.id}
                                                className={`rounded-md border px-3 py-2 ${
                                                    opt.is_correct
                                                        ? 'border-emerald-300 bg-[var(--color-success-soft)] text-[var(--color-success-ink)]'
                                                        : isSelected
                                                            ? 'border-red-300 bg-[var(--color-danger-soft)] text-[var(--color-danger-ink)]'
                                                            : 'border-[var(--color-border)]'
                                                }`}
                                            >
                                                {opt.option_text}
                                                {isSelected ? ' (Your Answer)' : ''}
                                                {opt.is_correct ? ' ✓' : ''}
                                            </div>
                                        );
                                    })}
                                    <Alert variant="info" title="Explanation">{q.explanation}</Alert>
                                </div>
                            ) : (
                                <RadioGroup
                                    name={`q-${q.id}`}
                                    value={data.answers[q.id]}
                                    onChange={(val) => selectOption(q.id, val)}
                                    options={q.options.map((o) => ({ value: o.id, label: o.option_text }))}
                                />
                            )}
                        </CardBody>
                    </Card>
                ))}

                {!isSubmitted && (
                    <div className="flex justify-end">
                        <Button type="submit" loading={processing}>Submit Practice Test</Button>
                    </div>
                )}
            </form>
        </StudentLayout>
    );
}
