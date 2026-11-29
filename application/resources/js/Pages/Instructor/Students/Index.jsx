import { Head, Link } from '@inertiajs/react';
import InstructorLayout from '../../../Layouts/InstructorLayout';
import PageHeader from '../../../Layouts/PageHeader';
import { Badge, Button, Card, Table } from '../../../Components/UI';

export default function InstructorStudentsIndex({ students }) {
    const columns = [
        { key: 'full_name', label: 'Student Name' },
        { key: 'email', label: 'Email' },
        { key: 'phone', label: 'Phone', numeric: true, render: (row) => row.phone || '—' },
        {
            key: 'is_active',
            label: 'Account',
            render: (row) => (
                <Badge variant={row.is_active ? 'success' : 'danger'} dot>
                    {row.is_active ? 'Active' : 'Inactive'}
                </Badge>
            ),
        },
        {
            key: 'actions',
            label: 'Profile',
            align: 'right',
            render: (row) => (
                <Link href={`/instructor/students/${row.id}`}>
                    <Button variant="outline" size="sm">View / Edit</Button>
                </Link>
            ),
        },
    ];

    return (
        <InstructorLayout
            activeKey="students"
            breadcrumbs={[{ label: 'Instructor', href: '/instructor/dashboard' }, { label: 'Student Profiles' }]}
        >
            <Head title="Student Profiles" />
            <PageHeader
                title="Student Profiles"
                subtitle="View and update student intake profile details. Enrollments and billing begin in Milestones 3 & 6."
            />

            <Card>
                <Table
                    columns={columns}
                    rows={students}
                    emptyTitle="No student profiles yet"
                    emptyDescription="Student accounts created by Admin will appear here."
                    caption="Student profiles"
                />
            </Card>
        </InstructorLayout>
    );
}
