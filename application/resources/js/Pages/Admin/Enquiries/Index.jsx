import { useForm } from '@inertiajs/react';
import AdminLayout from '../../../Layouts/AdminLayout';
import { Badge, Card, CardBody, CardHeader, EmptyState } from '../../../Components/UI';

const STATUS_BADGE = {
    new: 'info',
    contacted: 'warning',
    converted: 'success',
    closed: 'neutral',
};

function EnquiryRow({ enquiry }) {
    const { data, setData, patch, processing } = useForm({
        status: enquiry.status,
        admin_notes: enquiry.admin_notes || '',
    });

    const submit = (e) => {
        e.preventDefault();
        patch(`/admin/enquiries/${enquiry.id}`, { preserveScroll: true });
    };

    return (
        <div className="rounded-lg border border-slate-200 bg-white p-4">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <div className="flex items-center gap-2">
                        <span className="font-mono text-xs font-semibold text-slate-700">{enquiry.reference_code}</span>
                        <Badge variant={STATUS_BADGE[enquiry.status] || 'neutral'}>{enquiry.status}</Badge>
                    </div>
                    <h3 className="mt-1 text-sm font-semibold text-slate-900">
                        {enquiry.name} · <span className="font-normal text-slate-600">{enquiry.phone}</span>
                    </h3>
                    <p className="text-xs text-slate-500">
                        {enquiry.course_label} · {enquiry.created_at}
                        {enquiry.email ? ` · ${enquiry.email}` : ''}
                    </p>
                </div>
            </div>
            <p className="mt-2 text-sm text-slate-700">{enquiry.message}</p>

            <form onSubmit={submit} className="mt-3 flex flex-wrap items-center gap-2 border-t border-slate-100 pt-3">
                <select
                    value={data.status}
                    onChange={(e) => setData('status', e.target.value)}
                    className="rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-900"
                >
                    <option value="new">New</option>
                    <option value="contacted">Contacted</option>
                    <option value="converted">Converted</option>
                    <option value="closed">Closed</option>
                </select>
                <input
                    type="text"
                    value={data.admin_notes}
                    onChange={(e) => setData('admin_notes', e.target.value)}
                    placeholder="Admin follow-up notes..."
                    className="min-w-[200px] flex-1 rounded-md border border-slate-300 px-2.5 py-1.5 text-xs text-slate-900"
                />
                <button
                    type="submit"
                    disabled={processing}
                    className="rounded-md bg-slate-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-slate-800 disabled:opacity-60"
                >
                    Update
                </button>
            </form>
        </div>
    );
}

export default function EnquiriesIndex({ enquiries = [] }) {
    return (
        <AdminLayout
            activeKey="enrollments"
            breadcrumbs={[{ label: 'Admin', href: '/admin/dashboard' }, { label: 'Website Enquiries' }]}
        >
            <Card>
                <CardHeader
                    title="Website Enquiries"
                    subtitle="Public enquiries submitted via the driving school website."
                />
                <CardBody>
                    {enquiries.length === 0 ? (
                        <EmptyState
                            title="No website enquiries yet"
                            description="Public enquiries submitted through /contact will appear here."
                        />
                    ) : (
                        <div className="space-y-3">
                            {enquiries.map((enquiry) => (
                                <EnquiryRow key={enquiry.id} enquiry={enquiry} />
                            ))}
                        </div>
                    )}
                </CardBody>
            </Card>
        </AdminLayout>
    );
}
