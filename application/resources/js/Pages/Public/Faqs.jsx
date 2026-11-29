import { Link } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { useState } from 'react';
import SeoHead from '../../Components/Public/SeoHead';
import PublicLayout from '../../Layouts/PublicLayout';

const FAQ_ITEMS = [
    {
        q: 'What is the difference between the Regular (21-Day) and Fast (12-Day) courses?',
        a: 'Both programs include 1 hour theory, 1 hour simulator, and 1 hour car maintenance theory. The Regular course provides 18 days of practical training at 30 minutes per day, while the Fast course provides 9 days of practical training at 1 hour per day.',
    },
    {
        q: 'What are the training hours and weekly holiday?',
        a: 'Regular training hours at our Kommadi Junction facility are 6:00 AM – 6:00 PM (Monday to Saturday), with Sunday as our weekly holiday.',
    },
    {
        q: 'Where is the driving school located?',
        a: '2nd Floor, Sai Ram Net Cafe, Beside Sairam Parlour, Kommadi Junction, Srinivasa Nagar, Madhurawada, Visakhapatnam, Andhra Pradesh – 530048.',
    },
    {
        q: 'Can I choose between Manual and Automatic, or 5-Seater and 7-Seater vehicles?',
        a: 'Yes. Both Regular (21-day) and Fast (12-day) courses are available in Manual and Automatic transmissions, and learners can train on 5-Seater Hatchback/Sedan or 7-Seater SUV dual-control vehicles.',
    },
    {
        q: 'When does my enrollment validity begin?',
        a: 'Your course validity commences from the date of your first verified attended training lesson.',
    },
    {
        q: 'How can I check my schedule, attendance, fees, and documents?',
        a: 'Once enrolled, you receive Student Portal access to view your training schedule, verified attendance, fee invoices/receipts, Form-14, and completion certificates.',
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
                description={`Answers to common questions about 21-day Regular and 12-day Fast courses, Kommadi Junction timings, vehicles, and portal records at ${schoolName}.`}
                canonicalUrl={canonicalUrl}
                siteName={schoolName}
                schema={faqSchema}
            />

            <section className="bg-slate-900 py-14 text-white">
                <div className="mx-auto max-w-4xl px-4 sm:px-6 lg:px-8">
                    <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">Frequently Asked Questions</h1>
                    <p className="mt-3 text-sm text-slate-300 sm:text-base">
                        Clear answers about course schedules, Kommadi Junction timings, vehicles, and student records.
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
                        <p className="mt-1 text-sm text-slate-600">
                            Call {school.phone || '+91 7288999947'} or send us an online enquiry.
                        </p>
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
