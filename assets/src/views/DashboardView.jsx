import React, { useEffect, useState, useCallback, useRef } from 'react';
import {
	Mail,
	CheckCircle2,
	AlertCircle,
	AlertTriangle,
	XCircle,
	Globe,
	Eye,
	RefreshCw,
	ArrowUpRight,
	Layers,
	Clock,
	Activity,
	Server,
	GripVertical,
	RotateCcw,
} from 'lucide-react';
import { apiRequest } from '../api';
import { Card, Button, StatCard, StatusBadge } from '../components/UI';
import { DashboardSkeleton } from '../components/Skeletons';
import BarChart from '../components/BarChart';
import MailerLogo from '../components/MailerLogo';

const LAYOUT_STORAGE_KEY = 'core_smtp_dashboard_layout_v1';

const DEFAULT_LAYOUT = [
	{ id: 'metrics', colSpan: 12, height: null },
	{ id: 'delivery_volume', colSpan: 8, height: null },
	{ id: 'domain_status', colSpan: 4, height: null },
	{ id: 'recent_activity', colSpan: 8, height: null },
	{ id: 'connections', colSpan: 4, height: null },
	{ id: 'queue_status', colSpan: 6, height: null },
	{ id: 'top_sources', colSpan: 6, height: null },
];

const COL_SPAN_CLASSES = {
	3: 'lg:col-span-3',
	4: 'lg:col-span-4',
	5: 'lg:col-span-5',
	6: 'lg:col-span-6',
	7: 'lg:col-span-7',
	8: 'lg:col-span-8',
	9: 'lg:col-span-9',
	10: 'lg:col-span-10',
	11: 'lg:col-span-11',
	12: 'lg:col-span-12',
};

function normalizeLayout(raw) {
	const map = new Map(DEFAULT_LAYOUT.map((d) => [d.id, d]));
	const seen = new Set();
	const out = [];
	if (Array.isArray(raw)) {
		for (const item of raw) {
			if (!item || typeof item.id !== 'string' || !map.has(item.id) || seen.has(item.id)) continue;
			const def = map.get(item.id);
			const colNum = Number(item.colSpan);
			const colSpan = Number.isFinite(colNum) ? Math.max(3, Math.min(12, Math.round(colNum))) : def.colSpan;
			const hNum = Number(item.height);
			const height = Number.isFinite(hNum) && hNum > 0 ? Math.max(180, Math.min(900, Math.round(hNum))) : null;
			out.push({ id: item.id, colSpan, height });
			seen.add(item.id);
		}
	}
	for (const def of DEFAULT_LAYOUT) {
		if (!seen.has(def.id)) out.push({ ...def });
	}
	return out;
}

function readLocalLayout() {
	if (typeof window === 'undefined') return null;
	try {
		const raw = window.localStorage.getItem(LAYOUT_STORAGE_KEY);
		return raw ? normalizeLayout(JSON.parse(raw)) : null;
	} catch {
		return null;
	}
}

function writeLocalLayout(layout) {
	if (typeof window === 'undefined') return;
	try {
		if (!layout) {
			window.localStorage.removeItem(LAYOUT_STORAGE_KEY);
		} else {
			window.localStorage.setItem(LAYOUT_STORAGE_KEY, JSON.stringify(layout));
		}
	} catch {
		// Ignore storage quota errors cleanly.
	}
}

function isDefaultLayout(layout) {
	return layout.every((w, idx) => {
		const d = DEFAULT_LAYOUT[idx];
		return d && w.id === d.id && w.colSpan === d.colSpan && (w.height || null) === (d.height || null);
	});
}

function ResizeCornerIcon() {
	return (
		<svg viewBox="0 0 16 16" className="w-3.5 h-3.5" fill="none" aria-hidden="true">
			<path d="M13 7L7 13M13 11L11 13" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" />
		</svg>
	);
}

export default function DashboardView({ onNavigate, onInspectLog, notify }) {
	const [days, setDays] = useState(30);
	const [data, setData] = useState(null);
	const [loading, setLoading] = useState(true);
	const [recheckLoading, setRecheckLoading] = useState(false);

	const [layout, setLayout] = useState(() => readLocalLayout() || normalizeLayout(DEFAULT_LAYOUT));
	const [dragState, setDragState] = useState(null); // { id, overId }
	const [resizeState, setResizeState] = useState(null); // { id, colSpan, height }
	const gridRef = useRef(null);
	const layoutRef = useRef(layout);
	layoutRef.current = layout;

	const persistLayout = useCallback(async (nextLayout) => {
		const clean = normalizeLayout(nextLayout);
		writeLocalLayout(clean);
		try {
			await apiRequest('/admin/dashboard/layout', {
				method: 'POST',
				body: { layout: clean },
			});
		} catch {
			// Local storage copy already preserves layout; skip noisy errors on rapid drags.
		}
	}, []);

	const load = useCallback(async (forceDns = false) => {
		setLoading(true);
		try {
			const suffix = forceDns ? '&refresh_dns=1' : '';
			const res = await apiRequest(`/admin/dashboard?days=${days}${suffix}`);
			setData(res);
			if (Array.isArray(res?.layout)) {
				const serverLayout = normalizeLayout(res.layout);
				const local = readLocalLayout();
				// Prefer non-default local cache if server was default, otherwise trust server layout.
				if (isDefaultLayout(serverLayout) && local && !isDefaultLayout(local)) {
					setLayout(local);
				} else {
					setLayout(serverLayout);
					writeLocalLayout(serverLayout);
				}
			}
		} catch (e) {
			notify(e.message, 'error');
		} finally {
			setLoading(false);
		}
	}, [days, notify]);

	useEffect(() => {
		load();
	}, [load]);

	const recheckDomain = async () => {
		if (recheckLoading) return;
		setRecheckLoading(true);
		try {
			const res = await apiRequest(`/admin/dashboard?days=${days}&refresh_dns=1`);
			setData(res);
			const st = res?.domain_status;
			if (st) {
				notify(
					st.status === 'pass'
						? `All DNS checks passed for ${st.domain}.`
						: `DNS issues detected for ${st.domain}.`,
					st.status === 'pass' ? 'success' : 'warning'
				);
			}
		} catch (e) {
			notify(e.message, 'error');
		} finally {
			setRecheckLoading(false);
		}
	};

	const resetLayout = async () => {
		const def = normalizeLayout(DEFAULT_LAYOUT);
		setLayout(def);
		writeLocalLayout(null);
		try {
			await apiRequest('/admin/dashboard/layout', {
				method: 'POST',
				body: { reset: true },
			});
			notify('Dashboard widget layout reset to default.', 'info');
		} catch (e) {
			notify(e.message, 'error');
		}
	};

	const moveWidget = useCallback((fromId, toId) => {
		if (!fromId || !toId || fromId === toId) return;
		const cur = layoutRef.current;
		const fromIdx = cur.findIndex((w) => w.id === fromId);
		const toIdx = cur.findIndex((w) => w.id === toId);
		if (fromIdx === -1 || toIdx === -1) return;
		const next = [...cur];
		const [moved] = next.splice(fromIdx, 1);
		next.splice(toIdx, 0, moved);
		setLayout(next);
		persistLayout(next);
	}, [persistLayout]);

	const startDrag = (widgetId, e) => {
		if (e.button !== undefined && e.button !== 0) return;
		e.preventDefault();
		let currentOver = null;
		setDragState({ id: widgetId, overId: null });

		const onMove = (ev) => {
			const els = typeof document !== 'undefined' ? document.elementsFromPoint(ev.clientX, ev.clientY) : [];
			const targetEl = els.find((el) => el.dataset && el.dataset.widgetId);
			const targetId = targetEl ? targetEl.dataset.widgetId : null;
			const nextOver = targetId && targetId !== widgetId ? targetId : null;
			if (nextOver !== currentOver) {
				currentOver = nextOver;
				setDragState({ id: widgetId, overId: nextOver });
			}
		};

		const onUp = () => {
			window.removeEventListener('pointermove', onMove);
			window.removeEventListener('pointerup', onUp);
			window.removeEventListener('pointercancel', onUp);
			setDragState(null);
			if (currentOver && currentOver !== widgetId) {
				moveWidget(widgetId, currentOver);
			}
		};

		window.addEventListener('pointermove', onMove);
		window.addEventListener('pointerup', onUp);
		window.addEventListener('pointercancel', onUp);
	};

	const handleDragKeyDown = (widgetId, e) => {
		const idx = layoutRef.current.findIndex((w) => w.id === widgetId);
		if (idx === -1) return;
		if (e.key === 'ArrowUp' || e.key === 'ArrowLeft') {
			e.preventDefault();
			if (idx > 0) moveWidget(widgetId, layoutRef.current[idx - 1].id);
		} else if (e.key === 'ArrowDown' || e.key === 'ArrowRight') {
			e.preventDefault();
			if (idx < layoutRef.current.length - 1) moveWidget(widgetId, layoutRef.current[idx + 1].id);
		}
	};

	const startResize = (widget, e) => {
		if (e.button !== undefined && e.button !== 0) return;
		e.preventDefault();
		const widgetEl = e.currentTarget.closest('[data-widget-id]');
		const gridWidth = gridRef.current?.getBoundingClientRect().width || 1100;
		const startHeight = widgetEl?.getBoundingClientRect().height || 260;
		const colUnit = Math.max(40, gridWidth / 12);
		const startX = e.clientX;
		const startY = e.clientY;
		const startCol = widget.colSpan;
		let latestLayout = layoutRef.current;

		setResizeState({ id: widget.id, colSpan: startCol, height: widget.height || Math.round(startHeight) });

		const onMove = (ev) => {
			const dx = ev.clientX - startX;
			const dy = ev.clientY - startY;
			const deltaCols = Math.round(dx / colUnit);
			const nextCol = Math.max(3, Math.min(12, startCol + deltaCols));
			const nextHeight =
				Math.abs(dy) > 6 || widget.height
					? Math.max(180, Math.min(900, Math.round((startHeight + dy) / 10) * 10))
					: null;

			latestLayout = layoutRef.current.map((item) =>
				item.id === widget.id ? { ...item, colSpan: nextCol, height: nextHeight } : item
			);
			setLayout(latestLayout);
			setResizeState({ id: widget.id, colSpan: nextCol, height: nextHeight });
		};

		const onUp = () => {
			window.removeEventListener('pointermove', onMove);
			window.removeEventListener('pointerup', onUp);
			window.removeEventListener('pointercancel', onUp);
			setResizeState(null);
			persistLayout(latestLayout);
		};

		window.addEventListener('pointermove', onMove);
		window.addEventListener('pointerup', onUp);
		window.addEventListener('pointercancel', onUp);
	};

	const resetWidgetHeight = (widgetId) => {
		const next = layoutRef.current.map((item) =>
			item.id === widgetId ? { ...item, height: null } : item
		);
		setLayout(next);
		persistLayout(next);
	};

	const handleResizeKeyDown = (widget, e) => {
		if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
		e.preventDefault();
		const delta = e.key === 'ArrowRight' ? 1 : -1;
		const nextCol = Math.max(3, Math.min(12, widget.colSpan + delta));
		const next = layoutRef.current.map((item) =>
			item.id === widget.id ? { ...item, colSpan: nextCol } : item
		);
		setLayout(next);
		persistLayout(next);
	};

	const totals = data?.totals || { total: 0, delivered: 0, sent: 0, unsent: 0, opened: 0 };
	const prev = data?.previous || { total: 0 };
	const sentTotal = (totals.delivered || 0) + (totals.sent || 0);
	const maxSrc = Math.max(1, ...((data?.sources || []).map((s) => Number(s.total) || 0)));
	const domainStatus = data?.domain_status || null;
	const domainChecks = Object.values(domainStatus?.checks || {});
	const layoutModified = !isDefaultLayout(layout);

	const renderDragHandle = (widget, label) => (
		<button
			type="button"
			data-widget-drag-handle={widget.id}
			onPointerDown={(e) => startDrag(widget.id, e)}
			onKeyDown={(e) => handleDragKeyDown(widget.id, e)}
			aria-label={`Drag to reorder ${label}`}
			title="Drag to reorder widget (or use Arrow keys)"
			className="p-1.5 -ml-2 rounded-lg text-zinc-400 hover:text-violet-600 hover:bg-violet-50 cursor-grab active:cursor-grabbing touch-none transition-colors shrink-0 border-0 bg-transparent"
		>
			<GripVertical className="w-4 h-4" />
		</button>
	);

	const renderWidget = (widget) => {
		const cardStyle = widget.height ? { height: `${widget.height}px` } : { height: '100%' };
		const scrollBody = widget.height ? 'overflow-y-auto' : '';

		switch (widget.id) {
			case 'metrics': {
				const kpiCols =
					widget.colSpan <= 4
						? 'grid-cols-1'
						: widget.colSpan <= 8
							? 'grid-cols-1 sm:grid-cols-2'
							: 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-4';
				return (
					<Card
						icon={Activity}
						title="Overview Metrics"
						subtitle="Delivery performance summary for the selected range"
						headerLeft={renderDragHandle(widget, 'Overview Metrics')}
						style={cardStyle}
						bodyClassName={`bg-zinc-50/50 ${scrollBody}`}
					>
						<div className={`grid ${kpiCols} gap-4`}>
							<StatCard
								label={`Total Emails (${days}d)`}
								value={totals.total}
								sub={`Previous period: ${prev.total || 0}`}
								tone="violet"
								icon={Mail}
							/>
							<StatCard
								label="Sent & Confirmed"
								value={sentTotal}
								sub={`${totals.delivered || 0} confirmed delivered`}
								tone="emerald"
								icon={CheckCircle2}
							/>
							<StatCard
								label="Failed Deliveries"
								value={totals.unsent}
								sub={totals.unsent > 0 ? 'Inspect Email Log for details' : 'Zero failures'}
								tone={totals.unsent > 0 ? 'red' : 'slate'}
								icon={AlertCircle}
							/>
							<StatCard
								label="Emails Opened"
								value={totals.opened}
								sub={`${totals.clicked || 0} link clicks tracked`}
								tone="amber"
								icon={Eye}
							/>
						</div>
					</Card>
				);
			}

			case 'delivery_volume':
				return (
					<Card
						icon={Activity}
						title={`Delivery Volume (${days} Days)`}
						subtitle="Hover bars for daily breakdown"
						headerLeft={renderDragHandle(widget, 'Delivery Volume')}
						style={cardStyle}
						bodyClassName={scrollBody}
					>
						<BarChart series={data?.series || []} />
					</Card>
				);

			case 'domain_status':
				return (
					<Card
						icon={Globe}
						title="Current Domain Status"
						subtitle={domainStatus?.domain ? `DNS health for ${domainStatus.domain}` : 'Active domain DNS health'}
						headerLeft={renderDragHandle(widget, 'Current Domain Status')}
						style={cardStyle}
						bodyClassName={scrollBody}
					>
						{domainStatus ? (
							<div className="space-y-3.5">
								<div
									className={`p-3.5 rounded-xl border space-y-2 ${
										domainStatus.status === 'pass'
											? 'bg-emerald-50/70 border-emerald-200'
											: domainStatus.error_count > 0
												? 'bg-rose-50/70 border-rose-200'
												: 'bg-amber-50/70 border-amber-200'
									}`}
								>
									<div className="flex items-center justify-between gap-2">
										<div className="flex items-center gap-1.5 min-w-0">
											<span className="text-[11px] font-semibold uppercase tracking-wider text-zinc-500">
												Domain
											</span>
											<span className="text-[10px] font-medium px-1.5 py-0.5 rounded-md bg-white/80 text-zinc-600 border border-zinc-200/80">
												{domainStatus.source === 'from_email' ? 'From Email' : 'Site Domain'}
											</span>
										</div>
										<span
											className={`text-xs font-semibold px-2.5 py-0.5 rounded-full shrink-0 border ${
												domainStatus.status === 'pass'
													? 'bg-emerald-100 text-emerald-800 border-emerald-200'
													: domainStatus.error_count > 0
														? 'bg-rose-100 text-rose-800 border-rose-200'
														: 'bg-amber-100 text-amber-800 border-amber-200'
											}`}
										>
											{domainStatus.status === 'pass' ? 'Pass' : 'Issue'}
										</span>
									</div>

									<div className="flex items-start gap-2 min-w-0">
										{domainStatus.status === 'pass' ? (
											<CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0 mt-0.5" />
										) : domainStatus.error_count > 0 ? (
											<XCircle className="w-4 h-4 text-rose-600 shrink-0 mt-0.5" />
										) : (
											<AlertTriangle className="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
										)}
										<div className="min-w-0">
											<div className="text-sm font-bold text-zinc-950 break-all">
												{domainStatus.domain || '—'}
											</div>
											<p className="text-xs text-zinc-600 mt-0.5 mb-0">
												{domainStatus.status === 'pass'
													? `All ${domainChecks.length || 4} DNS checks passed`
													: domainChecks.length > 0
														? `${domainStatus.passed_count || 0}/${domainChecks.length} passed • ${domainStatus.issue_count || 0} issue(s)`
														: domainStatus.message || 'DNS issue detected'}
											</p>
											{domainStatus.site_domain && domainStatus.site_domain !== domainStatus.domain && (
												<p className="text-[11px] text-zinc-500 mt-0.5 mb-0 truncate">
													WordPress site: {domainStatus.site_domain}
												</p>
											)}
										</div>
									</div>
								</div>

								{domainChecks.length > 0 ? (
									<div className="space-y-2">
										{domainChecks.map((chk) => {
											const isOk = chk.state === 'ok';
											const isErr = chk.state === 'error';
											const Icon = isOk ? CheckCircle2 : isErr ? XCircle : AlertTriangle;
											return (
												<div
													key={chk.title}
													className="flex items-center justify-between gap-2.5 px-3 py-2 rounded-xl border border-zinc-200/80 bg-zinc-50/60"
												>
													<div className="flex items-center gap-2 min-w-0">
														<Icon
															className={`w-3.5 h-3.5 shrink-0 ${
																isOk ? 'text-emerald-600' : isErr ? 'text-rose-600' : 'text-amber-600'
															}`}
														/>
														<div className="min-w-0">
															<div className="text-xs font-semibold text-zinc-900">{chk.title}</div>
															<div className="text-[11px] text-zinc-500 truncate" title={chk.message}>
																{chk.message}
															</div>
														</div>
													</div>
													<span
														className={`text-[11px] font-semibold px-2 py-0.5 rounded-full shrink-0 border ${
															isOk
																? 'bg-emerald-50 text-emerald-700 border-emerald-200'
																: isErr
																	? 'bg-rose-50 text-rose-700 border-rose-200'
																	: 'bg-amber-50 text-amber-700 border-amber-200'
														}`}
													>
														{isOk ? 'Pass' : 'Issue'}
													</span>
												</div>
											);
										})}
									</div>
								) : null}

								<div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5 pt-1">
									<Button
										variant="secondary"
										size="sm"
										className="w-full"
										onClick={recheckDomain}
										loading={recheckLoading}
									>
										{!recheckLoading && <RefreshCw className="w-3.5 h-3.5" />}
										Re-check DNS
									</Button>
									<Button
										variant="secondary"
										size="sm"
										className="w-full"
										onClick={() => onNavigate('tools', 'test')}
									>
										DNS Checker <ArrowUpRight className="w-3.5 h-3.5" />
									</Button>
								</div>
							</div>
						) : (
							<p className="text-sm text-zinc-500 m-0">Domain DNS check unavailable.</p>
						)}
					</Card>
				);

			case 'recent_activity':
				return (
					<Card
						icon={Mail}
						title="Recent Email Activity"
						headerLeft={renderDragHandle(widget, 'Recent Email Activity')}
						style={cardStyle}
						bodyClassName={scrollBody}
						action={
							<Button variant="ghost" size="sm" onClick={() => onNavigate('logs')}>
								View All Logs <ArrowUpRight className="w-3.5 h-3.5" />
							</Button>
						}
					>
						<div className="overflow-x-auto -mx-6 -my-2">
							<table className="w-full text-left border-collapse text-sm">
								<thead>
									<tr className="border-b border-zinc-200 text-xs uppercase text-zinc-500 bg-zinc-50/70">
										<th className="py-2.5 px-6 font-medium">Subject</th>
										<th className="py-2.5 px-3 font-medium">Recipient</th>
										<th className="py-2.5 px-3 font-medium">Status</th>
										<th className="py-2.5 px-6 font-medium">Sent</th>
									</tr>
								</thead>
								<tbody className="divide-y divide-zinc-100">
									{!(data?.recent_logs || []).length ? (
										<tr>
											<td colSpan={4} className="py-8 px-6 text-center text-zinc-500">
												No logged emails yet. Send a test email to see live telemetry.
											</td>
										</tr>
									) : (
										data.recent_logs.map((row) => (
											<tr
												key={row.id}
												onClick={() => onInspectLog(row.id)}
												className="hover:bg-zinc-50 cursor-pointer transition-colors"
											>
												<td className="py-3 px-6 font-medium text-zinc-900 max-w-xs truncate">
													{row.subject || '(No Subject)'}
												</td>
												<td className="py-3 px-3 text-zinc-600 max-w-[180px] truncate">
													{(row.to || []).join(', ') || '—'}
												</td>
												<td className="py-3 px-3">
													<StatusBadge
														status={row.status}
														label={row.status_label}
														title={Number(row.status) === 0 ? row.error_text || 'Mail sending failed' : undefined}
													/>
												</td>
												<td className="py-3 px-6 text-zinc-500 text-xs tabular-nums whitespace-nowrap">
													{row.date_formatted || row.date_sent}
												</td>
											</tr>
										))
									)}
								</tbody>
							</table>
						</div>
					</Card>
				);

			case 'connections':
				return (
					<Card
						icon={Server}
						title="Connections"
						headerLeft={renderDragHandle(widget, 'Connections')}
						style={cardStyle}
						bodyClassName={scrollBody}
						action={
							<Button variant="ghost" size="sm" onClick={() => onNavigate('settings', 'connections')}>
								Manage
							</Button>
						}
					>
						<div className="space-y-2.5">
							{(data?.connections || []).map((c) => (
								<div
									key={c.id}
									className="flex items-center justify-between gap-2.5 p-3 rounded-xl border border-zinc-200/80 bg-zinc-50/70"
								>
									<div className="flex items-center gap-2.5 min-w-0">
										<MailerLogo slug={c.mailer} size="sm" />
										<div className="min-w-0">
											<div className="flex items-center gap-1.5">
												<span className="text-sm font-medium text-zinc-900 truncate">{c.name}</span>
												{c.is_primary && (
													<span className="text-[10px] font-semibold uppercase px-1.5 py-0.5 rounded bg-violet-100 text-violet-800">
														Primary
													</span>
												)}
											</div>
											<p className="text-xs text-zinc-500 m-0 truncate">{c.title || c.mailer}</p>
										</div>
									</div>
									<span
										className={`text-xs font-medium px-2.5 py-0.5 rounded-full shrink-0 ${
											c.has_error
												? 'bg-rose-100 text-rose-700'
												: c.complete
													? 'bg-emerald-100 text-emerald-700'
													: 'bg-amber-100 text-amber-700'
										}`}
									>
										{c.has_error ? 'Error' : c.complete ? 'Ready' : 'Setup'}
									</span>
								</div>
							))}
						</div>
					</Card>
				);

			case 'queue_status':
				return (
					<Card
						icon={Clock}
						title="Queue Status"
						headerLeft={renderDragHandle(widget, 'Queue Status')}
						style={cardStyle}
						bodyClassName={scrollBody}
					>
						<div className="flex items-center justify-between gap-3">
							<div className="flex items-center gap-2.5">
								<div className="p-2 rounded-xl bg-violet-50 text-violet-700">
									<Clock className="w-4 h-4" />
								</div>
								<div>
									<p className="text-sm font-medium text-zinc-900 m-0">
										{data?.queue_enabled ? 'Async Queue Active' : 'Direct Synchronous Send'}
									</p>
									<p className="text-xs text-zinc-500 m-0">
										{data?.queue_pending || 0} email(s) pending
									</p>
								</div>
							</div>
							<Button variant="secondary" size="sm" onClick={() => onNavigate('tools', 'queue')}>
								Inspect
							</Button>
						</div>
					</Card>
				);

			case 'top_sources':
				return (
					<Card
						icon={Layers}
						title="Top Email Sources"
						headerLeft={renderDragHandle(widget, 'Top Email Sources')}
						style={cardStyle}
						bodyClassName={scrollBody}
					>
						{!(data?.sources || []).length ? (
							<p className="text-sm text-zinc-500 m-0">No source attribution data recorded yet.</p>
						) : (
							<div className="space-y-3">
								{data.sources.map((src) => {
									const pct = Math.round(((Number(src.total) || 0) / maxSrc) * 100);
									return (
										<div key={src.initiator_name} className="space-y-1">
											<div className="flex items-center justify-between text-xs">
												<span className="font-medium text-zinc-700 inline-flex items-center gap-1.5 truncate">
													<Layers className="w-3.5 h-3.5 text-zinc-400" />
													{src.initiator_name}
												</span>
												<span className="tabular-nums font-semibold text-zinc-900">{src.total}</span>
											</div>
											<div className="h-1.5 w-full bg-zinc-100 rounded-full overflow-hidden">
												<div className="h-full bg-violet-600 rounded-full" style={{ width: `${pct}%` }} />
											</div>
										</div>
									);
								})}
							</div>
						)}
					</Card>
				);

			default:
				return null;
		}
	};

	return (
		<div className="space-y-6">
			<div className="flex flex-wrap items-center justify-between gap-3">
				<div>
					<h1 className="text-xl font-semibold tracking-tight text-zinc-900 m-0">Email Overview</h1>
					<p className="text-sm text-zinc-500 mt-0.5 mb-0">
						Real-time delivery telemetry, connection health, and source attribution. Drag headers to reorder or drag corners to resize widgets.
					</p>
				</div>
				<div className="flex flex-wrap items-center gap-2">
					{layoutModified && (
						<Button variant="ghost" size="sm" onClick={resetLayout}>
							<RotateCcw className="w-3.5 h-3.5" />
							Reset Layout
						</Button>
					)}
					<select
						value={days}
						onChange={(e) => setDays(Number(e.target.value))}
						className="rounded-xl border border-zinc-300 bg-white px-3 py-1.5 text-sm text-zinc-700"
					>
						<option value={7}>Last 7 Days</option>
						<option value={14}>Last 14 Days</option>
						<option value={30}>Last 30 Days</option>
						<option value={90}>Last 90 Days</option>
					</select>
					<Button variant="secondary" size="sm" onClick={() => load(true)} loading={loading}>
						<RefreshCw className="w-3.5 h-3.5" />
						Refresh
					</Button>
				</div>
			</div>

			{loading && !data ? (
				<DashboardSkeleton />
			) : (
				<div ref={gridRef} className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-stretch">
					{layout.map((widget) => {
						const spanCls = COL_SPAN_CLASSES[widget.colSpan] || 'lg:col-span-4';
						const isDragging = dragState?.id === widget.id;
						const isDropTarget = dragState?.overId === widget.id;
						const isResizing = resizeState?.id === widget.id;

						return (
							<div
								key={widget.id}
								data-widget-id={widget.id}
								data-col-span={widget.colSpan}
								className={`${spanCls} relative group rounded-2xl transition-all ${
									isDragging ? 'opacity-65 scale-[0.99] ring-2 ring-violet-500 z-10' : ''
								} ${
									isDropTarget ? 'ring-2 ring-dashed ring-violet-500 bg-violet-50/20' : ''
								} ${
									isResizing ? 'ring-2 ring-violet-500 z-20 select-none' : ''
								}`}
							>
								{renderWidget(widget)}

								{isResizing && (
									<div className="absolute bottom-8 right-2 z-30 px-2.5 py-1 rounded-full bg-zinc-950 text-white text-[11px] font-medium shadow-md pointer-events-none">
										{resizeState.colSpan}/12 cols{resizeState.height ? ` • ${resizeState.height}px` : ''}
									</div>
								)}

								<button
									type="button"
									data-widget-resize-handle={widget.id}
									onPointerDown={(e) => startResize(widget, e)}
									onDoubleClick={() => resetWidgetHeight(widget.id)}
									onKeyDown={(e) => handleResizeKeyDown(widget, e)}
									aria-label={`Resize ${widget.id} widget`}
									title="Drag corner to resize width & height (double-click to reset height)"
									className="absolute bottom-1.5 right-1.5 z-20 p-1 rounded-lg text-zinc-400 hover:text-violet-600 hover:bg-violet-50/90 opacity-50 group-hover:opacity-100 cursor-nwse-resize touch-none transition-opacity border-0 bg-transparent"
								>
									<ResizeCornerIcon />
								</button>
							</div>
						);
					})}
				</div>
			)}
		</div>
	);
}
