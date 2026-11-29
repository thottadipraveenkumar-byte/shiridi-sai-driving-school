import { Head, Link, useForm, usePage } from '@inertiajs/react';
import BrandMark from '../../Components/BrandMark';
import { Alert, Button, Card, CardBody, Input } from '../../Components/UI';

export default function ForgotPassword() {
    const { flash } = usePage().props;
    const { data, setData, post, processing, errors } = useForm({
        email: '',
    });

    const submit = (e) => {
        e.preventDefault();
        post('/forgot-password');
    };

    return (
        <>
            <Head title="Forgot Password" />
            <main className="min-h-screen flex flex-col items-center justify-center bg-[var(--color-canvas)] px-4 py-10">
                <div className="w-full max-w-md space-y-6">
                    <div className="flex justify-center">
                        <BrandMark />
                    </div>

                    <Card>
                        <CardBody className="p-6 sm:p-7 space-y-5">
                            <div>
                                <h1 className="text-xl font-semibold text-[var(--color-ink)]">
                                    Reset your password
                                </h1>
                                <p className="mt-1 text-sm text-[var(--color-ink-secondary)]">
                                    Enter your registered email address to receive a reset link.
                                </p>
                            </div>

                            {flash?.status && <Alert variant="success">{flash.status}</Alert>}

                            <form onSubmit={submit} className="space-y-4">
                                <Input
                                    label="Email address"
                                    type="email"
                                    required
                                    autoComplete="email"
                                    value={data.email}
                                    onChange={(e) => setData('email', e.target.value)}
                                    error={errors.email}
                                />

                                <Button type="submit" loading={processing} className="w-full">
                                    Send Reset Link
                                </Button>
                            </form>

                            <div className="text-center">
                                <Link
                                    href="/login"
                                    className="text-xs font-medium text-[var(--color-ink-secondary)] hover:text-[var(--color-ink)]"
                                >
                                    Back to Sign In
                                </Link>
                            </div>
                        </CardBody>
                    </Card>
                </div>
            </main>
        </>
    );
}
