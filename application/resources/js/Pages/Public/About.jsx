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
                description={`Learn about ${schoolName}, our structured road-safety curriculum, dual-control training vehicles, and transparent digital student records.`}
                canonicalUrl={canonicalUrl}
                siteName={schoolName}
            />

            <section className="bg-slate-900 py-14 text-white">
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">About {schoolName}</h1>
                    <p className="mt-3 max-w-2xl text-sm text-slate-300 sm:text-base">
                        Focused on building safe, responsible drivers through disciplined instruction,
                        dual-control practice vehicles, and transparent training records.
                    </p>
                </div>
            </section>

            <section className="mx-auto max-w-7xl px-4 py-14 sm:px-6 lg:px-8">
                <div className="grid grid-cols-1 gap-10 lg:grid-cols-2">
                    <div className="space-y-4 text-sm leading-relaxed text-slate-700 sm:text-base">
                        <h2 className="text-2xl font-bold text-slate-900">Our Training Philosophy</h2>
                        <p>
                            Learning to drive is not just about passing a test — it is about developing calm
                            awareness, proper vehicle control, and respect for road rules in real traffic conditions.
                        </p>
                        <p>
                            Every enrollment follows a clear component structure: road-rules theory, optional
                            driving simulator familiarity (on supported LMV programs), supervised on-road practical
                            training, and basic vehicle maintenance awareness.
                        </p>
                        <p>
                            Course validity starts from your first verified attended lesson and is tracked transparently
                            inside the Student Portal alongside schedules, receipts, and official training documents.
                        </p>
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                            <ShieldCheck className="h-6 w-6 text-amber-600" aria-hidden="true" />
                            <h3 className="mt-3 text-base font-semibold text-slate-900">Dual-Control Safety</h3>
                            <p className="mt-1.5 text-sm text-slate-600">
                                Training cars feature dual controls and scheduled maintenance checks.
                            </p>
                        </div>
                        <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                            <Users className="h-6 w-6 text-amber-600" aria-hidden="true" />
                            <h3 className="mt-3 text-base font-semibold text-slate-900">Dedicated Instructors</h3>
                            <p className="mt-1.5 text-sm text-slate-600">
                                Structured 1-on-1 practical sessions with verified attendance logging.
                            </p>
                        </div>
                        <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                            <CheckCircle2 className="h-6 w-6 text-amber-600" aria-hidden="true" />
                            <h3 className="mt-3 text-base font-semibold text-slate-900">Verified Completion</h3>
                            <p className="mt-1.5 text-sm text-slate-600">
                                Completion certificates are issued only after verified session and hour requirements are met.
                            </p>
                        </div>
                        <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                            <Award className="h-6 w-6 text-amber-600" aria-hidden="true" />
                            <h3 className="mt-3 text-base font-semibold text-slate-900">Learning Centre</h3>
                            <p className="mt-1.5 text-sm text-slate-600">
                                Enrolled students also get access to traffic sign guides and practice quizzes.
                            </p>
                        </div>
                    </div>
                </div>

                <div className="mt-12 rounded-xl border border-slate-200 bg-white p-6 sm:flex sm:items-center sm:justify-between">
                    <div>
                        <h2 className="text-lg font-semibold text-slate-900">Have questions before enrolling?</h2>
                        <p className="mt-1 text-sm text-slate-600">
                            Browse our course breakdown or send an admission enquiry online.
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
