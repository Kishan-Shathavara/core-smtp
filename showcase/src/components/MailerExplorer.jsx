import React, { useMemo, useState } from 'react';
import { Search, CheckCircle2, Webhook, Server, Mail, X, Copy, Check } from 'lucide-react';
import { MAILERS } from '../data/showcaseData';

const FILTERS = [
	{ id: 'all', label: 'All 22 Mailers' },
	{ id: 'api', label: 'Transactional APIs' },
	{ id: 'cloud', label: 'OAuth2 & AWS SigV4' },
	{ id: 'verifier', label: 'Delivery Verifiers (14)' },
	{ id: 'webhook', label: 'Webhooks (12)' },
	{ id: 'standard', label: 'SMTP & Native' },
];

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

	const visible = useMemo(() => {
		const q = query.trim().toLowerCase();
		return MAILERS.filter((m) => {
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
				m.slug.toLowerCase().includes(q)
			);
		});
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
		<section id="mailers" className="py-20 border-t border-zinc-200/80 dark:border-zinc-800/80 bg-zinc-50/70 dark:bg-zinc-950/40">
			<div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
				<div className="flex flex-col lg:flex-row lg:items-end justify-between gap-4 mb-8">
					<div>
						<span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-violet-50 text-violet-700 border border-violet-200/80 dark:bg-violet-950/60 dark:text-violet-300 dark:border-violet-800/80 mb-3">
							22 Native Transports · Zero Middleware
						</span>
						<h2 className="text-3xl font-bold tracking-tight text-zinc-950 dark:text-zinc-50 m-0">
							Every Major Provider Ready Out of the Box
						</h2>
						<p className="text-zinc-600 dark:text-zinc-400 mt-2 mb-0 max-w-2xl">
							Direct REST APIs, pure-PHP AWS SigV4 signing, direct OAuth 2.0, US/EU region routing, and automatic Bird Open Platform key detection. Click any mailer to inspect capabilities and constants.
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

				<div className="flex flex-wrap gap-2 mb-8">
					{FILTERS.map((f) => {
						const active = filter === f.id;
						return (
							<button
								key={f.id}
								type="button"
								onClick={() => setFilter(f.id)}
								className={`px-3.5 py-1.5 rounded-xl text-xs font-semibold border transition-all cursor-pointer ${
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

							<div className="flex flex-wrap gap-1.5 pt-2 border-t border-zinc-100 dark:border-zinc-800/80">
								{m.verifier && (
									<span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200/80 dark:bg-emerald-950/50 dark:text-emerald-300 dark:border-emerald-800/70">
										<CheckCircle2 className="w-3 h-3" /> Auto-Verify
									</span>
								)}
								{m.webhook && (
									<span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-violet-50 text-violet-700 border border-violet-200/80 dark:bg-violet-950/50 dark:text-violet-300 dark:border-violet-800/70">
										<Webhook className="w-3 h-3" /> Webhook
									</span>
								)}
								{!m.verifier && !m.webhook && (
									<span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-zinc-100 text-zinc-600 border border-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:border-zinc-700">
										{m.regions[0]}
									</span>
								)}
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
					onClick={() => setSelected(null)}
					className="fixed inset-0 z-50 bg-zinc-950/75 backdrop-blur-xs flex items-center justify-center p-4"
				>
					<div
						onClick={(e) => e.stopPropagation()}
						className="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 rounded-3xl max-w-xl w-full shadow-2xl overflow-hidden"
					>
						<div className="px-6 py-4 border-b border-zinc-200 dark:border-zinc-800 flex items-center justify-between gap-3 bg-zinc-50/70 dark:bg-zinc-950/60">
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
								className="p-1.5 rounded-lg text-zinc-500 hover:bg-zinc-200/70 dark:hover:bg-zinc-800 bg-transparent border-0 cursor-pointer"
							>
								<X className="w-5 h-5" />
							</button>
						</div>

						<div className="p-6 space-y-4">
							<p className="text-sm text-zinc-700 dark:text-zinc-300 leading-relaxed m-0">{selected.summary}</p>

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
