import React, { useState } from 'react';
import { HelpCircle, ChevronDown, ChevronUp, ExternalLink, KeyRound, Info } from 'lucide-react';
import { MAILER_SETUP_GUIDES } from '../data/mailerSetupGuides';

export { MAILER_SETUP_GUIDES };

export default function MailerSetupGuide({ slug, title, compact = false }) {
	const guide = MAILER_SETUP_GUIDES[slug];
	const [open, setOpen] = useState(slug !== 'mail');

	if (!guide) {
		return null;
	}

	const displayName = title || slug;

	return (
		<div
			className={`rounded-xl border border-violet-200/80 bg-violet-50/70 transition-colors ${
				compact ? 'p-3.5' : 'p-4'
			}`}
		>
			<div className="flex items-center justify-between gap-3">
				<button
					type="button"
					onClick={() => setOpen((prev) => !prev)}
					aria-expanded={open}
					className="flex items-center gap-2.5 text-left flex-1 min-w-0 cursor-pointer bg-transparent border-0 p-0 focus:outline-none"
				>
					<span className="w-7 h-7 rounded-lg bg-white border border-violet-200 flex items-center justify-center shrink-0 text-violet-700">
						{slug === 'mail' ? <Info className="w-4 h-4" /> : <KeyRound className="w-4 h-4" />}
					</span>
					<div className="min-w-0 flex-1">
						<div className="flex flex-wrap items-center gap-2">
							<span className="text-xs font-semibold text-violet-950">
								How to get {displayName} credentials
							</span>
							<span className="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium bg-white border border-violet-200 text-violet-700">
								{guide.badge}
							</span>
						</div>
						{!open && (
							<p className="text-xs text-slate-600 m-0 mt-0.5 truncate">{guide.summary}</p>
						)}
					</div>
					<span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white border border-violet-200 text-xs font-medium text-violet-700 shadow-2xs shrink-0">
						<HelpCircle className="w-3.5 h-3.5 hidden sm:inline" />
						<span>{open ? 'Hide guide' : 'Show guide'}</span>
						{open ? <ChevronUp className="w-4 h-4" /> : <ChevronDown className="w-4 h-4" />}
					</span>
				</button>
			</div>

			{open && (
				<div className="mt-3 pt-3 border-t border-violet-200/70 flex flex-col gap-2.5">
					{guide.api && (
						<div className="rounded-lg bg-white/90 border border-violet-200/80 px-2.5 py-1.5 text-[11px] text-slate-700 min-w-0">
							<span className="font-semibold text-violet-900">API Used:</span>{' '}
							<span className="font-mono text-[11px] break-all [overflow-wrap:anywhere]">{guide.api}</span>
						</div>
					)}
					<p className="text-xs text-slate-700 m-0">{guide.summary}</p>
					<ol className="m-0 pl-4 flex flex-col gap-1.5 text-xs text-slate-700 list-decimal">
						{guide.steps.map((step, idx) => (
							<li key={idx} className="leading-relaxed">
								{step}
							</li>
						))}
					</ol>

					{guide.tip && (
						<div className="flex items-start gap-2 rounded-lg bg-white/80 border border-violet-200/80 px-3 py-2 text-xs text-slate-700">
							<Info className="w-3.5 h-3.5 text-violet-700 shrink-0 mt-0.5" />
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
									className="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-white border border-violet-200 text-xs font-medium text-violet-700 hover:bg-violet-100/70 transition-colors no-underline"
								>
									<span>{link.label}</span>
									<ExternalLink className="w-3 h-3" />
								</a>
							))}
						</div>
					)}
				</div>
			)}
		</div>
	);
}
