import { Link } from '@inertiajs/react';
import { Car, ShieldCheck } from 'lucide-react';
import SeoHead from '../../Components/Public/SeoHead';
import PublicLayout from '../../Layouts/PublicLayout';

const FLEET_CATEGORIES = [
    {
        id: 'cat-5',
        name_model: 'Hatchback / Sedan — 5 Seater',
        category: '5-Seater Training Fleet',
        transmission_type: 'Manual & Automatic',
        seating_capacity: 5,
        summary:
            'Ideal for city traffic, compact parking, and RTO "8" and "H" track preparation with certified dual-control safety pedals.',
    },
    {
        id: 'cat-7',
        name_model: 'SUV — 7 Seater',
        category: '7-Seater Training Fleet',
        transmission_type: 'Manual & Automatic',
        seating_capacity: 7,
        summary:
            'Equipped with dual-control safety pedals to master larger vehicle dimensions, blind-spot awareness, and reverse parking.',
    },
];

export default function Vehicles({ school = {}, canonicalUrl }) {
    const schoolName = school.name || 'Sri Shiridi Sai Driving School';

    return (
        <PublicLayout activeKey="vehicles" school={school}>
            <SeoHead
                title="Training Vehicles — 5-Seater & 7-Seater Dual-Control Fleet"
                description={`Explore the 5-Seater Hatchback/Sedan and 7-Seater SUV dual-control training vehicles at ${schoolName}, Kommadi, Visakhapatnam.`}
                canonicalUrl={canonicalUrl}
                siteName={schoolName}
            />

            <section className="bg-slate-900 py-14 text-white">
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">Training Vehicles</h1>
                    <p className="mt-3 max-w-2xl text-sm text-slate-300 sm:text-base">
                        100% dual-control safety fleet available in 5-Seater Hatchback/Sedan and 7-Seater SUV
                        configurations for Manual and Automatic driving courses.
                    </p>
                </div>
            </section>

            <section className="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
                <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                    {FLEET_CATEGORIES.map((vehicle) => (
                        <article
                            key={vehicle.id}
                            className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm"
                        >
                            <div className="flex items-center justify-between gap-3">
                                <span className="flex h-11 w-11 items-center justify-center rounded-lg bg-slate-900 text-amber-400">
                                    <Car className="h-5 w-5" aria-hidden="true" />
                                </span>
                                <span className="rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold uppercase text-amber-800">
                                    {vehicle.transmission_type}
                                </span>
                            </div>
                            <h2 className="mt-4 text-lg font-bold text-slate-900">{vehicle.name_model}</h2>
                            <p className="mt-1 text-xs font-medium text-slate-500">{vehicle.category}</p>
                            <p className="mt-3 text-sm leading-relaxed text-slate-600">{vehicle.summary}</p>
                            <div className="mt-4 flex items-center justify-between border-t border-slate-100 pt-4 text-xs text-slate-600">
                                <span>Seating Capacity: {vehicle.seating_capacity}</span>
                                <span className="inline-flex items-center gap-1 font-medium text-emerald-700">
                                    <ShieldCheck className="h-4 w-4" aria-hidden="true" />
                                    Dual-Control Override
                                </span>
                            </div>
                        </article>
                    ))}
                </div>

                <div className="mt-10 text-center">
                    <Link
                        href="/contact"
                        className="inline-flex items-center justify-center rounded-md bg-amber-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-amber-700"
                    >
                        Enquire About Vehicle &amp; Batch Availability
                    </Link>
                </div>
            </section>
        </PublicLayout>
    );
}
