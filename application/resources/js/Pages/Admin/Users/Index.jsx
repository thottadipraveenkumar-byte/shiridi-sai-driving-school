import { useState } from 'react';
import { Head, useForm, usePage } from '@inertiajs/react';
import { UserPlus } from 'lucide-react';
import AdminLayout from '../../../Layouts/AdminLayout';
import PageHeader from '../../../Layouts/PageHeader';
import {
    Alert,
    Badge,
    Button,
    Card,
    Dialog,
    Input,
    Select,
    Table,
} from '../../../Components/UI';

const ROLE_BADGE = {
    admin: 'info',
    instructor: 'warning',
    student: 'success',
};

export default function UsersIndex({ users, roles }) {
    const { flash, auth } = usePage().props;
    const [createOpen, setCreateOpen] = useState(false);
    const [statusTarget, setStatusTarget] = useState(null);
    const [roleTarget, setRoleTarget] = useState(null);

    const createForm = useForm({
        name: '',
        email: '',
        phone: '',
        role: 'student',
        password: '',
    });

    const statusForm = useForm({
        is_active: true,
        reason: '',
    });

    const roleForm = useForm({
        role: 'student',
        reason: '',
    });

    const openStatusDialog = (u) => {
        setStatusTarget(u);
        statusForm.setData({ is_active: !u.is_active, reason: '' });
    };

    const openRoleDialog = (u) => {
        setRoleTarget(u);
        roleForm.setData({ role: u.role || 'student', reason: '' });
    };

    const columns = [
        { key: 'name', label: 'Name' },
        { key: 'email', label: 'Email' },
        {
            key: 'role',
            label: 'Role',
            render: (u) => (
                <Badge variant={ROLE_BADGE[u.role] || 'neutral'}>{u.role_label}</Badge>
            ),
        },
        {
            key: 'is_active',
            label: 'Status',
            render: (u) => (
                <Badge variant={u.is_active ? 'success' : 'danger'} dot>
                    {u.is_active ? 'Active' : 'Inactive'}
                </Badge>
            ),
        },
        { key: 'last_login_at', label: 'Last Sign-In (IST)', render: (u) => u.last_login_at || '—' },
        {
            key: 'actions',
            label: 'Actions',
            align: 'right',
            render: (u) =>
                u.id === auth.user.id ? (
                    <span className="text-xs text-[var(--color-ink-muted)]">Current user</span>
                ) : (
                    <div className="inline-flex gap-1.5">
                        <Button variant="outline" size="sm" onClick={() => openRoleDialog(u)}>
                            Role
                        </Button>
                        <Button
                            variant={u.is_active ? 'danger' : 'outline'}
                            size="sm"
                            onClick={() => openStatusDialog(u)}
                        >
                            {u.is_active ? 'Deactivate' : 'Activate'}
                        </Button>
                    </div>
                ),
        },
    ];

    return (
        <AdminLayout
            activeKey="users"
            breadcrumbs={[{ label: 'Admin', href: '/admin/dashboard' }, { label: 'Users & Profiles' }]}
        >
            <Head title="Users & Profiles" />
            <PageHeader
                title="Users & Profiles"
                subtitle="Manage Admin, Instructor, and Student accounts. Every status and role change is audited."
                actions={
                    <Button size="sm" onClick={() => setCreateOpen(true)}>
                        <UserPlus className="h-4 w-4" aria-hidden="true" />
                        Create User
                    </Button>
                }
            />

            {flash?.success && (
                <Alert variant="success" className="mb-4">
                    {flash.success}
                </Alert>
            )}

            <Card>
                <Table columns={columns} rows={users} caption="Registered system users" />
            </Card>

            {/* Create User Dialog */}
            <Dialog
                open={createOpen}
                onClose={() => setCreateOpen(false)}
                title="Create User Account"
                description="Assign one of the three permitted roles (Admin, Instructor, Student)."
                footer={
                    <>
                        <Button variant="outline" size="sm" onClick={() => setCreateOpen(false)}>
                            Cancel
                        </Button>
                        <Button
                            size="sm"
                            loading={createForm.processing}
                            onClick={() =>
                                createForm.post('/admin/users', {
                                    onSuccess: () => {
                                        createForm.reset();
                                        setCreateOpen(false);
                                    },
                                })
                            }
                        >
                            Create User
                        </Button>
                    </>
                }
            >
                <div className="space-y-4">
                    <Input
                        label="Full Name"
                        required
                        value={createForm.data.name}
                        onChange={(e) => createForm.setData('name', e.target.value)}
                        error={createForm.errors.name}
                    />
                    <Input
                        label="Email"
                        type="email"
                        required
                        value={createForm.data.email}
                        onChange={(e) => createForm.setData('email', e.target.value)}
                        error={createForm.errors.email}
                    />
                    <Input
                        label="Phone"
                        value={createForm.data.phone}
                        onChange={(e) => createForm.setData('phone', e.target.value)}
                        error={createForm.errors.phone}
                    />
                    <Select
                        label="Role"
                        required
                        value={createForm.data.role}
                        onChange={(e) => createForm.setData('role', e.target.value)}
                        error={createForm.errors.role}
                        options={roles.map((r) => ({ value: r.name, label: r.label }))}
                    />
                    <Input
                        label="Initial Password"
                        type="password"
                        required
                        hint="Minimum 8 chars with upper/lowercase and numbers."
                        value={createForm.data.password}
                        onChange={(e) => createForm.setData('password', e.target.value)}
                        error={createForm.errors.password}
                    />
                </div>
            </Dialog>

            {/* Status Change Dialog */}
            <Dialog
                open={Boolean(statusTarget)}
                onClose={() => setStatusTarget(null)}
                title={statusTarget?.is_active ? 'Deactivate User' : 'Activate User'}
                description={`Provide an audit reason for changing ${statusTarget?.name}'s account status.`}
                footer={
                    <>
                        <Button variant="outline" size="sm" onClick={() => setStatusTarget(null)}>
                            Cancel
                        </Button>
                        <Button
                            variant={statusTarget?.is_active ? 'danger' : 'primary'}
                            size="sm"
                            loading={statusForm.processing}
                            onClick={() =>
                                statusForm.patch(`/admin/users/${statusTarget.id}/status`, {
                                    onSuccess: () => setStatusTarget(null),
                                })
                            }
                        >
                            Confirm
                        </Button>
                    </>
                }
            >
                <Input
                    label="Audit Reason"
                    required
                    value={statusForm.data.reason}
                    onChange={(e) => statusForm.setData('reason', e.target.value)}
                    error={statusForm.errors.reason}
                    placeholder="Reason for status change…"
                />
            </Dialog>

            {/* Role Change Dialog */}
            <Dialog
                open={Boolean(roleTarget)}
                onClose={() => setRoleTarget(null)}
                title="Change User Role"
                description={`Update role for ${roleTarget?.name}. Logged in audit trail.`}
                footer={
                    <>
                        <Button variant="outline" size="sm" onClick={() => setRoleTarget(null)}>
                            Cancel
                        </Button>
                        <Button
                            size="sm"
                            loading={roleForm.processing}
                            onClick={() =>
                                roleForm.patch(`/admin/users/${roleTarget.id}/role`, {
                                    onSuccess: () => setRoleTarget(null),
                                })
                            }
                        >
                            Update Role
                        </Button>
                    </>
                }
            >
                <div className="space-y-4">
                    <Select
                        label="New Role"
                        required
                        value={roleForm.data.role}
                        onChange={(e) => roleForm.setData('role', e.target.value)}
                        error={roleForm.errors.role}
                        options={roles.map((r) => ({ value: r.name, label: r.label }))}
                    />
                    <Input
                        label="Audit Reason"
                        required
                        value={roleForm.data.reason}
                        onChange={(e) => roleForm.setData('reason', e.target.value)}
                        error={roleForm.errors.reason}
                        placeholder="Reason for role change…"
                    />
                </div>
            </Dialog>
        </AdminLayout>
    );
}
