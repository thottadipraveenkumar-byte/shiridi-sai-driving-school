import { Head, Link, usePage } from '@inertiajs/react';
import AdminLayout from '../../Layouts/AdminLayout';
import PageHeader from '../../Layouts/PageHeader';
import { Badge, Button, Card, CardBody, CardHeader } from '../../Components/UI';

export default function AdminDashboard() {
    const { auth } = usePage().props;

    return (
        <AdminLayout activeKey="dashboard" breadcrumbs={[{ label: 'Admin Dashboard' }]}>
            <Head title="Admin Dashboard" />
            <PageHeader
                title={`Welcome, ${auth.user.name}`}
                subtitle="System administration, user management, role permissions, and audit oversight."
                actions={
                    <div className="flex flex-wrap gap-2">
                        <Link href="/admin/users">
                            <Button size="sm">Manage Users</Button>
                        </Link>
                        <Link href="/admin/audit-logs">
                            <Button variant="outline" size="sm">Audit Logs</Button>
                        </Link>
                    </div>
                }
            />

            <div className="grid grid-cols-1 gap-6 md:grid-cols-3">
                <Card>
                    <CardHeader title="Identity & RBAC" action={<Badge variant="success">Active</Badge>} />
                    <CardBody className="text-sm text-[var(--color-ink-secondary)]">
                        Three-role access control (`Admin`, `Instructor`, `Student`) and permission policies are enforced server-side.
                    </CardBody>
                </Card>
                <Card>
                    <CardHeader title="Audit Foundation" action={<Badge variant="info">Append-Only</Badge>} />
                    <CardBody className="text-sm text-[var(--color-ink-secondary)]">
                        Authentication, role changes, permission updates, and denied access attempts are logged in `audit_logs`.
                    </CardBody>
                </Card>
                <Card>
                    <CardHeader title="Business Modules" action={<Badge variant="neutral">Milestone 3+</Badge>} />
                    <CardBody className="text-sm text-[var(--color-ink-secondary)]">
                        Courses, enrollments, scheduling, attendance, finance, and documents will be added in upcoming milestones.
                    </CardBody>
                </Card>
            </div>
        </AdminLayout>
    );
}
