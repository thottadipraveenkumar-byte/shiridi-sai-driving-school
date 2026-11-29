import { Head, useForm, usePage } from '@inertiajs/react';
import AdminLayout from '../../Layouts/AdminLayout';
import InstructorLayout from '../../Layouts/InstructorLayout';
import StudentLayout from '../../Layouts/StudentLayout';
import PageHeader from '../../Layouts/PageHeader';
import { Alert, Badge, Button, Card, CardBody, CardHeader, Input } from '../../Components/UI';

const LAYOUTS = {
    admin: AdminLayout,
    instructor: InstructorLayout,
    student: StudentLayout,
};

export default function ProfileShow({ userSummary }) {
    const { flash } = usePage().props;
    const Layout = LAYOUTS[userSummary.role] || StudentLayout;

    const { data, setData, put, processing, errors, reset } = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const submit = (e) => {
        e.preventDefault();
        put('/profile/password', {
            onSuccess: () => reset(),
        });
    };

    return (
        <Layout activeKey="profile" breadcrumbs={[{ label: 'Account & Password' }]}>
            <Head title="Account & Password" />
            <PageHeader
                title="Account & Password"
                subtitle="Manage your account credentials and review session details."
            />

            <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <Card>
                    <CardHeader title="Account Identity" />
                    <CardBody className="space-y-3 text-sm">
                        <div className="flex justify-between gap-4">
                            <span className="text-[var(--color-ink-secondary)]">Name</span>
                            <span className="font-medium text-[var(--color-ink)]">{userSummary.name}</span>
                        </div>
                        <div className="flex justify-between gap-4">
                            <span className="text-[var(--color-ink-secondary)]">Email</span>
                            <span className="font-medium text-[var(--color-ink)]">{userSummary.email}</span>
                        </div>
                        <div className="flex justify-between gap-4">
                            <span className="text-[var(--color-ink-secondary)]">Role</span>
                            <Badge variant="info">{userSummary.role_label}</Badge>
                        </div>
                        <div className="flex justify-between gap-4">
                            <span className="text-[var(--color-ink-secondary)]">Last Sign-In (IST)</span>
                            <span className="tabular-nums text-[var(--color-ink)]">
                                {userSummary.last_login_at || 'Current session'}
                            </span>
                        </div>
                    </CardBody>
                </Card>

                <Card>
                    <CardHeader title="Change Password" description="Minimum 8 characters with mixed case and numbers." />
                    <CardBody>
                        {flash?.success && (
                            <Alert variant="success" className="mb-4">
                                {flash.success}
                            </Alert>
                        )}
                        <form onSubmit={submit} className="space-y-4">
                            <Input
                                label="Current password"
                                type="password"
                                required
                                value={data.current_password}
                                onChange={(e) => setData('current_password', e.target.value)}
                                error={errors.current_password}
                            />
                            <Input
                                label="New password"
                                type="password"
                                required
                                value={data.password}
                                onChange={(e) => setData('password', e.target.value)}
                                error={errors.password}
                            />
                            <Input
                                label="Confirm new password"
                                type="password"
                                required
                                value={data.password_confirmation}
                                onChange={(e) => setData('password_confirmation', e.target.value)}
                                error={errors.password_confirmation}
                            />
                            <Button type="submit" loading={processing}>
                                Update Password
                            </Button>
                        </form>
                    </CardBody>
                </Card>
            </div>
        </Layout>
    );
}
