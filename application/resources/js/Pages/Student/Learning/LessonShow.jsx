import { Head, Link, router, usePage } from '@inertiajs/react';
import StudentLayout from '../../../Layouts/StudentLayout';
import PageHeader from '../../../Layouts/PageHeader';
import { Alert, Badge, Button, Card, CardBody, CardHeader } from '../../../Components/UI';

export default function StudentLessonShow({ lesson }) {
    const { flash } = usePage().props;

    return (
        <StudentLayout
            activeKey="learning"
            breadcrumbs={[
                { label: 'Learning Centre', href: '/student/learning' },
                { label: lesson.title },
            ]}
        >
            <Head title={lesson.title} />
            <PageHeader
                title={lesson.title}
                subtitle={`${lesson.category_name}${lesson.sub_group ? ` • ${lesson.sub_group}` : ''}`}
                actions={
                    <div className="flex gap-2">
                        <Link href="/student/learning"><Button variant="outline" size="sm">Back</Button></Link>
                        {lesson.progress_status !== 'completed' && (
                            <Button size="sm" onClick={() => router.post(`/student/learning/lessons/${lesson.id}/complete`)}>
                                Mark as Read
                            </Button>
                        )}
                    </div>
                }
            />

            {flash?.success && <Alert variant="success" className="mb-4">{flash.success}</Alert>}

            <Card>
                <CardHeader
                    title={lesson.summary || 'Lesson Details'}
                    action={<Badge variant={lesson.progress_status === 'completed' ? 'success' : 'info'}>{lesson.progress_status === 'completed' ? 'Read' : 'In Progress'}</Badge>}
                />
                <CardBody className="space-y-5 text-sm leading-relaxed">
                    {lesson.image_url && (
                        <img src={lesson.image_url} alt={lesson.title} className="max-h-72 rounded-lg border border-[var(--color-border)] object-contain" />
                    )}
                    <p className="whitespace-pre-line text-[var(--color-ink)]">{lesson.content_body}</p>
                    {lesson.driving_response && (
                        <Alert variant="success" title="Recommended Driving Response">
                            {lesson.driving_response}
                        </Alert>
                    )}
                </CardBody>
            </Card>
        </StudentLayout>
    );
}
