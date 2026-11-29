import { Head, Link } from '@inertiajs/react';
import AdminLayout from '../../Layouts/AdminLayout';
import InstructorLayout from '../../Layouts/InstructorLayout';
import StudentLayout from '../../Layouts/StudentLayout';
import PageHeader from '../../Layouts/PageHeader';
import { Alert, Badge, Button, Card, CardBody, CardHeader, EmptyState } from '../../Components/UI';

const ROLE_CONFIG = {
    admin: {
        Layout: AdminLayout,
        title: 'Admin Panel — Shell Foundation',
        subtitle: 'Structural layout for system administration, catalog, extensions, oversight, and audit logs.',
        badge: 'Admin Role Preview',
    },
    instructor: {
        Layout: InstructorLayout,
        title: 'Instructor Panel — Shell Foundation',
        subtitle: 'Structural layout for admissions, scheduling, attendance, billing, documents, and reports.',
        badge: 'Instructor Role Preview',
    },
    student: {
        Layout: StudentLayout,
        title: 'Student Portal — Shell Foundation',
        subtitle: 'Structural layout for course progress, schedule, fees, documents, and Learning Centre.',
        badge: 'Student Role Preview',
    },
};

export default function RoleShell({ role = 'admin' }) {
    const config = ROLE_CONFIG[role] || ROLE_CONFIG.admin;
    const Layout = config.Layout;

    return (
        <Layout
            activeKey="dashboard"
            breadcrumbs={[
                { label: 'Design System', href: '/design-system' },
                { label: config.badge },
            ]}
        >
            <Head title={config.badge} />
            <PageHeader
                title={config.title}
                subtitle={config.subtitle}
                actions={
                    <div className="flex flex-wrap gap-2">
                        <Link href="/design-system">
                            <Button variant="outline" size="sm">Design System</Button>
                        </Link>
                        {['admin', 'instructor', 'student'].map((r) => (
                            <Link key={r} href={`/preview/${r}`}>
                                <Button variant={r === role ? 'primary' : 'outline'} size="sm">
                                    {r.charAt(0).toUpperCase() + r.slice(1)}
                                </Button>
                            </Link>
                        ))}
                    </div>
                }
            />

            <div className="space-y-6">
                <Alert variant="info" title="Milestone 1 Layout Foundation (Dev / Test Only)">
                    This preview validates responsive navigation, header controls, and content grid structure. No authentication or business modules are active.
                </Alert>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <Card className="lg:col-span-2">
                        <CardHeader
                            title="Primary Workspace Slot"
                            description="Responsive 12-column grid foundation."
                            action={<Badge variant="neutral">Placeholder</Badge>}
                        />
                        <CardBody>
                            <EmptyState
                                title="Module content deferred to Milestones 2–11"
                                description="Role-specific workflows will populate this container as each milestone is approved."
                            />
                        </CardBody>
                    </Card>

                    <Card>
                        <CardHeader title="Secondary Context Slot" />
                        <CardBody className="space-y-3 text-sm text-[var(--color-ink-secondary)]">
                            <p>Breakpoint behavior:</p>
                            <ul className="list-disc pl-5 space-y-1">
                                <li>Desktop (`lg+`): Persistent collapsible sidebar.</li>
                                <li>Tablet & Mobile (`&lt; lg`): Slide-over drawer navigation.</li>
                                <li>Header: Breadcrumbs, search trigger, notifications, profile menu.</li>
                            </ul>
                        </CardBody>
                    </Card>
                </div>
            </div>
        </Layout>
    );
}
