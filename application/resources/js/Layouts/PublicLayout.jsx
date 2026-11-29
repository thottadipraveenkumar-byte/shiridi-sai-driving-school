import { Link, usePage } from '@inertiajs/react';
import { Car, Clock, LogIn, Mail, MapPin, Menu, Phone, ShieldCheck, X } from 'lucide-react';
import { useState } from 'react';

const NAV_ITEMS = [
    { key: 'home', label: 'Home', href: '/' },
    { key: 'about', label: 'About', href: '/about' },
    { key: 'courses', label: 'Courses', href: '/courses' },
    { key: 'vehicles', label: 'Vehicles', href: '/vehicles' },
    { key: 'gallery', label: 'Gallery', href: '/gallery' },
    { key: 'blog', label: 'Road Safety', href: '/blog' },
    { key: 'faqs', label: 'FAQs', href: '/faqs' },
    { key: 'contact', label: 'Contact', href: '/contact' },
];

export default function PublicLayout({ activeKey = 'home', school = {}, children }) {
    const [mobileOpen, setMobileOpen] = useState(false);
    const { auth } = usePage().props;

    const schoolName = school.name || 'Sri Shiridi Sai Driving School';
    const dashboardHref = auth?.user?.role ? `/${auth.user.role}/dashboard` : '/login';
    const authLabel = auth?.user ? 'My Portal' : 'Portal Login';

    return (
        <div className="min-h-screen flex flex-col bg-slate-50 text-slate-900">
            <header className="sticky top-0 z-40 border-b border-slate-200 bg-white/95 backdrop-blur">
                <div className="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-3 sm:px-6 lg:px-8">
                    <Link href="/" className="flex items-center gap-2.5 focus:outline-none">
                        <span className="flex h-10 w-10 items-center justify-center rounded-lg bg-slate-900 text-amber-400 shadow-sm">
                            <Car className="h-5 w-5" aria-hidden="true" />
                        </span>
                        <span className="flex flex-col">
                            <span className="text-sm font-bold tracking-tight text-slate-900 sm:text-base">
                                {schoolName}
                            </span>
                            <span className="hidden text-[11px] font-medium text-slate-500 sm:block">
                                {school.city || 'Kommadi Junction, Visakhapatnam'}
                            </span>
                        </span>
                    </Link>

                    <nav aria-label="Primary Navigation" className="hidden items-center gap-1 lg:flex">
                        {NAV_ITEMS.map((item) => {
                            const active = activeKey === item.key;
                            return (
                                <Link
                                    key={item.key}
                                    href={item.href}
                                    className={`rounded-md px-3 py-2 text-sm font-medium transition-colors ${
                                        active
                                            ? 'bg-slate-900 text-white'
                                            : 'text-slate-700 hover:bg-slate-100 hover:text-slate-900'
                                    }`}
                                >
                                    {item.label}
                                </Link>
                            );
                        })}
                    </nav>

                    <div className="hidden items-center gap-2.5 lg:flex">
                        <Link
                            href={dashboardHref}
                            className="inline-flex items-center gap-1.5 rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        >
                            <LogIn className="h-4 w-4" aria-hidden="true" />
                            <span>{authLabel}</span>
                        </Link>
                        <Link
                            href="/contact"
                            className="inline-flex items-center rounded-md bg-amber-600 px-3.5 py-2 text-sm font-semibold text-white shadow-sm hover:bg-amber-700"
                        >
                            Enquire Now
                        </Link>
                    </div>

                    <button
                        type="button"
                        onClick={() => setMobileOpen((prev) => !prev)}
                        aria-expanded={mobileOpen}
                        aria-label={mobileOpen ? 'Close navigation menu' : 'Open navigation menu'}
                        className="inline-flex items-center justify-center rounded-md border border-slate-200 p-2 text-slate-700 hover:bg-slate-100 lg:hidden"
                    >
                        {mobileOpen ? <X className="h-5 w-5" /> : <Menu className="h-5 w-5" />}
                    </button>
                </div>

                {mobileOpen && (
                    <nav
                        aria-label="Mobile Navigation"
                        className="border-t border-slate-200 bg-white px-4 py-3 lg:hidden"
                    >
                        <div className="flex flex-col space-y-1">
                            {NAV_ITEMS.map((item) => {
                                const active = activeKey === item.key;
                                return (
                                    <Link
                                        key={item.key}
                                        href={item.href}
                                        onClick={() => setMobileOpen(false)}
                                        className={`rounded-md px-3 py-2.5 text-sm font-medium ${
                                            active
                                                ? 'bg-slate-900 text-white'
                                                : 'text-slate-700 hover:bg-slate-100'
                                        }`}
                                    >
                                        {item.label}
                                    </Link>
                                );
                            })}
                        </div>
                        <div className="mt-3 grid grid-cols-2 gap-2 border-t border-slate-100 pt-3">
                            <Link
                                href={dashboardHref}
                                onClick={() => setMobileOpen(false)}
                                className="inline-flex items-center justify-center gap-1.5 rounded-md border border-slate-300 bg-white px-3 py-2.5 text-sm font-medium text-slate-700"
                            >
                                <LogIn className="h-4 w-4" aria-hidden="true" />
                                <span>{authLabel}</span>
                            </Link>
                            <Link
                                href="/contact"
                                onClick={() => setMobileOpen(false)}
                                className="inline-flex items-center justify-center rounded-md bg-amber-600 px-3 py-2.5 text-sm font-semibold text-white"
                            >
                                Enquire Now
                            </Link>
                        </div>
                    </nav>
                )}
            </header>

            <main className="flex-1">{children}</main>

            <footer className="border-t border-slate-200 bg-slate-900 text-slate-300">
                <div className="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
                    <div className="grid grid-cols-1 gap-8 md:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <div className="flex items-center gap-2.5">
                                <span className="flex h-9 w-9 items-center justify-center rounded-lg bg-amber-500 text-slate-950">
                                    <Car className="h-5 w-5" aria-hidden="true" />
                                </span>
                                <span className="text-base font-bold text-white">{schoolName}</span>
                            </div>
                            <p className="mt-3 text-sm leading-relaxed text-slate-400">
                                {school.tagline || 'Structured practical, simulator, and road-safety training with transparent attendance, progress, and fee records.'}
                            </p>
                            <div className="mt-4 space-y-1 text-xs text-slate-400">
                                <div className="inline-flex items-center gap-1.5 font-medium text-emerald-400">
                                    <ShieldCheck className="h-4 w-4" aria-hidden="true" />
                                    <span>Reg: {school.registration_number || '2089/D2/2022'} · Lic: {school.licence_number || '7/A2/2015'}</span>
                                </div>
                                {school.service_areas && (
                                    <p className="text-[11px] text-slate-400">
                                        Serving: {school.service_areas}
                                    </p>
                                )}
                            </div>
                        </div>

                        <div>
                            <h2 className="text-xs font-semibold uppercase tracking-wider text-white">Explore</h2>
                            <ul className="mt-3 space-y-2 text-sm">
                                <li><Link href="/about" className="hover:text-white">About Us</Link></li>
                                <li><Link href="/courses" className="hover:text-white">Driving Courses</Link></li>
                                <li><Link href="/vehicles" className="hover:text-white">Training Vehicles</Link></li>
                                <li><Link href="/gallery" className="hover:text-white">Training Gallery</Link></li>
                                <li><Link href="/blog" className="hover:text-white">Road Safety Guides</Link></li>
                            </ul>
                        </div>

                        <div>
                            <h2 className="text-xs font-semibold uppercase tracking-wider text-white">Admissions &amp; Portals</h2>
                            <ul className="mt-3 space-y-2 text-sm">
                                <li><Link href="/contact" className="hover:text-white">Submit Enquiry</Link></li>
                                <li><Link href="/faqs" className="hover:text-white">Frequently Asked Questions</Link></li>
                                <li><Link href="/login" className="hover:text-white">Student &amp; Staff Login</Link></li>
                                <li><Link href="/privacy-policy" className="hover:text-white">Privacy Policy</Link></li>
                            </ul>
                        </div>

                        <div>
                            <h2 className="text-xs font-semibold uppercase tracking-wider text-white">Training Hours &amp; Location</h2>
                            <ul className="mt-3 space-y-2.5 text-sm text-slate-400">
                                <li className="flex items-start gap-2">
                                    <MapPin className="mt-0.5 h-4 w-4 shrink-0 text-amber-400" aria-hidden="true" />
                                    <span>
                                        {school.address || 'Kommadi Junction, Visakhapatnam – 530048'}
                                        {school.maps_url && (
                                            <>
                                                {' '}
                                                <a
                                                    href={school.maps_url}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    className="font-medium text-amber-400 hover:underline"
                                                >
                                                    View Map Directions →
                                                </a>
                                            </>
                                        )}
                                    </span>
                                </li>
                                <li className="flex items-start gap-2">
                                    <Clock className="mt-0.5 h-4 w-4 shrink-0 text-amber-400" aria-hidden="true" />
                                    <span>
                                        {school.hours || '6:00 AM – 6:00 PM (Mon–Sat)'}
                                        {school.weekly_holiday ? ` · ${school.weekly_holiday}` : ''}
                                    </span>
                                </li>
                                {school.phone && (
                                    <li className="flex items-center gap-2">
                                        <Phone className="h-4 w-4 shrink-0 text-amber-400" aria-hidden="true" />
                                        <span className="flex flex-wrap gap-x-2">
                                            <a href={`tel:${school.phone.replace(/\s+/g, '')}`} className="hover:text-white">
                                                {school.phone}
                                            </a>
                                            {school.secondary_phone && (
                                                <>
                                                    <span>/</span>
                                                    <a href={`tel:${school.secondary_phone.replace(/\s+/g, '')}`} className="hover:text-white">
                                                        {school.secondary_phone}
                                                    </a>
                                                </>
                                            )}
                                        </span>
                                    </li>
                                )}
                                {school.email && (
                                    <li className="flex items-start gap-2">
                                        <Mail className="mt-0.5 h-4 w-4 shrink-0 text-amber-400" aria-hidden="true" />
                                        <span className="flex flex-col">
                                            <a href={`mailto:${school.email}`} className="hover:text-white">
                                                {school.email}
                                            </a>
                                            {school.secondary_email && (
                                                <a href={`mailto:${school.secondary_email}`} className="text-xs hover:text-white">
                                                    {school.secondary_email}
                                                </a>
                                            )}
                                        </span>
                                    </li>
                                )}
                            </ul>
                        </div>
                    </div>

                    <div className="mt-10 flex flex-col items-center justify-between gap-3 border-t border-slate-800 pt-6 text-xs text-slate-400 sm:flex-row">
                        <p>&copy; {new Date().getFullYear()} {schoolName}. All rights reserved.</p>
                        <div className="flex items-center gap-4">
                            <Link href="/privacy-policy" className="hover:text-white">Privacy Policy</Link>
                            <Link href="/contact" className="hover:text-white">Contact &amp; Enquiry</Link>
                        </div>
                    </div>
                </div>
            </footer>
        </div>
    );
}
