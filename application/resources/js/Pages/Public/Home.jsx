import { Link } from '@inertiajs/react';
import {
    ArrowRight,
    BookOpen,
    CalendarCheck,
    Car,
    CheckCircle2,
    FileCheck2,
    MonitorPlay,
    ShieldCheck,
} from 'lucide-react';
import SeoHead from '../../Components/Public/SeoHead';
import PublicLayout from '../../Layouts/PublicLayout';

const BENEFITS = [
    {
        icon: BookOpen,
        title: 'Structured Theory & Road Safety',
        description:
            'Every course pairs on-road training with road rules, traffic sign recognition, and defensive driving principles.',
    },
    {
        icon: MonitorPlay,
        title: 'Optional Driving Simulator',
        description:
            'Supported LMV courses include simulator sessions to build steering, gear, and braking confidence before busy roads.',
    },
    {
        icon: CalendarCheck,
        title: '30-Day Validity From First Lesson',
        description:
            'Your course validity begins from your first verified attended lesson — never before you start training.',
    },
    {
        icon: FileCheck2,
        title: 'Transparent Portal & Certificates',
        description:
            'Track scheduled sessions, verified attendance, fee receipts, Form-14, and completion certificates in your Student Portal.',
    },
];

export default function Home({
    school = {},
    canonicalUrl,
    siteUrl,
    featuredCourses = [],
    featuredVehicles = [],
}) {
    const schoolName = school.name || 'Sri Shiridi Sai Driving School';

    const localBusinessSchema = {
        '@context': 'https://schema.org',
        '@type': 'DrivingSchool',
        name: schoolName,
        url: siteUrl,
        description: school.tagline,
        address: {
            '@type': 'PostalAddress',
            addressLocality: school.city || 'Hyderabad, Telangana',
            addressCountry: 'IN',
        },
        ...(school.phone ? { telephone: school.phone } : {}),
        ...(school.email ? { email: school.email } : {}),
    };

    return (
        <PublicLayout activeKey="home" school={school}>
            <SeoHead
                title="Safe, Structured Driving Training"
                description={`${schoolName} offers structured LMV manual, automatic, and two-wheeler driving courses with dual-control vehicles, simulator support, and transparent student tracking.`}
                canonicalUrl={canonicalUrl}
                siteName={schoolName}
                schema={localBusinessSchema}
            />

            {/* Hero Section */}
            <section className="relative overflow-hidden bg-slate-900 text-white">
                <div className="mx-auto max-w-7xl px-4 py-16 sm:px-6 sm:py-24 lg:px-8">
                    <div className="grid grid-cols-1 items-center gap-12 lg:grid-cols-12">
                        <div className="lg:col-span-7">
                            <p className="inline-flex items-center gap-2 rounded-full border border-amber-500/30 bg-amber-500/10 px-3 py-1 text-xs font-semibold uppercase tracking-wider text-amber-300">
                                <ShieldCheck className="h-3.5 w-3.5" aria-hidden="true" />
                                <span>{school.city || 'Hyderabad, Telangana'}</span>
                            </p>
                            <h1 className="mt-4 text-3xl font-bold tracking-tight text-white sm:text-5xl">
                                Learn Safe, Confident Driving With Structured Instruction
                            </h1>
                            <p className="mt-5 max-w-2xl text-base leading-relaxed text-slate-300 sm:text-lg">
                                {schoolName} combines dual-control training vehicles, road-rule theory,
                                optional driving simulator sessions, and a dedicated Student Portal for
                                schedules, verified attendance, and official training records.
                            </p>
                            <div className="mt-8 flex flex-col gap-3 sm:flex-row">
                                <Link
                                    href="/contact"
                                    className="inline-flex items-center justify-center gap-2 rounded-md bg-amber-600 px-6 py-3 text-sm font-semibold text-white shadow-sm hover:bg-amber-700"
                                >
                                    <span>Enquire for Admission</span>
                                    <ArrowRight className="h-4 w-4" aria-hidden="true" />
                                </Link>
                                <Link
                                    href="/courses"
                                    className="inline-flex items-center justify-center gap-2 rounded-md border border-slate-600 bg-slate-800/70 px-6 py-3 text-sm font-semibold text-white hover:bg-slate-800"
                                >
                                    <span>Explore Driving Courses</span>
                                </Link>
                            </div>
                        </div>

                        <div className="lg:col-span-5">
                            <div className="rounded-2xl border border-slate-700 bg-slate-800/80 p-6 shadow-xl">
                                <h2 className="text-sm font-semibold uppercase tracking-wider text-amber-400">
                                    How Your Training Works
                                </h2>
                                <ul className="mt-5 space-y-4 text-sm text-slate-200">
                                    <li className="flex items-start gap-3">
                                        <CheckCircle2 className="mt-0.5 h-5 w-5 shrink-0 text-emerald-400" aria-hidden="true" />
                                        <span>
                                            <strong className="text-white">1. Course Selection &amp; Admission:</strong>{' '}
                                            Choose LMV Manual, LMV Automatic, or Two-Wheeler training with clear fee snapshots.
                                        </span>
                                    </li>
                                    <li className="flex items-start gap-3">
                                        <CheckCircle2 className="mt-0.5 h-5 w-5 shrink-0 text-emerald-400" aria-hidden="true" />
                                        <span>
                                            <strong className="text-white">2. Guided Practical &amp; Simulator:</strong>{' '}
                                            Train in dual-control cars with scheduled instructor sessions.
                                        </span>
                                    </li>
                                    <li className="flex items-start gap-3">
                                        <CheckCircle2 className="mt-0.5 h-5 w-5 shrink-0 text-emerald-400" aria-hidden="true" />
                                        <span>
                                            <strong className="text-white">3. Verified Progress &amp; Documents:</strong>{' '}
                                            Access attendance logs, receipts, Form-14, and completion certificates online.
                                        </span>
                                    </li>
                                </ul>
                                <div className="mt-6 border-t border-slate-700 pt-4 text-xs text-slate-400">
                                    Training Hours: {school.hours || 'Monday – Saturday, 07:00 AM – 07:00 PM IST'}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {/* Training Benefits */}
            <section className="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
                <div className="max-w-2xl">
                    <h2 className="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">
                        Why Learners Choose {schoolName}
                    </h2>
                    <p className="mt-2 text-sm text-slate-600 sm:text-base">
                        Built around disciplined instruction, vehicle safety, and clear learner accountability.
                    </p>
                </div>

                <div className="mt-10 grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-4">
                    {BENEFITS.map((item) => {
                        const Icon = item.icon;
                        return (
                            <div
                                key={item.title}
                                className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm"
                            >
                                <span className="inline-flex h-10 w-10 items-center justify-center rounded-lg bg-amber-50 text-amber-700">
                                    <Icon className="h-5 w-5" aria-hidden="true" />
                                </span>
                                <h3 className="mt-4 text-base font-semibold text-slate-900">{item.title}</h3>
                                <p className="mt-2 text-sm leading-relaxed text-slate-600">{item.description}</p>
                            </div>
                        );
                    })}
                </div>
            </section>

            {/* Featured Courses */}
            <section className="border-y border-slate-200 bg-white">
                <div className="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
                    <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                        <div>
                            <h2 className="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">
                                Driving Courses
                            </h2>
                            <p className="mt-2 text-sm text-slate-600 sm:text-base">
                                Clear curriculum, transparent fees, and structured session requirements.
                            </p>
                        </div>
                        <Link
                            href="/courses"
                            className="inline-flex items-center gap-1.5 text-sm font-semibold text-amber-700 hover:text-amber-800"
                        >
                            <span>View all courses</span>
                            <ArrowRight className="h-4 w-4" aria-hidden="true" />
                        </Link>
                    </div>

                    {featuredCourses.length === 0 ? (
                        <p className="mt-8 text-sm text-slate-500">Course details are updated during admissions.</p>
                    ) : (
                        <div className="mt-8 grid grid-cols-1 gap-6 md:grid-cols-3">
                            {featuredCourses.map((course) => (
                                <article
                                    key={course.id}
                                    className="flex flex-col justify-between rounded-xl border border-slate-200 bg-slate-50 p-6"
                                >
                                    <div>
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="rounded-full bg-slate-200 px-2.5 py-0.5 text-xs font-medium text-slate-700">
                                                {course.category}
                                            </span>
                                            <span className="text-xs font-semibold uppercase text-amber-700">
                                                {course.transmission_type}
                                            </span>
                                        </div>
                                        <h3 className="mt-3 text-lg font-semibold text-slate-900">{course.name}</h3>
                                        <p className="mt-2 text-sm text-slate-600">{course.description}</p>
                                    </div>

                                    <div className="mt-6 border-t border-slate-200 pt-4">
                                        <div className="flex items-baseline justify-between">
                                            <span className="text-xl font-bold tabular-nums text-slate-900">
                                                ₹{Number(course.base_fee).toLocaleString('en-IN')}
                                            </span>
                                            <span className="text-xs text-slate-500">
                                                {course.validity_days} days validity · {course.total_sessions} sessions
                                            </span>
                                        </div>
                                        <div className="mt-4 flex gap-2">
                                            <Link
                                                href={`/courses/${course.code}`}
                                                className="inline-flex flex-1 items-center justify-center rounded-md border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100"
                                            >
                                                Course Details
                                            </Link>
                                            <Link
                                                href={`/contact?course=${encodeURIComponent(course.code)}`}
                                                className="inline-flex flex-1 items-center justify-center rounded-md bg-slate-900 px-3 py-2 text-xs font-semibold text-white hover:bg-slate-800"
                                            >
                                                Enquire
                                            </Link>
                                        </div>
                                    </div>
                                </article>
                            ))}
                        </div>
                    )}
                </div>
            </section>

            {/* Training Vehicles Highlight */}
            <section className="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                    <div>
                        <h2 className="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">
                            Dual-Control Training Vehicles
                        </h2>
                        <p className="mt-2 text-sm text-slate-600 sm:text-base">
                            Well-maintained manual and automatic vehicles equipped for safe instructor supervision.
                        </p>
                    </div>
                    <Link
                        href="/vehicles"
                        className="inline-flex items-center gap-1.5 text-sm font-semibold text-amber-700 hover:text-amber-800"
                    >
                        <span>View fleet overview</span>
                        <ArrowRight className="h-4 w-4" aria-hidden="true" />
                    </Link>
                </div>

                {featuredVehicles.length > 0 && (
                    <div className="mt-8 grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
                        {featuredVehicles.map((vehicle) => (
                            <div
                                key={vehicle.id}
                                className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm"
                            >
                                <div className="flex items-center gap-3">
                                    <span className="flex h-10 w-10 items-center justify-center rounded-lg bg-slate-100 text-slate-800">
                                        <Car className="h-5 w-5" aria-hidden="true" />
                                    </span>
                                    <div>
                                        <h3 className="text-base font-semibold text-slate-900">{vehicle.name_model}</h3>
                                        <p className="text-xs text-slate-500">
                                            {vehicle.category} · {vehicle.transmission_type}
                                        </p>
                                    </div>
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </section>

            {/* Bottom CTA */}
            <section className="bg-amber-600 text-white">
                <div className="mx-auto flex max-w-7xl flex-col items-start justify-between gap-6 px-4 py-12 sm:px-6 md:flex-row md:items-center lg:px-8">
                    <div>
                        <h2 className="text-2xl font-bold tracking-tight">Ready to Start Your Driving Training?</h2>
                        <p className="mt-1 text-sm text-amber-100 sm:text-base">
                            Submit an enquiry with your preferred course and training timing, and our team will guide you through admission.
                        </p>
                    </div>
                    <Link
                        href="/contact"
                        className="inline-flex shrink-0 items-center gap-2 rounded-md bg-slate-900 px-6 py-3 text-sm font-semibold text-white shadow-sm hover:bg-slate-800"
                    >
                        <span>Submit Admission Enquiry</span>
                        <ArrowRight className="h-4 w-4" aria-hidden="true" />
                    </Link>
                </div>
            </section>
        </PublicLayout>
    );
}
