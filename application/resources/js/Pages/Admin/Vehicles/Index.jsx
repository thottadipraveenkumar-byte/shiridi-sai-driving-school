import { useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Plus, Wrench } from 'lucide-react';
import AdminLayout from '../../../Layouts/AdminLayout';
import PageHeader from '../../../Layouts/PageHeader';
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
    Textarea,
} from '../../../Components/UI';

const STATUS_BADGE = {
    active: 'success',
    inactive: 'neutral',
    maintenance: 'warning',
};

export default function VehiclesIndex({ vehicles }) {
    const { flash } = usePage().props;
    const [vehicleModal, setVehicleModal] = useState(false);
    const [editing, setEditing] = useState(null);
    const [maintVehicle, setMaintVehicle] = useState(null);

    const form = useForm({
        registration_number: '',
        name_model: '',
        category: 'LMV (Four-Wheeler)',
        transmission_type: 'manual',
        seating_capacity: 5,
        status: 'active',
        notes: '',
    });

    const maintForm = useForm({
        title: '',
        reason: '',
        starts_at: '',
        ends_at: '',
    });

    const openCreate = () => {
        setEditing(null);
        form.reset();
        form.clearErrors();
        setVehicleModal(true);
    };

    const openEdit = (v) => {
        setEditing(v);
        form.setData({
            registration_number: v.registration_number,
            name_model: v.name_model,
            category: v.category,
            transmission_type: v.transmission_type,
            seating_capacity: v.seating_capacity,
            status: v.status,
            notes: v.notes || '',
        });
        form.clearErrors();
        setVehicleModal(true);
    };

    const submitVehicle = () => {
        if (editing) {
            form.put(`/admin/vehicles/${editing.id}`, { onSuccess: () => setVehicleModal(false) });
        } else {
            form.post('/admin/vehicles', { onSuccess: () => setVehicleModal(false) });
        }
    };

    const columns = [
        { key: 'registration_number', label: 'Reg. Number', numeric: true },
        { key: 'name_model', label: 'Vehicle Model' },
        { key: 'category', label: 'Category' },
        { key: 'transmission_type', label: 'Transmission' },
        {
            key: 'status',
            label: 'Status',
            render: (v) => (
                <Badge variant={STATUS_BADGE[v.status] || 'neutral'} dot>
                    {v.status_label}
                </Badge>
            ),
        },
        {
            key: 'actions',
            label: 'Actions',
            align: 'right',
            render: (v) => (
                <div className="inline-flex gap-1.5">
                    <Button variant="outline" size="sm" onClick={() => openEdit(v)}>Edit</Button>
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => {
                            setMaintVehicle(v);
                            maintForm.reset();
                            maintForm.clearErrors();
                        }}
                    >
                        <Wrench className="h-3.5 w-3.5" aria-hidden="true" />
                        Maintenance
                    </Button>
                </div>
            ),
        },
    ];

    return (
        <AdminLayout
            activeKey="vehicles"
            breadcrumbs={[{ label: 'Admin', href: '/admin/dashboard' }, { label: 'Vehicles & Maintenance' }]}
        >
            <Head title="Vehicles & Maintenance" />
            <PageHeader
                title="Vehicles & Maintenance"
                subtitle="Manage training vehicles and maintenance blocks. Inactive or maintenance-blocked vehicles cannot be scheduled."
                actions={
                    <Button size="sm" onClick={openCreate}>
                        <Plus className="h-4 w-4" aria-hidden="true" />
                        Add Vehicle
                    </Button>
                }
            />

            {flash?.success && <Alert variant="success" className="mb-4">{flash.success}</Alert>}

            <div className="space-y-6">
                <Card>
                    <Table columns={columns} rows={vehicles} caption="Training vehicles" />
                </Card>

                {vehicles.some((v) => v.maintenance_records?.length > 0) && (
                    <Card>
                        <CardHeader title="Recent Maintenance Blocks" />
                        <CardBody className="space-y-3">
                            {vehicles.flatMap((v) =>
                                (v.maintenance_records || []).map((m) => (
                                    <div
                                        key={m.id}
                                        className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-[var(--color-border)] p-3 text-sm"
                                    >
                                        <div>
                                            <p className="font-medium text-[var(--color-ink)]">
                                                {v.registration_number} — {m.title}
                                            </p>
                                            <p className="text-xs text-[var(--color-ink-secondary)] tabular-nums">
                                                {m.starts_at} to {m.ends_at} • {m.reason}
                                            </p>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <Badge variant={m.status === 'cancelled' ? 'neutral' : 'warning'}>
                                                {m.status}
                                            </Badge>
                                            {m.status === 'scheduled' && (
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() =>
                                                        router.patch(`/admin/maintenance/${m.id}/cancel`, {
                                                            reason: 'Cancelled by administrator',
                                                        })
                                                    }
                                                >
                                                    Cancel
                                                </Button>
                                            )}
                                        </div>
                                    </div>
                                ))
                            )}
                        </CardBody>
                    </Card>
                )}
            </div>

            <Dialog
                open={vehicleModal}
                onClose={() => setVehicleModal(false)}
                title={editing ? `Edit Vehicle: ${editing.registration_number}` : 'Add Vehicle'}
                footer={
                    <>
                        <Button variant="outline" size="sm" onClick={() => setVehicleModal(false)}>Cancel</Button>
                        <Button size="sm" loading={form.processing} onClick={submitVehicle}>Save Vehicle</Button>
                    </>
                }
            >
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <Input
                        label="Registration Number"
                        required
                        value={form.data.registration_number}
                        onChange={(e) => form.setData('registration_number', e.target.value)}
                        error={form.errors.registration_number}
                    />
                    <Input
                        label="Name / Model"
                        required
                        value={form.data.name_model}
                        onChange={(e) => form.setData('name_model', e.target.value)}
                        error={form.errors.name_model}
                    />
                    <Input
                        label="Category"
                        required
                        value={form.data.category}
                        onChange={(e) => form.setData('category', e.target.value)}
                        error={form.errors.category}
                    />
                    <Select
                        label="Transmission"
                        value={form.data.transmission_type}
                        onChange={(e) => form.setData('transmission_type', e.target.value)}
                        options={[
                            { value: 'manual', label: 'Manual' },
                            { value: 'automatic', label: 'Automatic' },
                            { value: 'both', label: 'Both' },
                        ]}
                    />
                    <Input
                        label="Seating Capacity"
                        type="number"
                        value={form.data.seating_capacity}
                        onChange={(e) => form.setData('seating_capacity', Number(e.target.value))}
                        error={form.errors.seating_capacity}
                    />
                    <Select
                        label="Status"
                        value={form.data.status}
                        onChange={(e) => form.setData('status', e.target.value)}
                        options={[
                            { value: 'active', label: 'Active' },
                            { value: 'inactive', label: 'Inactive' },
                            { value: 'maintenance', label: 'Under Maintenance' },
                        ]}
                    />
                    <Textarea
                        label="Notes"
                        rows={2}
                        wrapperClassName="sm:col-span-2"
                        value={form.data.notes}
                        onChange={(e) => form.setData('notes', e.target.value)}
                    />
                </div>
            </Dialog>

            <Dialog
                open={Boolean(maintVehicle)}
                onClose={() => setMaintVehicle(null)}
                title={`Schedule Maintenance — ${maintVehicle?.registration_number}`}
                description="Training sessions cannot be booked during active maintenance blocks."
                footer={
                    <>
                        <Button variant="outline" size="sm" onClick={() => setMaintVehicle(null)}>Cancel</Button>
                        <Button
                            size="sm"
                            loading={maintForm.processing}
                            onClick={() =>
                                maintForm.post(`/admin/vehicles/${maintVehicle.id}/maintenance`, {
                                    onSuccess: () => setMaintVehicle(null),
                                })
                            }
                        >
                            Save Maintenance Block
                        </Button>
                    </>
                }
            >
                <div className="space-y-4">
                    <Input
                        label="Maintenance Title"
                        required
                        value={maintForm.data.title}
                        onChange={(e) => maintForm.setData('title', e.target.value)}
                        error={maintForm.errors.title}
                    />
                    <Input
                        label="Starts At (IST)"
                        type="datetime-local"
                        required
                        value={maintForm.data.starts_at}
                        onChange={(e) => maintForm.setData('starts_at', e.target.value)}
                        error={maintForm.errors.starts_at}
                    />
                    <Input
                        label="Ends At (IST)"
                        type="datetime-local"
                        required
                        value={maintForm.data.ends_at}
                        onChange={(e) => maintForm.setData('ends_at', e.target.value)}
                        error={maintForm.errors.ends_at}
                    />
                    <Textarea
                        label="Reason"
                        required
                        rows={2}
                        value={maintForm.data.reason}
                        onChange={(e) => maintForm.setData('reason', e.target.value)}
                        error={maintForm.errors.reason}
                    />
                </div>
            </Dialog>
        </AdminLayout>
    );
}
