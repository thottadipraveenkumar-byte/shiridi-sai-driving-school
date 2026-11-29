import { Head, useForm } from '@inertiajs/react';
import BrandMark from '../../Components/BrandMark';
import { Button, Card, CardBody, Input } from '../../Components/UI';

export default function ResetPassword({ token, email }) {
    const { data, setData, post, processing, errors } = useForm({
        token,
        email: email || '',
        password: '',
        password_confirmation: '',
    });

    const submit = (e) => {
        e.preventDefault();
        post('/reset-password');
    };

    return (
        <>
            <Head title="Choose New Password" />
            <main className="min-h-screen flex flex-col items-center justify-center bg-[var(--color-canvas)] px-4 py-10">
                <div className="w-full max-w-md space-y-6">
                    <div className="flex justify-center">
                        <BrandMark />
                    </div>

                    <Card>
                        <CardBody className="p-6 sm:p-7 space-y-5">
                            <div>
                                <h1 className="text-xl font-semibold text-[var(--color-ink)]">
                                    Set a new password
                                </h1>
                                <p className="mt-1 text-sm text-[var(--color-ink-secondary)]">
                                    Use at least 8 characters with uppercase, lowercase, and numbers.
                                </p>
                            </div>

                            <form onSubmit={submit} className="space-y-4">
                                <Input
                                    label="Email address"
                                    type="email"
                                    required
                                    value={data.email}
                                    onChange={(e) => setData('email', e.target.value)}
                                    error={errors.email}
                                />

                                <Input
                                    label="New password"
                                    type="password"
                                    required
                                    value={data.password}
                                    onChange={(e) => setData('password', e.target.value)}
                                    error={errors.password}
                                />

                                <Input
                                    label="Confirm password"
                                    type="password"
                                    required
                                    value={data.password_confirmation}
                                    onChange={(e) => setData('password_confirmation', e.target.value)}
                                    error={errors.password_confirmation}
                                />

                                <Button type="submit" loading={processing} className="w-full">
                                    Reset Password
                                </Button>
                            </form>
                        </CardBody>
                    </Card>
                </div>
            </main>
        </>
    );
}
