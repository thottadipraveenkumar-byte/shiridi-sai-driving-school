import { BookOpen, Car, ClipboardCheck, MonitorPlay, ShieldCheck, TrafficCone } from 'lucide-react';
import SeoHead from '../../Components/Public/SeoHead';
import PublicLayout from '../../Layouts/PublicLayout';

const HIGHLIGHTS = [
    {
        icon: Car,
        title: 'Dual-Control Practical Fleet',
        caption: 'Manual and automatic four-wheelers equipped with instructor dual brake/clutch controls.',
        tag: 'On-Road Training',
    },
    {
        icon: MonitorPlay,
        title: 'Driving Simulator Orientation',
        caption: 'Controlled indoor simulator sessions for steering, gear shifting, and hazard perception.',
        tag: 'Simulator Module',
    },
    {
        icon: TrafficCone,
        title: 'Traffic Signs & Signal Drills',
        caption: 'Mandatory, cautionary, and informatory road-sign recognition integrated into theory sessions.',
        tag: 'Road Safety',
    },
    {
        icon: BookOpen,
        title: 'Digital Learning Centre',
        caption: 'Enrolled learners review structured road-safety lessons and practice quizzes online.',
        tag: 'Student Portal',
    },
    {
        icon: ClipboardCheck,
        title: 'Verified Attendance & Progress',
        caption: 'Every attended session records actual training minutes toward course completion.',
        tag: 'Progress Tracking',
    },
    {
        icon: ShieldCheck,
        title: 'Form-14 & Completion Records',
        caption: 'Authorized completion certificates and training documents accessible from your portal.',
        tag: 'Certification',
    },
];

export default function Gallery({ school = {}, canonicalUrl }) {
    const schoolName = school.name || 'Sri Shiridi Sai Driving School';

    return (
        <PublicLayout activeKey="gallery" school={school}>
            <SeoHead
                title="Training Gallery & Facilities"
                description={`Explore the training modules, dual-control vehicle standards, simulator orientation, and digital student experience at ${schoolName}.`}
                canonicalUrl={canonicalUrl}
                siteName={schoolName}
            />

            <section className="bg-slate-900 py-14 text-white">
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">Training Environment &amp; Highlights</h1>
                    <p className="mt-3 max-w-2xl text-sm text-slate-300 sm:text-base">
                        A look at our structured training stages, safety equipment, and digital learner tools.
                    </p>
                </div>
            </section>

            <section className="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
                <div className="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
                    {HIGHLIGHTS.map((item) => {
                        const Icon = item.icon;
                        return (
                            <div
                                key={item.title}
                                className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm"
                            >
                                <div className="flex h-40 items-center justify-center bg-slate-100 text-slate-700">
                                    <div className="flex flex-col items-center gap-2">
                                        <span className="flex h-14 w-14 items-center justify-center rounded-2xl bg-slate-900 text-amber-400">
                                            <Icon className="h-7 w-7" aria-hidden="true" />
                                        </span>
                                        <span className="text-xs font-semibold uppercase tracking-wider text-slate-500">
                                            {item.tag}
                                        </span>
                                    </div>
                                </div>
                                <div className="p-5">
                                    <h2 className="text-base font-bold text-slate-900">{item.title}</h2>
                                    <p className="mt-1.5 text-sm leading-relaxed text-slate-600">{item.caption}</p>
                                </div>
                            </div>
                        );
                    })}
                </div>
            </section>
        </PublicLayout>
    );
}
