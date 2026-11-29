import { useState } from 'react';
import { Head, useForm, usePage } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import AdminLayout from '../../../Layouts/AdminLayout';
import PageHeader from '../../../Layouts/PageHeader';
import {
    Alert,
    Badge,
    Button,
    Card,
    Checkbox,
    Dialog,
    Input,
    Select,
    Table,
    Textarea,
} from '../../../Components/UI';

const DEFAULT_COMPONENT = () => ({
    code: '',
    name: '',
    component_type: 'practical',
    is_required: true,
    required_sessions: 10,
    required_minutes: 300,
});

export default function CoursesIndex({ courses }) {
    const { flash } = usePage().props;
    const [formOpen, setFormOpen] = useState(false);
    const [editingCourse, setEditingCourse] = useState(null);
    const [statusTarget, setStatusTarget] = useState(null);

    const form = useForm({
        code: '',
        name: '',
        category: 'LMV (Four-Wheeler)',
        transmission_type: 'manual',
        base_fee: '5500',
        validity_days: 30,
        simulator_supported: true,
        description: '',
        components: [
            { code: 'theory', name: 'Road Rules & Theory', component_type: 'theory', is_required: true, required_sessions: 4, required_minutes: 180 },
            { code: 'practical', name: 'On-Road Practical', component_type: 'practical', is_required: true, required_sessions: 20, required_minutes: 600 },
        ],
    });

    const statusForm = useForm({
        is_active: true,
        reason: '',
    });

    const openCreate = () => {
        setEditingCourse(null);
        form.reset();
        form.clearErrors();
        setFormOpen(true);
    };

    const openEdit = (course) => {
        setEditingCourse(course);
        form.setData({
            code: course.code,
            name: course.name,
            category: course.category,
            transmission_type: course.transmission_type,
            base_fee: course.base_fee,
            validity_days: course.validity_days,
            simulator_supported: course.simulator_supported,
            description: course.description || '',
            components: course.components.length ? course.components : [DEFAULT_COMPONENT()],
        });
        form.clearErrors();
        setFormOpen(true);
    };

    const addComponent = () => {
        form.setData('components', [...form.data.components, DEFAULT_COMPONENT()]);
    };

    const removeComponent = (idx) => {
        if (form.data.components.length <= 1) return;
        form.setData('components', form.data.components.filter((_, i) => i !== idx));
    };

    const updateComponent = (idx, key, val) => {
        const next = form.data.components.map((c, i) => (i === idx ? { ...c, [key]: val } : c));
        form.setData('components', next);
    };

    const submitCourse = () => {
        if (editingCourse) {
            form.put(`/admin/courses/${editingCourse.id}`, {
                onSuccess: () => setFormOpen(false),
            });
        } else {
            form.post('/admin/courses', {
                onSuccess: () => setFormOpen(false),
            });
        }
    };

    const columns = [
        { key: 'code', label: 'Code', numeric: true },
        { key: 'name', label: 'Course Name' },
        { key: 'category', label: 'Category' },
        { key: 'base_fee', label: 'Fee (INR)', align: 'right', render: (c) => `₹${c.base_fee}` },
        { key: 'validity_days', label: 'Validity', align: 'right', render: (c) => `${c.validity_days} days` },
        {
            key: 'simulator_supported',
            label: 'Simulator',
            render: (c) => (
                <Badge variant={c.simulator_supported ? 'info' : 'neutral'}>
                    {c.simulator_supported ? 'Supported' : 'No'}
                </Badge>
            ),
        },
        {
            key: 'is_active',
            label: 'Status',
            render: (c) => (
                <Badge variant={c.is_active ? 'success' : 'danger'} dot>
                    {c.is_active ? 'Active' : 'Inactive'}
                </Badge>
            ),
        },
        {
            key: 'actions',
            label: 'Actions',
            align: 'right',
            render: (c) => (
                <div className="inline-flex gap-1.5">
                    <Button variant="outline" size="sm" onClick={() => openEdit(c)}>
                        Edit
                    </Button>
                    <Button
                        variant={c.is_active ? 'danger' : 'outline'}
                        size="sm"
                        onClick={() => {
                            setStatusTarget(c);
                            statusForm.setData({ is_active: !c.is_active, reason: '' });
                        }}
                    >
                        {c.is_active ? 'Deactivate' : 'Activate'}
                    </Button>
                </div>
            ),
        },
    ];

    return (
        <AdminLayout
            activeKey="courses"
            breadcrumbs={[{ label: 'Admin', href: '/admin/dashboard' }, { label: 'Courses & Requirements' }]}
        >
            <Head title="Courses & Requirements" />
            <PageHeader
                title="Courses & Requirements"
                subtitle="Configure courses, fees, validity days, and training components. Updates apply to future enrollments only."
                actions={
                    <Button size="sm" onClick={openCreate}>
                        <Plus className="h-4 w-4" aria-hidden="true" />
                        New Course
                    </Button>
                }
            />

            {flash?.success && <Alert variant="success" className="mb-4">{flash.success}</Alert>}

            <Card>
                <Table columns={columns} rows={courses} caption="Course catalog" />
            </Card>

            <Dialog
                open={formOpen}
                onClose={() => setFormOpen(false)}
                title={editingCourse ? `Edit Course: ${editingCourse.code}` : 'Create Course'}
                description="Historical enrollment snapshots are preserved when editing catalog courses."
                size="lg"
                footer={
                    <>
                        <Button variant="outline" size="sm" onClick={() => setFormOpen(false)}>
                            Cancel
                        </Button>
                        <Button size="sm" loading={form.processing} onClick={submitCourse}>
                            {editingCourse ? 'Save Changes' : 'Create Course'}
                        </Button>
                    </>
                }
            >
                <div className="space-y-4 max-h-[70vh] overflow-y-auto pr-1">
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <Input
                            label="Course Code"
                            required
                            value={form.data.code}
                            onChange={(e) => form.setData('code', e.target.value)}
                            error={form.errors.code}
                            placeholder="LMV-MAN-30"
                        />
                        <Input
                            label="Course Name"
                            required
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                            error={form.errors.name}
                        />
                        <Input
                            label="Category"
                            required
                            value={form.data.category}
                            onChange={(e) => form.setData('category', e.target.value)}
                            error={form.errors.category}
                        />
                        <Select
                            label="Transmission Type"
                            required
                            value={form.data.transmission_type}
                            onChange={(e) => form.setData('transmission_type', e.target.value)}
                            error={form.errors.transmission_type}
                            options={[
                                { value: 'manual', label: 'Manual' },
                                { value: 'automatic', label: 'Automatic' },
                                { value: 'both', label: 'Manual & Automatic' },
                                { value: 'not_applicable', label: 'Not Applicable' },
                            ]}
                        />
                        <Input
                            label="Base Fee (INR)"
                            type="number"
                            step="0.01"
                            required
                            value={form.data.base_fee}
                            onChange={(e) => form.setData('base_fee', e.target.value)}
                            error={form.errors.base_fee}
                        />
                        <Input
                            label="Validity (Calendar Days)"
                            type="number"
                            required
                            value={form.data.validity_days}
                            onChange={(e) => form.setData('validity_days', Number(e.target.value))}
                            error={form.errors.validity_days}
                        />
                    </div>

                    <Checkbox
                        label="Course supports simulator training"
                        description="Allow enrollments to mark Simulator as Applicable or Not Applicable."
                        checked={form.data.simulator_supported}
                        onChange={(e) => form.setData('simulator_supported', e.target.checked)}
                    />

                    <Textarea
                        label="Description"
                        rows={2}
                        value={form.data.description}
                        onChange={(e) => form.setData('description', e.target.value)}
                        error={form.errors.description}
                    />

                    <div className="border-t border-[var(--color-border)] pt-4 space-y-3">
                        <div className="flex items-center justify-between">
                            <h3 className="text-sm font-semibold text-[var(--color-ink)]">
                                Configurable Components
                            </h3>
                            <Button variant="outline" size="sm" onClick={addComponent}>
                                <Plus className="h-3.5 w-3.5" aria-hidden="true" />
                                Add Component
                            </Button>
                        </div>

                        {form.data.components.map((comp, idx) => (
                            <div
                                key={idx}
                                className="grid grid-cols-1 gap-2 rounded-lg border border-[var(--color-border)] bg-[var(--color-canvas)] p-3 sm:grid-cols-6 items-end"
                            >
                                <Input
                                    label="Code"
                                    required
                                    value={comp.code}
                                    onChange={(e) => updateComponent(idx, 'code', e.target.value)}
                                    placeholder="practical"
                                />
                                <Input
                                    label="Name"
                                    required
                                    wrapperClassName="sm:col-span-2"
                                    value={comp.name}
                                    onChange={(e) => updateComponent(idx, 'name', e.target.value)}
                                    placeholder="On-Road Practical"
                                />
                                <Select
                                    label="Type"
                                    value={comp.component_type}
                                    onChange={(e) => updateComponent(idx, 'component_type', e.target.value)}
                                    options={[
                                        { value: 'theory', label: 'Theory' },
                                        { value: 'simulator', label: 'Simulator' },
                                        { value: 'practical', label: 'Practical' },
                                        { value: 'maintenance', label: 'Maintenance' },
                                        { value: 'other', label: 'Other' },
                                    ]}
                                />
                                <Input
                                    label="Sessions"
                                    type="number"
                                    value={comp.required_sessions}
                                    onChange={(e) => updateComponent(idx, 'required_sessions', Number(e.target.value))}
                                />
                                <div className="flex items-center justify-between gap-2 pb-1">
                                    <Checkbox
                                        label="Req"
                                        checked={comp.is_required}
                                        onChange={(e) => updateComponent(idx, 'is_required', e.target.checked)}
                                    />
                                    <button
                                        type="button"
                                        onClick={() => removeComponent(idx)}
                                        aria-label="Remove component"
                                        disabled={form.data.components.length <= 1}
                                        className="rounded p-1.5 text-[var(--color-danger)] hover:bg-[var(--color-danger-soft)] disabled:opacity-40 cursor-pointer"
                                    >
                                        <Trash2 className="h-4 w-4" aria-hidden="true" />
                                    </button>
                                </div>
                            </div>
                        ))}
                    </div>
                </div>
            </Dialog>

            <Dialog
                open={Boolean(statusTarget)}
                onClose={() => setStatusTarget(null)}
                title={statusTarget?.is_active ? 'Deactivate Course' : 'Activate Course'}
                description={`Provide an audit reason for updating ${statusTarget?.name}.`}
                footer={
                    <>
                        <Button variant="outline" size="sm" onClick={() => setStatusTarget(null)}>
                            Cancel
                        </Button>
                        <Button
                            variant={statusTarget?.is_active ? 'danger' : 'primary'}
                            size="sm"
                            loading={statusForm.processing}
                            onClick={() =>
                                statusForm.patch(`/admin/courses/${statusTarget.id}/status`, {
                                    onSuccess: () => setStatusTarget(null),
                                })
                            }
                        >
                            Confirm
                        </Button>
                    </>
                }
            >
                <Input
                    label="Audit Reason"
                    required
                    value={statusForm.data.reason}
                    onChange={(e) => statusForm.setData('reason', e.target.value)}
                    error={statusForm.errors.reason}
                />
            </Dialog>
        </AdminLayout>
    );
}
