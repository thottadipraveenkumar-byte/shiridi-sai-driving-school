import { Head } from '@inertiajs/react';
import { FileDown } from 'lucide-react';
import StudentLayout from '../../../Layouts/StudentLayout';
import PageHeader from '../../../Layouts/PageHeader';
import { Badge, Card, Table } from '../../../Components/UI';

export default function StudentDocumentsIndex({ documents }) {
    const columns = [
        { key: 'document_number', label: 'Doc No', numeric: true },
        { key: 'document_type_label', label: 'Document' },
        { key: 'registration_number', label: 'Reg. No', numeric: true },
        {
            key: 'certificate_number',
            label: 'Certificate No',
            numeric: true,
            render: (d) => d.certificate_number ? <Badge variant="success">{d.certificate_number}</Badge> : '—',
        },
        { key: 'paper_format', label: 'Format' },
        { key: 'issued_at', label: 'Issued (IST)', numeric: true },
        {
            key: 'download',
            label: 'PDF',
            align: 'right',
            render: (d) => (
                <a
                    href={`/student/documents/${d.id}/download`}
                    target="_blank"
                    rel="noreferrer"
                    className="inline-flex items-center gap-1 text-xs font-medium text-[var(--color-brand)] hover:underline"
                >
                    <FileDown className="h-3.5 w-3.5" aria-hidden="true" />
                    Download
                </a>
            ),
        },
    ];

    return (
        <StudentLayout activeKey="documents" breadcrumbs={[{ label: 'Documents & Certificates' }]}>
            <Head title="Documents & Certificates" />
            <PageHeader
                title="My Documents & Certificates"
                subtitle="Read-only access to your issued forms, reports, and completion certificates."
            />

            <Card>
                <Table
                    columns={columns}
                    rows={documents}
                    emptyTitle="No documents issued yet"
                    emptyDescription="Documents and completion certificates issued for your enrollments will appear here."
                    caption="Student issued documents"
                />
            </Card>
        </StudentLayout>
    );
}
