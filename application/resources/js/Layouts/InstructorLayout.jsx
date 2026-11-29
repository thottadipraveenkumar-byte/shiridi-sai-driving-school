import {
    Bell,
    BookOpen,
    Calendar,
    ClipboardCheck,
    FileText,
    IndianRupee,
    LayoutDashboard,
    UserPlus,
} from 'lucide-react';
import AppShell from './AppShell';

const INSTRUCTOR_NAV = [
    {
        title: 'Daily Workflow',
        items: [
            { key: 'dashboard', label: 'Dashboard', icon: LayoutDashboard, href: '/instructor/dashboard' },
            { key: 'students', label: 'Assigned Students', icon: UserPlus, href: '/instructor/students' },
            { key: 'enrollments', label: 'Course Enrollments', icon: ClipboardCheck, href: '/instructor/enrollments' },
            { key: 'calendar', label: 'Training Calendar', icon: Calendar, href: '/instructor/scheduling' },
            { key: 'attendance', label: 'Attendance', icon: ClipboardCheck, href: '/instructor/attendance' },
        ],
    },
    {
        title: 'Billing & Records',
        items: [
            { key: 'billing', label: 'Billing & Payments', icon: IndianRupee, href: '/instructor/finance' },
            { key: 'documents', label: 'Documents & Certificates', icon: FileText, href: '/instructor/documents' },
            { key: 'learning', label: 'Learning Centre', icon: BookOpen, href: '/instructor/learning' },
            { key: 'notifications', label: 'Notifications', icon: Bell, href: '/notifications' },
        ],
    },
];

export default function InstructorLayout({ activeKey = 'dashboard', breadcrumbs = [], children }) {
    return (
        <AppShell
            roleLabel="Instructor Panel"
            roleBadgeVariant="warning"
            navigation={INSTRUCTOR_NAV}
            activeKey={activeKey}
            breadcrumbs={breadcrumbs}
            user={{ name: 'Instructor Preview', subtitle: 'Driving Instructor' }}
        >
            {children}
        </AppShell>
    );
}
