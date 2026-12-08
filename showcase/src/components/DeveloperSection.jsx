import React, { useState } from 'react';
import { Lock, Shield, Terminal, Copy, Check } from 'lucide-react';
import { DEV_TABS } from '../data/showcaseData';

export default function DeveloperSection() {
	const [tab, setTab] = useState('constants');
	const [copied, setCopied] = useState(false);

	const copyCode = async () => {
		try {
			await navigator.clipboard.writeText(DEV_TABS[tab].code);
			setCopied(true);
			setTimeout(() => setCopied(false), 1800);
		} catch {
			// Ignore clipboard failures in restricted previews.
		}
	};

	return (
		<section id="developer" className="scroll-mt-20 py-14 sm:py-20 border-t border-zinc-200/80 dark:border-zinc-800/80 bg-zinc-50/70 dark:bg-zinc-950/40">
			<div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
				<div className="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
					<div className="lg:col-span-5 flex flex-col gap-6">
						<div className="flex flex-col gap-3">
							<span className="inline-flex self-start items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-violet-50 text-violet-700 border border-violet-200/80 dark:bg-violet-950/60 dark:text-violet-300 dark:border-violet-800/80">
								Security &amp; Developer Ergonomics
							</span>
							<h2 className="text-2xl sm:text-3xl font-bold tracking-tight text-zinc-950 dark:text-zinc-50">
								Hardened Architecture &amp; Automation Interfaces
							</h2>
							<p className="text-sm sm:text-base text-zinc-600 dark:text-zinc-400 leading-relaxed">
								Built for production WordPress sites, Multisite networks, and CI-driven deployments—zero third-party tracking proxies, strict WordPress security hardening, and clean PHP 8.3–8.5 compatibility.
							</p>
						</div>

						<div className="flex flex-col gap-3">
							{[
								{
									icon: Lock,
									title: 'PHP Sodium Secretbox Encryption',
									desc: 'All API keys, OAuth secrets, SMTP passwords, and alert credentials are encrypted at rest and masked cleanly to the React UI.',
								},
								{
									icon: Shield,
									title: 'SSRF Guard, Nonces & Scoped Tailwind',
									desc: 'Webhook URLs reject loopback/link-local/metadata IPs, tracking tokens use HMAC-SHA256, and styles stay isolated inside #core-smtp-root.',
								},
								{
									icon: Terminal,
									title: 'WP-CLI, REST API & WP Abilities API',
									desc: 'Automate email testing, queue flushing, log exports, and health checks cleanly across scripts and AI agents.',
								},
							].map((item) => {
								const Icon = item.icon;
								return (
									<div
										key={item.title}
										className="p-4 rounded-2xl bg-white dark:bg-zinc-900 border border-zinc-200/80 dark:border-zinc-800 flex items-start gap-3.5"
									>
										<div className="w-9 h-9 rounded-xl bg-violet-50 text-violet-700 border border-violet-200/80 dark:bg-violet-950/60 dark:text-violet-300 dark:border-violet-800 flex items-center justify-center shrink-0">
											<Icon className="w-4 h-4" />
										</div>
										<div>
											<h3 className="text-sm font-bold text-zinc-950 dark:text-zinc-50 m-0">{item.title}</h3>
											<p className="text-xs text-zinc-600 dark:text-zinc-400 mt-1 mb-0 leading-relaxed">{item.desc}</p>
										</div>
									</div>
								);
							})}
						</div>
					</div>

					<div className="lg:col-span-7 bg-zinc-950 border border-zinc-800 rounded-3xl shadow-xl overflow-hidden text-zinc-100">
						<div className="px-4 py-3 border-b border-zinc-800 flex flex-wrap items-center justify-between gap-2 bg-zinc-900/80">
							<div className="flex flex-wrap gap-1">
								{Object.entries(DEV_TABS).map(([k, item]) => (
									<button
										key={k}
										type="button"
										onClick={() => {
											setTab(k);
											setCopied(false);
										}}
										className={`px-3 py-2 rounded-lg text-xs font-semibold border-0 cursor-pointer transition-colors ${
											tab === k
												? 'bg-violet-600 text-white'
												: 'bg-transparent text-zinc-400 hover:text-zinc-100 hover:bg-zinc-800'
										}`}
									>
										{item.label}
									</button>
								))}
							</div>
							<button
								type="button"
								onClick={copyCode}
								className="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-xs font-medium bg-zinc-800 text-zinc-200 hover:bg-zinc-700 border border-zinc-700 cursor-pointer"
							>
								{copied ? <Check className="w-3.5 h-3.5 text-emerald-400" /> : <Copy className="w-3.5 h-3.5" />}
								{copied ? 'Copied' : 'Copy'}
							</button>
						</div>
						<pre className="p-6 text-xs sm:text-sm font-mono leading-relaxed text-zinc-200 overflow-x-auto m-0 min-h-[300px]">
							{DEV_TABS[tab].code}
						</pre>
					</div>
				</div>
			</div>
		</section>
	);
}
