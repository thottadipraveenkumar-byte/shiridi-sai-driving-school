import { Link } from '@inertiajs/react';
import { useState } from 'react';
import SeoHead from '../../Components/Public/SeoHead';
import PublicLayout from '../../Layouts/PublicLayout';

export default function Courses({ school = {}, canonicalUrl, courses = [] }) {
    const [transmissionFilter, setTransmissionFilter] = useState('all');
    const schoolName = school.name || 'Sri Shiridi Sai Driving School';

    const filtered = courses.filter((c) =>
        transmissionFilter === 'all' ? true : c.transmission_type === transmissionFilter
    );

    return (
        <PublicLayout activeKey="courses" school={school}>
            <SeoHead
                title="Driving Courses & Fees"
                description={`Explore LMV Manual, LMV Automatic, and Two-Wheeler driving courses at ${schoolName} with transparent fees, session counts, and 30-day validity.`}
                canonicalUrl={canonicalUrl}
                siteName={schoolName}
            />

            <section className="bg-slate-900 py-14 text-white">
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">Driving Courses</h1>
                    <p className="mt-3 max-w-2xl text-sm text-slate-300 sm:text-base">
                        Structured training programs with clear session requirements, transparent fees, and
                        30-day validity starting from your first attended lesson.
                    </p>
                </div>
            </section>

            <section className="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div className="flex items-center gap-2" role="group" aria-label="Filter courses by transmission">
                        {[
                            { value: 'all', label: 'All Courses' },
                            { value: 'manual', label: 'Manual' },
                            { value: 'automatic', label: 'Automatic' },
                        ].map((tab) => (
                            <button
                                key={tab.value}
                                type="button"
                                onClick={() => setTransmissionFilter(tab.value)}
                                className={`rounded-md px-3.5 py-2 text-sm font-medium transition-colors ${
                                    transmissionFilter === tab.value
                                        ? 'bg-slate-900 text-white'
                                        : 'border border-slate-300 bg-white text-slate-700 hover:bg-slate-50'
                                }`}
                            >
                                {tab.label}
                            </button>
                        ))}
                    </div>
                    <p className="text-sm text-slate-500">
                        Showing {filtered.length} active {filtered.length === 1 ? 'course' : 'courses'}
                    </p>
                </div>

                {filtered.length === 0 ? (
                    <div className="mt-8 rounded-xl border border-slate-200 bg-white p-8 text-center text-sm text-slate-600">
                        No courses match the selected filter.
                    </div>
                ) : (
                    <div className="mt-8 grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-3">
                        {filtered.map((course) => (
                            <article
                                key={course.id}
                                className="flex flex-col justify-between rounded-xl border border-slate-200 bg-white p-6 shadow-sm"
                            >
                                <div>
                                    <div className="flex items-center justify-between gap-2">
                                        <span className="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-700">
                                            {course.category}
                                        </span>
                                        <span className="rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold uppercase text-amber-800">
                                            {course.transmission_type}
                                        </span>
                                    </div>
                                    <h2 className="mt-3 text-lg font-bold text-slate-900">{course.name}</h2>
                                    <p className="mt-2 text-sm leading-relaxed text-slate-600">{course.description}</p>

                                    <dl className="mt-4 grid grid-cols-2 gap-3 rounded-lg bg-slate-50 p-3 text-xs">
                                        <div>
                                            <dt className="text-slate-500">Validity</dt>
                                            <dd className="font-semibold text-slate-900">{course.validity_days} Days</dd>
                                        </div>
                                        <div>
                                            <dt className="text-slate-500">Total Sessions</dt>
                                            <dd className="font-semibold text-slate-900">{course.total_sessions} Sessions</dd>
                                        </div>
                                        <div>
                                            <dt className="text-slate-500">Total Duration</dt>
                                            <dd className="font-semibold text-slate-900">{course.total_minutes} Mins</dd>
                                        </div>
                                        <div>
                                            <dt className="text-slate-500">Simulator</dt>
                                            <dd className="font-semibold text-slate-900">
                                                {course.simulator_supported ? 'Supported' : 'Not Included'}
                                            </dd>
                                        </div>
                                    </dl>
                                </div>

                                <div className="mt-6 border-t border-slate-100 pt-4">
                                    <div className="flex items-baseline justify-between">
                                        <span className="text-xs font-medium uppercase text-slate-500">Course Fee</span>
                                        <span className="text-xl font-bold tabular-nums text-slate-900">
                                            ₹{Number(course.base_fee).toLocaleString('en-IN')}
                                        </span>
                                    </div>
                                    <div className="mt-4 flex gap-2">
                                        <Link
                                            href={`/courses/${course.code}`}
                                            className="inline-flex flex-1 items-center justify-center rounded-md border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                                        >
                                            View Syllabus
                                        </Link>
                                        <Link
                                            href={`/contact?course=${encodeURIComponent(course.code)}`}
                                            className="inline-flex flex-1 items-center justify-center rounded-md bg-amber-600 px-3 py-2 text-xs font-semibold text-white hover:bg-amber-700"
                                        >
                                            Enquire Now
                                        </Link>
                                    </div>
                                </div>
                            </article>
                        ))}
                    </div>
                )}
            </section>
        </PublicLayout>
    );
}
