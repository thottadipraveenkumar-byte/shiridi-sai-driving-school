import { Head, useForm, usePage } from '@inertiajs/react';
import StudentLayout from '../../Layouts/StudentLayout';
import PageHeader from '../../Layouts/PageHeader';
import { Alert, Button, Card, CardBody, CardHeader, Input, Textarea } from '../../Components/UI';

export default function StudentProfilePage({ profile }) {
    const { flash } = usePage().props;
    const { data, setData, patch, processing, errors } = useForm({
        phone: profile.phone || '',
        address: profile.address || '',
        emergency_contact_name: profile.emergency_contact_name || '',
        emergency_contact_phone: profile.emergency_contact_phone || '',
    });

    const submit = (e) => {
        e.preventDefault();
        patch('/student/profile');
    };

    return (
        <StudentLayout activeKey="profile" breadcrumbs={[{ label: 'My Profile' }]}>
            <Head title="My Profile" />
            <PageHeader
                title="My Profile"
                subtitle="Identity fields are verified by school staff; you may update your contact and emergency details."
            />

            {flash?.success && <Alert variant="success" className="mb-4">{flash.success}</Alert>}

            <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                <Card>
                    <CardHeader title="Verified Identity" />
                    <CardBody className="space-y-3 text-sm">
                        <div>
                            <span className="block text-xs text-[var(--color-ink-muted)]">Full Name</span>
                            <span className="font-medium text-[var(--color-ink)]">{profile.full_name}</span>
                        </div>
                        <div>
                            <span className="block text-xs text-[var(--color-ink-muted)]">Date of Birth</span>
                            <span className="tabular-nums text-[var(--color-ink)]">
                                {profile.date_of_birth || 'Not recorded'}
                            </span>
                        </div>
                    </CardBody>
                </Card>

                <Card className="lg:col-span-2">
                    <CardHeader title="Editable Contact Details" />
                    <CardBody>
                        <form onSubmit={submit} className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <Input
                                label="Phone"
                                value={data.phone}
                                onChange={(e) => setData('phone', e.target.value)}
                                error={errors.phone}
                            />
                            <Input
                                label="Emergency Contact Name"
                                value={data.emergency_contact_name}
                                onChange={(e) => setData('emergency_contact_name', e.target.value)}
                                error={errors.emergency_contact_name}
                            />
                            <Input
                                label="Emergency Contact Phone"
                                value={data.emergency_contact_phone}
                                onChange={(e) => setData('emergency_contact_phone', e.target.value)}
                                error={errors.emergency_contact_phone}
                            />
                            <Textarea
                                label="Address"
                                value={data.address}
                                onChange={(e) => setData('address', e.target.value)}
                                error={errors.address}
                                wrapperClassName="sm:col-span-2"
                            />
                            <div className="sm:col-span-2">
                                <Button type="submit" loading={processing}>Save Contact Details</Button>
                            </div>
                        </form>
                    </CardBody>
                </Card>
            </div>
        </StudentLayout>
    );
}
