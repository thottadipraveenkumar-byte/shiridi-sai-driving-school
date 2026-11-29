import { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import AdminLayout from '../../../Layouts/AdminLayout';
import PageHeader from '../../../Layouts/PageHeader';
import { Badge, Button, Card, Input, Table } from '../../../Components/UI';

export default function AuditLogsIndex({ logs, filters }) {
    const [action, setAction] = useState(filters?.action || '');

    const applyFilter = (e) => {
        e.preventDefault();
        router.get('/admin/audit-logs', action ? { action } : {}, { preserveState: true });
    };

    const columns = [
        { key: 'created_at', label: 'Timestamp (IST)', numeric: true },
        {
            key: 'action',
            label: 'Action',
            render: (row) => <Badge variant="neutral">{row.action}</Badge>,
        },
        {
            key: 'actor_name',
            label: 'Actor',
            render: (row) => (
                <span>
                    {row.actor_name}{' '}
                    {row.actor_role && (
                        <span className="text-xs text-[var(--color-ink-muted)]">({row.actor_role})</span>
                    )}
                </span>
            ),
        },
        {
            key: 'auditable_type',
            label: 'Target',
            render: (row) =>
                row.auditable_type ? `${row.auditable_type} #${row.auditable_id}` : '—',
        },
        { key: 'reason', label: 'Reason', render: (row) => row.reason || '—' },
        { key: 'ip_address', label: 'IP', numeric: true, render: (row) => row.ip_address || '—' },
    ];

    return (
        <AdminLayout
            activeKey="audit"
            breadcrumbs={[{ label: 'Admin', href: '/admin/dashboard' }, { label: 'Audit Logs' }]}
        >
            <Head title="Audit Logs" />
            <PageHeader
                title="Audit Logs"
                subtitle="Append-only security and administrative history (latest 100 entries)."
            />

            <form onSubmit={applyFilter} className="mb-4 flex flex-wrap items-end gap-2">
                <Input
                    label="Filter by action"
                    value={action}
                    onChange={(e) => setAction(e.target.value)}
                    placeholder="e.g. auth.login, user.role_changed"
                    wrapperClassName="w-72"
                />
                <Button type="submit" size="md">Filter</Button>
                {filters?.action && (
                    <Button
                        variant="outline"
                        size="md"
                        onClick={() => {
                            setAction('');
                            router.get('/admin/audit-logs');
                        }}
                    >
                        Clear
                    </Button>
                )}
            </form>

            <Card>
                <Table
                    columns={columns}
                    rows={logs}
                    emptyTitle="No audit entries found"
                    emptyDescription="Security-sensitive events will appear here."
                    caption="System audit log"
                />
            </Card>
        </AdminLayout>
    );
}
