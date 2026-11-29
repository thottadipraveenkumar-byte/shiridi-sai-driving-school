import { useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Mail, MessageSquare, RefreshCw } from 'lucide-react';
import AdminLayout from '../../../Layouts/AdminLayout';
import PageHeader from '../../../Layouts/PageHeader';
import {
    Alert,
    Badge,
    Button,
    Card,
    CardBody,
    CardHeader,
    Pagination,
    Select,
    Table,
} from '../../../Components/UI';

const STATUS_VARIANT = {
    delivered: 'success',
    sent: 'brand',
    retry_scheduled: 'warning',
    pending: 'neutral',
    processing: 'neutral',
    failed: 'danger',
    skipped: 'neutral',
    cancelled: 'neutral',
};

export default function AdminNotificationsIndex({
    providerStatus = {},
    stats = {},
    deliveries,
    filters = {},
    consentRecords = [],
    testRecipients = [],
}) {
    const { flash } = usePage().props;
    const [channel, setChannel] = useState(filters.channel || 'all');
    const [status, setStatus] = useState(filters.status || 'all');

    const emailTestForm = useForm({
        recipient_user_id: testRecipients[0]?.id ? String(testRecipients[0].id) : '',
    });

    const whatsappTestForm = useForm({
        recipient_user_id: testRecipients[0]?.id ? String(testRecipients[0].id) : '',
    });

    const rows = deliveries?.data || [];

    const applyFilters = (nextChannel = channel, nextStatus = status) => {
        router.get(
            '/admin/notifications',
            { channel: nextChannel, status: nextStatus },
            { preserveState: true },
        );
    };

    const columns = [
        {
            key: 'recipient_name',
            label: 'Recipient',
            render: (row) => (
                <div>
                    <div className="font-medium text-[var(--color-ink)]">{row.recipient_name}</div>
                    <div className="text-xs text-[var(--color-ink-muted)]">{row.recipient_address || '—'}</div>
                </div>
            ),
        },
        {
            key: 'channel',
            label: 'Channel & Type',
            render: (row) => (
                <div>
                    <Badge variant={row.channel === 'whatsapp' ? 'success' : 'brand'}>
                        {row.channel.toUpperCase()}
                    </Badge>
                    <div className="mt-1 text-xs text-[var(--color-ink-muted)]">{row.notification_type}</div>
                </div>
            ),
        },
        {
            key: 'status',
            label: 'Status',
            render: (row) => (
                <div>
                    <Badge variant={STATUS_VARIANT[row.status] || 'neutral'} dot>
                        {row.status.replace('_', ' ')}
                    </Badge>
                    <div className="mt-1 text-xs text-[var(--color-ink-muted)] tabular-nums">
                        Attempts: {row.attempt_count}/{row.max_attempts}
                    </div>
                </div>
            ),
        },
        {
            key: 'timestamps',
            label: 'Timestamps',
            render: (row) => (
                <div className="text-xs text-[var(--color-ink-muted)] tabular-nums">
                    {row.delivered_at
                        ? `Delivered: ${row.delivered_at}`
                        : row.sent_at
                          ? `Sent: ${row.sent_at}`
                          : row.next_retry_at
                            ? `Retry: ${row.next_retry_at}`
                            : 'Queued'}
                </div>
            ),
        },
        {
            key: 'failure_message',
            label: 'Failure Info',
            render: (row) => (
                <div className="max-w-xs text-xs text-[var(--color-ink-muted)]">
                    {row.failure_message ? (
                        <span className="text-[var(--color-danger-700)]">{row.failure_message}</span>
                    ) : (
                        '—'
                    )}
                </div>
            ),
        },
        {
            key: 'actions',
            label: '',
            align: 'right',
            render: (row) =>
                row.can_retry ? (
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => router.post(`/admin/notifications/${row.id}/retry`, {}, { preserveScroll: true })}
                    >
                        <RefreshCw className="h-3.5 w-3.5" aria-hidden="true" />
                        Retry
                    </Button>
                ) : null,
        },
    ];

    return (
        <AdminLayout
            activeKey="notification-deliveries"
            breadcrumbs={[
                { label: 'Admin', href: '/admin/dashboard' },
                { label: 'Email & WhatsApp Delivery' },
            ]}
        >
            <Head title="Email & WhatsApp Delivery Monitoring" />

            <PageHeader
                title="Email & WhatsApp Delivery Monitoring"
                subtitle="Provider readiness, delivery status tracking, retry controls, and WhatsApp consent overview."
            />

            {flash?.success && <Alert variant="success" className="mb-4">{flash.success}</Alert>}

            {/* Provider Readiness (Never exposes raw credentials) */}
            <div className="mb-6 grid grid-cols-1 gap-4 md:grid-cols-2">
                <Card>
                    <CardHeader
                        title="Email SMTP Configuration"
                        description="Configured via server environment variables."
                        action={
                            <Badge variant={providerStatus.smtp_configured ? 'success' : 'danger'}>
                                {providerStatus.smtp_configured ? 'Ready' : 'Incomplete'}
                            </Badge>
                        }
                    />
                    <CardBody className="space-y-3 text-xs">
                        <div className="flex justify-between">
                            <span className="text-[var(--color-ink-muted)]">Driver / Queue</span>
                            <span className="font-medium text-[var(--color-ink)]">
                                {providerStatus.mail_driver} · {providerStatus.queue_connection}
                            </span>
                        </div>
                        <div className="flex justify-between">
                            <span className="text-[var(--color-ink-muted)]">Sender Address</span>
                            <span className="font-medium text-[var(--color-ink)]">
                                {providerStatus.mail_from_address || 'Not set'}
                            </span>
                        </div>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                emailTestForm.post('/admin/notifications/test-email');
                            }}
                            className="flex flex-col gap-2 border-t border-[var(--color-border)] pt-3 sm:flex-row sm:items-end"
                        >
                            <div className="flex-1">
                                <Select
                                    label="Validated Test Recipient"
                                    value={emailTestForm.data.recipient_user_id}
                                    onChange={(e) => emailTestForm.setData('recipient_user_id', e.target.value)}
                                    options={testRecipients.map((u) => ({ value: String(u.id), label: u.label }))}
                                    error={emailTestForm.errors.recipient_user_id}
                                />
                            </div>
                            <Button type="submit" size="sm" loading={emailTestForm.processing}>
                                <Mail className="h-3.5 w-3.5" aria-hidden="true" />
                                Send Test Email
                            </Button>
                        </form>
                    </CardBody>
                </Card>

                <Card>
                    <CardHeader
                        title="WhatsApp Business Cloud API"
                        description="Meta Cloud API integration with explicit opt-in consent."
                        action={
                            <Badge variant={providerStatus.whatsapp_configured ? 'success' : 'warning'}>
                                {providerStatus.whatsapp_configured ? 'Configured' : 'Disabled / Unconfigured'}
                            </Badge>
                        }
                    />
                    <CardBody className="space-y-3 text-xs">
                        <div className="flex justify-between">
                            <span className="text-[var(--color-ink-muted)]">API Version & Templates</span>
                            <span className="font-medium text-[var(--color-ink)]">
                                {providerStatus.whatsapp_api_version} · {providerStatus.whatsapp_templates_configured}{' '}
                                mapped
                            </span>
                        </div>
                        <div className="flex justify-between">
                            <span className="text-[var(--color-ink-muted)]">Active Consented Recipients</span>
                            <span className="font-medium text-[var(--color-ink)] tabular-nums">
                                {stats.whatsapp_opted_in ?? 0}
                            </span>
                        </div>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                whatsappTestForm.post('/admin/notifications/test-whatsapp');
                            }}
                            className="flex flex-col gap-2 border-t border-[var(--color-border)] pt-3 sm:flex-row sm:items-end"
                        >
                            <div className="flex-1">
                                <Select
                                    label="Consented Test Recipient"
                                    value={whatsappTestForm.data.recipient_user_id}
                                    onChange={(e) => whatsappTestForm.setData('recipient_user_id', e.target.value)}
                                    options={testRecipients.map((u) => ({ value: String(u.id), label: u.label }))}
                                    error={whatsappTestForm.errors.recipient_user_id}
                                />
                            </div>
                            <Button type="submit" size="sm" variant="outline" loading={whatsappTestForm.processing}>
                                <MessageSquare className="h-3.5 w-3.5" aria-hidden="true" />
                                Send Test WhatsApp
                            </Button>
                        </form>
                    </CardBody>
                </Card>
            </div>

            {/* Delivery Stats Strip */}
            <div className="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
                {[
                    { label: 'Sent (Relay/API)', value: stats.sent ?? 0 },
                    { label: 'Delivered (Confirmed)', value: stats.delivered ?? 0 },
                    { label: 'Retry Scheduled', value: stats.retry_scheduled ?? 0 },
                    { label: 'Failed', value: stats.failed ?? 0 },
                ].map((item) => (
                    <Card key={item.label}>
                        <CardBody>
                            <p className="text-xs text-[var(--color-ink-muted)]">{item.label}</p>
                            <p className="mt-1 text-xl font-semibold tabular-nums text-[var(--color-ink)]">
                                {item.value}
                            </p>
                        </CardBody>
                    </Card>
                ))}
            </div>

            {/* Delivery Log Table */}
            <Card className="mb-6">
                <CardHeader
                    title="Delivery Attempts"
                    description="Durable tracking for Email and WhatsApp notification deliveries."
                    action={
                        <div className="flex flex-wrap items-center gap-2">
                            <Select
                                label=""
                                value={channel}
                                onChange={(e) => {
                                    setChannel(e.target.value);
                                    applyFilters(e.target.value, status);
                                }}
                                options={[
                                    { value: 'all', label: 'All Channels' },
                                    { value: 'email', label: 'Email' },
                                    { value: 'whatsapp', label: 'WhatsApp' },
                                ]}
                            />
                            <Select
                                label=""
                                value={status}
                                onChange={(e) => {
                                    setStatus(e.target.value);
                                    applyFilters(channel, e.target.value);
                                }}
                                options={[
                                    { value: 'all', label: 'All Statuses' },
                                    { value: 'sent', label: 'Sent' },
                                    { value: 'delivered', label: 'Delivered' },
                                    { value: 'retry_scheduled', label: 'Retry Scheduled' },
                                    { value: 'failed', label: 'Failed' },
                                    { value: 'skipped', label: 'Skipped' },
                                ]}
                            />
                        </div>
                    }
                />
                <Table
                    columns={columns}
                    rows={rows}
                    emptyTitle="No external deliveries yet"
                    emptyDescription="Email and WhatsApp delivery records will appear here as notifications are dispatched."
                    caption="External notification deliveries"
                />
                {deliveries?.last_page > 1 && (
                    <CardBody className="border-t border-[var(--color-border)]">
                        <Pagination
                            currentPage={deliveries.current_page}
                            totalPages={deliveries.last_page}
                            totalItems={deliveries.total}
                            onPageChange={(page) =>
                                router.get('/admin/notifications', { channel, status, page }, { preserveState: true })
                            }
                        />
                    </CardBody>
                )}
            </Card>

            {/* WhatsApp Consent Records */}
            <Card>
                <CardHeader
                    title="WhatsApp Consent Overview"
                    description="Latest opt-in and opt-out records (phone numbers masked)."
                />
                <Table
                    columns={[
                        { key: 'user_name', label: 'User' },
                        { key: 'whatsapp_phone', label: 'Masked Phone' },
                        {
                            key: 'whatsapp_opted_in',
                            label: 'Consent',
                            render: (r) => (
                                <Badge variant={r.whatsapp_opted_in ? 'success' : 'neutral'}>
                                    {r.whatsapp_opted_in ? 'Opted In' : 'Opted Out'}
                                </Badge>
                            ),
                        },
                        { key: 'opt_in_at', label: 'Opt-In Time', render: (r) => r.opt_in_at || '—' },
                        { key: 'opt_out_at', label: 'Opt-Out Time', render: (r) => r.opt_out_at || '—' },
                    ]}
                    rows={consentRecords}
                    emptyTitle="No WhatsApp consent records yet"
                    emptyDescription="Users who opt in or out via Channel Preferences will appear here."
                    caption="WhatsApp consent records"
                />
            </Card>
        </AdminLayout>
    );
}
