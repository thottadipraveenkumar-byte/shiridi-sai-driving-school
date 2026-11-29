import { Link } from '@inertiajs/react';
import { BookOpen } from 'lucide-react';
import SeoHead from '../../Components/Public/SeoHead';
import PublicLayout from '../../Layouts/PublicLayout';

const DEFAULT_GUIDES = [
    {
        id: 'guide-1',
        category: 'RTO & License Guidance',
        title: 'How to Ace the RTO "H" & "8" Track Driving Test on Your First Try',
        summary: 'Practice slow-speed clutch control, mirror checks, and steering alignment on track turns before your RTO test.',
        guidance: 'Maintain steady crawl speed and check blind spots smoothly before reversing into the H-track.',
    },
    {
        id: 'guide-2',
        category: 'Driving Tips',
        title: 'Mastering the Clutch Biting Point: Zero Stalling on Incline Flyovers',
        summary: 'Learn the handbrake-and-biting-point technique for smooth uphill starts in Visakhapatnam flyover traffic.',
        guidance: 'Hold the handbrake, release the clutch gently to the biting point vibration, then add light throttle.',
    },
    {
        id: 'guide-3',
        category: 'Road Safety',
        title: 'Coastal Monsoons & Fog: Driving Safely in Visakhapatnam Weather',
        summary: 'Wet roads along coastal stretches require increased braking distance, low-beam headlights, and smooth steering.',
        guidance: 'Double your following distance in rain and avoid sudden braking through standing water.',
    },
];

export default function Blog({ school = {}, canonicalUrl, articles = [] }) {
    const schoolName = school.name || 'Sri Shiridi Sai Driving School';
    const items = articles.length > 0 ? articles : DEFAULT_GUIDES;

    return (
        <PublicLayout activeKey="blog" school={school}>
            <SeoHead
                title="Road Safety & Driving Guides"
                description={`Read road-safety articles, RTO track tips, and Visakhapatnam driving guides from ${schoolName}.`}
                canonicalUrl={canonicalUrl}
                siteName={schoolName}
            />

            <section className="bg-slate-900 py-14 text-white">
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">Road Safety &amp; Driving Guides</h1>
                    <p className="mt-3 max-w-2xl text-sm text-slate-300 sm:text-base">
                        Practical road-safety education, traffic sign rules, and learner driving guides.
                    </p>
                </div>
            </section>

            <section className="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
                <div className="grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-3">
                    {items.map((article) => (
                        <article
                            key={article.id}
                            className="flex flex-col justify-between rounded-xl border border-slate-200 bg-white p-6 shadow-sm"
                        >
                            <div>
                                <span className="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-800">
                                    <BookOpen className="h-3.5 w-3.5" aria-hidden="true" />
                                    <span>{article.category}</span>
                                </span>
                                <h2 className="mt-3 text-lg font-bold text-slate-900">{article.title}</h2>
                                {article.summary && (
                                    <p className="mt-2 text-sm leading-relaxed text-slate-600">{article.summary}</p>
                                )}
                            </div>
                            {article.guidance && (
                                <div className="mt-4 rounded-lg bg-slate-50 p-3 text-xs text-slate-700">
                                    <strong className="font-semibold text-slate-900">Key Driving Tip:</strong> {article.guidance}
                                </div>
                            )}
                        </article>
                    ))}
                </div>

                <div className="mt-10 rounded-xl border border-slate-200 bg-white p-6 text-center">
                    <p className="text-sm text-slate-700">
                        Enrolled students get full access to interactive lessons and practice tests inside the Student Learning Centre.
                    </p>
                    <Link
                        href="/contact"
                        className="mt-4 inline-flex items-center justify-center rounded-md bg-amber-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-amber-700"
                    >
                        Enquire for Admission
                    </Link>
                </div>
            </section>
        </PublicLayout>
    );
}
