import React, { useEffect, useMemo, useState } from 'react';
import { Search, CheckCircle2, Webhook, Server, Mail, X, Copy, Check, FlaskConical, AlertCircle, Clock, KeyRound, ExternalLink, Info } from 'lucide-react';
import { MAILERS } from '../data/showcaseData';
import { MAILER_SETUP_GUIDES } from '../../../assets/src/data/mailerSetupGuides';

const FILTERS = [
	{ id: 'all', label: 'All 22 Mailers' },
	{ id: 'tested', label: 'Tested & Working (11)' },
	{ id: 'api', label: 'Transactional APIs' },
	{ id: 'cloud', label: 'OAuth2 & AWS SigV4' },
	{ id: 'verifier', label: 'Delivery Verifiers (14)' },
	{ id: 'webhook', label: 'Webhooks (12)' },
	{ id: 'standard', label: 'SMTP & Native' },
];

const TEST_BADGE_STYLES = {
	verified: 'bg-emerald-50 text-emerald-700 border-emerald-200/80 dark:bg-emerald-950/50 dark:text-emerald-300 dark:border-emerald-800/70',
	gated: 'bg-amber-50 text-amber-800 border-amber-200/80 dark:bg-amber-950/50 dark:text-amber-300 dark:border-amber-800/70',
	untested: 'bg-zinc-100 text-zinc-600 border-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:border-zinc-700',
};

const TESTING_SORT_ORDER = {
	verified: 0,
	gated: 1,
	untested: 2,
};

function MailerAvatar({ mailer }) {
	if (mailer.icon) {
		return (
			<span className="w-10 h-10 rounded-xl bg-white border border-zinc-200/90 flex items-center justify-center shrink-0 shadow-2xs overflow-hidden p-1.5">
				<img src={mailer.icon} alt={mailer.name} className="w-full h-full object-contain" loading="lazy" />
			</span>
		);
	}
	const Icon = mailer.slug === 'smtp' ? Server : Mail;
	return (
		<span className="w-10 h-10 rounded-xl bg-indigo-50 text-indigo-700 border border-indigo-200/80 dark:bg-indigo-950/60 dark:text-indigo-300 dark:border-indigo-800/70 flex items-center justify-center shrink-0">
			<Icon className="w-5 h-5" />
		</span>
	);
}

export default function MailerExplorer() {
	const [filter, setFilter] = useState('all');
	const [query, setQuery] = useState('');
	const [selected, setSelected] = useState(null);
	const [copied, setCopied] = useState(false);

	useEffect(() => {
		if (!selected || typeof document === 'undefined') return undefined;
		const onKeyDown = (e) => {
			if (e.key === 'Escape') setSelected(null);
		};
		document.addEventListener('keydown', onKeyDown);
		return () => document.removeEventListener('keydown', onKeyDown);
	}, [selected]);

	const verifiedCount = MAILERS.filter((m) => m.testing?.kind === 'verified').length;
	const gatedCount = MAILERS.filter((m) => m.testing?.kind === 'gated').length;
	const pendingCount = MAILERS.filter((m) => m.testing?.kind === 'untested').length;

	const visible = useMemo(() => {
		const q = query.trim().toLowerCase();
		return MAILERS.filter((m) => {
			if (filter === 'tested' && m.testing?.kind !== 'verified') return false;
			if (filter === 'api' && m.category !== 'api') return false;
			if (filter === 'cloud' && m.category !== 'cloud') return false;
			if (filter === 'standard' && m.category !== 'standard') return false;
			if (filter === 'verifier' && !m.verifier) return false;
			if (filter === 'webhook' && !m.webhook) return false;
			if (!q) return true;
			return (
				m.name.toLowerCase().includes(q) ||
				m.vendor.toLowerCase().includes(q) ||
				m.summary.toLowerCase().includes(q) ||
				(m.testing?.note || '').toLowerCase().includes(q) ||
				(m.testing?.badge || '').toLowerCase().includes(q) ||
				m.slug.toLowerCase().includes(q)
			);
		}).sort((a, b) => (TESTING_SORT_ORDER[a.testing?.kind] ?? 3) - (TESTING_SORT_ORDER[b.testing?.kind] ?? 3));
	}, [filter, query]);

	const copyConstants = async (code) => {
		try {
			await navigator.clipboard.writeText(code);
			setCopied(true);
			setTimeout(() => setCopied(false), 1800);
		} catch {
			// Ignore clipboard failures in restricted previews.
		}
	};

	return (
		<section id="mailers" className="scroll-mt-20 py-14 sm:py-20 border-t border-zinc-200/80 dark:border-zinc-800/80 bg-zinc-50/70 dark:bg-zinc-950/40">
			<div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
				<div className="flex flex-col lg:flex-row lg:items-end justify-between gap-4 mb-8 sm:mb-10">
					<div className="flex flex-col gap-3 max-w-2xl">
						<span className="inline-flex self-start items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-violet-50 text-violet-700 border border-violet-200/80 dark:bg-violet-950/60 dark:text-violet-300 dark:border-violet-800/80">
							22 Native Transports · Zero Middleware
						</span>
						<h2 className="text-2xl sm:text-3xl font-bold tracking-tight text-zinc-950 dark:text-zinc-50">
							Every Major Provider Ready Out of the Box
						</h2>
						<p className="text-sm sm:text-base text-zinc-600 dark:text-zinc-400 leading-relaxed">
							Direct REST APIs, pure-PHP AWS SigV4 signing, direct OAuth 2.0, US/EU region routing, and automatic Bird Open Platform key detection. Click any mailer to inspect capabilities, step-by-step setup guide, direct console links, and constants.
						</p>
					</div>

					<div className="relative w-full lg:w-72 shrink-0">
						<Search className="w-4 h-4 text-zinc-400 absolute left-3 top-3 pointer-events-none" />
						<input
							id="mailer-explorer-search"
							name="mailer_search"
							type="search"
							value={query}
							onChange={(e) => setQuery(e.target.value)}
							aria-label="Filter 22 mailers"
							placeholder="Filter 22 mailers..."
							className="w-full rounded-xl border border-zinc-300 bg-white pl-9 pr-3 py-2 text-sm text-zinc-900 placeholder:text-zinc-400 focus:border-violet-500 focus:outline-none dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100"
						/>
					</div>
				</div>

				{/* Developer Testing Summary Bar */}
				<div className="mb-6 p-4 sm:p-5 rounded-2xl bg-white dark:bg-zinc-900 border border-zinc-200/90 dark:border-zinc-800 shadow-2xs flex flex-col lg:flex-row lg:items-center justify-between gap-4">
					<div className="flex items-start sm:items-center gap-3">
						<span className="w-10 h-10 rounded-xl bg-violet-50 text-violet-700 border border-violet-200/80 dark:bg-violet-950/60 dark:text-violet-300 dark:border-violet-800 flex items-center justify-center shrink-0">
							<FlaskConical className="w-5 h-5" />
						</span>
						<div>
							<h3 className="text-sm font-bold text-zinc-950 dark:text-zinc-50 m-0">
								Developer Real-World Testing Report
							</h3>
							<p className="text-xs text-zinc-500 dark:text-zinc-400 mt-0.5 mb-0">
								Summary of hands-on developer tests across all 22 mailers. Click any card for testing details.
							</p>
						</div>
					</div>
					<div className="flex flex-wrap items-center gap-2 text-xs font-semibold">
						<button
							type="button"
							onClick={() => setFilter('tested')}
							className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-emerald-50 text-emerald-700 border border-emerald-200/80 hover:bg-emerald-100/70 dark:bg-emerald-950/50 dark:text-emerald-300 dark:border-emerald-800/70 cursor-pointer"
						>
							<CheckCircle2 className="w-3.5 h-3.5" /> {verifiedCount} Tested &amp; Working
						</button>
						<span className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-amber-50 text-amber-800 border border-amber-200/80 dark:bg-amber-950/50 dark:text-amber-300 dark:border-amber-800/70">
							<AlertCircle className="w-3.5 h-3.5" /> {gatedCount} Account / Card / Domain Needed
						</span>
						{pendingCount > 0 && (
							<span className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-zinc-100 text-zinc-600 border border-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:border-zinc-700">
								<Clock className="w-3.5 h-3.5" /> {pendingCount} Not Tested Yet
							</span>
						)}
					</div>
				</div>

				<div className="flex flex-wrap gap-2 mb-8">
					{FILTERS.map((f) => {
						const active = filter === f.id;
						return (
							<button
								key={f.id}
								type="button"
								onClick={() => setFilter(f.id)}
								className={`px-3.5 py-2 rounded-xl text-xs font-semibold border transition-all cursor-pointer ${
									active
										? 'bg-gradient-to-r from-violet-600 to-fuchsia-600 text-white border-transparent shadow-xs'
										: 'bg-white text-zinc-600 border-zinc-200 hover:border-zinc-300 hover:text-zinc-900 dark:bg-zinc-900 dark:text-zinc-300 dark:border-zinc-800 dark:hover:border-zinc-700'
								}`}
							>
								{f.label}
							</button>
						);
					})}
				</div>

				<div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
					{visible.map((m) => (
						<button
							key={m.slug}
							type="button"
							onClick={() => {
								setSelected(m);
								setCopied(false);
							}}
							className="text-left group bg-white dark:bg-zinc-900 border border-zinc-200/90 dark:border-zinc-800 hover:border-violet-400 dark:hover:border-violet-600 rounded-2xl p-4 transition-all shadow-2xs hover:shadow-md cursor-pointer flex flex-col justify-between gap-3"
						>
							<div>
								<div className="flex items-start justify-between gap-3 mb-3">
									<div className="flex items-center gap-3 min-w-0">
										<MailerAvatar mailer={m} />
										<div className="min-w-0">
											<h3 className="text-sm font-bold text-zinc-950 dark:text-zinc-50 m-0 truncate group-hover:text-violet-700 dark:group-hover:text-violet-400">
												{m.name}
											</h3>
											<p className="text-xs text-zinc-500 dark:text-zinc-400 m-0 truncate">{m.vendor}</p>
										</div>
									</div>
								</div>
								<p className="text-xs text-zinc-600 dark:text-zinc-400 leading-relaxed m-0 line-clamp-3">
									{m.summary}
								</p>
							</div>

							<div className="flex flex-col gap-2.5 pt-2.5 border-t border-zinc-100 dark:border-zinc-800/80">
								{m.testing && (
									<div className="flex flex-col gap-1.5 items-start">
										<span
											className={`inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold border ${
												TEST_BADGE_STYLES[m.testing.kind] || TEST_BADGE_STYLES.untested
											}`}
										>
											{m.testing.kind === 'verified' ? (
												<CheckCircle2 className="w-3 h-3" />
											) : m.testing.kind === 'gated' ? (
												<AlertCircle className="w-3 h-3" />
											) : (
												<Clock className="w-3 h-3" />
											)}
											{m.testing.badge}
										</span>
										<p className="text-[11px] text-zinc-500 dark:text-zinc-400 m-0 leading-snug">
											{m.testing.note}
										</p>
									</div>
								)}
								<div className="flex flex-wrap gap-1.5">
									{MAILER_SETUP_GUIDES[m.slug] && (
										<span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-zinc-100 text-zinc-700 border border-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:border-zinc-700">
											<KeyRound className="w-3 h-3 text-violet-600 dark:text-violet-400" /> {MAILER_SETUP_GUIDES[m.slug].badge}
										</span>
									)}
									{m.verifier && (
										<span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-violet-50 text-violet-700 border border-violet-200/80 dark:bg-violet-950/50 dark:text-violet-300 dark:border-violet-800/70">
											<CheckCircle2 className="w-3 h-3" /> Auto-Verify
										</span>
									)}
									{m.webhook && (
										<span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-fuchsia-50 text-fuchsia-700 border border-fuchsia-200/80 dark:bg-fuchsia-950/50 dark:text-fuchsia-300 dark:border-fuchsia-800/70">
											<Webhook className="w-3 h-3" /> Webhook
										</span>
									)}
								</div>
							</div>
						</button>
					))}
				</div>

				{visible.length === 0 && (
					<div className="text-center py-12 text-sm text-zinc-500 dark:text-zinc-400 bg-white dark:bg-zinc-900 border border-dashed border-zinc-300 dark:border-zinc-700 rounded-2xl">
						No mailers match &ldquo;{query}&rdquo;. Clear the search filter to browse all 22 providers.
					</div>
				)}
			</div>

			{selected && (
				<div
					role="dialog"
					aria-modal="true"
					aria-label={selected.name}
					onClick={() => setSelected(null)}
					className="fixed inset-0 z-50 bg-zinc-950/75 backdrop-blur-xs flex items-center justify-center p-4"
				>
					<div
						onClick={(e) => e.stopPropagation()}
						className="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 rounded-3xl max-w-2xl w-full max-h-[90vh] flex flex-col shadow-2xl overflow-hidden"
					>
						<div className="px-6 py-4 border-b border-zinc-200 dark:border-zinc-800 flex items-center justify-between gap-3 bg-zinc-50/70 dark:bg-zinc-950/60 shrink-0">
							<div className="flex items-center gap-3 min-w-0">
								<MailerAvatar mailer={selected} />
								<div className="min-w-0">
									<h3 className="text-base font-bold text-zinc-950 dark:text-zinc-50 m-0 truncate">{selected.name}</h3>
									<p className="text-xs text-zinc-500 dark:text-zinc-400 m-0">{selected.vendor}</p>
								</div>
							</div>
							<button
								type="button"
								onClick={() => setSelected(null)}
								aria-label="Close mailer details"
								className="p-2.5 rounded-xl text-zinc-500 hover:bg-zinc-200/70 dark:hover:bg-zinc-800 bg-transparent border-0 cursor-pointer shrink-0"
							>
								<X className="w-5 h-5" />
							</button>
						</div>

						<div className="p-5 sm:p-6 flex flex-col gap-4 overflow-y-auto">
							<p className="text-sm text-zinc-700 dark:text-zinc-300 leading-relaxed">{selected.summary}</p>

							{selected.testing && (
								<div className="p-3.5 rounded-xl bg-zinc-50 dark:bg-zinc-950/60 border border-zinc-200/80 dark:border-zinc-800 flex items-start justify-between gap-3">
									<div>
										<div className="text-xs font-medium text-zinc-500 dark:text-zinc-400">Developer Testing Status</div>
										<div className="text-xs text-zinc-800 dark:text-zinc-200 mt-1">{selected.testing.note}</div>
									</div>
									<span
										className={`shrink-0 inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-semibold border ${
											TEST_BADGE_STYLES[selected.testing.kind] || TEST_BADGE_STYLES.untested
										}`}
									>
										{selected.testing.badge}
									</span>
								</div>
							)}

							<div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
								<div className="p-3 rounded-xl bg-zinc-50 dark:bg-zinc-950/60 border border-zinc-200/80 dark:border-zinc-800">
									<div className="text-zinc-500 dark:text-zinc-400 font-medium">Authentication</div>
									<div className="text-zinc-900 dark:text-zinc-100 font-semibold mt-0.5">{selected.auth}</div>
								</div>
								<div className="p-3 rounded-xl bg-zinc-50 dark:bg-zinc-950/60 border border-zinc-200/80 dark:border-zinc-800">
									<div className="text-zinc-500 dark:text-zinc-400 font-medium">Regions / Endpoints</div>
									<div className="text-zinc-900 dark:text-zinc-100 font-semibold mt-0.5">{selected.regions.join(', ')}</div>
								</div>
							</div>

							{MAILER_SETUP_GUIDES[selected.slug] && (() => {
								const guide = MAILER_SETUP_GUIDES[selected.slug];
								return (
									<div className="p-4 rounded-2xl bg-violet-50/70 dark:bg-violet-950/30 border border-violet-200/80 dark:border-violet-800/70 flex flex-col gap-2.5">
										<div className="flex flex-wrap items-center justify-between gap-2">
											<div className="flex items-center gap-2">
												<span className="w-7 h-7 rounded-lg bg-white dark:bg-zinc-900 border border-violet-200 dark:border-violet-800 flex items-center justify-center text-violet-700 dark:text-violet-300 shrink-0">
													<KeyRound className="w-4 h-4" />
												</span>
												<span className="text-xs font-bold text-violet-950 dark:text-violet-100">
													How to Get &amp; Connect {selected.name} Credentials
												</span>
											</div>
											<span className="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-white dark:bg-zinc-900 border border-violet-200 dark:border-violet-800 text-violet-700 dark:text-violet-300">
												{guide.badge}
											</span>
										</div>

										<div className="rounded-xl bg-white/90 dark:bg-zinc-900/90 border border-violet-200/80 dark:border-violet-800/70 px-3 py-2 text-[11px] text-zinc-700 dark:text-zinc-300 min-w-0">
											<span className="font-semibold text-violet-950 dark:text-violet-200">API Used:</span>{' '}
											<span className="font-mono break-all [overflow-wrap:anywhere]">{guide.api}</span>
										</div>

										<p className="text-xs text-zinc-700 dark:text-zinc-300 m-0">{guide.summary}</p>

										<ol className="pl-4 flex flex-col gap-1.5 text-xs text-zinc-700 dark:text-zinc-300 list-decimal">
											{guide.steps.map((step, idx) => (
												<li key={idx} className="leading-relaxed">
													{step}
												</li>
											))}
										</ol>

										{guide.tip && (
											<div className="flex items-start gap-2 rounded-lg bg-white/85 dark:bg-zinc-900/80 border border-violet-200/80 dark:border-violet-800/70 px-3 py-2 text-xs text-zinc-700 dark:text-zinc-300">
												<Info className="w-3.5 h-3.5 text-violet-700 dark:text-violet-300 shrink-0 mt-0.5" />
												<span>{guide.tip}</span>
											</div>
										)}

										{guide.links && guide.links.length > 0 && (
											<div className="flex flex-wrap items-center gap-2 pt-0.5">
												{guide.links.map((link) => (
													<a
														key={link.url}
														href={link.url}
														target="_blank"
														rel="noopener noreferrer"
														className="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-white dark:bg-zinc-900 border border-violet-200 dark:border-violet-800 text-xs font-semibold text-violet-700 dark:text-violet-300 hover:bg-violet-100/70 dark:hover:bg-violet-900/60 transition-colors no-underline"
													>
														<span>{link.label}</span>
														<ExternalLink className="w-3 h-3" />
													</a>
												))}
											</div>
										)}
									</div>
								);
							})()}

							<div>
								<div className="flex items-center justify-between mb-1.5">
									<span className="text-xs font-semibold text-zinc-600 dark:text-zinc-400">
										Optional wp-config.php Constants
									</span>
									<button
										type="button"
										onClick={() => copyConstants(selected.constants)}
										className="inline-flex items-center gap-1 text-xs font-semibold text-violet-700 dark:text-violet-400 hover:underline bg-transparent border-0 cursor-pointer p-0"
									>
										{copied ? <Check className="w-3.5 h-3.5" /> : <Copy className="w-3.5 h-3.5" />}
										{copied ? 'Copied' : 'Copy'}
									</button>
								</div>
								<pre className="text-xs bg-zinc-950 text-zinc-100 p-3.5 rounded-xl overflow-x-auto m-0 border border-zinc-800">
									{selected.constants}
								</pre>
							</div>
						</div>
					</div>
				</div>
			)}
		</section>
	);
}
