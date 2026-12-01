import {
    BarChart3,
    Bell,
    BookOpen,
    Calendar,
    Car,
    FileText,
    Globe,
    GraduationCap,
    IndianRupee,
    LayoutDashboard,
    Settings,
    ShieldCheck,
    Users,
} from 'lucide-react';
import AppShell from './AppShell';

const ADMIN_NAV = [
    {
        title: 'Overview',
        items: [
            { key: 'dashboard', label: 'Dashboard', icon: LayoutDashboard, href: '/admin/dashboard' },
            { key: 'notifications', label: 'Notifications', icon: Bell, href: '/notifications' },
        ],
    },
    {
        title: 'Operations & Catalog',
        items: [
            { key: 'users', label: 'Users & Profiles', icon: Users, href: '/admin/users' },
            { key: 'courses', label: 'Courses & Requirements', icon: GraduationCap, href: '/admin/courses' },
            { key: 'vehicles', label: 'Vehicles & Maintenance', icon: Car, href: '/admin/vehicles' },
            { key: 'enrollments', label: 'Enrollments & Extensions', icon: ShieldCheck, href: '/admin/enrollments' },
            { key: 'scheduling', label: 'Scheduling', icon: Calendar, href: '/admin/scheduling' },
            { key: 'attendance', label: 'Attendance & Completion', icon: ShieldCheck, href: '/admin/attendance' },
        ],
    },
    {
        title: 'Finance & Records',
        items: [
            { key: 'finance', label: 'Financial Oversight', icon: IndianRupee, href: '/admin/finance' },
            { key: 'documents', label: 'Templates & Issuance', icon: FileText, href: '/admin/documents' },
            { key: 'learning', label: 'Learning Centre', icon: BookOpen, href: '/admin/learning' },
            { key: 'reports', label: 'Reports', icon: BarChart3, href: '/admin/reports' },
        ],
    },
    {
        title: 'Public & System',
        items: [
            { key: 'website', label: 'Website CMS & SEO', icon: Globe, href: '#' },
            { key: 'permissions', label: 'Role Permissions', icon: ShieldCheck, href: '/admin/permissions' },
            { key: 'notification-deliveries', label: 'Email & WhatsApp Logs', icon: Bell, href: '/admin/notifications' },
            { key: 'audit', label: 'Audit Logs', icon: Settings, href: '/admin/audit-logs' },
        ],
    },
];

export default function AdminLayout({ activeKey = 'dashboard', breadcrumbs = [], children }) {
    return (
        <AppShell
            roleLabel="Admin Panel"
            roleBadgeVariant="info"
            navigation={ADMIN_NAV}
            activeKey={activeKey}
            breadcrumbs={breadcrumbs}
            user={{ name: 'Admin Preview', subtitle: 'System Administrator' }}
        >
            {children}
        </AppShell>
    );
}
