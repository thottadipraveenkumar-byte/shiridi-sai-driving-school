import { Head, Link, usePage } from '@inertiajs/react';
import InstructorLayout from '../../Layouts/InstructorLayout';
import PageHeader from '../../Layouts/PageHeader';
import { Badge, Button, Card, CardBody, CardHeader } from '../../Components/UI';

export default function InstructorDashboard() {
    const { auth } = usePage().props;

    return (
        <InstructorLayout activeKey="dashboard" breadcrumbs={[{ label: 'Instructor Dashboard' }]}>
            <Head title="Instructor Dashboard" />
            <PageHeader
                title={`Welcome, ${auth.user.name}`}
                subtitle="Instructor operational panel — Milestone 2 identity and student profile foundation."
                actions={
                    <Link href="/instructor/students">
                        <Button size="sm">View Student Profiles</Button>
                    </Link>
                }
            />

            <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                <Card>
                    <CardHeader title="Permitted Scope" action={<Badge variant="warning">Instructor</Badge>} />
                    <CardBody className="text-sm text-[var(--color-ink-secondary)]">
                        You can view and update student intake profiles as permitted. System settings, role permissions, and audit logs remain Admin-only.
                    </CardBody>
                </Card>
                <Card>
                    <CardHeader title="Upcoming Operational Modules" action={<Badge variant="neutral">Milestone 3+</Badge>} />
                    <CardBody className="text-sm text-[var(--color-ink-secondary)]">
                        Enrollment intake, training calendar, attendance marking, billing, and certificate generation will be added in Milestones 3–7.
                    </CardBody>
                </Card>
            </div>
        </InstructorLayout>
    );
}
