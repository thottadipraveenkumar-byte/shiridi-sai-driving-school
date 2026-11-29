import { Head, Link, useForm, usePage } from '@inertiajs/react';
import InstructorLayout from '../../../Layouts/InstructorLayout';
import PageHeader from '../../../Layouts/PageHeader';
import { Alert, Button, Card, CardBody, CardHeader, Input, Textarea } from '../../../Components/UI';

export default function InstructorStudentShow({ profile }) {
    const { flash } = usePage().props;
    const { data, setData, patch, processing, errors } = useForm({
        full_name: profile.full_name || '',
        phone: profile.phone || '',
        address: profile.address || '',
        emergency_contact_name: profile.emergency_contact_name || '',
        emergency_contact_phone: profile.emergency_contact_phone || '',
        date_of_birth: profile.date_of_birth || '',
        notes: profile.notes || '',
    });

    const submit = (e) => {
        e.preventDefault();
        patch(`/instructor/students/${profile.id}`);
    };

    return (
        <InstructorLayout
            activeKey="students"
            breadcrumbs={[
                { label: 'Instructor', href: '/instructor/dashboard' },
                { label: 'Student Profiles', href: '/instructor/students' },
                { label: profile.full_name },
            ]}
        >
            <Head title={profile.full_name} />
            <PageHeader
                title={profile.full_name}
                subtitle={`Email: ${profile.email}`}
                actions={
                    <Link href="/instructor/students">
                        <Button variant="outline" size="sm">Back to List</Button>
                    </Link>
                }
            />

            {flash?.success && <Alert variant="success" className="mb-4">{flash.success}</Alert>}

            <Card>
                <CardHeader title="Student Intake Profile" description="All updates are recorded in the audit log." />
                <CardBody>
                    <form onSubmit={submit} className="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <Input
                            label="Full Name"
                            required
                            value={data.full_name}
                            onChange={(e) => setData('full_name', e.target.value)}
                            error={errors.full_name}
                        />
                        <Input
                            label="Phone"
                            value={data.phone}
                            onChange={(e) => setData('phone', e.target.value)}
                            error={errors.phone}
                        />
                        <Input
                            label="Date of Birth"
                            type="date"
                            value={data.date_of_birth}
                            onChange={(e) => setData('date_of_birth', e.target.value)}
                            error={errors.date_of_birth}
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
                        />
                        <Textarea
                            label="Internal Staff Notes"
                            hint="Visible to Admin and Instructors only; hidden from Student Portal."
                            value={data.notes}
                            onChange={(e) => setData('notes', e.target.value)}
                            error={errors.notes}
                            wrapperClassName="md:col-span-2"
                        />
                        <div className="md:col-span-2">
                            <Button type="submit" loading={processing}>Save Student Profile</Button>
                        </div>
                    </form>
                </CardBody>
            </Card>
        </InstructorLayout>
    );
}
