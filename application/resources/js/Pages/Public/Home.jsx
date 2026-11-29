import { Link } from '@inertiajs/react';
import {
    ArrowRight,
    BookOpen,
    CalendarCheck,
    Car,
    CheckCircle2,
    MonitorPlay,
    Phone,
    ShieldCheck,
} from 'lucide-react';
import SeoHead from '../../Components/Public/SeoHead';
import PublicLayout from '../../Layouts/PublicLayout';

const BENEFITS = [
    {
        icon: BookOpen,
        title: 'Theory & Car Maintenance',
        description:
            'Every course includes 1 hour of road-rules theory and 1 hour of car maintenance & technical knowledge.',
    },
    {
        icon: MonitorPlay,
        title: 'Virtual Cockpit Simulator',
        description:
            'Includes 1 hour of simulator training to build steering, gear, and pedal muscle memory before road practice.',
    },
    {
        icon: CalendarCheck,
        title: 'Regular (21-Day) & Fast (12-Day)',
        description:
            'Choose 18 days of 30-minute daily practical sessions or 9 days of 1-hour daily practical training.',
    },
    {
        icon: ShieldCheck,
        title: '100% Dual-Control Safety Fleet',
        description:
            'Practice in 5-Seater Hatchback/Sedan or 7-Seater SUV vehicles equipped with instructor safety controls.',
    },
];

// Sourced from https://shiridisaidrivingschool.in/ (flagged for owner confirmation)
const SOURCED_TESTIMONIALS = [
    {
        name: 'Sravan Varma',
        area: 'Kommadi, Visakhapatnam',
        course: 'Manual Car Driving Classes',
        quote: 'I was genuinely terrified of driving in Vizag traffic, especially stopping on inclines. Sri Shiridi Sai instructors in Kommadi were so patient. They taught me the clutch half-release trick that eliminated my stalling completely.',
    },
    {
        name: 'Pooja Reddy',
        area: 'Madhurawada, Visakhapatnam',
        course: 'Automatic Car Driving Classes',
        quote: 'The flexible morning batch timing was a blessing for me as an IT professional. The dual-control car gave me immense peace of mind during initial lessons and the simulator sessions helped me understand road hazards.',
    },
    {
        name: 'K. Ramesh Naidu',
        area: 'PM Palem, Visakhapatnam',
        course: 'Complete Driving Course',
        quote: 'Enrolled my son for the complete course including LLR and RTO test guidance. Everything was transparent with no hidden charges. The instructor explained the "H" track meticulously.',
    },
];

export default function Home({
    school = {},
    canonicalUrl,
    siteUrl,
    featuredCourses = [],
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
            streetAddress: school.street_address || '2nd Floor, Sai Ram Net Cafe, Beside Sairam Parlour, Kommadi Junction, Srinivasa Nagar, Madhurawada',
            addressLocality: school.locality || 'Visakhapatnam',
            addressRegion: school.region || 'Andhra Pradesh',
            postalCode: school.postal_code || '530048',
            addressCountry: 'IN',
        },
        openingHours: 'Mo-Sa 06:00-18:00',
        ...(school.maps_url ? { hasMap: school.maps_url } : {}),
        ...(school.phone ? { telephone: school.phone } : {}),
        ...(school.email ? { email: school.email } : {}),
    };

    return (
        <PublicLayout activeKey="home" school={school}>
            <SeoHead
                title="Best Driving School in Kommadi, Visakhapatnam"
                description={`Professional manual & automatic car driving classes in Kommadi Junction, Visakhapatnam. Theory, simulator, dual-control 5 & 7 seater vehicles. Call ${school.phone || '+91 7288999947'}.`}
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
                                <span>{school.city || 'Kommadi Junction, Visakhapatnam'}</span>
                            </p>
                            <h1 className="mt-4 text-3xl font-bold tracking-tight text-white sm:text-5xl">
                                Drive with Confidence
                            </h1>
                            <p className="mt-5 max-w-2xl text-base leading-relaxed text-slate-300 sm:text-lg">
                                {schoolName} provides structured driving training in Kommadi, Visakhapatnam
                                with comprehensive theory, simulator sessions, and practical car training.
                            </p>
                            <div className="mt-5 flex flex-wrap gap-2 text-xs font-medium text-slate-200">
                                <span className="rounded-full bg-slate-800 px-3 py-1">Manual &amp; Automatic</span>
                                <span className="rounded-full bg-slate-800 px-3 py-1">Regular (21 Days) &amp; Fast (12 Days)</span>
                                <span className="rounded-full bg-slate-800 px-3 py-1">5-Seater &amp; 7-Seater Vehicles</span>
                            </div>
                            <div className="mt-8 flex flex-col gap-3 sm:flex-row">
                                <Link
                                    href="/contact"
                                    className="inline-flex items-center justify-center gap-2 rounded-md bg-amber-600 px-6 py-3 text-sm font-semibold text-white shadow-sm hover:bg-amber-700"
                                >
                                    <span>Enquire Now</span>
                                    <ArrowRight className="h-4 w-4" aria-hidden="true" />
                                </Link>
                                <Link
                                    href="/courses"
                                    className="inline-flex items-center justify-center gap-2 rounded-md border border-slate-600 bg-slate-800/70 px-6 py-3 text-sm font-semibold text-white hover:bg-slate-800"
                                >
                                    <span>View Courses</span>
                                </Link>
                            </div>
                            {school.phone && (
                                <p className="mt-5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-400">
                                    <span className="inline-flex items-center gap-1.5 text-slate-200">
                                        <Phone className="h-3.5 w-3.5 text-amber-400" aria-hidden="true" />
                                        <a href={`tel:${school.phone.replace(/\s+/g, '')}`} className="hover:underline">
                                            {school.phone}
                                        </a>
                                        {school.secondary_phone && (
                                            <>
                                                <span>/</span>
                                                <a href={`tel:${school.secondary_phone.replace(/\s+/g, '')}`} className="hover:underline">
                                                    {school.secondary_phone}
                                                </a>
                                            </>
                                        )}
                                    </span>
                                    <span>• {school.hours || '6:00 AM – 6:00 PM (Mon–Sat)'} ({school.weekly_holiday || 'Sunday Holiday'})</span>
                                </p>
                            )}
                        </div>

                        <div className="lg:col-span-5">
                            <div className="rounded-2xl border border-slate-700 bg-slate-800/80 p-6 shadow-xl">
                                <h2 className="text-sm font-semibold uppercase tracking-wider text-amber-400">
                                    Your 3-Step Journey to Confident Driving
                                </h2>
                                <ul className="mt-5 space-y-4 text-sm text-slate-200">
                                    <li className="flex items-start gap-3">
                                        <CheckCircle2 className="mt-0.5 h-5 w-5 shrink-0 text-emerald-400" aria-hidden="true" />
                                        <span>
                                            <strong className="text-white">01 Join &amp; Learn:</strong>{' '}
                                            1 hour road-rules theory &amp; RTO foundation in Telugu, English, or Hindi.
                                        </span>
                                    </li>
                                    <li className="flex items-start gap-3">
                                        <CheckCircle2 className="mt-0.5 h-5 w-5 shrink-0 text-emerald-400" aria-hidden="true" />
                                        <span>
                                            <strong className="text-white">02 Simulator &amp; Road Training:</strong>{' '}
                                            1 hour simulator + 18 days (30 min/day) or 9 days (1 hr/day) dual-control practice.
                                        </span>
                                    </li>
                                    <li className="flex items-start gap-3">
                                        <CheckCircle2 className="mt-0.5 h-5 w-5 shrink-0 text-emerald-400" aria-hidden="true" />
                                        <span>
                                            <strong className="text-white">03 Maintenance &amp; Confidence:</strong>{' '}
                                            1 hour car maintenance theory + Student Portal tracking &amp; completion certificate.
                                        </span>
                                    </li>
                                </ul>
                                <div className="mt-6 border-t border-slate-700 pt-4 text-xs text-slate-400">
                                    Reg. No: {school.registration_number || '2089/D2/2022'} · Licence No: {school.licence_number || '7/A2/2015'}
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
                        Why Choose Sri Shiridi Sai?
                    </h2>
                    <p className="mt-2 text-sm text-slate-600 sm:text-base">
                        1-on-1 instruction in Kommadi &amp; Madhurawada with structured theory, simulator, and real-road practice.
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

            {/* Driving Courses */}
            <section className="border-y border-slate-200 bg-white">
                <div className="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
                    <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                        <div>
                            <h2 className="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">
                                Driving Courses
                            </h2>
                            <p className="mt-2 text-sm text-slate-600 sm:text-base">
                                Regular (21-day) and Fast (12-day) Manual &amp; Automatic programs. Contact admissions for fee details.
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
                        <p className="mt-8 text-sm text-slate-500">Course details are available via our Courses page or admission desk.</p>
                    ) : (
                        <div className="mt-8 grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-4">
                            {featuredCourses.map((course) => (
                                <article
                                    key={course.id}
                                    className="flex flex-col justify-between rounded-xl border border-slate-200 bg-slate-50 p-6"
                                >
                                    <div>
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="rounded-full bg-slate-200 px-2.5 py-0.5 text-xs font-medium text-slate-700">
                                                {course.validity_days} Days
                                            </span>
                                            <span className="text-xs font-semibold uppercase text-amber-700">
                                                {course.transmission_type}
                                            </span>
                                        </div>
                                        <h3 className="mt-3 text-lg font-semibold text-slate-900">{course.name}</h3>
                                        <p className="mt-2 text-sm text-slate-600">{course.description}</p>
                                    </div>

                                    <div className="mt-6 border-t border-slate-200 pt-4">
                                        <div className="text-xs text-slate-500">
                                            {course.total_sessions} sessions · {course.total_minutes} total mins
                                        </div>
                                        <div className="mt-3 flex gap-2">
                                            <Link
                                                href={`/courses/${course.code}`}
                                                className="inline-flex flex-1 items-center justify-center rounded-md border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100"
                                            >
                                                Details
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

            {/* Vehicle Categories */}
            <section className="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                    <div>
                        <h2 className="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">
                            5-Seater &amp; 7-Seater Dual-Control Vehicles
                        </h2>
                        <p className="mt-2 text-sm text-slate-600 sm:text-base">
                            Train on Hatchback/Sedan (5-Seater) or SUV (7-Seater) vehicles equipped with dual-control safety pedals.
                        </p>
                    </div>
                    <Link
                        href="/vehicles"
                        className="inline-flex items-center gap-1.5 text-sm font-semibold text-amber-700 hover:text-amber-800"
                    >
                        <span>View vehicle options</span>
                        <ArrowRight className="h-4 w-4" aria-hidden="true" />
                    </Link>
                </div>

                <div className="mt-8 grid grid-cols-1 gap-6 sm:grid-cols-2">
                    <div className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                        <div className="flex items-center gap-3">
                            <span className="flex h-10 w-10 items-center justify-center rounded-lg bg-slate-900 text-amber-400">
                                <Car className="h-5 w-5" aria-hidden="true" />
                            </span>
                            <div>
                                <h3 className="text-base font-semibold text-slate-900">Hatchback / Sedan — 5 Seater</h3>
                                <p className="text-xs text-slate-500">Manual &amp; Automatic · Dual-Control Safety Override</p>
                            </div>
                        </div>
                    </div>
                    <div className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                        <div className="flex items-center gap-3">
                            <span className="flex h-10 w-10 items-center justify-center rounded-lg bg-slate-900 text-amber-400">
                                <Car className="h-5 w-5" aria-hidden="true" />
                            </span>
                            <div>
                                <h3 className="text-base font-semibold text-slate-900">SUV — 7 Seater</h3>
                                <p className="text-xs text-slate-500">Large Vehicle Spatial Control &amp; Blind-Spot Practice</p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {/* Sourced Student Testimonials */}
            <section className="border-t border-slate-200 bg-white">
                <div className="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
                    <div className="max-w-2xl">
                        <h2 className="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">
                            What Our Students Say
                        </h2>
                        <p className="mt-1 text-xs text-slate-500">
                            Student feedback reproduced from our existing website.
                        </p>
                    </div>
                    <div className="mt-8 grid grid-cols-1 gap-6 md:grid-cols-3">
                        {SOURCED_TESTIMONIALS.map((item) => (
                            <blockquote
                                key={item.name}
                                className="flex flex-col justify-between rounded-xl border border-slate-200 bg-slate-50 p-6"
                            >
                                <p className="text-sm leading-relaxed text-slate-700">&ldquo;{item.quote}&rdquo;</p>
                                <footer className="mt-4 border-t border-slate-200 pt-3">
                                    <div className="text-sm font-semibold text-slate-900">{item.name}</div>
                                    <div className="text-xs text-slate-500">
                                        {item.area} · {item.course}
                                    </div>
                                </footer>
                            </blockquote>
                        ))}
                    </div>
                </div>
            </section>

            {/* Bottom CTA */}
            <section className="bg-amber-600 text-white">
                <div className="mx-auto flex max-w-7xl flex-col items-start justify-between gap-6 px-4 py-12 sm:px-6 md:flex-row md:items-center lg:px-8">
                    <div>
                        <h2 className="text-2xl font-bold tracking-tight">Start Your Driving Journey in Kommadi Today</h2>
                        <p className="mt-1 text-sm text-amber-100 sm:text-base">
                            Call {school.phone || '+91 7288999947'} or submit an online enquiry for batch timings and fee details.
                        </p>
                    </div>
                    <Link
                        href="/contact"
                        className="inline-flex shrink-0 items-center gap-2 rounded-md bg-slate-900 px-6 py-3 text-sm font-semibold text-white shadow-sm hover:bg-slate-800"
                    >
                        <span>Enquire Now</span>
                        <ArrowRight className="h-4 w-4" aria-hidden="true" />
                    </Link>
                </div>
            </section>
        </PublicLayout>
    );
}
