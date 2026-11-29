import { useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { FileDown } from 'lucide-react';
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
} from '../../Components/UI';

export default function InvoiceShow({ portalRole, can, invoice, summary }) {
    const { flash } = usePage().props;
    const Layout = portalRole === 'admin' ? AdminLayout : InstructorLayout;
    const basePath = portalRole === 'admin' ? '/admin' : '/instructor';

    const [discountOpen, setDiscountOpen] = useState(false);
    const [paymentOpen, setPaymentOpen] = useState(false);
    const [refundOpen, setRefundOpen] = useState(false);
    const [adjustOpen, setAdjustOpen] = useState(false);
    const [cancelOpen, setCancelOpen] = useState(false);

    const discountForm = useForm({ discount_type: 'fixed', discount_value: '', reason: '' });
    const paymentForm = useForm({
        course_enrollment_id: invoice.course_enrollment_id,
        invoice_id: invoice.id,
        amount_received: summary.outstanding_balance,
        payment_date: new Date().toISOString().slice(0, 10),
        payment_method: 'cash',
        external_reference: '',
        submission_token: `invpay-${Date.now()}`,
    });
    const refundForm = useForm({
        payment_id: invoice.allocations?.[0]?.payment_id || '',
        refund_amount: '',
        refund_method: 'cash',
        refund_reference: '',
        reason: '',
        submission_token: `rfd-${Date.now()}`,
    });
    const adjForm = useForm({
        adjustment_type: 'credit_adjustment',
        direction: 'credit',
        amount: '',
        reason: '',
    });
    const cancelForm = useForm({ reason: '' });

    return (
        <Layout
            activeKey={portalRole === 'admin' ? 'finance' : 'billing'}
            breadcrumbs={[
                { label: 'Finance', href: `${basePath}/finance` },
                { label: invoice.invoice_number },
            ]}
        >
            <Head title={`Invoice ${invoice.invoice_number}`} />
            <PageHeader
                title={invoice.invoice_number}
                subtitle={`${invoice.student_name} (${invoice.registration_number}) — ${invoice.course_name}`}
                actions={
                    <div className="flex flex-wrap gap-2">
                        <Link href={`${basePath}/finance`}><Button variant="outline" size="sm">Back</Button></Link>
                        {can.manage_invoices && invoice.status === 'draft' && (
                            <Button size="sm" onClick={() => router.patch(`${basePath}/finance/invoices/${invoice.id}/issue`)}>Issue Invoice</Button>
                        )}
                        {can.apply_discounts && invoice.status !== 'cancelled' && (
                            <Button variant="outline" size="sm" onClick={() => setDiscountOpen(true)}>Apply Discount</Button>
                        )}
                        {can.record_payments && ['issued', 'partially_paid'].includes(invoice.status) && (
                            <Button size="sm" onClick={() => { paymentForm.setData('submission_token', `invpay-${Date.now()}`); setPaymentOpen(true); }}>Record Payment</Button>
                        )}
                        {can.process_refunds && Number(summary.net_collected) > 0 && (
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => {
                                    refundForm.setData({
                                        ...refundForm.data,
                                        payment_id: invoice.allocations?.[0]?.payment_id || '',
                                        submission_token: `rfd-${Date.now()}`,
                                    });
                                    refundForm.clearErrors();
                                    setRefundOpen(true);
                                }}
                            >
                                Refund
                            </Button>
                        )}
                        {can.manage_adjustments && invoice.status !== 'cancelled' && (
                            <Button variant="outline" size="sm" onClick={() => setAdjustOpen(true)}>Adjustment</Button>
                        )}
                        {can.manage_invoices && invoice.status !== 'cancelled' && Number(summary.net_collected) === 0 && (
                            <Button variant="danger" size="sm" onClick={() => setCancelOpen(true)}>Cancel Invoice</Button>
                        )}
                    </div>
                }
            />

            {flash?.success && <Alert variant="success" className="mb-4">{flash.success}</Alert>}

            <div className="space-y-6">
                <div className="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-6">
                    <Card><CardHeader title="Original" /><CardBody className="font-semibold tabular-nums">₹{summary.original_amount}</CardBody></Card>
                    <Card><CardHeader title="Discounts" /><CardBody className="font-semibold tabular-nums">₹{summary.discount_total}</CardBody></Card>
                    <Card><CardHeader title="Adjustments" /><CardBody className="font-semibold tabular-nums">+₹{summary.debit_adjustments} / -₹{summary.credit_adjustments}</CardBody></Card>
                    <Card><CardHeader title="Net Payable" /><CardBody className="font-semibold tabular-nums">₹{summary.net_payable}</CardBody></Card>
                    <Card><CardHeader title="Net Collected" /><CardBody className="font-semibold tabular-nums text-[var(--color-success)]">₹{summary.net_collected}</CardBody></Card>
                    <Card><CardHeader title="Balance" /><CardBody className="font-semibold tabular-nums text-[var(--color-warning)]">₹{summary.outstanding_balance}</CardBody></Card>
                </div>

                <Card>
                    <CardHeader title="Receipts & Allocations" action={<Badge variant="info">{invoice.status_label}</Badge>} />
                    <Table
                        columns={[
                            { key: 'receipt_number', label: 'Receipt No', numeric: true },
                            { key: 'amount_allocated', label: 'Allocated', align: 'right', render: (r) => `₹${r.amount_allocated}` },
                            { key: 'issued_at', label: 'Issued (IST)', numeric: true },
                            {
                                key: 'pdf',
                                label: 'A5 PDF',
                                align: 'right',
                                render: (r) => (
                                    <a href={`${basePath}/finance/receipts/${r.id}`} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-xs font-medium text-[var(--color-brand)] hover:underline">
                                        <FileDown className="h-3.5 w-3.5" aria-hidden="true" />
                                        Download
                                    </a>
                                ),
                            },
                        ]}
                        rows={invoice.receipts}
                        emptyTitle="No receipts issued yet"
                        caption="Invoice receipts"
                    />
                </Card>

                {invoice.discounts.length > 0 && (
                    <Card>
                        <CardHeader title="Approved Discounts (Immutable)" />
                        <Table
                            columns={[
                                { key: 'discount_type', label: 'Type' },
                                { key: 'calculated_amount', label: 'Amount', align: 'right', render: (d) => `₹${d.calculated_amount}` },
                                { key: 'reason', label: 'Reason' },
                                { key: 'authorized_by', label: 'Authorized By' },
                                { key: 'created_at', label: 'Timestamp', numeric: true },
                            ]}
                            rows={invoice.discounts}
                            caption="Invoice discounts"
                        />
                    </Card>
                )}

                {invoice.refunds.length > 0 && (
                    <Card>
                        <CardHeader title="Refunds" />
                        <Table
                            columns={[
                                { key: 'refund_number', label: 'Refund No', numeric: true },
                                { key: 'refund_amount', label: 'Amount', align: 'right', render: (r) => `₹${r.refund_amount}` },
                                { key: 'refund_method', label: 'Method' },
                                { key: 'reason', label: 'Reason' },
                                { key: 'processed_at', label: 'Processed', numeric: true },
                            ]}
                            rows={invoice.refunds}
                            caption="Invoice refunds"
                        />
                    </Card>
                )}

                {invoice.adjustments.length > 0 && (
                    <Card>
                        <CardHeader title="Financial Adjustments" />
                        <Table
                            columns={[
                                { key: 'adjustment_number', label: 'Adj No', numeric: true },
                                { key: 'adjustment_type', label: 'Type' },
                                { key: 'direction', label: 'Direction' },
                                { key: 'amount', label: 'Amount', align: 'right', render: (a) => `₹${a.amount}` },
                                { key: 'reason', label: 'Reason' },
                            ]}
                            rows={invoice.adjustments}
                            caption="Financial adjustments"
                        />
                    </Card>
                )}
            </div>

            {/* Discount Modal */}
            <Dialog open={discountOpen} onClose={() => setDiscountOpen(false)} title="Apply Discount" footer={<><Button variant="outline" size="sm" onClick={() => setDiscountOpen(false)}>Cancel</Button><Button size="sm" loading={discountForm.processing} onClick={() => discountForm.post(`${basePath}/finance/invoices/${invoice.id}/discounts`, { onSuccess: () => setDiscountOpen(false) })}>Apply</Button></>}>
                <div className="space-y-4">
                    <Select label="Discount Type" value={discountForm.data.discount_type} onChange={(e) => discountForm.setData('discount_type', e.target.value)} options={[{ value: 'fixed', label: 'Fixed Amount (INR)' }, { value: 'percentage', label: 'Percentage (%)' }]} />
                    <Input label="Value" type="number" step="0.01" required value={discountForm.data.discount_value} onChange={(e) => discountForm.setData('discount_value', e.target.value)} error={discountForm.errors.discount_value} />
                    <Input label="Reason" required value={discountForm.data.reason} onChange={(e) => discountForm.setData('reason', e.target.value)} error={discountForm.errors.reason} />
                </div>
            </Dialog>

            {/* Payment Modal */}
            <Dialog open={paymentOpen} onClose={() => setPaymentOpen(false)} title="Record Payment" footer={<><Button variant="outline" size="sm" onClick={() => setPaymentOpen(false)}>Cancel</Button><Button size="sm" loading={paymentForm.processing} onClick={() => paymentForm.post(`${basePath}/finance/payments`, { onSuccess: () => setPaymentOpen(false) })}>Record</Button></>}>
                <div className="space-y-4">
                    <Input label="Amount (INR)" type="number" step="0.01" required value={paymentForm.data.amount_received} onChange={(e) => paymentForm.setData('amount_received', e.target.value)} error={paymentForm.errors.amount_received} />
                    <Input label="Date" type="date" required value={paymentForm.data.payment_date} onChange={(e) => paymentForm.setData('payment_date', e.target.value)} />
                    <Select label="Method" value={paymentForm.data.payment_method} onChange={(e) => paymentForm.setData('payment_method', e.target.value)} options={[{ value: 'cash', label: 'Cash' }, { value: 'upi', label: 'UPI' }, { value: 'bank_transfer', label: 'Bank Transfer' }, { value: 'card', label: 'Card' }, { value: 'other', label: 'Other' }]} />
                    <Input label="External Reference" value={paymentForm.data.external_reference} onChange={(e) => paymentForm.setData('external_reference', e.target.value)} />
                </div>
            </Dialog>

            {/* Refund Modal */}
            <Dialog open={refundOpen} onClose={() => setRefundOpen(false)} title="Process Refund" footer={<><Button variant="outline" size="sm" onClick={() => setRefundOpen(false)}>Cancel</Button><Button variant="danger" size="sm" loading={refundForm.processing} onClick={() => refundForm.post(`${basePath}/finance/invoices/${invoice.id}/refunds`, { onSuccess: () => setRefundOpen(false) })}>Process Refund</Button></>}>
                <div className="space-y-4">
                    <Select
                        label="Original Payment"
                        value={refundForm.data.payment_id}
                        onChange={(e) => refundForm.setData('payment_id', e.target.value)}
                        error={refundForm.errors.payment_id}
                        options={invoice.allocations.map((a) => ({ value: a.payment_id, label: `${a.payment_reference} (₹${a.allocated_amount})` }))}
                    />
                    <Input label="Refund Amount (INR)" type="number" step="0.01" required value={refundForm.data.refund_amount} onChange={(e) => refundForm.setData('refund_amount', e.target.value)} error={refundForm.errors.refund_amount} />
                    <Select label="Refund Method" value={refundForm.data.refund_method} onChange={(e) => refundForm.setData('refund_method', e.target.value)} options={[{ value: 'cash', label: 'Cash' }, { value: 'upi', label: 'UPI' }, { value: 'bank_transfer', label: 'Bank Transfer' }, { value: 'card', label: 'Card' }, { value: 'other', label: 'Other' }]} />
                    <Input label="Reason" required value={refundForm.data.reason} onChange={(e) => refundForm.setData('reason', e.target.value)} error={refundForm.errors.reason} />
                </div>
            </Dialog>

            {/* Adjustment Modal */}
            <Dialog open={adjustOpen} onClose={() => setAdjustOpen(false)} title="Financial Adjustment" footer={<><Button variant="outline" size="sm" onClick={() => setAdjustOpen(false)}>Cancel</Button><Button size="sm" loading={adjForm.processing} onClick={() => adjForm.post(`${basePath}/finance/invoices/${invoice.id}/adjustments`, { onSuccess: () => setAdjustOpen(false) })}>Save Adjustment</Button></>}>
                <div className="space-y-4">
                    <Select label="Adjustment Type" value={adjForm.data.adjustment_type} onChange={(e) => adjForm.setData('adjustment_type', e.target.value)} options={[{ value: 'additional_charge', label: 'Additional Charge' }, { value: 'fee_correction', label: 'Fee Correction' }, { value: 'credit_adjustment', label: 'Credit Adjustment' }, { value: 'refund_adjustment', label: 'Refund Adjustment' }]} />
                    <Select label="Direction" value={adjForm.data.direction} onChange={(e) => adjForm.setData('direction', e.target.value)} options={[{ value: 'credit', label: 'Credit (Reduces Payable)' }, { value: 'debit', label: 'Debit (Increases Payable)' }]} />
                    <Input label="Amount (INR)" type="number" step="0.01" required value={adjForm.data.amount} onChange={(e) => adjForm.setData('amount', e.target.value)} error={adjForm.errors.amount} />
                    <Input label="Reason" required value={adjForm.data.reason} onChange={(e) => adjForm.setData('reason', e.target.value)} error={adjForm.errors.reason} />
                </div>
            </Dialog>

            {/* Cancel Invoice Modal */}
            <Dialog open={cancelOpen} onClose={() => setCancelOpen(false)} title="Cancel Invoice" footer={<><Button variant="outline" size="sm" onClick={() => setCancelOpen(false)}>Keep</Button><Button variant="danger" size="sm" loading={cancelForm.processing} onClick={() => cancelForm.patch(`${basePath}/finance/invoices/${invoice.id}/cancel`, { onSuccess: () => setCancelOpen(false) })}>Confirm Cancel</Button></>}>
                <Input label="Cancellation Reason" required value={cancelForm.data.reason} onChange={(e) => cancelForm.setData('reason', e.target.value)} error={cancelForm.errors.reason} />
            </Dialog>
        </Layout>
    );
}
