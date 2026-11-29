import { useState } from 'react';
import { Head, useForm, usePage } from '@inertiajs/react';
import { FileDown, Plus, RefreshCw } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import InstructorLayout from '../../Layouts/InstructorLayout';
import PageHeader from '../../Layouts/PageHeader';
import {
    Alert,
    Badge,
    Button,
    Card,
    Dialog,
    Input,
    Select,
    Table,
    Tabs,
    Textarea,
} from '../../Components/UI';

export default function DocumentsIndex({
    portalRole,
    can,
    issuedDocuments,
    templates,
    documentTypes,
    enrollments,
    invoices,
}) {
    const { flash } = usePage().props;
    const Layout = portalRole === 'admin' ? AdminLayout : InstructorLayout;
    const basePath = portalRole === 'admin' ? '/admin' : '/instructor';

    const [generateOpen, setGenerateOpen] = useState(false);
    const [reissueTarget, setReissueTarget] = useState(null);
    const [editTemplate, setEditTemplate] = useState(null);

    const genForm = useForm({
        document_type: documentTypes[0]?.value || 'admission_form',
        course_enrollment_id: enrollments[0]?.id || '',
        invoice_id: '',
    });

    const reissueForm = useForm({ reason: '' });
    const tplForm = useForm({
        name: '',
        header_text: '',
        footer_text: '',
        body_intro: '',
        effective_date: '',
        is_active: true,
        change_reason: '',
    });

    const filteredInvoices = invoices.filter(
        (inv) => Number(inv.course_enrollment_id) === Number(genForm.data.course_enrollment_id)
    );

    const openEditTemplate = (tpl) => {
        setEditTemplate(tpl);
        tplForm.setData({
            name: tpl.name,
            header_text: tpl.header_text || '',
            footer_text: tpl.footer_text || '',
            body_intro: tpl.body_intro || '',
            effective_date: tpl.effective_date || '',
            is_active: tpl.is_active,
            change_reason: '',
        });
        tplForm.clearErrors();
    };

    const docColumns = [
        { key: 'document_number', label: 'Doc No', numeric: true },
        { key: 'document_type_label', label: 'Type' },
        { key: 'registration_number', label: 'Reg. No', numeric: true },
        { key: 'student_name', label: 'Student' },
        {
            key: 'version',
            label: 'Version',
            render: (d) => (
                <Badge variant="neutral">
                    v{d.version_number} (TPL v{d.template_version_number})
                </Badge>
            ),
        },
        { key: 'paper_format', label: 'Format' },
        { key: 'issued_at', label: 'Issued (IST)', numeric: true },
        {
            key: 'actions',
            label: 'Actions',
            align: 'right',
            render: (d) => (
                <div className="inline-flex items-center gap-2">
                    <a
                        href={`${basePath}/documents/${d.id}/download`}
                        target="_blank"
                        rel="noreferrer"
                        className="inline-flex items-center gap-1 text-xs font-medium text-[var(--color-brand)] hover:underline"
                    >
                        <FileDown className="h-3.5 w-3.5" aria-hidden="true" />
                        PDF
                    </a>
                    {can.reissue && (
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => {
                                setReissueTarget(d);
                                reissueForm.reset();
                            }}
                        >
                            <RefreshCw className="h-3 w-3" aria-hidden="true" />
                            Reissue
                        </Button>
                    )}
                </div>
            ),
        },
    ];

    const tplColumns = [
        { key: 'name', label: 'Template Name' },
        { key: 'paper_format', label: 'Format' },
        { key: 'current_version', label: 'Version', render: (t) => <Badge variant="info">v{t.current_version}</Badge> },
        { key: 'effective_date', label: 'Effective Date', numeric: true },
        {
            key: 'actions',
            label: 'Edit',
            align: 'right',
            render: (t) => (
                <Button variant="outline" size="sm" onClick={() => openEditTemplate(t)}>
                    New Version
                </Button>
            ),
        },
    ];

    const tabs = [
        {
            id: 'issued',
            label: 'Issued Documents',
            badge: issuedDocuments.length,
            content: (
                <Card>
                    <Table
                        columns={docColumns}
                        rows={issuedDocuments}
                        emptyTitle="No documents issued yet"
                        emptyDescription="Generate a Form-14, Admission Form, Report, Invoice, or Completion Certificate."
                        caption="Issued documents"
                    />
                </Card>
            ),
        },
        ...(can.manage_templates
            ? [{
                id: 'templates',
                label: 'Document Templates & Versions',
                badge: templates.length,
                content: (
                    <Card>
                        <Table columns={tplColumns} rows={templates} caption="Document templates" />
                    </Card>
                ),
            }]
            : []),
    ];

    return (
        <Layout
            activeKey="documents"
            breadcrumbs={[{ label: portalRole === 'admin' ? 'Admin' : 'Instructor', href: `${basePath}/dashboard` }, { label: 'Documents' }]}
        >
            <Head title="Documents & Certificates" />
            <PageHeader
                title="Documents & Certificates"
                subtitle="Versioned A4/A5 PDF generation backed by immutable snapshots and private storage."
                actions={
                    can.generate && (
                        <Button size="sm" onClick={() => setGenerateOpen(true)} disabled={!enrollments.length}>
                            <Plus className="h-4 w-4" aria-hidden="true" />
                            Generate Document
                        </Button>
                    )
                }
            />

            {flash?.success && <Alert variant="success" className="mb-4">{flash.success}</Alert>}

            <Tabs tabs={tabs} />

            {/* Generate Document Dialog */}
            <Dialog
                open={generateOpen}
                onClose={() => setGenerateOpen(false)}
                title="Generate & Issue Document"
                description="Completion Certificates require validated completion and cannot bypass completion gates."
                footer={
                    <>
                        <Button variant="outline" size="sm" onClick={() => setGenerateOpen(false)}>Cancel</Button>
                        <Button
                            size="sm"
                            loading={genForm.processing}
                            onClick={() =>
                                genForm.post(`${basePath}/documents/generate`, {
                                    onSuccess: () => setGenerateOpen(false),
                                })
                            }
                        >
                            Generate PDF
                        </Button>
                    </>
                }
            >
                <div className="space-y-4">
                    <Select
                        label="Document Type"
                        required
                        value={genForm.data.document_type}
                        onChange={(e) => genForm.setData('document_type', e.target.value)}
                        error={genForm.errors.document_type}
                        options={documentTypes}
                    />
                    <Select
                        label="Enrollment"
                        required
                        value={genForm.data.course_enrollment_id}
                        onChange={(e) => genForm.setData({ ...genForm.data, course_enrollment_id: e.target.value, invoice_id: '' })}
                        error={genForm.errors.enrollment || genForm.errors.course_enrollment_id}
                        options={enrollments.map((e) => ({ value: e.id, label: e.label }))}
                    />
                    {genForm.data.document_type === 'invoice' && (
                        <Select
                            label="Select Invoice"
                            required
                            value={genForm.data.invoice_id}
                            onChange={(e) => genForm.setData('invoice_id', e.target.value)}
                            error={genForm.errors.invoice_id}
                            placeholder="Choose invoice"
                            options={filteredInvoices.map((i) => ({ value: i.id, label: i.invoice_number }))}
                        />
                    )}
                </div>
            </Dialog>

            {/* Reissue Dialog */}
            <Dialog
                open={Boolean(reissueTarget)}
                onClose={() => setReissueTarget(null)}
                title={`Reissue ${reissueTarget?.document_number}`}
                description="Retains the original issued document and creates a new version with an audit reason."
                footer={
                    <>
                        <Button variant="outline" size="sm" onClick={() => setReissueTarget(null)}>Cancel</Button>
                        <Button
                            size="sm"
                            loading={reissueForm.processing}
                            onClick={() =>
                                reissueForm.post(`${basePath}/documents/${reissueTarget.id}/reissue`, {
                                    onSuccess: () => setReissueTarget(null),
                                })
                            }
                        >
                            Confirm Reissue
                        </Button>
                    </>
                }
            >
                <Input
                    label="Reissue Reason"
                    required
                    value={reissueForm.data.reason}
                    onChange={(e) => reissueForm.setData('reason', e.target.value)}
                    error={reissueForm.errors.reason}
                />
            </Dialog>

            {/* Template Version Dialog */}
            <Dialog
                open={Boolean(editTemplate)}
                onClose={() => setEditTemplate(null)}
                title={`Update Template: ${editTemplate?.name}`}
                description="Creates a new template version without altering previously issued documents."
                footer={
                    <>
                        <Button variant="outline" size="sm" onClick={() => setEditTemplate(null)}>Cancel</Button>
                        <Button
                            size="sm"
                            loading={tplForm.processing}
                            onClick={() =>
                                tplForm.put(`/admin/documents/templates/${editTemplate.id}`, {
                                    onSuccess: () => setEditTemplate(null),
                                })
                            }
                        >
                            Publish New Version
                        </Button>
                    </>
                }
            >
                <div className="space-y-4">
                    <Input label="Template Name" required value={tplForm.data.name} onChange={(e) => tplForm.setData('name', e.target.value)} />
                    <Input label="Header Branding" value={tplForm.data.header_text} onChange={(e) => tplForm.setData('header_text', e.target.value)} />
                    <Input label="Footer Note" value={tplForm.data.footer_text} onChange={(e) => tplForm.setData('footer_text', e.target.value)} />
                    <Textarea label="Intro Copy" rows={2} value={tplForm.data.body_intro} onChange={(e) => tplForm.setData('body_intro', e.target.value)} />
                    <Input label="Effective Date" type="date" required value={tplForm.data.effective_date} onChange={(e) => tplForm.setData('effective_date', e.target.value)} />
                    <Input label="Change Reason" required value={tplForm.data.change_reason} onChange={(e) => tplForm.setData('change_reason', e.target.value)} error={tplForm.errors.change_reason} />
                </div>
            </Dialog>
        </Layout>
    );
}
