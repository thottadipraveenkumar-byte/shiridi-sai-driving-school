import { Head } from '@inertiajs/react';

export default function Home({ appName, timezone }) {
    return (
        <>
            <Head title="Foundation" />
            <main className="min-h-screen flex items-center justify-center p-6">
                <div className="max-w-lg w-full rounded-xl border border-slate-200 bg-white p-8 shadow-sm">
                    <p className="text-xs font-semibold uppercase tracking-wider text-slate-500">
                        Milestone 0 — Foundation Shell
                    </p>
                    <h1 className="mt-2 text-2xl font-semibold text-slate-900">
                        {appName}
                    </h1>
                    <p className="mt-3 text-sm text-slate-600">
                        Application shell is booted with Laravel, Inertia.js, React, and Tailwind CSS.
                    </p>
                    <dl className="mt-6 grid grid-cols-2 gap-4 border-t border-slate-100 pt-4 text-sm">
                        <div>
                            <dt className="text-slate-500">Timezone</dt>
                            <dd className="font-medium text-slate-900">{timezone}</dd>
                        </div>
                        <div>
                            <dt className="text-slate-500">Status</dt>
                            <dd className="font-medium text-emerald-700">Ready for Milestone 1</dd>
                        </div>
                    </dl>
                </div>
            </main>
        </>
    );
}
