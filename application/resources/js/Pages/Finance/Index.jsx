import { useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { FileDown, Plus } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import InstructorLayout from '../../Layouts/InstructorLayout';
import PageHeader from '../../Layouts/PageHeader';
import {
    Alert,
    Badge,
    Button,
    Card,
    CardBody,
    CardHeader,
    Dialog,
    Input,
    Select,
    Table,
    Tabs,
    Textarea,
} from '../../Components/UI';

const INV_BADGE = {
    draft: 'neutral',
    issued: 'info',
    partially_paid: 'warning',
    paid: 'success',
    cancelled: 'danger',
};

export default function FinanceIndex({
    portalRole,
    can,
    totals,
    invoices,
    payments,
    financeEvents,
    enrollments,
    filters,
}) {
    const { flash } = usePage().props;
    const Layout = portalRole === 'admin' ? AdminLayout : InstructorLayout;
    const basePath = portalRole === 'admin' ? '/admin' : '/instructor';

    const [invoiceOpen, setInvoiceOpen] = useState(false);
    const [paymentOpen, setPaymentOpen] = useState(false);
    const [search, setSearch] = useState(filters?.search || '');
    const [statusFilter, setStatusFilter] = useState(filters?.status || '');

    const invoiceForm = useForm({
        course_enrollment_id: enrollments[0]?.id || '',
        issue_immediately: true,
        notes: '',
    });

    const paymentForm = useForm({
        course_enrollment_id: enrollments[0]?.id || '',
        invoice_id: invoices.find((i) => ['issued', 'partially_paid'].includes(i.status))?.id || '',
        amount_received: '',
        payment_date: new Date().toISOString().slice(0, 10),
        payment_method: 'upi',
        external_reference: '',
        submission_token: `pay-${Date.now()}`,
        notes: '',
    });

    const applyFilters = (e) => {
        e.preventDefault();
        router.get(`${basePath}/finance`, {
            ...(search ? { search } : {}),
            ...(statusFilter ? { status: statusFilter } : {}),
        }, { preserveState: true });
    };

    const invoiceColumns = [
        { key: 'invoice_number', label: 'Invoice No', numeric: true },
        { key: 'registration_number', label: 'Reg. No', numeric: true },
        { key: 'student_name', label: 'Student' },
        { key: 'net_payable', label: 'Net Payable', align: 'right', render: (i) => `₹${i.net_payable}` },
        { key: 'net_collected', label: 'Collected', align: 'right', render: (i) => `₹${i.net_collected}` },
        { key: 'outstanding_balance', label: 'Balance', align: 'right', render: (i) => `₹${i.outstanding_balance}` },
        {
            key: 'status',
            label: 'Status',
            render: (i) => <Badge variant={INV_BADGE[i.status] || 'neutral'} dot>{i.status_label}</Badge>,
        },
        {
            key: 'actions',
            label: 'Details',
            align: 'right',
            render: (i) => (
                <Link href={`${basePath}/finance/invoices/${i.id}`}>
                    <Button variant="outline" size="sm">Open</Button>
                </Link>
            ),
        },
    ];

    const paymentColumns = [
        { key: 'payment_reference', label: 'Payment Ref', numeric: true },
        { key: 'student_name', label: 'Student' },
        { key: 'payment_date', label: 'Date', numeric: true },
        { key: 'payment_method', label: 'Method' },
        { key: 'amount_received', label: 'Received', align: 'right', render: (p) => `₹${p.amount_received}` },
        { key: 'unallocated_amount', label: 'Unallocated', align: 'right', render: (p) => `₹${p.unallocated_amount}` },
        {
            key: 'receipt',
            label: 'Receipt (A5)',
            align: 'right',
            render: (p) =>
                p.receipt_id ? (
                    <a
                        href={`${basePath}/finance/receipts/${p.receipt_id}`}
                        target="_blank"
                        rel="noreferrer"
                        className="inline-flex items-center gap-1 text-xs font-medium text-[var(--color-brand)] hover:underline"
                    >
                        <FileDown className="h-3.5 w-3.5" aria-hidden="true" />
                        {p.receipt_number}
                    </a>
                ) : (
                    '—'
                ),
        },
    ];

    const auditColumns = [
        { key: 'created_at', label: 'Timestamp (IST)', numeric: true },
        { key: 'action', label: 'Event', render: (e) => <Badge variant="neutral">{e.action}</Badge> },
        { key: 'actor_name', label: 'Actor' },
        { key: 'reason', label: 'Reason', render: (e) => e.reason || '—' },
    ];

    const tabs = [
        {
            id: 'invoices',
            label: 'Invoices',
            badge: invoices.length,
            content: <Card><Table columns={invoiceColumns} rows={invoices} emptyTitle="No invoices yet" caption="Invoices" /></Card>,
        },
        {
            id: 'payments',
            label: 'Payments & Receipts',
            badge: payments.length,
            content: <Card><Table columns={paymentColumns} rows={payments} emptyTitle="No payments recorded" caption="Payments" /></Card>,
        },
        ...(portalRole === 'admin'
            ? [{
                id: 'audit',
                label: 'Financial Audit History',
                badge: financeEvents.length,
                content: <Card><Table columns={auditColumns} rows={financeEvents} emptyTitle="No financial events yet" caption="Finance audit" /></Card>,
            }]
            : []),
    ];

    return (
        <Layout
            activeKey={portalRole === 'admin' ? 'finance' : 'billing'}
            breadcrumbs={[{ label: portalRole === 'admin' ? 'Admin' : 'Instructor', href: `${basePath}/dashboard` }, { label: 'Finance' }]}
        >
            <Head title="Finance & Billing" />
            <PageHeader
                title={portalRole === 'admin' ? 'Financial Oversight & Ledger' : 'Billing & Payments'}
                subtitle="INR ledger-derived balances, partial payments, and A5 Landscape receipts."
                actions={
                    <div className="flex flex-wrap gap-2">
                        {can.manage_invoices && (
                            <Button size="sm" variant="outline" onClick={() => setInvoiceOpen(true)} disabled={!enrollments.length}>
                                <Plus className="h-4 w-4" aria-hidden="true" />
                                Create Invoice
                            </Button>
                        )}
                        {can.record_payments && (
                            <Button
                                size="sm"
                                onClick={() => {
                                    paymentForm.setData('submission_token', `pay-${Date.now()}`);
                                    setPaymentOpen(true);
                                }}
                                disabled={!enrollments.length}
                            >
                                <Plus className="h-4 w-4" aria-hidden="true" />
                                Record Payment
                            </Button>
                        )}
                    </div>
                }
            />

            {flash?.success && <Alert variant="success" className="mb-4">{flash.success}</Alert>}

            {totals && (
                <div className="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Card><CardHeader title="Net Invoiced" /><CardBody className="text-xl font-semibold tabular-nums">₹{totals.total_invoiced}</CardBody></Card>
                    <Card><CardHeader title="Net Collected" /><CardBody className="text-xl font-semibold tabular-nums text-[var(--color-success)]">₹{totals.total_collected}</CardBody></Card>
                    <Card><CardHeader title="Outstanding Balance" /><CardBody className="text-xl font-semibold tabular-nums text-[var(--color-warning)]">₹{totals.total_outstanding}</CardBody></Card>
                    <Card><CardHeader title="Total Refunded" /><CardBody className="text-xl font-semibold tabular-nums text-[var(--color-danger)]">₹{totals.total_refunded}</CardBody></Card>
                </div>
            )}

            <form onSubmit={applyFilters} className="mb-4 flex flex-wrap items-end gap-2">
                <Input label="Search" value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Invoice, Reg No, Student…" wrapperClassName="w-64" />
                <Select
                    label="Invoice Status"
                    value={statusFilter}
                    onChange={(e) => setStatusFilter(e.target.value)}
                    options={[
                        { value: '', label: 'All Statuses' },
                        { value: 'draft', label: 'Draft' },
                        { value: 'issued', label: 'Issued' },
                        { value: 'partially_paid', label: 'Partially Paid' },
                        { value: 'paid', label: 'Paid' },
                        { value: 'cancelled', label: 'Cancelled' },
                    ]}
                />
                <Button type="submit" size="md">Filter</Button>
            </form>

            <Tabs tabs={tabs} />

            {/* Create Invoice Dialog */}
            <Dialog
                open={invoiceOpen}
                onClose={() => setInvoiceOpen(false)}
                title="Create Enrollment Invoice"
                footer={
                    <>
                        <Button variant="outline" size="sm" onClick={() => setInvoiceOpen(false)}>Cancel</Button>
                        <Button
                            size="sm"
                            loading={invoiceForm.processing}
                            onClick={() => invoiceForm.post(`${basePath}/finance/invoices`, { onSuccess: () => setInvoiceOpen(false) })}
                        >
                            Create & Issue
                        </Button>
                    </>
                }
            >
                <div className="space-y-4">
                    <Select
                        label="Enrollment"
                        required
                        value={invoiceForm.data.course_enrollment_id}
                        onChange={(e) => invoiceForm.setData('course_enrollment_id', e.target.value)}
                        options={enrollments.map((e) => ({ value: e.id, label: e.label }))}
                    />
                    <Textarea label="Notes" rows={2} value={invoiceForm.data.notes} onChange={(e) => invoiceForm.setData('notes', e.target.value)} />
                </div>
            </Dialog>

            {/* Record Payment Dialog */}
            <Dialog
                open={paymentOpen}
                onClose={() => setPaymentOpen(false)}
                title="Record Payment"
                footer={
                    <>
                        <Button variant="outline" size="sm" onClick={() => setPaymentOpen(false)}>Cancel</Button>
                        <Button
                            size="sm"
                            loading={paymentForm.processing}
                            onClick={() => paymentForm.post(`${basePath}/finance/payments`, { onSuccess: () => setPaymentOpen(false) })}
                        >
                            Record Payment
                        </Button>
                    </>
                }
            >
                <div className="space-y-4">
                    <Select
                        label="Enrollment"
                        required
                        value={paymentForm.data.course_enrollment_id}
                        onChange={(e) => paymentForm.setData('course_enrollment_id', e.target.value)}
                        options={enrollments.map((e) => ({ value: e.id, label: e.label }))}
                    />
                    <Select
                        label="Allocate to Invoice (Optional)"
                        value={paymentForm.data.invoice_id}
                        onChange={(e) => paymentForm.setData('invoice_id', e.target.value)}
                        options={[
                            { value: '', label: 'Leave Unallocated' },
                            ...invoices
                                .filter((i) => ['issued', 'partially_paid'].includes(i.status))
                                .map((i) => ({ value: i.id, label: `${i.invoice_number} (Bal: ₹${i.outstanding_balance})` })),
                        ]}
                    />
                    <div className="grid grid-cols-2 gap-3">
                        <Input
                            label="Amount (INR)"
                            type="number"
                            step="0.01"
                            required
                            value={paymentForm.data.amount_received}
                            onChange={(e) => paymentForm.setData('amount_received', e.target.value)}
                            error={paymentForm.errors.amount_received}
                        />
                        <Input
                            label="Payment Date"
                            type="date"
                            required
                            value={paymentForm.data.payment_date}
                            onChange={(e) => paymentForm.setData('payment_date', e.target.value)}
                        />
                    </div>
                    <Select
                        label="Payment Method"
                        value={paymentForm.data.payment_method}
                        onChange={(e) => paymentForm.setData('payment_method', e.target.value)}
                        options={[
                            { value: 'cash', label: 'Cash' },
                            { value: 'upi', label: 'UPI' },
                            { value: 'bank_transfer', label: 'Bank Transfer' },
                            { value: 'card', label: 'Card' },
                            { value: 'other', label: 'Other' },
                        ]}
                    />
                    <Input
                        label="External Reference (UPI/Txn ID)"
                        value={paymentForm.data.external_reference}
                        onChange={(e) => paymentForm.setData('external_reference', e.target.value)}
                    />
                </div>
            </Dialog>
        </Layout>
    );
}
