import { useEffect, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import {
    Bell,
    ChevronDown,
    LogOut,
    Menu,
    PanelLeftClose,
    PanelLeftOpen,
    Search,
    Settings,
    User,
    X,
} from 'lucide-react';
import BrandMark from '../Components/BrandMark';
import { Badge, Breadcrumbs, Button, Dialog, Dropdown, EmptyState } from '../Components/UI';

export default function AppShell({
    roleLabel = 'Portal',
    roleBadgeVariant = 'neutral',
    navigation = [],
    activeKey,
    breadcrumbs = [],
    user = { name: 'Demo User', subtitle: 'Role Preview' },
    children,
}) {
    const [mobileOpen, setMobileOpen] = useState(false);
    const [collapsed, setCollapsed] = useState(false);
    const [searchOpen, setSearchOpen] = useState(false);
    const [notifOpen, setNotifOpen] = useState(false);

    useEffect(() => {
        if (!mobileOpen) return;
        const onKeyDown = (e) => {
            if (e.key === 'Escape') setMobileOpen(false);
        };
        document.addEventListener('keydown', onKeyDown);
        return () => document.removeEventListener('keydown', onKeyDown);
    }, [mobileOpen]);

    const renderNavContent = (isCompact = false) => (
        <nav aria-label={`${roleLabel} navigation`} className="flex-1 overflow-y-auto px-3 py-4 space-y-5">
            {navigation.map((group, groupIdx) => (
                <div key={group.title || groupIdx}>
                    {group.title && !isCompact && (
                        <p className="px-2.5 mb-1.5 text-[11px] font-semibold uppercase tracking-wider text-[var(--color-ink-muted)]">
                            {group.title}
                        </p>
                    )}
                    <ul className="space-y-0.5">
                        {group.items.map((item) => {
                            const Icon = item.icon;
                            const isActive = item.key === activeKey;
                            const classes = `flex items-center gap-2.5 rounded-[var(--radius-control)] px-2.5 py-2 text-sm font-medium transition-colors duration-150 ${
                                isActive
                                    ? 'bg-[var(--color-brand)] text-white'
                                    : 'text-[var(--color-ink-secondary)] hover:bg-[var(--color-surface-muted)] hover:text-[var(--color-ink)]'
                            } ${isCompact ? 'justify-center' : ''}`;

                            return (
                                <li key={item.key}>
                                    {item.href && item.href !== '#' ? (
                                        <Link
                                            href={item.href}
                                            onClick={() => setMobileOpen(false)}
                                            title={isCompact ? item.label : undefined}
                                            aria-current={isActive ? 'page' : undefined}
                                            className={classes}
                                        >
                                            {Icon && <Icon className="h-4 w-4 shrink-0" aria-hidden="true" />}
                                            {!isCompact && <span className="truncate">{item.label}</span>}
                                        </Link>
                                    ) : (
                                        <button
                                            type="button"
                                            onClick={() => setMobileOpen(false)}
                                            title={isCompact ? item.label : undefined}
                                            aria-current={isActive ? 'page' : undefined}
                                            className={`w-full text-left cursor-pointer ${classes}`}
                                        >
                                            {Icon && <Icon className="h-4 w-4 shrink-0" aria-hidden="true" />}
                                            {!isCompact && <span className="truncate">{item.label}</span>}
                                        </button>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                </div>
            ))}
        </nav>
    );

    const { auth, notifications } = usePage().props;
    const activeUser = auth?.user || user;
    const isAuthenticated = Boolean(auth?.user);
    const unreadCount = notifications?.unread_count ?? 0;
    const recentNotifications = notifications?.recent ?? [];

    const openNotification = (item) => {
        setNotifOpen(false);
        if (!isAuthenticated) return;

        if (!item.is_read) {
            router.post(
                `/notifications/${item.id}/read`,
                {},
                {
                    preserveScroll: true,
                    onSuccess: () => router.visit(item.destination || '/notifications'),
                },
            );
        } else {
            router.visit(item.destination || '/notifications');
        }
    };

    const profileItems = [
        ...(isAuthenticated
            ? [
                  { label: 'Account & Password', icon: User, href: '/profile' },
                  { divider: true },
                  {
                      label: 'Sign Out',
                      icon: LogOut,
                      danger: true,
                      onClick: () => router.post('/logout'),
                  },
              ]
            : [
                  { label: 'Profile (Preview)', icon: User, onClick: () => {} },
                  { label: 'Preferences (Preview)', icon: Settings, onClick: () => {} },
                  { divider: true },
                  { label: 'Sign Out (Preview)', icon: LogOut, danger: true, disabled: true },
              ]),
    ];

    return (
        <div className="min-h-screen bg-[var(--color-canvas)] text-[var(--color-ink)] flex">
            <a
                href="#main-content"
                className="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-md focus:bg-[var(--color-brand)] focus:px-3 focus:py-2 focus:text-sm focus:font-medium focus:text-white"
            >
                Skip to main content
            </a>

            {/* Desktop Persistent Sidebar */}
            <aside
                className={`hidden lg:flex lg:flex-col lg:shrink-0 border-r border-[var(--color-border)] bg-[var(--color-surface)] transition-[width] duration-150 ${
                    collapsed ? 'lg:w-[72px]' : 'lg:w-64'
                }`}
            >
                <div className="flex h-16 items-center justify-between border-b border-[var(--color-border)] px-4">
                    <BrandMark compact={collapsed} />
                    {!collapsed && (
                        <button
                            type="button"
                            onClick={() => setCollapsed(true)}
                            aria-label="Collapse sidebar"
                            className="rounded-md p-1.5 text-[var(--color-ink-muted)] hover:bg-[var(--color-surface-muted)] hover:text-[var(--color-ink)] cursor-pointer"
                        >
                            <PanelLeftClose className="h-4 w-4" aria-hidden="true" />
                        </button>
                    )}
                </div>

                {collapsed ? (
                    <div className="flex justify-center border-b border-[var(--color-border)] py-2">
                        <button
                            type="button"
                            onClick={() => setCollapsed(false)}
                            aria-label="Expand sidebar"
                            className="rounded-md p-1.5 text-[var(--color-ink-muted)] hover:bg-[var(--color-surface-muted)] hover:text-[var(--color-ink)] cursor-pointer"
                        >
                            <PanelLeftOpen className="h-4 w-4" aria-hidden="true" />
                        </button>
                    </div>
                ) : (
                    <div className="border-b border-[var(--color-border)] px-4 py-2.5">
                        <Badge variant={roleBadgeVariant} dot>
                            {roleLabel}
                        </Badge>
                    </div>
                )}

                {renderNavContent(collapsed)}
            </aside>

            {/* Mobile Slide-Over Sidebar */}
            {mobileOpen && (
                <div className="fixed inset-0 z-50 flex lg:hidden">
                    <div
                        aria-hidden="true"
                        onClick={() => setMobileOpen(false)}
                        className="fixed inset-0 bg-slate-900/40"
                    />
                    <aside className="relative z-10 flex w-72 max-w-[85vw] flex-col border-r border-[var(--color-border)] bg-[var(--color-surface)] shadow-xl">
                        <div className="flex h-16 items-center justify-between border-b border-[var(--color-border)] px-4">
                            <BrandMark />
                            <button
                                type="button"
                                onClick={() => setMobileOpen(false)}
                                aria-label="Close navigation menu"
                                className="rounded-md p-1.5 text-[var(--color-ink-muted)] hover:bg-[var(--color-surface-muted)] hover:text-[var(--color-ink)] cursor-pointer"
                            >
                                <X className="h-5 w-5" aria-hidden="true" />
                            </button>
                        </div>
                        <div className="border-b border-[var(--color-border)] px-4 py-2.5">
                            <Badge variant={roleBadgeVariant} dot>
                                {roleLabel}
                            </Badge>
                        </div>
                        {renderNavContent(false)}
                    </aside>
                </div>
            )}

            {/* Main Content Column */}
            <div className="flex min-w-0 flex-1 flex-col">
                <header className="sticky top-0 z-30 flex h-16 items-center justify-between gap-3 border-b border-[var(--color-border)] bg-[var(--color-surface)] px-4 sm:px-6">
                    <div className="flex min-w-0 items-center gap-3">
                        <button
                            type="button"
                            onClick={() => setMobileOpen(true)}
                            aria-label="Open navigation menu"
                            className="rounded-md p-2 text-[var(--color-ink-secondary)] hover:bg-[var(--color-surface-muted)] lg:hidden cursor-pointer"
                        >
                            <Menu className="h-5 w-5" aria-hidden="true" />
                        </button>
                        <div className="hidden sm:block truncate">
                            {breadcrumbs.length > 0 ? (
                                <Breadcrumbs items={breadcrumbs} />
                            ) : (
                                <span className="text-sm font-medium text-[var(--color-ink-secondary)]">
                                    {roleLabel}
                                </span>
                            )}
                        </div>
                    </div>

                    <div className="flex items-center gap-2">
                        {/* Search UI Placeholder */}
                        <button
                            type="button"
                            onClick={() => setSearchOpen(true)}
                            aria-label="Open global search"
                            className="inline-flex h-9 items-center gap-2 rounded-[var(--radius-control)] border border-[var(--color-border)] bg-[var(--color-canvas)] px-3 text-xs text-[var(--color-ink-muted)] hover:border-[var(--color-border-strong)] hover:text-[var(--color-ink)] cursor-pointer"
                        >
                            <Search className="h-3.5 w-3.5" aria-hidden="true" />
                            <span className="hidden md:inline">Search…</span>
                            <kbd className="hidden md:inline rounded border border-[var(--color-border)] bg-white px-1.5 py-0.5 text-[10px] font-mono">
                                Ctrl K
                            </kbd>
                        </button>

                        {/* Notification Centre */}
                        <div className="relative">
                            <button
                                type="button"
                                onClick={() => setNotifOpen((prev) => !prev)}
                                aria-label={`Notifications${unreadCount > 0 ? ` (${unreadCount} unread)` : ''}`}
                                aria-expanded={notifOpen}
                                className="relative inline-flex h-9 min-w-[36px] items-center justify-center gap-1 rounded-[var(--radius-control)] border border-[var(--color-border)] bg-[var(--color-surface)] px-2 text-[var(--color-ink-secondary)] hover:bg-[var(--color-surface-muted)] cursor-pointer"
                            >
                                <Bell className="h-4 w-4 shrink-0" aria-hidden="true" />
                                {unreadCount > 0 && (
                                    <span className="inline-flex h-4 min-w-[16px] items-center justify-center rounded-full bg-[var(--color-brand)] px-1 text-[10px] font-semibold tabular-nums text-white">
                                        {unreadCount > 99 ? '99+' : unreadCount}
                                    </span>
                                )}
                            </button>
                            {notifOpen && (
                                <div
                                    role="dialog"
                                    aria-label="Notifications panel"
                                    className="fixed left-4 right-4 top-16 z-40 rounded-[var(--radius-card)] border border-[var(--color-border)] bg-[var(--color-surface)] shadow-md sm:absolute sm:left-auto sm:right-0 sm:top-auto sm:mt-2 sm:w-80"
                                >
                                    <div className="flex items-center justify-between border-b border-[var(--color-border)] px-4 py-2.5">
                                        <span className="text-sm font-semibold text-[var(--color-ink)]">
                                            Notifications
                                        </span>
                                        <div className="flex items-center gap-2">
                                            {isAuthenticated && unreadCount > 0 && (
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        router.post('/notifications/read-all', {}, { preserveScroll: true })
                                                    }
                                                    className="text-xs font-medium text-[var(--color-brand-700)] hover:underline cursor-pointer"
                                                >
                                                    Mark all read
                                                </button>
                                            )}
                                            <button
                                                type="button"
                                                onClick={() => setNotifOpen(false)}
                                                aria-label="Close notifications"
                                                className="text-[var(--color-ink-muted)] hover:text-[var(--color-ink)] cursor-pointer"
                                            >
                                                <X className="h-4 w-4" aria-hidden="true" />
                                            </button>
                                        </div>
                                    </div>
                                    {recentNotifications.length === 0 ? (
                                        <EmptyState
                                            icon={Bell}
                                            title="No notifications yet"
                                            description="You are all caught up."
                                        />
                                    ) : (
                                        <ul className="max-h-80 divide-y divide-[var(--color-border)] overflow-y-auto">
                                            {recentNotifications.map((item) => (
                                                <li key={item.id}>
                                                    <button
                                                        type="button"
                                                        onClick={() => openNotification(item)}
                                                        className={`w-full px-4 py-3 text-left transition-colors hover:bg-[var(--color-surface-subtle)] cursor-pointer ${
                                                            !item.is_read ? 'bg-[var(--color-brand-50)]/40' : ''
                                                        }`}
                                                    >
                                                        <div className="flex items-start gap-2">
                                                            <span
                                                                className={`mt-1.5 h-2 w-2 shrink-0 rounded-full ${
                                                                    !item.is_read
                                                                        ? 'bg-[var(--color-brand-600)]'
                                                                        : 'bg-transparent'
                                                                }`}
                                                                aria-hidden="true"
                                                            />
                                                            <div className="min-w-0 flex-1">
                                                                <p className="truncate text-xs font-semibold text-[var(--color-ink)]">
                                                                    {item.title}
                                                                </p>
                                                                <p className="mt-0.5 line-clamp-2 text-xs text-[var(--color-ink-muted)]">
                                                                    {item.message}
                                                                </p>
                                                                <p className="mt-1 text-[11px] text-[var(--color-ink-subtle)]">
                                                                    {item.created_at_relative}
                                                                </p>
                                                            </div>
                                                        </div>
                                                    </button>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                    {isAuthenticated && (
                                        <div className="border-t border-[var(--color-border)] px-4 py-2 text-center">
                                            <Link
                                                href="/notifications"
                                                onClick={() => setNotifOpen(false)}
                                                className="text-xs font-medium text-[var(--color-brand-700)] hover:underline"
                                            >
                                                View all notifications
                                            </Link>
                                        </div>
                                    )}
                                </div>
                            )}
                        </div>

                        {/* User Profile Menu */}
                        <Dropdown
                            items={profileItems}
                            trigger={({ open }) => (
                                <button
                                    type="button"
                                    aria-expanded={open}
                                    aria-haspopup="menu"
                                    className="inline-flex h-9 items-center gap-2 rounded-[var(--radius-control)] border border-[var(--color-border)] bg-[var(--color-surface)] px-2.5 text-sm hover:bg-[var(--color-surface-muted)] cursor-pointer"
                                >
                                    <span className="flex h-6 w-6 items-center justify-center rounded-full bg-[var(--color-brand)] text-[11px] font-semibold text-white">
                                        {activeUser.name?.slice(0, 2).toUpperCase() || 'DU'}
                                    </span>
                                    <span className="hidden sm:block text-left leading-tight">
                                        <span className="block text-xs font-medium text-[var(--color-ink)]">
                                            {activeUser.name}
                                        </span>
                                    </span>
                                    <ChevronDown className="h-3.5 w-3.5 text-[var(--color-ink-muted)]" aria-hidden="true" />
                                </button>
                            )}
                        />
                    </div>
                </header>

                <main id="main-content" className="flex-1 px-4 py-6 sm:px-6 lg:px-8">
                    <div className="mx-auto max-w-7xl">{children}</div>
                </main>
            </div>

            <Dialog
                open={searchOpen}
                onClose={() => setSearchOpen(false)}
                title="Global Search (Placeholder)"
                description="Shell-level search trigger. Operational search across students, schedules, and invoices will be wired in later milestones."
                footer={
                    <Button variant="outline" size="sm" onClick={() => setSearchOpen(false)}>
                        Close
                    </Button>
                }
            >
                <p className="text-sm text-[var(--color-ink-secondary)]">
                    No business queries are active in Milestone 1.
                </p>
            </Dialog>
        </div>
    );
}
