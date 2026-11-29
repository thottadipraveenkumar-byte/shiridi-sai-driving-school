import { Link } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { useState } from 'react';
import SeoHead from '../../Components/Public/SeoHead';
import PublicLayout from '../../Layouts/PublicLayout';

const FAQ_ITEMS = [
    {
        q: 'When does my 30-day course validity begin?',
        a: 'Course validity commences on the date of your first verified attended training lesson — not on the date of admission.',
    },
    {
        q: 'Can I choose whether to include driving simulator training?',
        a: 'Yes. Simulator training is optional on supported LMV courses and is finalized at the time of admission.',
    },
    {
        q: 'How are training sessions scheduled and rescheduled?',
        a: 'Sessions are scheduled by the school/instructor based on instructor and vehicle availability. Students can view published sessions and submit reschedule requests from the Student Portal.',
    },
    {
        q: 'What happens if I miss or cancel a training session?',
        a: 'Only verified attended sessions count toward your required training duration and completion progress. Cancelled or absent sessions do not count as completed training.',
    },
    {
        q: 'When are Form-14 and the Completion Certificate issued?',
        a: 'Completion Certificates are issued only after all required course components, sessions, and actual training durations are verified as completed within valid enrollment terms.',
    },
    {
        q: 'How do I receive fee receipts and schedule alerts?',
        a: 'All fee invoices and receipts are available in your Student Portal, along with in-app notifications and optional email or WhatsApp updates (when opted in).',
    },
];

export default function Faqs({ school = {}, canonicalUrl }) {
    const [openIndex, setOpenIndex] = useState(0);
    const schoolName = school.name || 'Sri Shiridi Sai Driving School';

    const faqSchema = {
        '@context': 'https://schema.org',
        '@type': 'FAQPage',
        mainEntity: FAQ_ITEMS.map((item) => ({
            '@type': 'Question',
            name: item.q,
            acceptedAnswer: {
                '@type': 'Answer',
                text: item.a,
            },
        })),
    };

    return (
        <PublicLayout activeKey="faqs" school={school}>
            <SeoHead
                title="Frequently Asked Questions"
                description={`Answers to common questions about driving course validity, simulator options, scheduling, fees, and completion certificates at ${schoolName}.`}
                canonicalUrl={canonicalUrl}
                siteName={schoolName}
                schema={faqSchema}
            />

            <section className="bg-slate-900 py-14 text-white">
                <div className="mx-auto max-w-4xl px-4 sm:px-6 lg:px-8">
                    <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">Frequently Asked Questions</h1>
                    <p className="mt-3 text-sm text-slate-300 sm:text-base">
                        Clear answers about admissions, 30-day course validity, attendance rules, and documents.
                    </p>
                </div>
            </section>

            <section className="mx-auto max-w-4xl px-4 py-12 sm:px-6 lg:px-8">
                <div className="space-y-3">
                    {FAQ_ITEMS.map((item, idx) => {
                        const isOpen = openIndex === idx;
                        return (
                            <div
                                key={item.q}
                                className="rounded-xl border border-slate-200 bg-white shadow-sm"
                            >
                                <button
                                    type="button"
                                    aria-expanded={isOpen}
                                    onClick={() => setOpenIndex(isOpen ? -1 : idx)}
                                    className="flex w-full items-center justify-between gap-4 px-5 py-4 text-left"
                                >
                                    <span className="text-sm font-semibold text-slate-900 sm:text-base">{item.q}</span>
                                    <ChevronDown
                                        className={`h-5 w-5 shrink-0 text-slate-500 transition-transform ${
                                            isOpen ? 'rotate-180' : ''
                                        }`}
                                        aria-hidden="true"
                                    />
                                </button>
                                {isOpen && (
                                    <div className="border-t border-slate-100 px-5 py-4 text-sm leading-relaxed text-slate-600">
                                        {item.a}
                                    </div>
                                )}
                            </div>
                        );
                    })}
                </div>

                <div className="mt-10 rounded-xl border border-slate-200 bg-white p-6 sm:flex sm:items-center sm:justify-between">
                    <div>
                        <h2 className="text-base font-semibold text-slate-900">Still have a question?</h2>
                        <p className="mt-1 text-sm text-slate-600">Send us an enquiry and our team will assist you.</p>
                    </div>
                    <Link
                        href="/contact"
                        className="mt-4 inline-flex items-center justify-center rounded-md bg-amber-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-amber-700 sm:mt-0"
                    >
                        Contact &amp; Enquire
                    </Link>
                </div>
            </section>
        </PublicLayout>
    );
}
