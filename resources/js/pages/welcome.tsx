import { Head, Link } from '@inertiajs/react';
import {
    ArrowRight,
    BarChart3,
    BellRing,
    CalendarClock,
    CheckCircle2,
    Clock3,
    FileSpreadsheet,
    Heart,
    Mail,
    MapPin,
    PhoneCall,
    ShieldCheck,
    ShoppingBag,
    Timer,
    UserCog,
    Users,
} from 'lucide-react';
import { login } from '@/routes';
import { create as register } from '@/routes/organization-registration';

/*
 * Public landing page, styled after the Codex Technologies website: navy hero with a faint
 * grid, indigo→cyan brand gradient, maroon→gold for matrimony, Plus Jakarta Sans, 16px cards.
 * Colours are explicit (not theme tokens) so the page looks the same in light and dark mode.
 */

const GRADIENT = 'bg-[linear-gradient(135deg,#4f46e5_0%,#06b6d4_100%)]';
const GRADIENT_TEXT =
    'bg-[linear-gradient(135deg,#818cf8_0%,#22d3ee_100%)] bg-clip-text text-transparent';
const MATRI =
    'bg-[linear-gradient(135deg,#8a1538_0%,#c2410c_60%,#d4a017_100%)]';

const COMPANY = {
    name: 'Codex Technologies',
    site: 'https://codextechnologies.co.in/',
    phone: '+91 84595 10732',
    phoneHref: 'tel:+918459510732',
    email: 'info@codextechnologies.co.in',
    whatsapp: 'https://wa.me/918459510732',
    address:
        'Office No. 223, Gopal Building, Ambadi Road, Vasai, Mumbai 401303',
};

const features = [
    {
        icon: FileSpreadsheet,
        title: 'Bulk lead import',
        text: 'Upload CSV or Excel with your own columns and custom fields. Duplicates and invalid numbers are caught before anything is saved.',
    },
    {
        icon: Timer,
        title: 'Time-bound assignments',
        text: 'Hand leads to telecallers for a set number of days. When time is up, access ends automatically and the lead goes to review.',
    },
    {
        icon: PhoneCall,
        title: 'Calls & honest notes',
        text: 'Log every call with outcome and duration. Notes can never be silently edited or deleted, so history stays trustworthy.',
    },
    {
        icon: CalendarClock,
        title: 'Follow-ups that never slip',
        text: 'Scheduled call-backs, reminders and an overdue list. Reassign a lead and its follow-ups move with it.',
    },
    {
        icon: BarChart3,
        title: 'Live dashboards & reports',
        text: 'Calls, connects, talk time, conversions and overdue work per person and team. Exports are permissioned and logged.',
    },
    {
        icon: ShieldCheck,
        title: 'Private & audited',
        text: 'Every organization’s data is fully separated, and every sensitive action is written to an audit log your admin can read.',
    },
];

const roles = [
    {
        icon: UserCog,
        title: 'Client Admin',
        points: [
            'Add managers & telecallers, build teams',
            'Import, assign and reassign leads',
            '“Log in as” any staff member to help them',
        ],
    },
    {
        icon: Users,
        title: 'Sales Manager',
        points: [
            'Sees and steers only their own team',
            'Distributes leads, reviews expired ones',
            'Team dashboard and performance report',
        ],
    },
    {
        icon: PhoneCall,
        title: 'Telecaller',
        points: [
            'A clean list of leads to call today',
            'One-tap call logging and follow-ups',
            'Own targets and progress, nothing else',
        ],
    },
];

const steps = [
    {
        title: 'Register your organization',
        text: 'Two minutes, no approval needed. You become its admin.',
    },
    {
        title: 'Add your team',
        text: 'Create sales managers and telecallers and group them into teams.',
    },
    {
        title: 'Import & assign leads',
        text: 'Upload your lead file and hand leads out by team, person or round-robin.',
    },
    {
        title: 'Track & grow',
        text: 'Watch calls, follow-ups and conversions on live dashboards.',
    },
];

function BrandMark({ className = 'size-9' }: { className?: string }) {
    return (
        <span
            className={`${GRADIENT} ${className} flex shrink-0 items-center justify-center rounded-[10px] text-lg font-extrabold text-white shadow-[0_8px_20px_rgba(79,70,229,.35)]`}
            aria-hidden
        >
            C
        </span>
    );
}

function Eyebrow({
    children,
    dark = false,
}: {
    children: React.ReactNode;
    dark?: boolean;
}) {
    return (
        <span
            className={`inline-flex items-center gap-2 rounded-full px-3.5 py-1.5 text-xs font-semibold tracking-wide uppercase ${
                dark
                    ? 'bg-cyan-500/15 text-cyan-200'
                    : 'bg-indigo-50 text-indigo-600'
            }`}
        >
            {children}
        </span>
    );
}

/** Illustrative product preview built from HTML (sample content, not real data). */
function ProductPreview() {
    const rows = [
        {
            name: 'Priya S.',
            place: 'Pune',
            tag: 'Follow-up 4:30 PM',
            hot: true,
        },
        { name: 'Rahul K.', place: 'Nashik', tag: 'Interested', hot: true },
        { name: 'Sneha M.', place: 'Mumbai', tag: 'Call back', hot: false },
    ];

    return (
        <div className="relative">
            <div className="absolute -inset-6 rounded-[32px] bg-[radial-gradient(closest-side,rgba(79,70,229,.35),transparent)] blur-2xl" />
            <div className="relative rounded-2xl border border-white/10 bg-white/[0.06] p-5 shadow-[0_24px_60px_rgba(0,0,0,.35)] backdrop-blur-md">
                <div className="flex items-center gap-2 pb-4">
                    <span className="size-2.5 rounded-full bg-rose-400/80" />
                    <span className="size-2.5 rounded-full bg-amber-300/80" />
                    <span className="size-2.5 rounded-full bg-emerald-400/80" />
                    <span className="ml-3 text-xs text-slate-400">
                        Telecaller · My leads today
                    </span>
                </div>
                <div className="grid grid-cols-3 gap-3">
                    {[
                        { label: 'Calls', icon: PhoneCall },
                        { label: 'Follow-ups', icon: CalendarClock },
                        { label: 'Converted', icon: CheckCircle2 },
                    ].map(({ label, icon: Icon }) => (
                        <div
                            key={label}
                            className="rounded-xl border border-white/10 bg-white/[0.04] p-3"
                        >
                            <Icon className="size-4 text-cyan-300" />
                            <div className="mt-2 h-2 w-10 rounded-full bg-white/25" />
                            <div className="mt-1.5 text-[11px] text-slate-400">
                                {label}
                            </div>
                        </div>
                    ))}
                </div>
                <div className="mt-4 space-y-2.5">
                    {rows.map((row) => (
                        <div
                            key={row.name}
                            className="flex items-center gap-3 rounded-xl border border-white/10 bg-white/[0.04] px-3 py-2.5"
                        >
                            <span
                                className={`${GRADIENT} flex size-8 items-center justify-center rounded-lg text-xs font-bold text-white`}
                            >
                                {row.name[0]}
                            </span>
                            <div className="min-w-0 flex-1">
                                <div className="text-sm font-semibold text-white">
                                    {row.name}
                                </div>
                                <div className="flex items-center gap-1 text-[11px] text-slate-400">
                                    <MapPin className="size-3" />
                                    {row.place}
                                </div>
                            </div>
                            <span
                                className={`rounded-full px-2.5 py-1 text-[11px] font-medium ${
                                    row.hot
                                        ? 'bg-orange-400/15 text-orange-200'
                                        : 'bg-white/10 text-slate-300'
                                }`}
                            >
                                {row.tag}
                            </span>
                        </div>
                    ))}
                </div>
            </div>
            <div className="absolute -bottom-6 -left-6 hidden items-center gap-3 rounded-2xl border border-white/10 bg-[#0c1230]/90 px-4 py-3 shadow-xl backdrop-blur md:flex">
                <span
                    className={`${GRADIENT} flex size-9 items-center justify-center rounded-xl`}
                >
                    <Clock3 className="size-4 text-white" />
                </span>
                <div>
                    <div className="text-sm font-semibold text-white">
                        Assignment expires in 2 days
                    </div>
                    <div className="text-[11px] text-slate-400">
                        Access ends automatically
                    </div>
                </div>
            </div>
        </div>
    );
}

export default function Welcome({ canRegister }: { canRegister: boolean }) {
    const startHref = canRegister ? register() : login();

    return (
        <>
            <Head title="Sales CRM for matrimony & e-commerce teams">
                <link rel="preconnect" href="https://fonts.bunny.net" />
                <link
                    rel="stylesheet"
                    href="https://fonts.bunny.net/css?family=plus-jakarta-sans:400,500,600,700,800&display=swap"
                />
            </Head>

            <div className="min-h-svh bg-white font-['Plus_Jakarta_Sans',ui-sans-serif,system-ui,sans-serif] text-slate-600 antialiased">
                {/* ---------- Hero ---------- */}
                <div className="relative overflow-hidden bg-[#070b1f]">
                    <div className="pointer-events-none absolute inset-0 bg-[linear-gradient(rgba(255,255,255,.05)_1px,transparent_1px),linear-gradient(90deg,rgba(255,255,255,.05)_1px,transparent_1px)] [mask-image:radial-gradient(ellipse_at_top,black_40%,transparent_75%)] bg-[size:48px_48px]" />
                    <div className="pointer-events-none absolute -top-40 -right-40 size-[520px] rounded-full bg-indigo-600/30 blur-3xl" />
                    <div className="pointer-events-none absolute -bottom-48 -left-32 size-[460px] rounded-full bg-cyan-500/20 blur-3xl" />

                    <header className="relative mx-auto flex max-w-[1200px] items-center gap-3 px-6 py-5">
                        <BrandMark />
                        <div className="leading-tight">
                            <div className="text-lg font-extrabold tracking-tight text-white">
                                Codex<span className={GRADIENT_TEXT}>CRM</span>
                            </div>
                            <div className="text-[11px] text-slate-400">
                                by {COMPANY.name}
                            </div>
                        </div>
                        <nav className="ml-auto flex items-center gap-2 sm:gap-3">
                            <a
                                href="#features"
                                className="hidden px-3 py-2 text-sm font-medium text-slate-300 transition hover:text-white md:inline"
                            >
                                Features
                            </a>
                            <a
                                href="#how"
                                className="hidden px-3 py-2 text-sm font-medium text-slate-300 transition hover:text-white md:inline"
                            >
                                How it works
                            </a>
                            <Link
                                href={login()}
                                className="rounded-full border border-white/25 px-4 py-2 text-sm font-semibold text-white transition hover:bg-white/10"
                            >
                                Log in
                            </Link>
                            {canRegister && (
                                <Link
                                    href={register()}
                                    className={`${GRADIENT} rounded-full px-4 py-2 text-sm font-semibold text-white shadow-[0_10px_24px_rgba(79,70,229,.35)] transition hover:-translate-y-0.5`}
                                >
                                    Get started
                                </Link>
                            )}
                        </nav>
                    </header>

                    <section className="relative mx-auto grid max-w-[1200px] items-center gap-14 px-6 pt-12 pb-24 lg:grid-cols-[1.1fr_.9fr] lg:pt-20 lg:pb-32">
                        <div>
                            <Eyebrow dark>
                                ⚡ Sales CRM for telecalling teams
                            </Eyebrow>
                            <h1 className="mt-6 text-4xl leading-[1.1] font-extrabold tracking-tight text-white sm:text-5xl lg:text-[3.4rem]">
                                Turn every lead into a{' '}
                                <span className={GRADIENT_TEXT}>
                                    closed deal
                                </span>
                            </h1>
                            <p className="mt-6 max-w-xl text-lg text-slate-300">
                                Codex CRM gives your telecallers a clear list of
                                leads to call, gives managers full control over
                                who works what and for how long, and gives you
                                honest numbers on what your team actually did —
                                built for matrimony and e-commerce businesses.
                            </p>
                            <div className="mt-9 flex flex-wrap gap-3.5">
                                <Link
                                    href={startHref}
                                    className={`${GRADIENT} inline-flex items-center gap-2 rounded-full px-7 py-3.5 font-semibold text-white shadow-[0_10px_24px_rgba(79,70,229,.4)] transition hover:-translate-y-0.5 hover:shadow-[0_14px_30px_rgba(79,70,229,.5)]`}
                                >
                                    {canRegister
                                        ? 'Register your organization'
                                        : 'Log in'}
                                    <ArrowRight className="size-4" />
                                </Link>
                                <a
                                    href={COMPANY.whatsapp}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="inline-flex items-center gap-2 rounded-full border border-white/25 px-7 py-3.5 font-semibold text-white transition hover:bg-white/10"
                                >
                                    Talk to us on WhatsApp
                                </a>
                            </div>
                            <div className="mt-8 flex flex-wrap gap-2.5">
                                {[
                                    '💍 Matrimony',
                                    '🛒 E-commerce',
                                    '🔒 Data isolated per organization',
                                    '⏱ Ready in minutes',
                                ].map((badge) => (
                                    <span
                                        key={badge}
                                        className="rounded-full border border-white/15 px-3 py-1.5 text-[13px] text-slate-200"
                                    >
                                        {badge}
                                    </span>
                                ))}
                            </div>
                        </div>
                        <ProductPreview />
                    </section>
                </div>

                {/* ---------- Highlights strip ---------- */}
                <section className="relative z-10 mx-auto -mt-12 max-w-[1200px] px-6">
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        {[
                            { big: '3', label: 'Ready-made roles' },
                            { big: '100%', label: 'Calls & notes on record' },
                            { big: 'Auto', label: 'Lead expiry & review' },
                            { big: '24/7', label: 'Access from any browser' },
                        ].map((item) => (
                            <div
                                key={item.label}
                                className="rounded-2xl border border-slate-200 bg-white p-6 text-center shadow-[0_10px_30px_rgba(15,23,42,.08)]"
                            >
                                <div className="text-3xl font-extrabold tracking-tight text-slate-900">
                                    {item.big}
                                </div>
                                <div className="mt-1 text-sm font-semibold text-slate-500">
                                    {item.label}
                                </div>
                            </div>
                        ))}
                    </div>
                </section>

                {/* ---------- Features ---------- */}
                <section
                    id="features"
                    className="mx-auto max-w-[1200px] scroll-mt-8 px-6 py-24"
                >
                    <div className="mx-auto max-w-2xl text-center">
                        <Eyebrow>Features</Eyebrow>
                        <h2 className="mt-4 text-3xl font-extrabold tracking-tight text-slate-900 sm:text-4xl">
                            Everything your sales floor needs,{' '}
                            <span className="bg-[linear-gradient(135deg,#4f46e5_0%,#06b6d4_100%)] bg-clip-text text-transparent">
                                nothing it doesn’t
                            </span>
                        </h2>
                        <p className="mt-4 text-lg text-slate-500">
                            Designed around how Indian telecalling teams
                            actually work — from the first import to the final
                            conversion.
                        </p>
                    </div>
                    <div className="mt-14 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                        {features.map(({ icon: Icon, title, text }) => (
                            <div
                                key={title}
                                className="group rounded-2xl border border-slate-200 bg-white p-7 shadow-[0_10px_30px_rgba(15,23,42,.06)] transition hover:-translate-y-1 hover:border-indigo-200 hover:shadow-[0_24px_60px_rgba(15,23,42,.12)]"
                            >
                                <span
                                    className={`${GRADIENT} flex size-12 items-center justify-center rounded-[14px] shadow-[0_10px_20px_rgba(79,70,229,.25)]`}
                                >
                                    <Icon className="size-5 text-white" />
                                </span>
                                <h3 className="mt-5 text-lg font-bold text-slate-900">
                                    {title}
                                </h3>
                                <p className="mt-2 leading-relaxed text-slate-500">
                                    {text}
                                </p>
                            </div>
                        ))}
                    </div>
                </section>

                {/* ---------- Industries ---------- */}
                <section className="bg-[#f6f8fc] py-24">
                    <div className="mx-auto max-w-[1200px] px-6">
                        <div className="mx-auto max-w-2xl text-center">
                            <Eyebrow>Built for your business</Eyebrow>
                            <h2 className="mt-4 text-3xl font-extrabold tracking-tight text-slate-900 sm:text-4xl">
                                Made for matrimony & e-commerce
                            </h2>
                        </div>
                        <div className="mt-14 grid gap-6 lg:grid-cols-2">
                            <div
                                className={`${MATRI} relative overflow-hidden rounded-3xl p-9 text-white shadow-[0_24px_60px_rgba(138,21,56,.25)]`}
                            >
                                <div className="absolute -top-16 -right-16 size-56 rounded-full bg-white/10" />
                                <Heart className="size-9" />
                                <h3 className="mt-5 text-2xl font-extrabold">
                                    Matrimony businesses
                                </h3>
                                <p className="mt-3 text-white/85">
                                    Starter fields for age, community, education
                                    and profession. Follow up with families on
                                    time and never lose a profile between
                                    telecallers.
                                </p>
                                <ul className="mt-6 space-y-2.5">
                                    {[
                                        'Profile-style custom fields',
                                        'Follow-up reminders for families',
                                        'Conversion tracking per telecaller',
                                    ].map((point) => (
                                        <li
                                            key={point}
                                            className="flex items-center gap-2.5"
                                        >
                                            <CheckCircle2 className="size-5 shrink-0" />
                                            {point}
                                        </li>
                                    ))}
                                </ul>
                            </div>
                            <div
                                className={`${GRADIENT} relative overflow-hidden rounded-3xl p-9 text-white shadow-[0_24px_60px_rgba(79,70,229,.25)]`}
                            >
                                <div className="absolute -top-16 -right-16 size-56 rounded-full bg-white/10" />
                                <ShoppingBag className="size-9" />
                                <h3 className="mt-5 text-2xl font-extrabold">
                                    E-commerce brands
                                </h3>
                                <p className="mt-3 text-white/85">
                                    Call back abandoned carts, confirm COD
                                    orders and win back customers — with every
                                    call and outcome on record.
                                </p>
                                <ul className="mt-6 space-y-2.5">
                                    {[
                                        'Bulk import from your store exports',
                                        'Outcome tracking: confirmed, not interested…',
                                        'Team-wise performance reports',
                                    ].map((point) => (
                                        <li
                                            key={point}
                                            className="flex items-center gap-2.5"
                                        >
                                            <CheckCircle2 className="size-5 shrink-0" />
                                            {point}
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        </div>
                    </div>
                </section>

                {/* ---------- Roles ---------- */}
                <section className="mx-auto max-w-[1200px] px-6 py-24">
                    <div className="mx-auto max-w-2xl text-center">
                        <Eyebrow>One CRM, three views</Eyebrow>
                        <h2 className="mt-4 text-3xl font-extrabold tracking-tight text-slate-900 sm:text-4xl">
                            Everyone sees exactly what they need
                        </h2>
                    </div>
                    <div className="mt-14 grid gap-6 md:grid-cols-3">
                        {roles.map(({ icon: Icon, title, points }) => (
                            <div
                                key={title}
                                className="rounded-2xl border border-slate-200 bg-white p-7 shadow-[0_10px_30px_rgba(15,23,42,.06)]"
                            >
                                <div className="flex items-center gap-3">
                                    <span className="flex size-11 items-center justify-center rounded-xl bg-indigo-50">
                                        <Icon className="size-5 text-indigo-600" />
                                    </span>
                                    <h3 className="text-lg font-bold text-slate-900">
                                        {title}
                                    </h3>
                                </div>
                                <ul className="mt-5 space-y-3">
                                    {points.map((point) => (
                                        <li
                                            key={point}
                                            className="flex gap-2.5 text-slate-600"
                                        >
                                            <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-cyan-500" />
                                            {point}
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        ))}
                    </div>
                </section>

                {/* ---------- How it works ---------- */}
                <section
                    id="how"
                    className="scroll-mt-8 bg-[#070b1f] py-24 text-white"
                >
                    <div className="mx-auto max-w-[1200px] px-6">
                        <div className="mx-auto max-w-2xl text-center">
                            <Eyebrow dark>How it works</Eyebrow>
                            <h2 className="mt-4 text-3xl font-extrabold tracking-tight sm:text-4xl">
                                From sign-up to first call in{' '}
                                <span className={GRADIENT_TEXT}>
                                    four steps
                                </span>
                            </h2>
                        </div>
                        <ol className="mt-14 grid gap-6 md:grid-cols-2 lg:grid-cols-4">
                            {steps.map((step, index) => (
                                <li
                                    key={step.title}
                                    className="rounded-2xl border border-white/10 bg-white/[0.04] p-6"
                                >
                                    <span
                                        className={`${GRADIENT} flex size-10 items-center justify-center rounded-xl font-extrabold`}
                                    >
                                        {index + 1}
                                    </span>
                                    <h3 className="mt-5 font-bold">
                                        {step.title}
                                    </h3>
                                    <p className="mt-2 text-sm text-slate-400">
                                        {step.text}
                                    </p>
                                </li>
                            ))}
                        </ol>
                    </div>
                </section>

                {/* ---------- Notifications / security band ---------- */}
                <section className="mx-auto grid max-w-[1200px] gap-6 px-6 py-24 md:grid-cols-2">
                    <div className="rounded-2xl border border-slate-200 bg-[#f6f8fc] p-8">
                        <BellRing className="size-7 text-indigo-600" />
                        <h3 className="mt-4 text-xl font-bold text-slate-900">
                            Nobody misses a beat
                        </h3>
                        <p className="mt-2 text-slate-500">
                            In-app and email alerts for new assignments,
                            expiring leads, due follow-ups and reviews waiting
                            for a manager.
                        </p>
                    </div>
                    <div className="rounded-2xl border border-slate-200 bg-[#f6f8fc] p-8">
                        <ShieldCheck className="size-7 text-indigo-600" />
                        <h3 className="mt-4 text-xl font-bold text-slate-900">
                            Your data stays yours
                        </h3>
                        <p className="mt-2 text-slate-500">
                            Each organization is fully separated, telecallers
                            lose access the moment an assignment ends, and
                            exports are permissioned and logged.
                        </p>
                    </div>
                </section>

                {/* ---------- CTA ---------- */}
                <section className="mx-auto max-w-[1200px] px-6 pb-24">
                    <div
                        className={`${GRADIENT} relative overflow-hidden rounded-3xl px-8 py-14 text-center text-white shadow-[0_24px_60px_rgba(79,70,229,.3)] sm:px-14`}
                    >
                        <div className="pointer-events-none absolute inset-0 bg-[linear-gradient(rgba(255,255,255,.08)_1px,transparent_1px),linear-gradient(90deg,rgba(255,255,255,.08)_1px,transparent_1px)] bg-[size:40px_40px]" />
                        <h2 className="relative text-3xl font-extrabold tracking-tight sm:text-4xl">
                            Ready to grow your sales team?
                        </h2>
                        <p className="relative mx-auto mt-4 max-w-xl text-white/85">
                            Register your organization in two minutes and start
                            assigning leads today.
                        </p>
                        <div className="relative mt-8 flex flex-wrap justify-center gap-3.5">
                            <Link
                                href={startHref}
                                className="inline-flex items-center gap-2 rounded-full bg-white px-7 py-3.5 font-semibold text-indigo-700 shadow-lg transition hover:-translate-y-0.5"
                            >
                                {canRegister
                                    ? 'Register your organization'
                                    : 'Log in'}
                                <ArrowRight className="size-4" />
                            </Link>
                            <a
                                href={COMPANY.whatsapp}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="inline-flex items-center gap-2 rounded-full bg-[#25d366] px-7 py-3.5 font-semibold text-white transition hover:bg-[#1ebe5b]"
                            >
                                Chat on WhatsApp
                            </a>
                        </div>
                    </div>
                </section>

                {/* ---------- Footer ---------- */}
                <footer className="bg-[#070b1f] text-slate-400">
                    <div className="mx-auto grid max-w-[1200px] gap-10 px-6 py-14 md:grid-cols-[1.4fr_1fr_1fr]">
                        <div>
                            <div className="flex items-center gap-3">
                                <BrandMark />
                                <span className="text-lg font-extrabold text-white">
                                    Codex
                                    <span className={GRADIENT_TEXT}>CRM</span>
                                </span>
                            </div>
                            <p className="mt-4 max-w-sm text-sm leading-relaxed">
                                A sales CRM for matrimony and e-commerce
                                telecalling teams, built by{' '}
                                <a
                                    href={COMPANY.site}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="font-semibold text-white hover:text-cyan-300"
                                >
                                    {COMPANY.name}
                                </a>
                                , Mumbai.
                            </p>
                        </div>
                        <div>
                            <h4 className="font-semibold text-white">
                                Product
                            </h4>
                            <ul className="mt-4 space-y-2.5 text-sm">
                                <li>
                                    <a
                                        href="#features"
                                        className="hover:text-white"
                                    >
                                        Features
                                    </a>
                                </li>
                                <li>
                                    <a href="#how" className="hover:text-white">
                                        How it works
                                    </a>
                                </li>
                                {canRegister && (
                                    <li>
                                        <Link
                                            href={register()}
                                            className="hover:text-white"
                                        >
                                            Register
                                        </Link>
                                    </li>
                                )}
                                <li>
                                    <Link
                                        href={login()}
                                        className="hover:text-white"
                                    >
                                        Log in
                                    </Link>
                                </li>
                            </ul>
                        </div>
                        <div>
                            <h4 className="font-semibold text-white">
                                Get in touch
                            </h4>
                            <ul className="mt-4 space-y-3 text-sm">
                                <li>
                                    <a
                                        href={COMPANY.phoneHref}
                                        className="flex items-center gap-2 hover:text-white"
                                    >
                                        <PhoneCall className="size-4" />
                                        {COMPANY.phone}
                                    </a>
                                </li>
                                <li>
                                    <a
                                        href={`mailto:${COMPANY.email}`}
                                        className="flex items-center gap-2 break-all hover:text-white"
                                    >
                                        <Mail className="size-4 shrink-0" />
                                        {COMPANY.email}
                                    </a>
                                </li>
                                <li className="flex gap-2">
                                    <MapPin className="mt-0.5 size-4 shrink-0" />
                                    {COMPANY.address}
                                </li>
                            </ul>
                        </div>
                    </div>
                    <div className="border-t border-white/10">
                        <div className="mx-auto max-w-[1200px] px-6 py-5 text-xs">
                            © {new Date().getFullYear()} {COMPANY.name}. All
                            rights reserved.
                        </div>
                    </div>
                </footer>
            </div>
        </>
    );
}
