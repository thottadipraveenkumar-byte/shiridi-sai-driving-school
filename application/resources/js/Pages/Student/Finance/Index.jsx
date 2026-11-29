import { Head, Link } from '@inertiajs/react';
import { FileDown } from 'lucide-react';
import StudentLayout from '../../../Layouts/StudentLayout';
import PageHeader from '../../../Layouts/PageHeader';
import { Badge, Button, Card, CardBody, CardHeader, Table } from '../../../Components/UI';

const INV_BADGE = {
    draft: 'neutral',
    issued: 'info',
    partially_paid: 'warning',
    paid: 'success',
    cancelled: 'danger',
};

export default function StudentFinanceIndex({ summary, invoices, receipts, refunds }) {
    return (
        <StudentLayout activeKey="finance" breadcrumbs={[{ label: 'Fees & Payments' }]}>
            <Head title="Fees & Payments" />
            <PageHeader
                title="Fees & Payments"
                subtitle="Read-only financial statement of your course invoices, payments, receipts, and refunds."
            />

            <div className="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
                <Card><CardHeader title="Net Payable" /><CardBody className="text-xl font-semibold tabular-nums">₹{summary.net_payable}</CardBody></Card>
                <Card><CardHeader title="Paid (Net)" /><CardBody className="text-xl font-semibold tabular-nums text-[var(--color-success)]">₹{summary.net_collected}</CardBody></Card>
                <Card><CardHeader title="Outstanding Balance" /><CardBody className="text-xl font-semibold tabular-nums text-[var(--color-warning)]">₹{summary.outstanding_balance}</CardBody></Card>
            </div>

            <div className="space-y-6">
                <Card>
                    <CardHeader title="My Invoices" />
                    <Table
                        columns={[
                            { key: 'invoice_number', label: 'Invoice No', numeric: true },
                            { key: 'course_name', label: 'Course' },
                            { key: 'net_payable', label: 'Net Payable', align: 'right', render: (i) => `₹${i.net_payable}` },
                            { key: 'outstanding_balance', label: 'Balance', align: 'right', render: (i) => `₹${i.outstanding_balance}` },
                            { key: 'status', label: 'Status', render: (i) => <Badge variant={INV_BADGE[i.status] || 'neutral'} dot>{i.status_label}</Badge> },
                            { key: 'actions', label: 'Details', align: 'right', render: (i) => <Link href={`/student/finance/invoices/${i.id}`}><Button variant="outline" size="sm">View</Button></Link> },
                        ]}
                        rows={invoices}
                        emptyTitle="No invoices issued yet"
                        caption="Student invoices"
                    />
                </Card>

                <Card>
                    <CardHeader title="My Payment Receipts" />
                    <Table
                        columns={[
                            { key: 'receipt_number', label: 'Receipt No', numeric: true },
                            { key: 'invoice_number', label: 'Invoice', numeric: true },
                            { key: 'payment_reference', label: 'Payment Ref', numeric: true },
                            { key: 'amount_allocated', label: 'Amount', align: 'right', render: (r) => `₹${r.amount_allocated}` },
                            { key: 'issued_at', label: 'Issued', numeric: true },
                            {
                                key: 'pdf',
                                label: 'Receipt PDF',
                                align: 'right',
                                render: (r) => (
                                    <a href={`/student/finance/receipts/${r.id}`} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-xs font-medium text-[var(--color-brand)] hover:underline">
                                        <FileDown className="h-3.5 w-3.5" aria-hidden="true" />
                                        Download
                                    </a>
                                ),
                            },
                        ]}
                        rows={receipts}
                        emptyTitle="No receipts yet"
                        caption="Student receipts"
                    />
                </Card>

                {refunds.length > 0 && (
                    <Card>
                        <CardHeader title="Refund History" />
                        <Table
                            columns={[
                                { key: 'refund_number', label: 'Refund No', numeric: true },
                                { key: 'refund_amount', label: 'Amount', align: 'right', render: (r) => `₹${r.refund_amount}` },
                                { key: 'refund_method', label: 'Method' },
                                { key: 'reason', label: 'Reason' },
                                { key: 'processed_at', label: 'Processed', numeric: true },
                            ]}
                            rows={refunds}
                            caption="Student refunds"
                        />
                    </Card>
                )}
            </div>
        </StudentLayout>
    );
}
