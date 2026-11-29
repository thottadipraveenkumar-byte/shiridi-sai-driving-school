import { useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Send } from 'lucide-react';

export default function EnquiryForm({
    courses = [],
    preselectedCourseCode = null,
    sourcePage = '/contact',
}) {
    const { flash } = usePage().props;
    const preselectedCourse = preselectedCourseCode
        ? courses.find((c) => c.code === preselectedCourseCode)
        : null;

    const { data, setData, post, processing, errors, reset } = useForm({
        name: '',
        phone: '',
        email: '',
        course_id: preselectedCourse ? String(preselectedCourse.id) : '',
        preferred_transmission: preselectedCourse?.transmission_type || 'undecided',
        message: '',
        source_page: sourcePage,
        website: '',
    });

    const handleSubmit = (e) => {
        e.preventDefault();
        post('/enquiries', {
            preserveScroll: true,
            onSuccess: () => {
                reset('name', 'phone', 'email', 'message', 'website');
            },
        });
    };

    return (
        <form onSubmit={handleSubmit} className="space-y-4" noValidate>
            {flash?.success && (
                <div
                    role="status"
                    className="flex items-start gap-2.5 rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900"
                >
                    <CheckCircle2 className="mt-0.5 h-5 w-5 shrink-0 text-emerald-600" aria-hidden="true" />
                    <span>{flash.success}</span>
                </div>
            )}

            {errors.form && (
                <div
                    role="alert"
                    className="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800"
                >
                    {errors.form}
                </div>
            )}

            {/* Honeypot field for automated spam filtering */}
            <div className="sr-only" aria-hidden="true">
                <label htmlFor="enquiry-website">Website</label>
                <input
                    id="enquiry-website"
                    type="text"
                    name="website"
                    tabIndex={-1}
                    autoComplete="off"
                    value={data.website}
                    onChange={(e) => setData('website', e.target.value)}
                />
            </div>

            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label htmlFor="enquiry-name" className="block text-sm font-medium text-slate-700">
                        Full Name <span className="text-red-600">*</span>
                    </label>
                    <input
                        id="enquiry-name"
                        type="text"
                        required
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        placeholder="e.g. Kiran Kumar"
                        className="mt-1 block w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-amber-500 focus:outline-none focus:ring-1 focus:ring-amber-500"
                    />
                    {errors.name && <p className="mt-1 text-xs text-red-600">{errors.name}</p>}
                </div>

                <div>
                    <label htmlFor="enquiry-phone" className="block text-sm font-medium text-slate-700">
                        Mobile Number <span className="text-red-600">*</span>
                    </label>
                    <input
                        id="enquiry-phone"
                        type="tel"
                        required
                        value={data.phone}
                        onChange={(e) => setData('phone', e.target.value)}
                        placeholder="e.g. +91 98765 43210"
                        className="mt-1 block w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-amber-500 focus:outline-none focus:ring-1 focus:ring-amber-500"
                    />
                    {errors.phone && <p className="mt-1 text-xs text-red-600">{errors.phone}</p>}
                </div>
            </div>

            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label htmlFor="enquiry-email" className="block text-sm font-medium text-slate-700">
                        Email Address (Optional)
                    </label>
                    <input
                        id="enquiry-email"
                        type="email"
                        value={data.email}
                        onChange={(e) => setData('email', e.target.value)}
                        placeholder="you@example.com"
                        className="mt-1 block w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-amber-500 focus:outline-none focus:ring-1 focus:ring-amber-500"
                    />
                    {errors.email && <p className="mt-1 text-xs text-red-600">{errors.email}</p>}
                </div>

                <div>
                    <label htmlFor="enquiry-course" className="block text-sm font-medium text-slate-700">
                        Course of Interest
                    </label>
                    <select
                        id="enquiry-course"
                        value={data.course_id}
                        onChange={(e) => setData('course_id', e.target.value)}
                        className="mt-1 block w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-amber-500 focus:outline-none focus:ring-1 focus:ring-amber-500"
                    >
                        <option value="">General Enquiry / Need Guidance</option>
                        {courses.map((course) => (
                            <option key={course.id} value={course.id}>
                                {course.name} ({course.validity_days} Days · {course.transmission_type})
                            </option>
                        ))}
                    </select>
                    {errors.course_id && <p className="mt-1 text-xs text-red-600">{errors.course_id}</p>}
                </div>
            </div>

            <div>
                <label htmlFor="enquiry-transmission" className="block text-sm font-medium text-slate-700">
                    Preferred Transmission
                </label>
                <select
                    id="enquiry-transmission"
                    value={data.preferred_transmission}
                    onChange={(e) => setData('preferred_transmission', e.target.value)}
                    className="mt-1 block w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-amber-500 focus:outline-none focus:ring-1 focus:ring-amber-500"
                >
                    <option value="undecided">Not sure yet / Advise me</option>
                    <option value="manual">Manual Gear</option>
                    <option value="automatic">Automatic</option>
                </select>
                {errors.preferred_transmission && (
                    <p className="mt-1 text-xs text-red-600">{errors.preferred_transmission}</p>
                )}
            </div>

            <div>
                <label htmlFor="enquiry-message" className="block text-sm font-medium text-slate-700">
                    Message / Preferred Timing <span className="text-red-600">*</span>
                </label>
                <textarea
                    id="enquiry-message"
                    rows={4}
                    required
                    value={data.message}
                    onChange={(e) => setData('message', e.target.value)}
                    placeholder="Share your preferred training time (morning/evening) or questions about admission."
                    className="mt-1 block w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-amber-500 focus:outline-none focus:ring-1 focus:ring-amber-500"
                />
                {errors.message && <p className="mt-1 text-xs text-red-600">{errors.message}</p>}
            </div>

            <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <p className="text-xs text-slate-500">
                    By submitting, you agree to our{' '}
                    <a href="/privacy-policy" className="underline hover:text-slate-700">
                        Privacy Policy
                    </a>
                    .
                </p>
                <button
                    type="submit"
                    disabled={processing}
                    className="inline-flex items-center justify-center gap-2 rounded-md bg-amber-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-amber-700 disabled:cursor-not-allowed disabled:opacity-60"
                >
                    <Send className="h-4 w-4" aria-hidden="true" />
                    <span>{processing ? 'Submitting...' : 'Submit Enquiry'}</span>
                </button>
            </div>
        </form>
    );
}
