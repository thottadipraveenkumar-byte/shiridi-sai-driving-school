import { Head, Link, router } from '@inertiajs/react';
import { Bell, Check, CheckCheck, ExternalLink, SlidersHorizontal } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import InstructorLayout from '../../Layouts/InstructorLayout';
import StudentLayout from '../../Layouts/StudentLayout';
import PageHeader from '../../Layouts/PageHeader';
import { Badge, Button, Card, CardBody, EmptyState, Pagination } from '../../Components/UI';

const LAYOUT_BY_ROLE = {
    admin: AdminLayout,
    instructor: InstructorLayout,
    student: StudentLayout,
};

const DASHBOARD_BY_ROLE = {
    admin: '/admin/dashboard',
    instructor: '/instructor/dashboard',
    student: '/student/dashboard',
};

export default function NotificationsIndex({
    notificationList,
    unreadCount = 0,
    filter = 'all',
    portalRole = 'student',
}) {
    const Layout = LAYOUT_BY_ROLE[portalRole] || StudentLayout;
    const dashboardHref = DASHBOARD_BY_ROLE[portalRole] || '/';
    const rows = notificationList?.data || [];

    const changeFilter = (nextFilter) => {
        router.get('/notifications', { filter: nextFilter }, { preserveState: true });
    };

    const handlePageChange = (page) => {
        router.get('/notifications', { filter, page }, { preserveState: true });
    };

    const markRead = (id) => {
        router.post(`/notifications/${id}/read`, {}, { preserveScroll: true });
    };

    const openNotification = (item) => {
        if (!item.is_read) {
            router.post(
                `/notifications/${item.id}/read`,
                {},
                {
                    preserveScroll: true,
                    onSuccess: () => router.visit(item.destination || dashboardHref),
                },
            );
        } else {
            router.visit(item.destination || dashboardHref);
        }
    };

    return (
        <Layout
            activeKey="notifications"
            breadcrumbs={[
                { label: 'Dashboard', href: dashboardHref },
                { label: 'Notifications' },
            ]}
        >
            <Head title="Notification Centre" />

            <PageHeader
                title="Notification Centre"
                subtitle={`${unreadCount} unread notification${unreadCount === 1 ? '' : 's'} · Asia/Kolkata`}
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <Link href="/notifications/preferences">
                            <Button size="sm" variant="outline">
                                <SlidersHorizontal className="h-4 w-4" aria-hidden="true" />
                                Channel Preferences
                            </Button>
                        </Link>
                        {unreadCount > 0 && (
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => router.post('/notifications/read-all', {}, { preserveScroll: true })}
                            >
                                <CheckCheck className="h-4 w-4" aria-hidden="true" />
                                Mark all as read
                            </Button>
                        )}
                    </div>
                }
            />

            <div className="mb-4 flex flex-wrap items-center gap-2" role="tablist" aria-label="Notification filters">
                {[
                    { key: 'all', label: 'All' },
                    { key: 'unread', label: `Unread (${unreadCount})` },
                    { key: 'read', label: 'Read' },
                ].map((tab) => {
                    const active = filter === tab.key;
                    return (
                        <button
                            key={tab.key}
                            type="button"
                            role="tab"
                            aria-selected={active}
                            onClick={() => changeFilter(tab.key)}
                            className={`rounded-[var(--radius-control)] px-3 py-1.5 text-xs font-medium transition-colors cursor-pointer ${
                                active
                                    ? 'bg-[var(--color-brand)] text-white'
                                    : 'border border-[var(--color-border)] bg-[var(--color-surface)] text-[var(--color-ink-secondary)] hover:bg-[var(--color-surface-muted)]'
                            }`}
                        >
                            {tab.label}
                        </button>
                    );
                })}
            </div>

            <Card>
                <CardBody className="p-0">
                    {rows.length === 0 ? (
                        <div className="p-6">
                            <EmptyState
                                icon={Bell}
                                title={
                                    filter === 'unread'
                                        ? 'No unread notifications'
                                        : filter === 'read'
                                          ? 'No read notifications'
                                          : 'No notifications yet'
                                }
                                description="Operational alerts for schedules, attendance, payments, documents, and Learning Centre will appear here."
                            />
                        </div>
                    ) : (
                        <ul className="divide-y divide-[var(--color-border)]">
                            {rows.map((item) => (
                                <li
                                    key={item.id}
                                    className={`flex flex-col gap-3 p-4 sm:flex-row sm:items-start sm:justify-between ${
                                        !item.is_read ? 'bg-[var(--color-brand-50)]/35' : ''
                                    }`}
                                >
                                    <div className="flex min-w-0 items-start gap-3">
                                        <span
                                            className={`mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full ${
                                                !item.is_read
                                                    ? 'bg-[var(--color-brand-600)]'
                                                    : 'bg-[var(--color-border-strong)]'
                                            }`}
                                            aria-hidden="true"
                                        />
                                        <div className="min-w-0 space-y-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="text-sm font-semibold text-[var(--color-ink)]">
                                                    {item.title}
                                                </span>
                                                <Badge variant={item.is_read ? 'neutral' : 'brand'}>
                                                    {item.is_read ? 'Read' : 'Unread'}
                                                </Badge>
                                            </div>
                                            <p className="text-sm text-[var(--color-ink-secondary)]">
                                                {item.message}
                                            </p>
                                            <p className="text-xs text-[var(--color-ink-muted)] tabular-nums">
                                                {item.created_at}
                                                {item.read_at ? ` · Read ${item.read_at}` : ''}
                                            </p>
                                        </div>
                                    </div>
                                    <div className="flex shrink-0 flex-wrap items-center gap-2 sm:pl-4">
                                        {!item.is_read && (
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                onClick={() => markRead(item.id)}
                                            >
                                                <Check className="h-3.5 w-3.5" aria-hidden="true" />
                                                Mark read
                                            </Button>
                                        )}
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => openNotification(item)}
                                        >
                                            Open
                                            <ExternalLink className="h-3.5 w-3.5" aria-hidden="true" />
                                        </Button>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </CardBody>
                {notificationList?.last_page > 1 && (
                    <CardBody className="border-t border-[var(--color-border)]">
                        <Pagination
                            currentPage={notificationList.current_page}
                            totalPages={notificationList.last_page}
                            totalItems={notificationList.total}
                            onPageChange={handlePageChange}
                        />
                    </CardBody>
                )}
            </Card>
        </Layout>
    );
}
