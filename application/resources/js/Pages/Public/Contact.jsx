import { Clock, Mail, MapPin, MessageSquare, Phone } from 'lucide-react';
import EnquiryForm from '../../Components/Public/EnquiryForm';
import SeoHead from '../../Components/Public/SeoHead';
import PublicLayout from '../../Layouts/PublicLayout';

export default function Contact({
    school = {},
    canonicalUrl,
    courses = [],
    preselectedCourseCode = null,
}) {
    const schoolName = school.name || 'Sri Shiridi Sai Driving School';
    const whatsappDigits = school.whatsapp_number
        ? String(school.whatsapp_number).replace(/[^0-9]/g, '')
        : '';

    return (
        <PublicLayout activeKey="contact" school={school}>
            <SeoHead
                title="Contact & Admission Enquiry"
                description={`Contact ${schoolName} or submit an online admission enquiry for LMV manual, automatic, or two-wheeler driving courses.`}
                canonicalUrl={canonicalUrl}
                siteName={schoolName}
            />

            <section className="bg-slate-900 py-14 text-white">
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">Contact &amp; Admission Enquiry</h1>
                    <p className="mt-3 max-w-2xl text-sm text-slate-300 sm:text-base">
                        Send us your course interest and preferred training schedule. Our staff will respond during training hours.
                    </p>
                </div>
            </section>

            <section className="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
                <div className="grid grid-cols-1 gap-8 lg:grid-cols-12">
                    <div className="lg:col-span-5">
                        <div className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                            <h2 className="text-lg font-bold text-slate-900">School Information</h2>
                            <ul className="mt-5 space-y-4 text-sm text-slate-600">
                                <li className="flex items-start gap-3">
                                    <MapPin className="mt-0.5 h-5 w-5 shrink-0 text-amber-600" aria-hidden="true" />
                                    <div>
                                        <div className="font-semibold text-slate-900">Location</div>
                                        <div>{school.address || 'Hyderabad, Telangana'}</div>
                                    </div>
                                </li>
                                <li className="flex items-start gap-3">
                                    <Clock className="mt-0.5 h-5 w-5 shrink-0 text-amber-600" aria-hidden="true" />
                                    <div>
                                        <div className="font-semibold text-slate-900">Training Hours</div>
                                        <div>{school.hours || 'Monday – Saturday, 07:00 AM – 07:00 PM IST'}</div>
                                    </div>
                                </li>
                                {school.phone && (
                                    <li className="flex items-start gap-3">
                                        <Phone className="mt-0.5 h-5 w-5 shrink-0 text-amber-600" aria-hidden="true" />
                                        <div>
                                            <div className="font-semibold text-slate-900">Telephone</div>
                                            <a href={`tel:${school.phone}`} className="text-amber-700 hover:underline">
                                                {school.phone}
                                            </a>
                                        </div>
                                    </li>
                                )}
                                {whatsappDigits && (
                                    <li className="flex items-start gap-3">
                                        <MessageSquare className="mt-0.5 h-5 w-5 shrink-0 text-emerald-600" aria-hidden="true" />
                                        <div>
                                            <div className="font-semibold text-slate-900">WhatsApp</div>
                                            <a
                                                href={`https://wa.me/${whatsappDigits}`}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className="text-emerald-700 hover:underline"
                                            >
                                                Chat on WhatsApp
                                            </a>
                                        </div>
                                    </li>
                                )}
                                {school.email && (
                                    <li className="flex items-start gap-3">
                                        <Mail className="mt-0.5 h-5 w-5 shrink-0 text-amber-600" aria-hidden="true" />
                                        <div>
                                            <div className="font-semibold text-slate-900">Email</div>
                                            <a href={`mailto:${school.email}`} className="text-amber-700 hover:underline">
                                                {school.email}
                                            </a>
                                        </div>
                                    </li>
                                )}
                            </ul>
                        </div>
                    </div>

                    <div className="lg:col-span-7">
                        <div className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
                            <h2 className="text-lg font-bold text-slate-900">Send an Enquiry</h2>
                            <p className="mt-1 text-sm text-slate-600">
                                Submitting an enquiry does not automatically enroll you; an administrator will confirm availability and admission steps.
                            </p>
                            <div className="mt-6">
                                <EnquiryForm
                                    courses={courses}
                                    preselectedCourseCode={preselectedCourseCode}
                                    sourcePage="/contact"
                                />
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </PublicLayout>
    );
}
