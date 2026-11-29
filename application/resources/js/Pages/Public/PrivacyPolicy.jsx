import SeoHead from '../../Components/Public/SeoHead';
import PublicLayout from '../../Layouts/PublicLayout';

export default function PrivacyPolicy({ school = {}, canonicalUrl }) {
    const schoolName = school.name || 'Sri Shiridi Sai Driving School';

    return (
        <PublicLayout activeKey="privacy" school={school}>
            <SeoHead
                title="Privacy Policy"
                description={`Privacy policy governing website enquiries, student training records, documents, and notification consent at ${schoolName}.`}
                canonicalUrl={canonicalUrl}
                siteName={schoolName}
            />

            <section className="bg-slate-900 py-14 text-white">
                <div className="mx-auto max-w-4xl px-4 sm:px-6 lg:px-8">
                    <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">Privacy Policy</h1>
                    <p className="mt-3 text-sm text-slate-300">
                        How {schoolName} collects, protects, and uses visitor enquiry and student training information.
                    </p>
                </div>
            </section>

            <section className="mx-auto max-w-4xl space-y-6 px-4 py-12 text-sm leading-relaxed text-slate-700 sm:px-6 lg:px-8">
                <div>
                    <h2 className="text-lg font-bold text-slate-900">1. Website Enquiries</h2>
                    <p className="mt-2">
                        When you submit an enquiry form, we collect your name, mobile number, optional email address,
                        course interest, and message solely to respond to your admission enquiry.
                    </p>
                </div>

                <div>
                    <h2 className="text-lg font-bold text-slate-900">2. Student Records &amp; Private Documents</h2>
                    <p className="mt-2">
                        Enrolled student profiles, attendance records, fee receipts, Form-14 reports, and completion
                        certificates are stored privately and restricted to the authenticated student and authorized
                        driving school staff.
                    </p>
                </div>

                <div>
                    <h2 className="text-lg font-bold text-slate-900">3. Notification Preferences &amp; Consent</h2>
                    <p className="mt-2">
                        Students receive essential in-app notifications in their portal. Optional WhatsApp updates
                        require explicit opt-in consent and may be disabled at any time from Notification Preferences.
                    </p>
                </div>

                <div>
                    <h2 className="text-lg font-bold text-slate-900">4. Data Security &amp; Retention</h2>
                    <p className="mt-2">
                        Access to operational records is protected by role-based authorization, encrypted transport
                        (HTTPS in production), and encrypted backup storage.
                    </p>
                </div>
            </section>
        </PublicLayout>
    );
}
