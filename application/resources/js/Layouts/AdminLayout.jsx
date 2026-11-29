import {
    BarChart3,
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
        items: [{ key: 'dashboard', label: 'Dashboard', icon: LayoutDashboard, href: '#' }],
    },
    {
        title: 'Operations & Catalog',
        items: [
            { key: 'users', label: 'Users & Profiles', icon: Users, href: '#' },
            { key: 'courses', label: 'Courses & Requirements', icon: GraduationCap, href: '#' },
            { key: 'vehicles', label: 'Vehicles & Maintenance', icon: Car, href: '#' },
            { key: 'enrollments', label: 'Enrollments & Extensions', icon: ShieldCheck, href: '#' },
            { key: 'scheduling', label: 'Scheduling & Attendance', icon: Calendar, href: '#' },
        ],
    },
    {
        title: 'Finance & Records',
        items: [
            { key: 'finance', label: 'Financial Oversight', icon: IndianRupee, href: '#' },
            { key: 'documents', label: 'Templates & Issuance', icon: FileText, href: '#' },
            { key: 'learning', label: 'Learning Centre', icon: BookOpen, href: '#' },
            { key: 'reports', label: 'Reports', icon: BarChart3, href: '#' },
        ],
    },
    {
        title: 'Public & System',
        items: [
            { key: 'website', label: 'Website CMS & SEO', icon: Globe, href: '#' },
            { key: 'settings', label: 'Settings & Audit Logs', icon: Settings, href: '#' },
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
