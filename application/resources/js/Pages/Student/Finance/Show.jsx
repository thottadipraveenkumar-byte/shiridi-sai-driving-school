import { Head, Link } from '@inertiajs/react';
import { FileDown } from 'lucide-react';
import StudentLayout from '../../../Layouts/StudentLayout';
import PageHeader from '../../../Layouts/PageHeader';
import { Badge, Button, Card, CardBody, CardHeader, Table } from '../../../Components/UI';

export default function StudentFinanceShow({ invoice, summary }) {
    return (
        <StudentLayout
            activeKey="finance"
            breadcrumbs={[
                { label: 'Fees & Payments', href: '/student/finance' },
                { label: invoice.invoice_number },
            ]}
        >
            <Head title={`Invoice ${invoice.invoice_number}`} />
            <PageHeader
                title={invoice.invoice_number}
                subtitle={`${invoice.course_name} (${invoice.registration_number})`}
                actions={<Link href="/student/finance"><Button variant="outline" size="sm">Back</Button></Link>}
            />

            <div className="space-y-6">
                <Card>
                    <CardHeader title="Financial Breakdown" action={<Badge variant="info">{invoice.status_label}</Badge>} />
                    <CardBody className="grid grid-cols-2 gap-4 text-sm sm:grid-cols-5">
                        <div><span className="block text-xs text-[var(--color-ink-muted)]">Course Fee</span><span className="font-medium tabular-nums">₹{summary.original_amount}</span></div>
                        <div><span className="block text-xs text-[var(--color-ink-muted)]">Discount</span><span className="font-medium tabular-nums">₹{summary.discount_total}</span></div>
                        <div><span className="block text-xs text-[var(--color-ink-muted)]">Net Payable</span><span className="font-medium tabular-nums">₹{summary.net_payable}</span></div>
                        <div><span className="block text-xs text-[var(--color-ink-muted)]">Net Paid</span><span className="font-medium tabular-nums text-[var(--color-success)]">₹{summary.net_collected}</span></div>
                        <div><span className="block text-xs text-[var(--color-ink-muted)]">Balance</span><span className="font-medium tabular-nums text-[var(--color-warning)]">₹{summary.outstanding_balance}</span></div>
                    </CardBody>
                </Card>

                <Card>
                    <CardHeader title="Receipts" />
                    <Table
                        columns={[
                            { key: 'receipt_number', label: 'Receipt No', numeric: true },
                            { key: 'amount_allocated', label: 'Allocated', align: 'right', render: (r) => `₹${r.amount_allocated}` },
                            { key: 'issued_at', label: 'Issued', numeric: true },
                            {
                                key: 'pdf',
                                label: 'A5 PDF',
                                align: 'right',
                                render: (r) => (
                                    <a href={`/student/finance/receipts/${r.id}`} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-xs font-medium text-[var(--color-brand)] hover:underline">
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
            </div>
        </StudentLayout>
    );
}
