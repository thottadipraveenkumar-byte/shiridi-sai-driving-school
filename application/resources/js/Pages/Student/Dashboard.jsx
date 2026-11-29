import { Head, Link, usePage } from '@inertiajs/react';
import StudentLayout from '../../Layouts/StudentLayout';
import PageHeader from '../../Layouts/PageHeader';
import { Badge, Button, Card, CardBody, CardHeader } from '../../Components/UI';

export default function StudentDashboard() {
    const { auth } = usePage().props;

    return (
        <StudentLayout activeKey="dashboard" breadcrumbs={[{ label: 'Student Dashboard' }]}>
            <Head title="Student Dashboard" />
            <PageHeader
                title={`Welcome, ${auth.user.name}`}
                subtitle="Self-service portal — view your own profile and account details."
                actions={
                    <Link href="/student/profile">
                        <Button size="sm">My Profile</Button>
                    </Link>
                }
            />

            <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                <Card>
                    <CardHeader title="My Account" action={<Badge variant="success">Student</Badge>} />
                    <CardBody className="text-sm text-[var(--color-ink-secondary)]">
                        Your access is strictly scoped to your own profile, course records, schedule, and documents.
                    </CardBody>
                </Card>
                <Card>
                    <CardHeader title="Course & Schedule" action={<Badge variant="neutral">Milestone 3+</Badge>} />
                    <CardBody className="text-sm text-[var(--color-ink-secondary)]">
                        Course validity tracking, upcoming training sessions, fee statements, and Learning Centre lessons will appear in upcoming milestones.
                    </CardBody>
                </Card>
            </div>
        </StudentLayout>
    );
}
