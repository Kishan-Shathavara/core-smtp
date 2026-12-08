import React, { useState } from 'react';
import { ChevronLeft, ChevronRight, CheckCircle2, Maximize2, X } from 'lucide-react';
import { SCREENSHOT_TOUR } from '../data/showcaseData';

export default function AdminTour() {
	const [activeIdx, setActiveIdx] = useState(0);
	const [lightboxOpen, setLightboxOpen] = useState(false);

	const current = SCREENSHOT_TOUR[activeIdx];
	const prev = () => setActiveIdx((i) => (i - 1 + SCREENSHOT_TOUR.length) % SCREENSHOT_TOUR.length);
	const next = () => setActiveIdx((i) => (i + 1) % SCREENSHOT_TOUR.length);

	return (
		<section id="ui-tour" className="py-20 border-t border-zinc-200/80 dark:border-zinc-800/80">
			<div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
				<div className="flex flex-col md:flex-row md:items-end justify-between gap-4 mb-10">
					<div>
						<span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-violet-50 text-violet-700 border border-violet-200/80 dark:bg-violet-950/60 dark:text-violet-300 dark:border-violet-800/80 mb-3">
							Interactive Admin Workspace Tour
						</span>
						<h2 className="text-3xl font-bold tracking-tight text-zinc-950 dark:text-zinc-50 m-0">
							Crafted React 19 UI Inside WordPress
						</h2>
						<p className="text-zinc-600 dark:text-zinc-400 mt-2 mb-0 max-w-2xl">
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
						<span className="text-xs font-semibold tabular-nums text-zinc-500 dark:text-zinc-400 px-2">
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

				<div className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
					<div className="lg:col-span-4 space-y-2">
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
									<p className="text-xs text-zinc-500 dark:text-zinc-400 mt-1 mb-0">{item.tag}</p>
								</button>
							);
						})}
					</div>

					<div className="lg:col-span-8 bg-white dark:bg-zinc-900 border border-zinc-200/90 dark:border-zinc-800 rounded-3xl shadow-sm overflow-hidden">
						<div className="px-4 py-3 border-b border-zinc-200/80 dark:border-zinc-800 bg-zinc-50/80 dark:bg-zinc-950/60 flex items-center justify-between gap-3">
							<div className="flex items-center gap-2">
								<span className="w-2.5 h-2.5 rounded-full bg-rose-400" />
								<span className="w-2.5 h-2.5 rounded-full bg-amber-400" />
								<span className="w-2.5 h-2.5 rounded-full bg-emerald-400" />
								<span className="ml-2 text-xs font-medium text-zinc-500 dark:text-zinc-400 truncate">
									wp-admin/admin.php?page=core-smtp · {current.tag}
								</span>
							</div>
							<button
								type="button"
								onClick={() => setLightboxOpen(true)}
								className="inline-flex items-center gap-1.5 text-xs font-medium px-2.5 py-1 rounded-lg border border-zinc-200 bg-white text-zinc-700 hover:bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200 cursor-pointer"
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

						<div className="p-6 space-y-4">
							<div>
								<h3 className="text-lg font-bold text-zinc-950 dark:text-zinc-50 m-0">{current.title}</h3>
								<p className="text-sm text-zinc-600 dark:text-zinc-400 mt-1.5 mb-0">{current.summary}</p>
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
					onClick={() => setLightboxOpen(false)}
					className="fixed inset-0 z-50 bg-zinc-950/85 backdrop-blur-xs flex items-center justify-center p-4"
				>
					<div
						onClick={(e) => e.stopPropagation()}
						className="relative max-w-6xl w-full bg-white dark:bg-zinc-900 rounded-2xl overflow-hidden shadow-2xl border border-zinc-700"
					>
						<div className="px-4 py-3 border-b border-zinc-200 dark:border-zinc-800 flex items-center justify-between">
							<span className="text-sm font-semibold text-zinc-900 dark:text-zinc-100">
								{current.title} — {current.tag}
							</span>
							<button
								type="button"
								onClick={() => setLightboxOpen(false)}
								aria-label="Close lightbox preview"
								className="p-1.5 rounded-lg text-zinc-500 hover:bg-zinc-100 dark:hover:bg-zinc-800 bg-transparent border-0 cursor-pointer"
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
