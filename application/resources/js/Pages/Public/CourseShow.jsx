import { Link } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2 } from 'lucide-react';
import SeoHead from '../../Components/Public/SeoHead';
import PublicLayout from '../../Layouts/PublicLayout';

export default function CourseShow({ school = {}, canonicalUrl, siteUrl, course }) {
    const schoolName = school.name || 'Sri Shiridi Sai Driving School';

    const breadcrumbSchema = {
        '@context': 'https://schema.org',
        '@type': 'BreadcrumbList',
        itemListElement: [
            { '@type': 'ListItem', position: 1, name: 'Home', item: `${siteUrl}/` },
            { '@type': 'ListItem', position: 2, name: 'Courses', item: `${siteUrl}/courses` },
            { '@type': 'ListItem', position: 3, name: course.name, item: canonicalUrl },
        ],
    };

    return (
        <PublicLayout activeKey="courses" school={school}>
            <SeoHead
                title={course.name}
                description={course.description || `${course.name} (${course.validity_days} days) at ${schoolName}, Kommadi, Visakhapatnam.`}
                canonicalUrl={canonicalUrl}
                siteName={schoolName}
                schema={breadcrumbSchema}
            />

            <section className="bg-slate-900 py-12 text-white">
                <div className="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
                    <Link
                        href="/courses"
                        className="inline-flex items-center gap-1.5 text-xs font-medium text-amber-400 hover:text-amber-300"
                    >
                        <ArrowLeft className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Back to All Courses</span>
                    </Link>
                    <div className="mt-4 flex flex-wrap items-center gap-2">
                        <span className="rounded-full bg-slate-800 px-3 py-1 text-xs font-medium text-slate-200">
                            {course.category}
                        </span>
                        <span className="rounded-full bg-amber-500/20 px-3 py-1 text-xs font-semibold uppercase text-amber-300">
                            {course.transmission_type}
                        </span>
                    </div>
                    <h1 className="mt-3 text-3xl font-bold tracking-tight sm:text-4xl">{course.name}</h1>
                    <p className="mt-3 max-w-2xl text-sm text-slate-300 sm:text-base">{course.description}</p>
                </div>
            </section>

            <section className="mx-auto max-w-5xl px-4 py-12 sm:px-6 lg:px-8">
                <div className="grid grid-cols-1 gap-8 lg:grid-cols-3">
                    <div className="lg:col-span-2">
                        <h2 className="text-xl font-bold text-slate-900">Course Components &amp; Duration</h2>
                        <p className="mt-1 text-sm text-slate-600">
                            Structured {course.validity_days}-day training program covering theory, simulator,
                            daily practical sessions, and car maintenance awareness.
                        </p>

                        <div className="mt-6 space-y-3">
                            {(course.components || []).map((comp) => (
                                <div
                                    key={comp.id}
                                    className="flex items-center justify-between rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
                                >
                                    <div className="flex items-start gap-3">
                                        <CheckCircle2 className="mt-0.5 h-5 w-5 shrink-0 text-emerald-600" aria-hidden="true" />
                                        <div>
                                            <h3 className="text-sm font-semibold text-slate-900">{comp.name}</h3>
                                            <p className="text-xs capitalize text-slate-500">
                                                {comp.component_type} · {comp.is_required ? 'Included' : 'Optional'}
                                            </p>
                                        </div>
                                    </div>
                                    <div className="text-right text-xs tabular-nums text-slate-700">
                                        <div className="font-semibold">
                                            {comp.required_sessions} {comp.required_sessions === 1 ? 'session' : 'sessions'}
                                        </div>
                                        <div className="text-slate-500">{comp.required_minutes} mins</div>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>

                    <div>
                        <div className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                            <h2 className="text-sm font-semibold uppercase tracking-wider text-slate-500">
                                Course Summary
                            </h2>
                            <dl className="mt-4 space-y-3 text-sm">
                                <div className="flex justify-between">
                                    <dt className="text-slate-500">Course Code</dt>
                                    <dd className="font-medium text-slate-900">{course.code}</dd>
                                </div>
                                <div className="flex justify-between">
                                    <dt className="text-slate-500">Duration</dt>
                                    <dd className="font-medium text-slate-900">{course.validity_days} Days</dd>
                                </div>
                                <div className="flex justify-between">
                                    <dt className="text-slate-500">Total Sessions</dt>
                                    <dd className="font-medium text-slate-900">{course.total_sessions}</dd>
                                </div>
                                <div className="flex justify-between">
                                    <dt className="text-slate-500">Total Training</dt>
                                    <dd className="font-medium text-slate-900">{course.total_minutes} Minutes</dd>
                                </div>
                                <div className="flex justify-between">
                                    <dt className="text-slate-500">Vehicle Options</dt>
                                    <dd className="font-medium text-slate-900">5-Seater / 7-Seater</dd>
                                </div>
                                <div className="flex justify-between">
                                    <dt className="text-slate-500">Course Fee</dt>
                                    <dd className="font-medium text-amber-700">Shared on Enquiry</dd>
                                </div>
                            </dl>
                            <Link
                                href={`/contact?course=${encodeURIComponent(course.code)}`}
                                className="mt-6 inline-flex w-full items-center justify-center rounded-md bg-amber-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-amber-700"
                            >
                                Enquire About This Course
                            </Link>
                        </div>
                    </div>
                </div>
            </section>
        </PublicLayout>
    );
}
