import React, { useEffect, useState } from 'react';
import { ChevronLeft, ChevronRight, CheckCircle2, Maximize2, X, LayoutGrid, ChevronDown } from 'lucide-react';
import { SCREENSHOT_TOUR } from '../data/showcaseData';

export default function AdminTour() {
	const [activeIdx, setActiveIdx] = useState(0);
	const [lightboxOpen, setLightboxOpen] = useState(false);
	const [deckOpen, setDeckOpen] = useState(false);

	useEffect(() => {
		if (!lightboxOpen || typeof document === 'undefined') return undefined;
		const onKeyDown = (e) => {
			if (e.key === 'Escape') setLightboxOpen(false);
		};
		document.addEventListener('keydown', onKeyDown);
		return () => document.removeEventListener('keydown', onKeyDown);
	}, [lightboxOpen]);

	const current = SCREENSHOT_TOUR[activeIdx];
	const prev = () => setActiveIdx((i) => (i - 1 + SCREENSHOT_TOUR.length) % SCREENSHOT_TOUR.length);
	const next = () => setActiveIdx((i) => (i + 1) % SCREENSHOT_TOUR.length);

	return (
		<section id="ui-tour" className="scroll-mt-20 py-14 sm:py-20 border-t border-zinc-200/80 dark:border-zinc-800/80">
			<div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
				<div className="flex flex-col md:flex-row md:items-end justify-between gap-4 mb-8 sm:mb-10">
					<div className="flex flex-col gap-3 max-w-2xl">
						<span className="inline-flex self-start items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-violet-50 text-violet-700 border border-violet-200/80 dark:bg-violet-950/60 dark:text-violet-300 dark:border-violet-800/80">
							Interactive Admin Workspace Tour
						</span>
						<h2 className="text-2xl sm:text-3xl font-bold tracking-tight text-zinc-950 dark:text-zinc-50">
							Crafted React 19 UI Inside WordPress
						</h2>
						<p className="text-sm sm:text-base text-zinc-600 dark:text-zinc-400 leading-relaxed">
							Explore every screen of Core SMTP—real captures from the live plugin workspace styled with scoped Tailwind CSS v4 and Dark Mode support.
						</p>
					</div>
					<div className="flex items-center gap-2 shrink-0">
						<button
							type="button"
							onClick={prev}
							aria-label="Previous screen"
							className="p-2.5 rounded-xl border border-zinc-200 bg-white text-zinc-700 hover:bg-zinc-50 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-200 dark:hover:bg-zinc-800 cursor-pointer transition-colors"
						>
							<ChevronLeft className="w-4 h-4" />
						</button>
						<span className="text-xs font-semibold tabular-nums text-zinc-500 dark:text-zinc-400 px-2 whitespace-nowrap">
							{activeIdx + 1} / {SCREENSHOT_TOUR.length}
						</span>
						<button
							type="button"
							onClick={next}
							aria-label="Next screen"
							className="p-2.5 rounded-xl border border-zinc-200 bg-white text-zinc-700 hover:bg-zinc-50 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-200 dark:hover:bg-zinc-800 cursor-pointer transition-colors"
						>
							<ChevronRight className="w-4 h-4" />
						</button>
					</div>
				</div>

				<div className="grid grid-cols-1 lg:grid-cols-12 gap-5 lg:gap-6 items-start">
					{/* Responsive Screen Deck Control & Expandable 9-Screen Jump Grid on Mobile/Tablet (Zero Horizontal Scroll) */}
					<div className="lg:hidden flex flex-col gap-3">
						<div className="flex items-center justify-between gap-2 p-2.5 rounded-2xl bg-white dark:bg-zinc-900 border border-zinc-200/90 dark:border-zinc-800 shadow-2xs">
							<button
								type="button"
								onClick={() => setDeckOpen((v) => !v)}
								aria-expanded={deckOpen}
								className="flex items-center gap-2.5 min-w-0 flex-1 text-left bg-transparent border-0 p-1 cursor-pointer"
							>
								<span className="w-8 h-8 rounded-xl bg-violet-600 text-white text-xs font-bold flex items-center justify-center shrink-0 tabular-nums shadow-2xs">
									{activeIdx + 1}
								</span>
								<div className="min-w-0 flex-1">
									<div className="text-xs font-bold text-zinc-950 dark:text-zinc-50 truncate">
										{current.title}
									</div>
									<div className="text-[11px] text-zinc-500 dark:text-zinc-400 truncate">
										{current.tag}
									</div>
								</div>
								<span className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-zinc-100 dark:bg-zinc-800 text-[11px] font-semibold text-zinc-700 dark:text-zinc-200 shrink-0 whitespace-nowrap">
									<LayoutGrid className="w-3.5 h-3.5 text-violet-600 dark:text-violet-400" />
									<span>{deckOpen ? 'Close' : 'All 9 Screens'}</span>
									<ChevronDown className={`w-3.5 h-3.5 transition-transform ${deckOpen ? 'rotate-180' : ''}`} />
								</span>
							</button>
						</div>

						{deckOpen && (
							<div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-2 p-3 rounded-2xl bg-white dark:bg-zinc-900 border border-violet-200 dark:border-violet-800/70 shadow-sm">
								{SCREENSHOT_TOUR.map((item, idx) => {
									const active = idx === activeIdx;
									return (
										<button
											key={item.id}
											type="button"
											onClick={() => {
												setActiveIdx(idx);
												setDeckOpen(false);
											}}
											className={`text-left p-2.5 rounded-xl border transition-all cursor-pointer flex items-start gap-2.5 ${
												active
													? 'bg-violet-50 border-violet-300 text-violet-950 dark:bg-violet-950/60 dark:border-violet-600 dark:text-violet-100'
													: 'bg-zinc-50/80 border-zinc-200/80 text-zinc-700 hover:bg-zinc-100/80 dark:bg-zinc-950/60 dark:border-zinc-800 dark:text-zinc-300'
											}`}
										>
											<span
												className={`w-6 h-6 rounded-lg text-[11px] font-bold flex items-center justify-center shrink-0 tabular-nums ${
													active
														? 'bg-violet-600 text-white'
														: 'bg-white dark:bg-zinc-800 text-zinc-500 dark:text-zinc-400 border border-zinc-200 dark:border-zinc-700'
												}`}
											>
												{idx + 1}
											</span>
											<div className="min-w-0">
												<div className="text-xs font-semibold leading-snug">{item.title}</div>
												<div className="text-[11px] text-zinc-500 dark:text-zinc-400 mt-0.5 truncate">{item.tag}</div>
											</div>
										</button>
									);
								})}
							</div>
						)}
					</div>

					{/* Desktop 9-screen vertical switcher */}
					<div className="hidden lg:flex lg:flex-col lg:col-span-4 gap-2">
						{SCREENSHOT_TOUR.map((item, idx) => {
							const active = idx === activeIdx;
							return (
								<button
									key={item.id}
									type="button"
									onClick={() => setActiveIdx(idx)}
									className={`w-full text-left px-4 py-3 rounded-2xl border transition-all cursor-pointer ${
										active
											? 'bg-violet-50/90 border-violet-200 text-violet-950 shadow-xs dark:bg-violet-950/50 dark:border-violet-700/80 dark:text-violet-100'
											: 'bg-white border-zinc-200/80 text-zinc-700 hover:border-zinc-300 hover:bg-zinc-50/80 dark:bg-zinc-900/70 dark:border-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-900'
									}`}
								>
									<div className="flex items-center justify-between gap-2">
										<span className="text-sm font-semibold">{item.title}</span>
										<span
											className={`text-[10px] font-semibold px-2 py-0.5 rounded-full ${
												active
													? 'bg-violet-600 text-white'
													: 'bg-zinc-100 text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400'
											}`}
										>
											{idx + 1}
										</span>
									</div>
									<p className="text-xs text-zinc-500 dark:text-zinc-400 mt-1">{item.tag}</p>
								</button>
							);
						})}
					</div>

					<div className="lg:col-span-8 bg-white dark:bg-zinc-900 border border-zinc-200/90 dark:border-zinc-800 rounded-3xl shadow-sm overflow-hidden">
						<div className="px-4 py-3 border-b border-zinc-200/80 dark:border-zinc-800 bg-zinc-50/80 dark:bg-zinc-950/60 flex items-center justify-between gap-2 min-w-0">
							<div className="flex items-center gap-2 min-w-0 flex-1">
								<span className="w-2.5 h-2.5 rounded-full bg-rose-400 shrink-0" />
								<span className="w-2.5 h-2.5 rounded-full bg-amber-400 shrink-0" />
								<span className="w-2.5 h-2.5 rounded-full bg-emerald-400 shrink-0" />
								<span className="ml-1.5 text-xs font-medium text-zinc-500 dark:text-zinc-400 truncate">
									wp-admin/admin.php?page=core-smtp · {current.tag}
								</span>
							</div>
							<button
								type="button"
								onClick={() => setLightboxOpen(true)}
								className="inline-flex items-center gap-1.5 text-xs font-medium px-3 py-1.5 rounded-lg border border-zinc-200 bg-white text-zinc-700 hover:bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200 cursor-pointer shrink-0 whitespace-nowrap"
							>
								<Maximize2 className="w-3.5 h-3.5" /> Zoom
							</button>
						</div>

						<div
							onClick={() => setLightboxOpen(true)}
							className="bg-zinc-100 dark:bg-zinc-950 cursor-zoom-in overflow-hidden border-b border-zinc-200/80 dark:border-zinc-800"
						>
							<img
								src={current.image}
								alt={current.title}
								width={1280}
								height={800}
								className="w-full h-auto block object-cover aspect-16/10"
							/>
						</div>

						{/* Mobile/Tablet Interactive Carousel Dots + Prev/Next Bar directly attached under image */}
						<div className="lg:hidden px-4 py-2.5 bg-zinc-50/70 dark:bg-zinc-950/50 border-b border-zinc-200/80 dark:border-zinc-800 flex items-center justify-between gap-2">
							<button
								type="button"
								onClick={prev}
								aria-label="Previous screenshot"
								className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 text-zinc-700 dark:text-zinc-200 cursor-pointer shrink-0"
							>
								<ChevronLeft className="w-3.5 h-3.5" /> Prev
							</button>

							<div className="flex items-center justify-center gap-1.5 flex-wrap" role="tablist" aria-label="Tour screens">
								{SCREENSHOT_TOUR.map((item, idx) => {
									const active = idx === activeIdx;
									return (
										<button
											key={item.id}
											type="button"
											onClick={() => setActiveIdx(idx)}
											aria-label={`View ${item.title}`}
											aria-selected={active}
											className={`h-2 rounded-full border-0 cursor-pointer transition-all p-0 ${
												active
													? 'w-6 bg-violet-600'
													: 'w-2 bg-zinc-300 hover:bg-zinc-400 dark:bg-zinc-700 dark:hover:bg-zinc-600'
											}`}
										/>
									);
								})}
							</div>

							<button
								type="button"
								onClick={next}
								aria-label="Next screenshot"
								className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 text-zinc-700 dark:text-zinc-200 cursor-pointer shrink-0"
							>
								Next <ChevronRight className="w-3.5 h-3.5" />
							</button>
						</div>

						<div className="p-5 sm:p-6 flex flex-col gap-4">
							<div className="flex flex-col gap-1.5">
								<h3 className="text-lg font-bold text-zinc-950 dark:text-zinc-50">{current.title}</h3>
								<p className="text-sm text-zinc-600 dark:text-zinc-400 leading-relaxed">{current.summary}</p>
							</div>
							<div className="flex flex-wrap gap-2">
								{current.highlights.map((h) => (
									<span
										key={h}
										className="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl text-xs font-medium bg-emerald-50 text-emerald-700 border border-emerald-200/80 dark:bg-emerald-950/50 dark:text-emerald-300 dark:border-emerald-800/70"
									>
										<CheckCircle2 className="w-3.5 h-3.5 shrink-0" /> {h}
									</span>
								))}
							</div>
						</div>
					</div>
				</div>
			</div>

			{lightboxOpen && (
				<div
					role="dialog"
					aria-modal="true"
					aria-label={current.title}
					onClick={() => setLightboxOpen(false)}
					className="fixed inset-0 z-50 bg-zinc-950/85 backdrop-blur-xs flex items-center justify-center p-4"
				>
					<div
						onClick={(e) => e.stopPropagation()}
						className="relative max-w-6xl w-full bg-white dark:bg-zinc-900 rounded-2xl overflow-hidden shadow-2xl border border-zinc-700"
					>
						<div className="px-4 py-3 border-b border-zinc-200 dark:border-zinc-800 flex items-center justify-between gap-3 min-w-0">
							<span className="text-sm font-semibold text-zinc-900 dark:text-zinc-100 truncate min-w-0">
								{current.title} — {current.tag}
							</span>
							<button
								type="button"
								onClick={() => setLightboxOpen(false)}
								aria-label="Close lightbox preview"
								className="p-2.5 rounded-xl text-zinc-500 hover:bg-zinc-100 dark:hover:bg-zinc-800 bg-transparent border-0 cursor-pointer shrink-0"
							>
								<X className="w-5 h-5" />
							</button>
						</div>
						<img src={current.image} alt={current.title} className="w-full h-auto max-h-[82vh] object-contain bg-zinc-950" />
					</div>
				</div>
			)}
		</section>
	);
}
