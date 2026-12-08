import React, { useEffect, useState } from 'react';
import {
	ArrowRight,
	Bell,
	CheckCircle2,
	Download,
	GitBranch,
	Globe,
	Hash,
	Layers,
	Mail,
	Menu,
	MessageCircle,
	MessageSquare,
	Moon,
	ShieldCheck,
	Smartphone,
	Sparkles,
	Sun,
	Users,
	Webhook,
	X,
	Zap,
} from 'lucide-react';
import { ALERT_CHANNELS, FEATURE_BLOCKS, HERO_STATS, MAILERS } from './data/showcaseData';
import AdminTour from './components/AdminTour';
import MailerExplorer from './components/MailerExplorer';
import PipelineSimulator from './components/PipelineSimulator';
import DeveloperSection from './components/DeveloperSection';

const BADGE_TONES = {
	violet: 'bg-violet-50 text-violet-700 border-violet-200 dark:bg-violet-950/60 dark:text-violet-300 dark:border-violet-800/70',
	emerald: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-300 dark:border-emerald-800/70',
	amber: 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/60 dark:text-amber-300 dark:border-amber-800/70',
	sky: 'bg-sky-50 text-sky-700 border-sky-200 dark:bg-sky-950/60 dark:text-sky-300 dark:border-sky-800/70',
	fuchsia: 'bg-fuchsia-50 text-fuchsia-700 border-fuchsia-200 dark:bg-fuchsia-950/60 dark:text-fuchsia-300 dark:border-fuchsia-800/70',
	zinc: 'bg-zinc-100 text-zinc-700 border-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:border-zinc-700',
};

const LATEST_RELEASE_URL = 'https://github.com/Kishan-Shathavara/core-smtp/releases/latest';

const NAV_LINKS = [
	{ href: '#features', label: 'Features' },
	{ href: '#alerts', label: 'Alerts' },
	{ href: '#ui-tour', label: 'UI Tour' },
	{ href: '#mailers', label: '22 Mailers' },
	{ href: '#demo', label: 'Live Simulator' },
	{ href: '#developer', label: 'Developers' },
];

const ALERT_CHANNEL_STYLES = [
	{ icon: Mail, border: 'border-l-violet-500', iconBg: 'bg-violet-50 text-violet-700 border-violet-200 dark:bg-violet-950/60 dark:text-violet-300 dark:border-violet-800' },
	{ icon: Hash, border: 'border-l-fuchsia-500', iconBg: 'bg-fuchsia-50 text-fuchsia-700 border-fuchsia-200 dark:bg-fuchsia-950/60 dark:text-fuchsia-300 dark:border-fuchsia-800' },
	{ icon: MessageSquare, border: 'border-l-indigo-500', iconBg: 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-950/60 dark:text-indigo-300 dark:border-indigo-800' },
	{ icon: Users, border: 'border-l-sky-500', iconBg: 'bg-sky-50 text-sky-700 border-sky-200 dark:bg-sky-950/60 dark:text-sky-300 dark:border-sky-800' },
	{ icon: Webhook, border: 'border-l-amber-500', iconBg: 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/60 dark:text-amber-300 dark:border-amber-800' },
	{ icon: Smartphone, border: 'border-l-rose-500', iconBg: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/60 dark:text-rose-300 dark:border-rose-800' },
	{ icon: MessageCircle, border: 'border-l-emerald-500', iconBg: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-300 dark:border-emerald-800' },
];

const HERO_MODES = [
	{
		id: 'dashboard',
		label: 'Dashboard',
		caption: '7-Widget Analytics & DNS Health',
		route: 'wp_mail() → 22 Transports · Ready',
		image: './assets/docs/dashboard.avif',
	},
	{
		id: 'routing',
		label: 'Smart Routing',
		caption: 'OR-of-AND Conditional Rules & Backup',
		route: 'Receipt Mail → Resend Backup · Active',
		image: './assets/docs/settings-routing.avif',
	},
	{
		id: 'telemetry',
		label: 'Live Telemetry',
		caption: '5s Auto-Sync, Opens & Clicks',
		route: 'SparkPost (Bird EU) → Delivered · Verified',
		image: './assets/docs/email-log-drawer.avif',
	},
];

const KPI_CELL_BORDERS = [
	'border-r border-b lg:border-b-0',
	'border-r-0 sm:border-r border-b lg:border-b-0',
	'border-r sm:border-r-0 lg:border-r border-b lg:border-b-0',
	'border-r-0 sm:border-r border-b sm:border-b-0',
	'col-span-2 sm:col-span-2 lg:col-span-1 border-r-0 border-b-0',
];

export default function App() {
	const [dark, setDark] = useState(() => {
		if (typeof document === 'undefined') return false;
		return document.documentElement.classList.contains('dark');
	});
	const [mobileOpen, setMobileOpen] = useState(false);
	const [heroModeIdx, setHeroModeIdx] = useState(0);
	const heroMode = HERO_MODES[heroModeIdx];

	useEffect(() => {
		if (typeof document === 'undefined') return;
		document.documentElement.classList.toggle('dark', dark);
		try {
			window.localStorage.setItem('core_smtp_showcase_theme', dark ? 'dark' : 'light');
		} catch {
			// Ignore storage failures cleanly.
		}
	}, [dark]);

	const iconMailers = MAILERS.filter((m) => m.icon).slice(0, 12);

	return (
		<div className="min-h-screen flex flex-col bg-zinc-50 text-zinc-900 dark:bg-zinc-950 dark:text-zinc-100 transition-colors">
			{/* Sticky Branded Glass Top Navigation */}
			<header className="sticky top-0 z-40 border-b border-violet-200/80 dark:border-violet-800/50 bg-gradient-to-r from-white/95 via-violet-50/75 to-fuchsia-50/65 dark:from-zinc-950/95 dark:via-violet-950/40 dark:to-zinc-950/95 backdrop-blur-md shadow-[0_2px_18px_-6px_rgba(124,58,237,0.18)]">
				<div className="h-1 w-full bg-gradient-to-r from-violet-600 via-purple-600 to-fuchsia-600" />
				<div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-3">
					<a href="#top" className="flex items-center gap-3 no-underline shrink-0">
						<img src="./assets/core-smtp-logo.svg" alt="Core SMTP" className="w-9 h-9 rounded-xl shadow-xs shrink-0" />
						<div className="flex items-center gap-2 whitespace-nowrap">
							<span className="text-base font-bold tracking-tight text-zinc-950 dark:text-zinc-50 whitespace-nowrap">
								Core SMTP
							</span>
							<span className="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-violet-100/90 text-violet-800 border border-violet-200/90 dark:bg-violet-950/80 dark:text-violet-300 dark:border-violet-700/80 whitespace-nowrap">
								v5.2.0
							</span>
						</div>
					</a>

					<nav className="hidden lg:flex items-center gap-1" aria-label="Showcase Navigation">
						{NAV_LINKS.map((link) => (
							<a
								key={link.href}
								href={link.href}
								className="px-3 py-1.5 rounded-xl text-sm font-medium text-zinc-700 hover:text-violet-900 hover:bg-violet-100/75 dark:text-zinc-300 dark:hover:text-violet-100 dark:hover:bg-violet-950/70 no-underline transition-colors whitespace-nowrap"
							>
								{link.label}
							</a>
						))}
					</nav>

					<div className="flex items-center gap-2 shrink-0">
						<button
							type="button"
							onClick={() => setDark((d) => !d)}
							aria-label={dark ? 'Switch to light mode' : 'Switch to dark mode'}
							className="p-2.5 rounded-xl border border-zinc-200 bg-white text-zinc-600 hover:text-zinc-950 hover:bg-zinc-100 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-800 cursor-pointer transition-colors"
						>
							{dark ? <Sun className="w-4 h-4 text-amber-400" /> : <Moon className="w-4 h-4" />}
						</button>

						<a
							href="#demo"
							className="hidden xl:inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-semibold border border-zinc-200 bg-white text-zinc-700 hover:bg-zinc-50 hover:border-zinc-300 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-200 dark:hover:bg-zinc-800 no-underline transition-all whitespace-nowrap"
						>
							Live Demo
						</a>

						<a
							href={LATEST_RELEASE_URL}
							target="_blank"
							rel="noopener noreferrer"
							className="hidden sm:inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-semibold bg-gradient-to-r from-violet-600 to-fuchsia-600 text-white hover:brightness-110 shadow-[0_6px_18px_-4px_rgba(124,58,237,0.45)] hover:-translate-y-0.5 no-underline transition-all whitespace-nowrap"
						>
							<Download className="w-3.5 h-3.5 shrink-0" /> Download Plugin
						</a>

						<button
							type="button"
							onClick={() => setMobileOpen((v) => !v)}
							aria-label="Toggle menu"
							className="lg:hidden p-2.5 rounded-xl border border-zinc-200 bg-white text-zinc-700 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-200 cursor-pointer"
						>
							{mobileOpen ? <X className="w-4 h-4" /> : <Menu className="w-4 h-4" />}
						</button>
					</div>
				</div>

				{mobileOpen && (
					<div className="lg:hidden px-4 pb-4 pt-2 border-t border-violet-200/70 dark:border-violet-800/60 flex flex-col gap-1 bg-gradient-to-b from-white to-violet-50/40 dark:from-zinc-950 dark:to-violet-950/25">
						{NAV_LINKS.map((link) => (
							<a
								key={link.href}
								href={link.href}
								onClick={() => setMobileOpen(false)}
								className="block px-3 py-2.5 rounded-xl text-sm font-medium text-zinc-700 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-900 no-underline"
							>
								{link.label}
							</a>
						))}
						<a
							href={LATEST_RELEASE_URL}
							target="_blank"
							rel="noopener noreferrer"
							onClick={() => setMobileOpen(false)}
							className="mt-2 flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl text-sm font-semibold bg-gradient-to-r from-violet-600 to-fuchsia-600 text-white no-underline"
						>
							<Download className="w-4 h-4" /> Download Plugin
						</a>
					</div>
				)}
			</header>

			<main id="top" className="flex-1">
				{/* Hero — Command Center Split Canvas */}
				<section className="relative overflow-hidden cs-hero-mesh cs-grid-bg pt-10 pb-14 sm:pt-14 sm:pb-20 lg:pt-16 lg:pb-22">
					<div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
						<div className="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12 items-center">
							<div className="lg:col-span-6 flex flex-col gap-5 sm:gap-6">
								<div className="inline-flex self-start items-center gap-2 px-3.5 py-1.5 rounded-full text-xs font-semibold bg-white/95 dark:bg-zinc-900/95 border border-violet-200/80 dark:border-violet-800/80 text-violet-800 dark:text-violet-300 shadow-2xs">
									<span className="w-2 h-2 rounded-full bg-emerald-500 shrink-0" />
									<span>v5.2.0 · Direct WordPress SMTP Suite · PHP 8.0–8.5</span>
								</div>

								<h1 className="text-3xl sm:text-5xl xl:text-[52px] font-extrabold tracking-tight text-zinc-950 dark:text-zinc-50 leading-[1.08]">
									Deliver Every WordPress Email{' '}
									<span className="bg-gradient-to-r from-violet-600 via-purple-600 to-fuchsia-600 bg-clip-text text-transparent">
										Straight to the Inbox
									</span>
								</h1>

								<p className="text-sm sm:text-base lg:text-lg text-zinc-600 dark:text-zinc-300 leading-relaxed max-w-xl">
									Route <code className="text-xs sm:text-sm font-semibold px-1.5 py-0.5 rounded bg-violet-100/80 text-violet-800 dark:bg-violet-950/70 dark:text-violet-300">wp_mail()</code> directly through 22 mailers—including Bird / SparkPost, Twilio SendGrid, Mailgun, Amazon SES SigV4, and Google/Microsoft/Zoho OAuth2—with live delivery verification and open/click sync.
								</p>

								<div className="flex flex-wrap items-center gap-2">
									{[
										'Sodium Encrypted',
										'Pure PHP REST & OAuth2',
										'Auto-Verify & Webhooks',
									].map((tag) => (
										<span
											key={tag}
											className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-medium bg-white/90 dark:bg-zinc-900/80 text-zinc-700 dark:text-zinc-300 border border-zinc-200/90 dark:border-zinc-800"
										>
											<CheckCircle2 className="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400 shrink-0" />
											<span>{tag}</span>
										</span>
									))}
								</div>

								<div className="flex flex-wrap items-center gap-3 pt-1">
									<a
										href={LATEST_RELEASE_URL}
										target="_blank"
										rel="noopener noreferrer"
										className="group inline-flex items-center gap-2.5 px-5 py-3 rounded-xl text-sm font-semibold bg-gradient-to-r from-violet-600 via-purple-600 to-fuchsia-600 text-white hover:brightness-110 shadow-[0_12px_28px_-6px_rgba(124,58,237,0.48)] hover:-translate-y-0.5 ring-1 ring-white/20 no-underline transition-all"
									>
										<Download className="w-4 h-4 shrink-0 transition-transform group-hover:translate-y-0.5" />
										<span>Download Plugin</span>
									</a>
									<a
										href="#demo"
										className="inline-flex items-center gap-2 px-5 py-3 rounded-xl text-sm font-semibold bg-white text-zinc-800 border border-zinc-200 hover:border-violet-300 hover:bg-violet-50/50 dark:bg-zinc-900 dark:text-zinc-100 dark:border-zinc-700 dark:hover:bg-zinc-800 no-underline transition-all"
									>
										Try Live Simulator <ArrowRight className="w-4 h-4 text-violet-600 dark:text-violet-400 shrink-0" />
									</a>
									<a
										href="#mailers"
										className="inline-flex items-center gap-2 px-4 py-3 rounded-xl text-sm font-semibold bg-white/80 text-zinc-700 border border-zinc-200/80 hover:border-zinc-300 hover:bg-white dark:bg-zinc-900/80 dark:text-zinc-200 dark:border-zinc-800 dark:hover:bg-zinc-800 no-underline transition-all"
									>
										<Layers className="w-4 h-4 text-violet-600 dark:text-violet-400 shrink-0" /> 22 Mailers
									</a>
								</div>

								<div className="pt-1 flex flex-col gap-2.5">
									<span className="text-[11px] font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
										Direct Built-In Integrations
									</span>
									<div className="flex flex-wrap items-center gap-2">
										{iconMailers.map((m) => (
											<span
												key={m.slug}
												title={m.name}
												className="w-8 h-8 rounded-lg bg-white border border-zinc-200/90 dark:border-zinc-700 p-1.5 flex items-center justify-center shadow-2xs"
											>
												<img src={m.icon} alt={m.name} className="w-full h-full object-contain" />
											</span>
										))}
										<a
											href="#mailers"
											className="inline-flex items-center text-xs font-semibold text-violet-700 dark:text-violet-400 hover:underline px-2.5 py-2 rounded-lg no-underline"
										>
											+10 more →
										</a>
									</div>
								</div>
							</div>

							{/* Interactive Dark-Glass Multi-Mode Stage */}
							<div className="lg:col-span-6 relative">
								<div
									aria-hidden="true"
									className="pointer-events-none absolute -inset-3 rounded-[2rem] bg-gradient-to-tr from-violet-500/20 via-purple-500/10 to-fuchsia-500/20 blur-2xl"
								/>
								<div className="relative rounded-3xl bg-zinc-950 p-2.5 sm:p-3.5 border border-violet-500/30 shadow-[0_24px_60px_-16px_rgba(109,40,217,0.38)] flex flex-col gap-2.5">
									<div className="px-2 py-1 flex flex-wrap items-center justify-between gap-2 min-w-0">
										<div className="flex items-center gap-1.5 shrink-0">
											<span className="w-2.5 h-2.5 rounded-full bg-rose-400" />
											<span className="w-2.5 h-2.5 rounded-full bg-amber-400" />
											<span className="w-2.5 h-2.5 rounded-full bg-emerald-400" />
										</div>

										<div className="flex items-center gap-1 bg-zinc-900 p-1 rounded-xl border border-zinc-800" role="tablist" aria-label="Hero live previews">
											{HERO_MODES.map((mode, idx) => {
												const active = idx === heroModeIdx;
												return (
													<button
														key={mode.id}
														type="button"
														role="tab"
														aria-selected={active}
														onClick={() => setHeroModeIdx(idx)}
														className={`px-2.5 py-1 rounded-lg text-[11px] font-semibold border-0 cursor-pointer transition-all whitespace-nowrap ${
															active
																? 'bg-gradient-to-r from-violet-600 to-fuchsia-600 text-white shadow-xs'
																: 'bg-transparent text-zinc-400 hover:text-zinc-100'
														}`}
													>
														{mode.label}
													</button>
												);
											})}
										</div>
									</div>

									<div className="rounded-2xl overflow-hidden border border-white/10 bg-zinc-900">
										<img
											src={heroMode.image}
											alt={`Core SMTP ${heroMode.label}`}
											width={1280}
											height={800}
											className="w-full h-auto aspect-16/10 object-cover block"
										/>
									</div>

									<div className="px-3 py-2.5 rounded-xl bg-white/6 border border-white/10 flex flex-wrap items-center justify-between gap-2 text-xs min-w-0">
										<div className="flex items-center gap-2 min-w-0">
											<GitBranch className="w-3.5 h-3.5 text-violet-400 shrink-0" />
											<span className="font-mono text-[11px] text-zinc-200 truncate">
												{heroMode.route}
											</span>
										</div>
										<span className="inline-flex items-center gap-1 text-[10px] font-semibold px-2.5 py-0.5 rounded-full bg-emerald-500/15 text-emerald-300 border border-emerald-500/30 whitespace-nowrap shrink-0">
											<CheckCircle2 className="w-3 h-3 shrink-0" /> {heroMode.caption}
										</span>
									</div>
								</div>
							</div>
						</div>

						{/* Connected Architectural Metrics Ribbon */}
						<div className="mt-12 sm:mt-14 rounded-3xl bg-white/95 dark:bg-zinc-900/95 backdrop-blur-xs border border-violet-200/75 dark:border-violet-800/50 shadow-sm overflow-hidden grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5">
							{HERO_STATS.map((st, idx) => (
								<div
									key={st.label}
									className={`h-full flex flex-col justify-between gap-1 p-4 sm:p-5 border-zinc-200/80 dark:border-zinc-800/80 ${
										KPI_CELL_BORDERS[idx] || ''
									}`}
								>
									<div className="text-2xl sm:text-3xl font-extrabold tracking-tight tabular-nums bg-gradient-to-r from-violet-600 to-fuchsia-600 bg-clip-text text-transparent">
										{st.value}
									</div>
									<div className="text-sm font-bold text-zinc-900 dark:text-zinc-100">{st.label}</div>
									<div className="text-xs text-zinc-500 dark:text-zinc-400">{st.sub}</div>
								</div>
							))}
						</div>
					</div>
				</section>

				{/* Feature Bento Grid */}
				<section id="features" className="scroll-mt-20 py-14 sm:py-20 border-t border-zinc-200/80 dark:border-zinc-800/80 bg-zinc-50/70 dark:bg-zinc-950/40">
					<div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
						<div className="flex flex-col gap-3 max-w-2xl mb-8 sm:mb-10">
							<span className="inline-flex self-start items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-violet-50 text-violet-700 border border-violet-200/80 dark:bg-violet-950/60 dark:text-violet-300 dark:border-violet-800/80">
								Built For Reliability &amp; Clarity
							</span>
							<h2 className="text-2xl sm:text-3xl font-bold tracking-tight text-zinc-950 dark:text-zinc-50">
								Everything Required for Production WordPress Mail
							</h2>
							<p className="text-sm sm:text-base text-zinc-600 dark:text-zinc-400 leading-relaxed">
								Engineered end-to-end with zero upsell banners, encrypted credentials, Multisite &amp; WooCommerce readiness, and automated failure recovery.
							</p>
						</div>

						<div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
							{FEATURE_BLOCKS.map((feat) => (
								<div
									key={feat.title}
									className="bg-white dark:bg-zinc-900 border border-zinc-200/90 dark:border-zinc-800 rounded-2xl p-6 shadow-2xs hover:shadow-md transition-shadow"
								>
									<span
										className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold border mb-3 ${
											BADGE_TONES[feat.tone] || BADGE_TONES.violet
										}`}
									>
										{feat.badge}
									</span>
									<h3 className="text-base font-bold text-zinc-950 dark:text-zinc-50">{feat.title}</h3>
									<p className="text-sm text-zinc-600 dark:text-zinc-400 mt-2 leading-relaxed">{feat.desc}</p>
								</div>
							))}
						</div>
					</div>
				</section>

				{/* Full-Width Standalone 7 Alert Channels Incident Matrix Section */}
				<section
					id="alerts"
					className="scroll-mt-20 relative w-full overflow-hidden border-y border-rose-200/70 dark:border-rose-900/40 bg-gradient-to-br from-rose-50/85 via-white to-violet-50/85 dark:from-rose-950/25 dark:via-zinc-950 dark:to-violet-950/30"
				>
					<div
						aria-hidden="true"
						className="pointer-events-none absolute -top-24 -right-24 w-80 h-80 rounded-full bg-rose-200/35 dark:bg-rose-700/15 blur-3xl"
					/>
					<div
						aria-hidden="true"
						className="pointer-events-none absolute -bottom-24 -left-24 w-80 h-80 rounded-full bg-violet-200/40 dark:bg-violet-700/15 blur-3xl"
					/>

					<div className="relative z-10 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-14 sm:py-20">
						<div className="flex flex-col lg:flex-row lg:items-end justify-between gap-6 mb-10">
							<div className="flex flex-col gap-3 max-w-2xl">
								<span className="inline-flex self-start items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-rose-100/80 text-rose-800 border border-rose-200/90 dark:bg-rose-950/60 dark:text-rose-200 dark:border-rose-800/70">
									<Bell className="w-3.5 h-3.5 text-rose-600 dark:text-rose-400 shrink-0" />
									<span>Incident &amp; Bounce Escalation</span>
								</span>
								<h2 className="text-2xl sm:text-3xl font-bold tracking-tight text-zinc-950 dark:text-zinc-50">
									7 Real-Time Failure &amp; Bounce Alert Channels
								</h2>
								<p className="text-sm sm:text-base text-zinc-600 dark:text-zinc-400 leading-relaxed">
									Protected by 5-minute deduplication throttling and instant Test Alerts diagnostics—catch SMTP auth errors, API rejections, and hard bounces immediately.
								</p>
							</div>

							<div className="flex flex-wrap items-center gap-2.5 shrink-0">
								<span className="inline-flex items-center gap-1.5 text-xs font-semibold px-3.5 py-2 rounded-xl bg-white/90 dark:bg-zinc-900/90 text-rose-700 dark:text-rose-300 border border-rose-200/90 dark:border-rose-800/70 shadow-2xs whitespace-nowrap">
									<Zap className="w-3.5 h-3.5 shrink-0" /> Hard Bounce + Auth Alerts
								</span>
								<span className="inline-flex items-center gap-1.5 text-xs font-semibold px-3.5 py-2 rounded-xl bg-white/90 dark:bg-zinc-900/90 text-violet-700 dark:text-violet-300 border border-violet-200/90 dark:border-violet-800/70 shadow-2xs whitespace-nowrap">
									<ShieldCheck className="w-3.5 h-3.5 shrink-0" /> 5-Min Dedup Throttle
								</span>
							</div>
						</div>

						<div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
							{ALERT_CHANNELS.map((ch, idx) => {
								const style = ALERT_CHANNEL_STYLES[idx] || ALERT_CHANNEL_STYLES[0];
								const Icon = style.icon;
								return (
									<div
										key={ch.name}
										className={`bg-white/95 dark:bg-zinc-900/90 border border-zinc-200/90 dark:border-zinc-800 border-l-4 ${style.border} rounded-2xl p-5 shadow-2xs hover:shadow-md transition-all flex flex-col gap-3`}
									>
										<div className="flex items-center justify-between gap-2">
											<span className={`w-9 h-9 rounded-xl border flex items-center justify-center shrink-0 ${style.iconBg}`}>
												<Icon className="w-4 h-4" />
											</span>
											<span className="text-[11px] font-bold tabular-nums text-zinc-400 dark:text-zinc-500">
												0{idx + 1}
											</span>
										</div>
										<div className="flex flex-col gap-1">
											<h3 className="text-sm font-bold text-zinc-950 dark:text-zinc-50">{ch.name}</h3>
											<p className="text-xs text-zinc-600 dark:text-zinc-400 leading-relaxed">{ch.desc}</p>
										</div>
									</div>
								);
							})}

							<div className="bg-gradient-to-br from-violet-600/8 via-white/90 to-rose-600/8 dark:from-violet-500/15 dark:via-zinc-900/90 dark:to-rose-500/15 border border-dashed border-violet-300 dark:border-violet-700/70 rounded-2xl p-5 flex flex-col justify-between gap-3">
								<div className="flex items-center justify-between gap-2">
									<span className="w-9 h-9 rounded-xl bg-gradient-to-br from-violet-600 to-rose-600 text-white flex items-center justify-center shrink-0 shadow-xs">
										<Bell className="w-4 h-4" />
									</span>
									<span className="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-full bg-violet-100 text-violet-800 dark:bg-violet-950/70 dark:text-violet-300">
										Built-In
									</span>
								</div>
								<div className="flex flex-col gap-1">
									<h3 className="text-sm font-bold text-zinc-950 dark:text-zinc-50">1-Click Test Alerts</h3>
									<p className="text-xs text-zinc-600 dark:text-zinc-400 leading-relaxed">
										Verify all enabled alert channels side-by-side inside Settings → Alerts with live per-channel status.
									</p>
								</div>
							</div>
						</div>
					</div>
				</section>

				<AdminTour />
				<MailerExplorer />

				{/* Full-Width Edge-to-Edge Release CTA Band */}
				<section
					id="cta-upgrade"
					className="relative w-full overflow-hidden border-y border-violet-500/30 bg-zinc-950 text-white"
				>
					<div
						aria-hidden="true"
						className="pointer-events-none absolute inset-0 bg-[radial-gradient(60%_75%_at_15%_20%,rgba(124,58,237,0.40),transparent),radial-gradient(55%_70%_at_85%_80%,rgba(192,38,211,0.30),transparent)]"
					/>
					<div
						aria-hidden="true"
						className="pointer-events-none absolute inset-0 cs-grid-bg opacity-30"
					/>

					<div className="relative z-10 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-14 sm:py-20">
						<div className="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12 items-center">
							<div className="lg:col-span-7 flex flex-col gap-4">
								<span className="inline-flex self-start items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-white/10 text-violet-200 border border-white/15 backdrop-blur-xs">
									<Sparkles className="w-3.5 h-3.5 text-fuchsia-300 shrink-0" />
									<span>Open Source · GPL-2.0-or-later · Ready for WordPress 6.0+</span>
								</span>

								<h2 className="text-3xl sm:text-4xl font-extrabold tracking-tight text-white leading-[1.15]">
									Ready to Upgrade{' '}
									<span className="bg-gradient-to-r from-violet-300 via-fuchsia-300 to-pink-300 bg-clip-text text-transparent">
										WordPress Email Delivery?
									</span>
								</h2>

								<p className="text-sm sm:text-base text-zinc-300 leading-relaxed max-w-2xl">
									Download the latest Core SMTP release ZIP from GitHub and upload it under WordPress Plugins → Add New → Upload Plugin. Zero external proxies or license keys.
								</p>

								<div className="flex flex-wrap items-center gap-2 pt-1">
									{[
										'22 Native Transports',
										'5-Minute Wizard',
										'Sodium Encrypted',
										'Zero License Keys',
									].map((item) => (
										<span
											key={item}
											className="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl text-xs font-medium bg-white/8 text-zinc-200 border border-white/12"
										>
											<CheckCircle2 className="w-3.5 h-3.5 text-emerald-400 shrink-0" />
											<span>{item}</span>
										</span>
									))}
								</div>
							</div>

							<div className="lg:col-span-5">
								<div className="p-5 sm:p-6 rounded-2xl bg-white/8 backdrop-blur-md border border-white/15 shadow-2xl flex flex-col gap-3.5">
									<a
										href={LATEST_RELEASE_URL}
										target="_blank"
										rel="noopener noreferrer"
										className="group w-full inline-flex items-center justify-center gap-2.5 px-6 py-3.5 rounded-xl text-sm font-bold bg-gradient-to-r from-violet-500 via-purple-500 to-fuchsia-500 text-white hover:brightness-110 shadow-[0_14px_32px_-6px_rgba(168,85,247,0.6)] hover:-translate-y-0.5 ring-1 ring-white/25 no-underline transition-all"
									>
										<Download className="w-4 h-4 shrink-0 transition-transform group-hover:translate-y-0.5" />
										<span>Download Plugin</span>
										<ArrowRight className="w-4 h-4 shrink-0" />
									</a>

									<a
										href="#demo"
										className="w-full inline-flex items-center justify-center gap-2 px-5 py-3 rounded-xl text-sm font-semibold bg-white/10 text-white hover:bg-white/15 border border-white/20 no-underline transition-all"
									>
										<span>Try Interactive Simulator Below</span>
										<ArrowRight className="w-4 h-4 shrink-0 text-violet-300" />
									</a>

									<div className="text-center text-xs text-zinc-400">
										Core SMTP v5.2.0 · Pure PHP 8.0–8.5 &amp; React 19
									</div>
								</div>
							</div>
						</div>
					</div>
				</section>

				<PipelineSimulator />
				<DeveloperSection />
			</main>

			<footer className="relative overflow-hidden border-t border-violet-500/35 bg-gradient-to-b from-zinc-900 via-zinc-950 to-black text-zinc-200 py-10 sm:py-12">
				<div
					aria-hidden="true"
					className="pointer-events-none absolute inset-0 bg-[radial-gradient(50%_80%_at_20%_100%,rgba(124,58,237,0.22),transparent),radial-gradient(45%_70%_at_85%_100%,rgba(192,38,211,0.16),transparent)]"
				/>
				<div className="relative z-10 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-6">
					<div className="flex items-center gap-3">
						<img src="./assets/core-smtp-logo.svg" alt="Core SMTP" className="w-9 h-9 rounded-xl ring-1 ring-white/15 shrink-0" />
						<div className="flex flex-col gap-0.5">
							<div className="text-sm font-bold text-white">Core SMTP v5.2.0</div>
							<div className="text-xs text-zinc-400">
								GPL-2.0-or-later · Built with PHP 8.0+, React 19, Tailwind CSS v4 &amp; esbuild
							</div>
						</div>
					</div>

					<div className="flex flex-wrap items-center gap-2.5 text-xs text-zinc-300">
						<span className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-white/8 border border-white/12">
							<Globe className="w-3.5 h-3.5 text-violet-400 shrink-0" />
							By Kishan Shathavara -{' '}
							<a
								href="https://github.com/Kishan-Shathavara/core-smtp"
								target="_blank"
								rel="noopener noreferrer"
								className="font-semibold text-violet-300 hover:text-white hover:underline no-underline"
							>
								GitHub
							</a>
						</span>
						<span className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-white/8 border border-white/12">
							<ShieldCheck className="w-3.5 h-3.5 text-emerald-400 shrink-0" /> 130 PHP tests · 492 WPCS checks
						</span>
						<span className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-white/8 border border-white/12">
							<Download className="w-3.5 h-3.5 text-fuchsia-400 shrink-0" /> Zero third-party runtime dependencies
						</span>
					</div>
				</div>
			</footer>
		</div>
	);
}
