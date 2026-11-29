import { Link } from '@inertiajs/react';
import { Award, CheckCircle2, ShieldCheck, Users } from 'lucide-react';
import SeoHead from '../../Components/Public/SeoHead';
import PublicLayout from '../../Layouts/PublicLayout';

export default function About({ school = {}, canonicalUrl }) {
    const schoolName = school.name || 'Sri Shiridi Sai Driving School';

    return (
        <PublicLayout activeKey="about" school={school}>
            <SeoHead
                title="About Us"
                description={`Learn about ${schoolName} in Kommadi Junction, Visakhapatnam (Reg: ${school.registration_number || '2089/D2/2022'}, Lic: ${school.licence_number || '7/A2/2015'}).`}
                canonicalUrl={canonicalUrl}
                siteName={schoolName}
            />

            <section className="bg-slate-900 py-14 text-white">
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">About {schoolName}</h1>
                    <p className="mt-3 max-w-2xl text-sm text-slate-300 sm:text-base">
                        Serving learners in Kommadi Junction, Madhurawada, and Greater Visakhapatnam with
                        structured theory, simulator sessions, and dual-control road training.
                    </p>
                </div>
            </section>

            <section className="mx-auto max-w-7xl px-4 py-14 sm:px-6 lg:px-8">
                <div className="grid grid-cols-1 gap-10 lg:grid-cols-2">
                    <div className="space-y-4 text-sm leading-relaxed text-slate-700 sm:text-base">
                        <h2 className="text-2xl font-bold text-slate-900">Our Training Philosophy</h2>
                        <p>
                            We follow a 4-stage training approach: <strong>01 Learn</strong> traffic rules and safety foundations,{' '}
                            <strong>02 Practise</strong> on our simulator and dual-control cars,{' '}
                            <strong>03 Build Confidence</strong> across Kommadi, Madhurawada, and flyover traffic, and{' '}
                            <strong>04 Drive Responsibly</strong>.
                        </p>
                        <p>
                            Instructors provide patient 1-on-1 guidance in Telugu, English, and Hindi, using both
                            5-seater Hatchback/Sedan and 7-seater SUV training vehicles.
                        </p>
                        <p className="rounded-lg border border-slate-200 bg-white p-4 text-xs text-slate-600">
                            <strong className="text-slate-900">Academy Details:</strong> Reg. No. {school.registration_number || '2089/D2/2022'} · Licence No. {school.licence_number || '7/A2/2015'} · {school.hours || '6:00 AM – 6:00 PM (Mon–Sat)'} ({school.weekly_holiday || 'Sunday Holiday'}).
                        </p>
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                            <ShieldCheck className="h-6 w-6 text-amber-600" aria-hidden="true" />
                            <h3 className="mt-3 text-base font-semibold text-slate-900">Safety First</h3>
                            <p className="mt-1.5 text-sm text-slate-600">
                                100% dual-control safety pedal systems for calm instructor supervision.
                            </p>
                        </div>
                        <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                            <Users className="h-6 w-6 text-amber-600" aria-hidden="true" />
                            <h3 className="mt-3 text-base font-semibold text-slate-900">Patient 1-on-1 Guidance</h3>
                            <p className="mt-1.5 text-sm text-slate-600">
                                Individualized attention tailored for first-time and anxious learners.
                            </p>
                        </div>
                        <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                            <CheckCircle2 className="h-6 w-6 text-amber-600" aria-hidden="true" />
                            <h3 className="mt-3 text-base font-semibold text-slate-900">Simulator &amp; Maintenance</h3>
                            <p className="mt-1.5 text-sm text-slate-600">
                                Dedicated 1-hour simulator orientation and 1-hour car maintenance theory in every course.
                            </p>
                        </div>
                        <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                            <Award className="h-6 w-6 text-amber-600" aria-hidden="true" />
                            <h3 className="mt-3 text-base font-semibold text-slate-900">Student Portal &amp; Records</h3>
                            <p className="mt-1.5 text-sm text-slate-600">
                                Track schedules, verified attendance, receipts, Form-14, and completion certificates online.
                            </p>
                        </div>
                    </div>
                </div>

                <div className="mt-12 rounded-xl border border-slate-200 bg-white p-6 sm:flex sm:items-center sm:justify-between">
                    <div>
                        <h2 className="text-lg font-semibold text-slate-900">Visit Us at Kommadi Junction, Visakhapatnam</h2>
                        <p className="mt-1 text-sm text-slate-600">
                            {school.address}
                        </p>
                    </div>
                    <div className="mt-4 flex gap-3 sm:mt-0">
                        <Link
                            href="/courses"
                            className="rounded-md border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        >
                            View Courses
                        </Link>
                        <Link
                            href="/contact"
                            className="rounded-md bg-amber-600 px-4 py-2 text-sm font-semibold text-white hover:bg-amber-700"
                        >
                            Contact Us
                        </Link>
                    </div>
                </div>
            </section>
        </PublicLayout>
    );
}
