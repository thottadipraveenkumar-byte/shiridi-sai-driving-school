import { Link } from '@inertiajs/react';
import { Car, ShieldCheck } from 'lucide-react';
import SeoHead from '../../Components/Public/SeoHead';
import PublicLayout from '../../Layouts/PublicLayout';

export default function Vehicles({ school = {}, canonicalUrl, vehicles = [] }) {
    const schoolName = school.name || 'Sri Shiridi Sai Driving School';

    return (
        <PublicLayout activeKey="vehicles" school={school}>
            <SeoHead
                title="Training Vehicles"
                description={`Inspect the dual-control manual and automatic training vehicles used at ${schoolName}.`}
                canonicalUrl={canonicalUrl}
                siteName={schoolName}
            />

            <section className="bg-slate-900 py-14 text-white">
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">Training Vehicles</h1>
                    <p className="mt-3 max-w-2xl text-sm text-slate-300 sm:text-base">
                        Active training fleet equipped with dual controls and scheduled preventive maintenance
                        so learners practice in safe, reliable vehicles.
                    </p>
                </div>
            </section>

            <section className="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
                {vehicles.length === 0 ? (
                    <div className="rounded-xl border border-slate-200 bg-white p-8 text-center text-sm text-slate-600">
                        Active fleet information is available at the school office.
                    </div>
                ) : (
                    <div className="grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-3">
                        {vehicles.map((vehicle) => (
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
                                <p className="mt-1 text-sm text-slate-600">{vehicle.category}</p>
                                <div className="mt-4 flex items-center justify-between border-t border-slate-100 pt-4 text-xs text-slate-600">
                                    <span>Seating Capacity: {vehicle.seating_capacity}</span>
                                    <span className="inline-flex items-center gap-1 font-medium text-emerald-700">
                                        <ShieldCheck className="h-4 w-4" aria-hidden="true" />
                                        Dual Control
                                    </span>
                                </div>
                            </article>
                        ))}
                    </div>
                )}

                <div className="mt-10 text-center">
                    <Link
                        href="/contact"
                        className="inline-flex items-center justify-center rounded-md bg-amber-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-amber-700"
                    >
                        Book an Admission Enquiry
                    </Link>
                </div>
            </section>
        </PublicLayout>
    );
}
