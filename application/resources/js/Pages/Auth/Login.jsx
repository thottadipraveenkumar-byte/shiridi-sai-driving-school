import { Head, Link, useForm, usePage } from '@inertiajs/react';
import BrandMark from '../../Components/BrandMark';
import { Alert, Button, Card, CardBody, Checkbox, Input } from '../../Components/UI';

export default function Login() {
    const { flash } = usePage().props;
    const { data, setData, post, processing, errors } = useForm({
        email: '',
        password: '',
        remember: false,
    });

    const submit = (e) => {
        e.preventDefault();
        post('/login');
    };

    return (
        <>
            <Head title="Sign In" />
            <main className="min-h-screen flex flex-col items-center justify-center bg-[var(--color-canvas)] px-4 py-10">
                <div className="w-full max-w-md space-y-6">
                    <div className="flex justify-center">
                        <BrandMark />
                    </div>

                    <Card>
                        <CardBody className="p-6 sm:p-7 space-y-5">
                            <div>
                                <h1 className="text-xl font-semibold text-[var(--color-ink)]">
                                    Sign in to your account
                                </h1>
                                <p className="mt-1 text-sm text-[var(--color-ink-secondary)]">
                                    Access your Admin, Instructor, or Student portal.
                                </p>
                            </div>

                            {flash?.status && (
                                <Alert variant="success">{flash.status}</Alert>
                            )}

                            <form onSubmit={submit} className="space-y-4">
                                <Input
                                    label="Email address"
                                    type="email"
                                    required
                                    autoComplete="email"
                                    value={data.email}
                                    onChange={(e) => setData('email', e.target.value)}
                                    error={errors.email}
                                    placeholder="you@example.com"
                                />

                                <Input
                                    label="Password"
                                    type="password"
                                    required
                                    autoComplete="current-password"
                                    value={data.password}
                                    onChange={(e) => setData('password', e.target.value)}
                                    error={errors.password}
                                    placeholder="••••••••"
                                />

                                <div className="flex items-center justify-between gap-2">
                                    <Checkbox
                                        label="Keep me signed in"
                                        checked={data.remember}
                                        onChange={(e) => setData('remember', e.target.checked)}
                                    />
                                    <Link
                                        href="/forgot-password"
                                        className="text-xs font-medium text-[var(--color-brand)] hover:underline"
                                    >
                                        Forgot password?
                                    </Link>
                                </div>

                                <Button type="submit" loading={processing} className="w-full">
                                    Sign In
                                </Button>
                            </form>
                        </CardBody>
                    </Card>
                </div>
            </main>
        </>
    );
}
