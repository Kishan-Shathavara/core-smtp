import React, { useEffect, useState } from 'react';
import {
	ArrowRight,
	Bell,
	CheckCircle2,
	Download,
	GitBranch,
	Globe,
	Layers,
	Moon,
	ShieldCheck,
	Sparkles,
	Sun,
	Zap,
	Menu,
	X,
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
	{ href: '#ui-tour', label: 'UI Tour' },
	{ href: '#mailers', label: '22 Mailers' },
	{ href: '#demo', label: 'Live Simulator' },
	{ href: '#developer', label: 'Developers' },
];

export default function App() {
	const [dark, setDark] = useState(() => {
		if (typeof document === 'undefined') return false;
		return document.documentElement.classList.contains('dark');
	});
	const [mobileOpen, setMobileOpen] = useState(false);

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
			{/* Sticky Glass Top Navigation */}
			<header className="sticky top-0 z-40 border-b border-zinc-200/80 dark:border-zinc-800/80 bg-white/85 dark:bg-zinc-950/85 backdrop-blur-md">
				<div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-4">
					<a href="#top" className="flex items-center gap-3 no-underline">
						<img src="./assets/core-smtp-logo.svg" alt="Core SMTP" className="w-9 h-9 rounded-xl shadow-xs" />
						<div className="flex items-center gap-2">
							<span className="text-base font-bold tracking-tight text-zinc-950 dark:text-zinc-50">
								Core SMTP
							</span>
							<span className="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-violet-50 text-violet-700 border border-violet-200/80 dark:bg-violet-950/60 dark:text-violet-300 dark:border-violet-800">
								v5.1.0
							</span>
						</div>
					</a>

					<nav className="hidden md:flex items-center gap-1" aria-label="Showcase Navigation">
						{NAV_LINKS.map((link) => (
							<a
								key={link.href}
								href={link.href}
								className="px-3 py-1.5 rounded-xl text-sm font-medium text-zinc-600 hover:text-zinc-950 hover:bg-zinc-100/80 dark:text-zinc-400 dark:hover:text-zinc-50 dark:hover:bg-zinc-900 no-underline transition-colors"
							>
								{link.label}
							</a>
						))}
					</nav>

					<div className="flex items-center gap-2">
						<button
							type="button"
							onClick={() => setDark((d) => !d)}
							aria-label={dark ? 'Switch to light mode' : 'Switch to dark mode'}
							className="p-2 rounded-xl border border-zinc-200 bg-white text-zinc-600 hover:text-zinc-950 hover:bg-zinc-100 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-800 cursor-pointer transition-colors"
						>
							{dark ? <Sun className="w-4 h-4 text-amber-400" /> : <Moon className="w-4 h-4" />}
						</button>

						<a
							href="#demo"
							className="hidden lg:inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-semibold border border-zinc-200 bg-white text-zinc-700 hover:bg-zinc-50 hover:border-zinc-300 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-200 dark:hover:bg-zinc-800 no-underline transition-all"
						>
							Live Demo
						</a>

						<a
							href={LATEST_RELEASE_URL}
							target="_blank"
							rel="noopener noreferrer"
							className="hidden sm:inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-semibold bg-gradient-to-r from-violet-600 to-fuchsia-600 text-white hover:brightness-110 shadow-[0_6px_18px_-4px_rgba(124,58,237,0.45)] hover:-translate-y-0.5 no-underline transition-all"
						>
							<Download className="w-3.5 h-3.5" /> Download Plugin
						</a>

						<button
							type="button"
							onClick={() => setMobileOpen((v) => !v)}
							aria-label="Toggle menu"
							className="md:hidden p-2 rounded-xl border border-zinc-200 bg-white text-zinc-700 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-200 cursor-pointer"
						>
							{mobileOpen ? <X className="w-4 h-4" /> : <Menu className="w-4 h-4" />}
						</button>
					</div>
				</div>

				{mobileOpen && (
					<div className="md:hidden px-4 pb-4 pt-2 border-t border-zinc-200/80 dark:border-zinc-800 space-y-1 bg-white dark:bg-zinc-950">
						{NAV_LINKS.map((link) => (
							<a
								key={link.href}
								href={link.href}
								onClick={() => setMobileOpen(false)}
								className="block px-3 py-2 rounded-xl text-sm font-medium text-zinc-700 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-900 no-underline"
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
				{/* Hero */}
				<section className="relative overflow-hidden cs-hero-mesh cs-grid-bg pt-14 pb-20 sm:pt-20 sm:pb-24">
					<div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
						<div className="grid grid-cols-1 lg:grid-cols-12 gap-10 items-center">
							<div className="lg:col-span-6 space-y-6">
								<div className="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full text-xs font-semibold bg-white/90 dark:bg-zinc-900/90 border border-violet-200/80 dark:border-violet-800/80 text-violet-700 dark:text-violet-300 shadow-2xs">
									<Sparkles className="w-3.5 h-3.5 text-fuchsia-600 dark:text-fuchsia-400" />
									Independent WordPress SMTP Suite · React 19 &amp; PHP 8.3–8.5
								</div>

								<h1 className="text-4xl sm:text-5xl font-extrabold tracking-tight text-zinc-950 dark:text-zinc-50 leading-[1.1] m-0">
									Deliver Every WordPress Email{' '}
									<span className="bg-gradient-to-r from-violet-600 to-fuchsia-600 bg-clip-text text-transparent">
										Without Proxies
									</span>
								</h1>

								<p className="text-base sm:text-lg text-zinc-600 dark:text-zinc-300 leading-relaxed m-0 max-w-xl">
									Core SMTP routes <code className="text-sm font-semibold px-1.5 py-0.5 rounded bg-violet-50 text-violet-800 dark:bg-violet-950/70 dark:text-violet-300">wp_mail()</code> directly through 22 mailers—including Bird Email / SparkPost, Twilio SendGrid, Mailgun, Amazon SES SigV4, and Google/Microsoft/Zoho OAuth2—with live delivery verification and open/click sync.
								</p>

								<div className="flex flex-wrap items-center gap-3">
									<a
										href={LATEST_RELEASE_URL}
										target="_blank"
										rel="noopener noreferrer"
										className="group inline-flex items-center gap-2.5 px-5 py-3 rounded-xl text-sm font-semibold bg-gradient-to-r from-violet-600 via-purple-600 to-fuchsia-600 text-white hover:brightness-110 shadow-[0_12px_28px_-6px_rgba(124,58,237,0.48)] hover:-translate-y-0.5 ring-1 ring-white/20 no-underline transition-all"
									>
										<Download className="w-4 h-4 transition-transform group-hover:translate-y-0.5" />
										<span>Download Plugin</span>
									</a>
									<a
										href="#ui-tour"
										className="inline-flex items-center gap-2 px-5 py-3 rounded-xl text-sm font-semibold bg-white text-zinc-800 border border-zinc-200 hover:border-violet-300 hover:bg-violet-50/50 dark:bg-zinc-900 dark:text-zinc-100 dark:border-zinc-700 dark:hover:bg-zinc-800 no-underline transition-all"
									>
										Explore Admin UI <ArrowRight className="w-4 h-4 text-violet-600 dark:text-violet-400" />
									</a>
									<a
										href="#mailers"
										className="inline-flex items-center gap-2 px-4 py-3 rounded-xl text-sm font-semibold bg-white/70 text-zinc-700 border border-zinc-200/80 hover:border-zinc-300 hover:bg-white dark:bg-zinc-900/70 dark:text-zinc-200 dark:border-zinc-800 dark:hover:bg-zinc-800 no-underline transition-all"
									>
										<Layers className="w-4 h-4 text-violet-600 dark:text-violet-400" /> 22 Mailers
									</a>
								</div>

								<div className="pt-2">
									<p className="text-[11px] font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-400 mb-2.5">
										Official Direct Integrations
									</p>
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
											className="text-xs font-semibold text-violet-700 dark:text-violet-400 hover:underline px-2 no-underline"
										>
											+10 more →
										</a>
									</div>
								</div>
							</div>

							<div className="lg:col-span-6">
								<div className="relative rounded-3xl bg-white dark:bg-zinc-900 border border-zinc-200/90 dark:border-zinc-800 shadow-2xl overflow-hidden">
									<div className="px-4 py-3 border-b border-zinc-200/80 dark:border-zinc-800 bg-zinc-50/90 dark:bg-zinc-950/70 flex items-center justify-between gap-3">
										<div className="flex items-center gap-1.5">
											<span className="w-2.5 h-2.5 rounded-full bg-rose-400" />
											<span className="w-2.5 h-2.5 rounded-full bg-amber-400" />
											<span className="w-2.5 h-2.5 rounded-full bg-emerald-400" />
										</div>
										<span className="text-[11px] font-medium text-zinc-500 dark:text-zinc-400">
											Core SMTP Admin Dashboard · Live Capture
										</span>
										<span className="inline-flex items-center gap-1 text-[10px] font-semibold px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-300 dark:border-emerald-800">
											<CheckCircle2 className="w-3 h-3" /> Zero Proxies
										</span>
									</div>
									<img
										src="./assets/docs/dashboard.avif"
										alt="Core SMTP WordPress Admin Dashboard"
										className="w-full h-auto block"
									/>
								</div>
							</div>
						</div>

						{/* KPI Strip */}
						<div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3.5 mt-14">
							{HERO_STATS.map((st) => (
								<div
									key={st.label}
									className="bg-white/90 dark:bg-zinc-900/90 backdrop-blur-xs border border-zinc-200/80 dark:border-zinc-800 rounded-2xl p-4 shadow-2xs"
								>
									<div className="text-2xl sm:text-3xl font-extrabold tracking-tight bg-gradient-to-r from-violet-600 to-fuchsia-600 bg-clip-text text-transparent">
										{st.value}
									</div>
									<div className="text-sm font-bold text-zinc-900 dark:text-zinc-100 mt-0.5">{st.label}</div>
									<div className="text-xs text-zinc-500 dark:text-zinc-400 mt-0.5">{st.sub}</div>
								</div>
							))}
						</div>
					</div>
				</section>

				{/* Feature Bento Grid + 7 Alert Channels */}
				<section id="features" className="py-20 border-t border-zinc-200/80 dark:border-zinc-800/80 bg-zinc-50/70 dark:bg-zinc-950/40">
					<div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
						<div className="max-w-2xl mb-10">
							<span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-violet-50 text-violet-700 border border-violet-200/80 dark:bg-violet-950/60 dark:text-violet-300 dark:border-violet-800/80 mb-3">
								Built For Reliability &amp; Clarity
							</span>
							<h2 className="text-3xl font-bold tracking-tight text-zinc-950 dark:text-zinc-50 m-0">
								Everything Required for Production WordPress Mail
							</h2>
							<p className="text-zinc-600 dark:text-zinc-400 mt-2 mb-0">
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
									<h3 className="text-base font-bold text-zinc-950 dark:text-zinc-50 m-0">{feat.title}</h3>
									<p className="text-sm text-zinc-600 dark:text-zinc-400 mt-2 mb-0 leading-relaxed">{feat.desc}</p>
								</div>
							))}
						</div>

						{/* 7 Alert Channels Strip */}
						<div className="mt-10 bg-white dark:bg-zinc-900 border border-zinc-200/90 dark:border-zinc-800 rounded-3xl p-6 sm:p-8 shadow-2xs">
							<div className="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6">
								<div className="flex items-center gap-3">
									<div className="w-10 h-10 rounded-xl bg-gradient-to-br from-violet-600 to-fuchsia-600 text-white flex items-center justify-center shrink-0">
										<Bell className="w-5 h-5" />
									</div>
									<div>
										<h3 className="text-lg font-bold text-zinc-950 dark:text-zinc-50 m-0">
											7 Real-Time Failure &amp; Bounce Alert Channels
										</h3>
										<p className="text-xs text-zinc-500 dark:text-zinc-400 m-0 mt-0.5">
											Protected by 5-minute deduplication throttling and instant Test Alerts diagnostics.
										</p>
									</div>
								</div>
								<span className="inline-flex items-center gap-1.5 text-xs font-semibold px-3 py-1 rounded-full bg-rose-50 text-rose-700 border border-rose-200 dark:bg-rose-950/50 dark:text-rose-300 dark:border-rose-800/70">
									<Zap className="w-3.5 h-3.5" /> Hard Bounce + Auth Alerts
								</span>
							</div>

							<div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
								{ALERT_CHANNELS.map((ch) => (
									<div
										key={ch.name}
										className="p-3.5 rounded-2xl bg-zinc-50 dark:bg-zinc-950/60 border border-zinc-200/80 dark:border-zinc-800"
									>
										<div className="text-xs font-bold text-zinc-900 dark:text-zinc-100">{ch.name}</div>
										<div className="text-xs text-zinc-500 dark:text-zinc-400 mt-1 leading-relaxed">{ch.desc}</div>
									</div>
								))}
							</div>
						</div>
					</div>
				</section>

				<AdminTour />
				<MailerExplorer />
				<PipelineSimulator />
				<DeveloperSection />

				{/* Bottom Release CTA Band */}
				<section className="py-16 border-t border-zinc-200/80 dark:border-zinc-800/80 bg-zinc-50 dark:bg-zinc-950">
					<div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
						<div className="relative overflow-hidden rounded-3xl p-8 sm:p-10 bg-gradient-to-br from-violet-600 via-purple-600 to-fuchsia-600 text-white shadow-xl">
							<div className="relative z-10 flex flex-col lg:flex-row lg:items-center justify-between gap-6">
								<div className="max-w-2xl">
									<span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-white/15 text-white border border-white/25 mb-3">
										<Sparkles className="w-3.5 h-3.5" /> Open Source · GPL-2.0-or-later
									</span>
									<h2 className="text-2xl sm:text-3xl font-extrabold tracking-tight text-white m-0">
										Ready to Upgrade WordPress Email Delivery?
									</h2>
									<p className="text-sm sm:text-base text-violet-100 mt-2 mb-0 leading-relaxed">
										Download the latest Core SMTP release ZIP from GitHub and upload it under WordPress Plugins → Add New → Upload Plugin. Zero external proxies or license keys.
									</p>
								</div>

								<div className="shrink-0">
									<a
										href={LATEST_RELEASE_URL}
										target="_blank"
										rel="noopener noreferrer"
										className="group inline-flex items-center gap-2.5 px-6 py-3.5 rounded-2xl text-sm font-bold bg-white text-violet-700 hover:bg-violet-50 shadow-lg hover:-translate-y-0.5 no-underline transition-all"
									>
										<Download className="w-4 h-4 transition-transform group-hover:translate-y-0.5" />
										Download Plugin
										<ArrowRight className="w-4 h-4" />
									</a>
								</div>
							</div>
						</div>
					</div>
				</section>
			</main>

			<footer className="border-t border-zinc-200/80 dark:border-zinc-800/80 bg-white dark:bg-zinc-950 py-10">
				<div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
					<div className="flex items-center gap-3">
						<img src="./assets/core-smtp-logo.svg" alt="Core SMTP" className="w-8 h-8 rounded-lg" />
						<div>
							<div className="text-sm font-bold text-zinc-950 dark:text-zinc-50">Core SMTP v5.1.0</div>
							<div className="text-xs text-zinc-500 dark:text-zinc-400">
								GPL-2.0-or-later · Built with PHP 8.0+, React 19, Tailwind CSS v4 &amp; esbuild
							</div>
						</div>
					</div>

					<div className="flex flex-wrap items-center gap-4 text-xs text-zinc-500 dark:text-zinc-400">
						<span className="inline-flex items-center gap-1.5">
							<Globe className="w-3.5 h-3.5 text-violet-600" />
							By Kishan Shathavara -{' '}
							<a
								href="https://github.com/Kishan-Shathavara/core-smtp"
								target="_blank"
								rel="noopener noreferrer"
								className="font-semibold text-violet-700 hover:underline dark:text-violet-400 no-underline"
							>
								GitHub
							</a>
						</span>
						<span className="inline-flex items-center gap-1.5">
							<ShieldCheck className="w-3.5 h-3.5 text-emerald-600" /> 131 PHP tests · 492 WPCS checks
						</span>
						<span className="inline-flex items-center gap-1.5">
							<Download className="w-3.5 h-3.5 text-fuchsia-600" /> Zero third-party runtime dependencies
						</span>
					</div>
				</div>
			</footer>
		</div>
	);
}
