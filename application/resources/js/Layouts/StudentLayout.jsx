import {
    Bell,
    BookOpen,
    Calendar,
    FileText,
    GraduationCap,
    IndianRupee,
    LayoutDashboard,
    User,
} from 'lucide-react';
import AppShell from './AppShell';

const STUDENT_NAV = [
    {
        title: 'My Training',
        items: [
            { key: 'dashboard', label: 'Dashboard', icon: LayoutDashboard, href: '/student/dashboard' },
            { key: 'course', label: 'My Course & Validity', icon: GraduationCap, href: '/student/courses' },
            { key: 'schedule', label: 'Training Schedule', icon: Calendar, href: '/student/schedule' },
            { key: 'learning', label: 'Learning Centre', icon: BookOpen, href: '/student/learning' },
        ],
    },
    {
        title: 'Records & Account',
        items: [
            { key: 'finance', label: 'Fees & Payments', icon: IndianRupee, href: '/student/finance' },
            { key: 'documents', label: 'Documents & Certificates', icon: FileText, href: '/student/documents' },
            { key: 'notifications', label: 'Notifications', icon: Bell, href: '/notifications' },
            { key: 'profile', label: 'My Profile', icon: User, href: '/student/profile' },
        ],
    },
];

export default function StudentLayout({ activeKey = 'dashboard', breadcrumbs = [], children }) {
    return (
        <AppShell
            roleLabel="Student Portal"
            roleBadgeVariant="success"
            navigation={STUDENT_NAV}
            activeKey={activeKey}
            breadcrumbs={breadcrumbs}
            user={{ name: 'Student Preview', subtitle: 'Learner' }}
        >
            {children}
        </AppShell>
    );
}
