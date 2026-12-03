import React, { useState } from 'react';
import { BarChart3 } from 'lucide-react';

export default function BarChart({ series = [] }) {
	const [hoverIdx, setHoverIdx] = useState(null);

	if (!series.length) {
		return (
			<div className="h-52 flex flex-col items-center justify-center gap-2 rounded-xl bg-zinc-50/80 border border-dashed border-zinc-200 text-sm text-zinc-500">
				<BarChart3 className="w-6 h-6 text-zinc-400" />
				<span>No email volume recorded in this period.</span>
			</div>
		);
	}

	const max = series.reduce(
		(acc, row) => Math.max(acc, (row.delivered || 0) + (row.sent || 0) + (row.unsent || 0)),
		1
	);

	const width = 760;
	const height = 212;
	const padBottom = 24;
	const plotH = height - padBottom - 12;
	const slot = width / series.length;
	const barW = Math.max(6, Math.min(22, slot - 4));
	const labelStep = Math.max(1, Math.floor(series.length / 7));
	const minTailGap = Math.max(2, Math.ceil(labelStep * 0.55));
	const hovered = hoverIdx !== null ? series[hoverIdx] : null;

	return (
		<div className="relative">
			<div className="flex flex-wrap items-center justify-between gap-3 mb-3 text-xs text-zinc-600">
				<div className="flex items-center gap-4">
					<span className="inline-flex items-center gap-1.5">
						<span className="w-2.5 h-2.5 rounded-xs bg-emerald-600 inline-block" /> Delivered
					</span>
					<span className="inline-flex items-center gap-1.5">
						<span className="w-2.5 h-2.5 rounded-xs bg-violet-600 inline-block" /> Sent
					</span>
					<span className="inline-flex items-center gap-1.5">
						<span className="w-2.5 h-2.5 rounded-xs bg-rose-500 inline-block" /> Failed
					</span>
				</div>
				{hovered && (
					<div className="font-medium text-zinc-800 tabular-nums bg-violet-50 border border-violet-200/70 px-2.5 py-1 rounded-lg">
						{hovered.date}: {hovered.delivered || 0} delivered · {hovered.sent || 0} sent · {hovered.unsent || 0} failed
					</div>
				)}
			</div>

			<svg viewBox={`0 0 ${width} ${height}`} className="w-full h-52 bg-zinc-50/70 rounded-xl border border-zinc-200/70">
				{[0.25, 0.5, 0.75, 1].map((pct) => {
					const y = 12 + plotH * (1 - pct);
					return (
						<line
							key={pct}
							x1="0"
							x2={width}
							y1={y}
							y2={y}
							stroke="#e4e4e7"
							strokeDasharray="3 3"
							className="core-smtp-chart-grid"
						/>
					);
				})}

				{series.map((row, idx) => {
					const delH = ((row.delivered || 0) / max) * plotH;
					const sntH = ((row.sent || 0) / max) * plotH;
					const badH = ((row.unsent || 0) / max) * plotH;
					const x = idx * slot + (slot - barW) / 2;
					const yDel = 12 + plotH - delH;
					const ySnt = yDel - sntH;
					const yBad = ySnt - badH;
					const isHover = hoverIdx === idx;

					const showLabel =
						idx === series.length - 1 ||
						(idx % labelStep === 0 && (series.length - 1 - idx) >= minTailGap);

					return (
						<g
							key={row.date}
							onMouseEnter={() => setHoverIdx(idx)}
							onMouseLeave={() => setHoverIdx(null)}
							className="cursor-pointer"
						>
							<rect
								x={idx * slot}
								y={0}
								width={slot}
								height={height}
								fill={isHover ? 'rgba(124,58,237,0.06)' : 'transparent'}
								className={isHover ? 'core-smtp-chart-hover-active' : undefined}
							/>
							{delH > 0 && <rect x={x} y={yDel} width={barW} height={delH} rx="3" fill="#059669" />}
							{sntH > 0 && <rect x={x} y={ySnt} width={barW} height={sntH} rx="3" fill="#7c3aed" />}
							{badH > 0 && <rect x={x} y={yBad} width={barW} height={badH} rx="3" fill="#e11d48" />}
							{showLabel && (
								<text
									x={x + barW / 2}
									y={height - 6}
									textAnchor="middle"
									fontSize="10"
									fill="#71717a"
									className="core-smtp-chart-axis"
								>
									{row.date.slice(5)}
								</text>
							)}
						</g>
					);
				})}
			</svg>
		</div>
	);
}
