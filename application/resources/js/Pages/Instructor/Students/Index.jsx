import { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import InstructorLayout from '../../../Layouts/InstructorLayout';
import PageHeader from '../../../Layouts/PageHeader';
import { Badge, Button, Card, CardBody, Input, Pagination, Table } from '../../../Components/UI';

export default function InstructorStudentsIndex({ students, filters = {} }) {
    const [search, setSearch] = useState(filters.search || '');
    const rows = Array.isArray(students) ? students : students?.data || [];

    const submitSearch = (e) => {
        e.preventDefault();
        router.get('/instructor/students', { search: search.trim() || undefined }, { preserveState: true });
    };

    const clearSearch = () => {
        setSearch('');
        router.get('/instructor/students', {}, { preserveState: true });
    };

    const handlePageChange = (page) => {
        router.get(
            '/instructor/students',
            { search: filters.search || undefined, page },
            { preserveState: true },
        );
    };

    const columns = [
        {
            key: 'full_name',
            label: 'Student',
            render: (row) => (
                <div>
                    <Link
                        href={`/instructor/students/${row.id}`}
                        className="font-medium text-[var(--color-brand-700)] hover:underline"
                    >
                        {row.full_name}
                    </Link>
                    <div className="text-xs text-[var(--color-ink-muted)]">{row.email}</div>
                </div>
            ),
        },
        {
            key: 'phone',
            label: 'Phone',
            numeric: true,
            render: (row) => row.phone || '—',
        },
        {
            key: 'course_name',
            label: 'Latest Enrollment',
            render: (row) => (
                <div>
                    <div className="text-sm text-[var(--color-ink)]">{row.course_name || '—'}</div>
                    {row.registration_number && (
                        <div className="text-xs text-[var(--color-ink-muted)] tabular-nums">
                            {row.registration_number}
                        </div>
                    )}
                </div>
            ),
        },
        {
            key: 'progress_percentage',
            label: 'Verified Progress',
            render: (row) => (
                <span className="text-sm font-medium tabular-nums text-[var(--color-ink)]">
                    {row.registration_number ? `${row.progress_percentage ?? 0}%` : '—'}
                </span>
            ),
        },
        {
            key: 'next_session_label',
            label: 'Next Session',
            render: (row) => (
                <span className="text-xs text-[var(--color-ink-muted)] tabular-nums">
                    {row.next_session_label || 'None scheduled'}
                </span>
            ),
        },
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
            label: 'Details',
            align: 'right',
            render: (row) => (
                <Link href={`/instructor/students/${row.id}`}>
                    <Button variant="outline" size="sm">
                        View / Edit
                    </Button>
                </Link>
            ),
        },
    ];

    return (
        <InstructorLayout
            activeKey="students"
            breadcrumbs={[
                { label: 'Instructor', href: '/instructor/dashboard' },
                { label: 'Assigned Students' },
            ]}
        >
            <Head title="Assigned Students" />
            <PageHeader
                title="Assigned Students"
                subtitle="Students assigned to your training sessions or enrolled through your intake."
            />

            <Card className="mb-4">
                <CardBody>
                    <form onSubmit={submitSearch} className="flex flex-col gap-3 sm:flex-row sm:items-end">
                        <div className="flex-1">
                            <Input
                                label="Search assigned students"
                                placeholder="Search by student name, email, phone, or registration number..."
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                            />
                        </div>
                        <div className="flex items-center gap-2">
                            <Button type="submit" size="sm">
                                <Search className="h-4 w-4" aria-hidden="true" />
                                Search
                            </Button>
                            {(filters.search || search) && (
                                <Button type="button" variant="outline" size="sm" onClick={clearSearch}>
                                    Clear
                                </Button>
                            )}
                        </div>
                    </form>
                </CardBody>
            </Card>

            <Card>
                <Table
                    columns={columns}
                    rows={rows}
                    emptyTitle="No assigned students found"
                    emptyDescription="Students assigned to your sessions or intake will appear here."
                    caption="Assigned student profiles"
                />
                {!Array.isArray(students) && students?.last_page > 1 && (
                    <CardBody className="border-t border-[var(--color-border)]">
                        <Pagination
                            currentPage={students.current_page}
                            totalPages={students.last_page}
                            totalItems={students.total}
                            onPageChange={handlePageChange}
                        />
                    </CardBody>
                )}
            </Card>
        </InstructorLayout>
    );
}
