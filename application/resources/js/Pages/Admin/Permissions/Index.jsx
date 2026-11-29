import { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import AdminLayout from '../../../Layouts/AdminLayout';
import PageHeader from '../../../Layouts/PageHeader';
import {
    Alert,
    Badge,
    Button,
    Card,
    CardBody,
    CardHeader,
    Checkbox,
    Input,
} from '../../../Components/UI';

export default function PermissionsIndex({ roles, permissions }) {
    const { flash, errors } = usePage().props;
    const [selectedByRole, setSelectedByRole] = useState(() =>
        Object.fromEntries(roles.map((r) => [r.id, r.permission_names]))
    );
    const [reasons, setReasons] = useState({});

    const togglePermission = (roleId, permName) => {
        setSelectedByRole((prev) => {
            const current = prev[roleId] || [];
            const exists = current.includes(permName);
            return {
                ...prev,
                [roleId]: exists ? current.filter((p) => p !== permName) : [...current, permName],
            };
        });
    };

    const saveRole = (role) => {
        router.put(`/admin/permissions/${role.id}`, {
            permissions: selectedByRole[role.id] || [],
            reason: reasons[role.id] || '',
        });
    };

    return (
        <AdminLayout
            activeKey="permissions"
            breadcrumbs={[{ label: 'Admin', href: '/admin/dashboard' }, { label: 'Role Permissions' }]}
        >
            <Head title="Role Permissions" />
            <PageHeader
                title="Role Permissions"
                subtitle="Configure explicit permissions for Instructor and Student roles. All changes are audited."
            />

            {flash?.success && <Alert variant="success" className="mb-4">{flash.success}</Alert>}
            {flash?.error && <Alert variant="danger" className="mb-4">{flash.error}</Alert>}
            {errors?.reason && <Alert variant="danger" className="mb-4">{errors.reason}</Alert>}

            <div className="space-y-6">
                {roles.map((role) => {
                    const isAdmin = role.name === 'admin';
                    return (
                        <Card key={role.id}>
                            <CardHeader
                                title={role.label}
                                description={role.description}
                                action={
                                    <Badge variant={isAdmin ? 'info' : 'neutral'}>
                                        {isAdmin ? 'Full Access (Locked)' : 'Configurable'}
                                    </Badge>
                                }
                            />
                            <CardBody className="space-y-4">
                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                    {permissions.map((perm) => (
                                        <Checkbox
                                            key={perm.name}
                                            label={perm.label}
                                            description={perm.name}
                                            disabled={isAdmin}
                                            checked={(selectedByRole[role.id] || []).includes(perm.name)}
                                            onChange={() => togglePermission(role.id, perm.name)}
                                        />
                                    ))}
                                </div>

                                {!isAdmin && (
                                    <div className="flex flex-col gap-3 border-t border-[var(--color-border)] pt-4 sm:flex-row sm:items-end">
                                        <Input
                                            label="Audit Reason"
                                            required
                                            wrapperClassName="flex-1"
                                            value={reasons[role.id] || ''}
                                            onChange={(e) =>
                                                setReasons((prev) => ({ ...prev, [role.id]: e.target.value }))
                                            }
                                            placeholder="Reason for updating permissions…"
                                        />
                                        <Button onClick={() => saveRole(role)}>
                                            Save {role.label} Permissions
                                        </Button>
                                    </div>
                                )}
                            </CardBody>
                        </Card>
                    );
                })}
            </div>
        </AdminLayout>
    );
}
