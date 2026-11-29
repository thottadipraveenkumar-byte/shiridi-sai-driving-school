import { Clock, ExternalLink, Mail, MapPin, MessageSquare, Phone } from 'lucide-react';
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
                title="Contact & Admission Enquiry — Kommadi, Visakhapatnam"
                description={`Contact ${schoolName} at Kommadi Junction, Visakhapatnam. Call ${school.phone || '+91 7288999947'} or submit an online admission enquiry.`}
                canonicalUrl={canonicalUrl}
                siteName={schoolName}
            />

            <section className="bg-slate-900 py-14 text-white">
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">Contact &amp; Admission Enquiry</h1>
                    <p className="mt-3 max-w-2xl text-sm text-slate-300 sm:text-base">
                        Visit our Kommadi Junction facility or submit your enquiry online for batch timings and fee details.
                    </p>
                </div>
            </section>

            <section className="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
                <div className="grid grid-cols-1 gap-8 lg:grid-cols-12">
                    <div className="lg:col-span-5">
                        <div className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                            <h2 className="text-lg font-bold text-slate-900">Training Facility &amp; Contact</h2>
                            <ul className="mt-5 space-y-4 text-sm text-slate-600">
                                <li className="flex items-start gap-3">
                                    <MapPin className="mt-0.5 h-5 w-5 shrink-0 text-amber-600" aria-hidden="true" />
                                    <div>
                                        <div className="font-semibold text-slate-900">Address</div>
                                        <div>{school.address}</div>
                                        {school.maps_url && (
                                            <a
                                                href={school.maps_url}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className="mt-1 inline-flex items-center gap-1 text-xs font-semibold text-amber-700 hover:underline"
                                            >
                                                <span>View Map Directions</span>
                                                <ExternalLink className="h-3 w-3" aria-hidden="true" />
                                            </a>
                                        )}
                                    </div>
                                </li>
                                <li className="flex items-start gap-3">
                                    <Clock className="mt-0.5 h-5 w-5 shrink-0 text-amber-600" aria-hidden="true" />
                                    <div>
                                        <div className="font-semibold text-slate-900">Training Hours</div>
                                        <div>{school.hours || '6:00 AM – 6:00 PM (Mon–Sat)'}</div>
                                        {school.weekly_holiday && (
                                            <div className="text-xs text-slate-500">{school.weekly_holiday}</div>
                                        )}
                                    </div>
                                </li>
                                {school.phone && (
                                    <li className="flex items-start gap-3">
                                        <Phone className="mt-0.5 h-5 w-5 shrink-0 text-amber-600" aria-hidden="true" />
                                        <div>
                                            <div className="font-semibold text-slate-900">Helpline Numbers</div>
                                            <div className="flex flex-col gap-0.5">
                                                <a href={`tel:${school.phone.replace(/\s+/g, '')}`} className="text-amber-700 hover:underline">
                                                    {school.phone}
                                                </a>
                                                {school.secondary_phone && (
                                                    <a href={`tel:${school.secondary_phone.replace(/\s+/g, '')}`} className="text-amber-700 hover:underline">
                                                        {school.secondary_phone}
                                                    </a>
                                                )}
                                            </div>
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
                                                Chat on WhatsApp ({school.whatsapp_number})
                                            </a>
                                        </div>
                                    </li>
                                )}
                                {school.email && (
                                    <li className="flex items-start gap-3">
                                        <Mail className="mt-0.5 h-5 w-5 shrink-0 text-amber-600" aria-hidden="true" />
                                        <div>
                                            <div className="font-semibold text-slate-900">Email</div>
                                            <div className="flex flex-col gap-0.5">
                                                <a href={`mailto:${school.email}`} className="text-amber-700 hover:underline">
                                                    {school.email}
                                                </a>
                                                {school.secondary_email && (
                                                    <a href={`mailto:${school.secondary_email}`} className="text-xs text-amber-700 hover:underline">
                                                        {school.secondary_email}
                                                    </a>
                                                )}
                                            </div>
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
                                Submitting an enquiry does not automatically enroll you; our admissions team will confirm batch timings and fee details.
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
