import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Mail, MessageSquare, ShieldCheck } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import InstructorLayout from '../../Layouts/InstructorLayout';
import StudentLayout from '../../Layouts/StudentLayout';
import PageHeader from '../../Layouts/PageHeader';
import { Alert, Badge, Button, Card, CardBody, CardHeader, Checkbox, Input } from '../../Components/UI';

const LAYOUT_BY_ROLE = {
    admin: AdminLayout,
    instructor: InstructorLayout,
    student: StudentLayout,
};

export default function NotificationPreferences({
    portalRole = 'student',
    preference = {},
    userEmail = '',
}) {
    const { flash } = usePage().props;
    const Layout = LAYOUT_BY_ROLE[portalRole] || StudentLayout;

    const { data, setData, patch, processing, errors } = useForm({
        email_enabled: Boolean(preference.email_enabled),
        whatsapp_enabled: Boolean(preference.whatsapp_enabled),
        whatsapp_opted_in: Boolean(preference.whatsapp_opted_in),
        whatsapp_phone: preference.whatsapp_phone || '',
    });

    const submit = (e) => {
        e.preventDefault();
        patch('/notifications/preferences');
    };

    return (
        <Layout
            activeKey="notifications"
            breadcrumbs={[
                { label: 'Notifications', href: '/notifications' },
                { label: 'Channel Preferences' },
            ]}
        >
            <Head title="Notification Preferences" />

            <PageHeader
                title="Notification Preferences & Consent"
                subtitle="In-app notifications always remain active. Configure Email and WhatsApp delivery independently."
                actions={
                    <Link href="/notifications">
                        <Button variant="outline" size="sm">
                            <ArrowLeft className="h-4 w-4" aria-hidden="true" />
                            Back to Notifications
                        </Button>
                    </Link>
                }
            />

            {flash?.success && <Alert variant="success" className="mb-4">{flash.success}</Alert>}

            <form onSubmit={submit} className="space-y-6">
                <Card>
                    <CardHeader
                        title="Email Notifications (SMTP)"
                        description={`Automated operational alerts sent to ${userEmail || 'your account email'}.`}
                        action={<Mail className="h-4 w-4 text-[var(--color-ink-muted)]" aria-hidden="true" />}
                    />
                    <CardBody>
                        <Checkbox
                            label="Receive Email notifications for schedules, attendance, payments, documents, and recommendations"
                            checked={data.email_enabled}
                            onChange={(e) => setData('email_enabled', e.target.checked)}
                        />
                    </CardBody>
                </Card>

                <Card>
                    <CardHeader
                        title="WhatsApp Business Notifications & Consent"
                        description="Explicit opt-in consent and a validated mobile number are required before WhatsApp alerts can be sent."
                        action={
                            <div className="flex items-center gap-2">
                                <Badge variant={preference.has_active_consent ? 'success' : 'neutral'}>
                                    {preference.has_active_consent ? 'Consented & Active' : 'Not Consented'}
                                </Badge>
                                <MessageSquare className="h-4 w-4 text-[var(--color-ink-muted)]" aria-hidden="true" />
                            </div>
                        }
                    />
                    <CardBody className="space-y-4">
                        <Input
                            label="WhatsApp Mobile Number (with country code)"
                            placeholder="+919876543210 or 10-digit Indian mobile"
                            value={data.whatsapp_phone}
                            onChange={(e) => setData('whatsapp_phone', e.target.value)}
                            error={errors.whatsapp_phone}
                            hint="Validated to E.164 format. Having a phone number on file does not grant WhatsApp consent."
                        />

                        <Checkbox
                            label="I explicitly consent to receive approved WhatsApp Business API notifications from Sri Shiridi Sai Driving School"
                            checked={data.whatsapp_opted_in}
                            onChange={(e) => {
                                const checked = e.target.checked;
                                setData('whatsapp_opted_in', checked);
                                if (!checked) {
                                    setData('whatsapp_enabled', false);
                                }
                            }}
                        />

                        <Checkbox
                            label="Enable WhatsApp delivery for my account"
                            checked={data.whatsapp_enabled}
                            disabled={!data.whatsapp_opted_in}
                            onChange={(e) => setData('whatsapp_enabled', e.target.checked)}
                        />

                        {(preference.whatsapp_opt_in_at || preference.whatsapp_opt_out_at) && (
                            <p className="text-xs text-[var(--color-ink-muted)]">
                                {preference.whatsapp_opt_in_at && `Last opted in: ${preference.whatsapp_opt_in_at}. `}
                                {preference.whatsapp_opt_out_at && `Last opted out: ${preference.whatsapp_opt_out_at}.`}
                            </p>
                        )}

                        <div className="flex flex-wrap items-center gap-3 pt-2">
                            <Button type="submit" loading={processing}>
                                <ShieldCheck className="h-4 w-4" aria-hidden="true" />
                                Save Preferences
                            </Button>

                            {preference.whatsapp_opted_in && (
                                <Button
                                    type="button"
                                    variant="danger"
                                    size="sm"
                                    onClick={() =>
                                        router.post(
                                            '/notifications/preferences/whatsapp-opt-out',
                                            {},
                                            {
                                                onSuccess: () =>
                                                    setData((prev) => ({
                                                        ...prev,
                                                        whatsapp_opted_in: false,
                                                        whatsapp_enabled: false,
                                                    })),
                                            },
                                        )
                                    }
                                >
                                    Opt Out of WhatsApp Immediately
                                </Button>
                            )}
                        </div>
                    </CardBody>
                </Card>
            </form>
        </Layout>
    );
}
