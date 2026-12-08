import React, { useEffect, useState, useCallback, useRef } from 'react';
import {
	Search,
	Trash2,
	RotateCw,
	RefreshCw,
	X,
	Printer,
	Download,
	Paperclip,
	Eye,
	MousePointerClick,
	ChevronLeft,
	ChevronRight,
} from 'lucide-react';
import { apiRequest, notifyLogsUpdated, subscribeLogsUpdated } from '../api';
import { Card, Button, StatusBadge, ConfirmModal, Checkbox } from '../components/UI';
import { LogsSkeleton, LogDetailSkeleton } from '../components/Skeletons';
import MailerLogo from '../components/MailerLogo';

const STATUS_TABS = [
	{ value: '', label: 'All' },
	{ value: '3', label: 'Delivered' },
	{ value: '1', label: 'Sent' },
	{ value: '2', label: 'Awaiting' },
	{ value: '0', label: 'Failed' },
	{ value: '4', label: 'Blocked' },
];

export default function LogsView({ inspectLogId, setInspectLogId, notify }) {
	const [status, setStatus] = useState('');
	const [search, setSearch] = useState('');
	const [dateFrom, setDateFrom] = useState('');
	const [dateTo, setDateTo] = useState('');
	const [page, setPage] = useState(1);
	const [data, setData] = useState({ items: [], total: 0, total_pages: 1 });
	const [loading, setLoading] = useState(true);
	const [refreshing, setRefreshing] = useState(false);
	const [autoRefresh, setAutoRefresh] = useState(true);
	const [lastUpdated, setLastUpdated] = useState(null);
	const [selected, setSelected] = useState([]);
	const [detail, setDetail] = useState(null);
	const [detailLoading, setDetailLoading] = useState(false);
	const [confirmAction, setConfirmAction] = useState(null);
	const [resendCustomOpen, setResendCustomOpen] = useState(false);
	const [resendCustomTo, setResendCustomTo] = useState('');
	const [resendSending, setResendSending] = useState(false);
	const [recheckingId, setRecheckingId] = useState(null);
	const inFlightRef = useRef(false);

	const loadLogs = useCallback(
		async ({ silent = false, manual = false } = {}) => {
			if (inFlightRef.current && silent && !manual) return;
			inFlightRef.current = true;
			if (!silent) {
				setLoading(true);
			}
			if (manual) {
				setRefreshing(true);
			}
			try {
				const qs = new URLSearchParams({
					page: String(page),
					per_page: '20',
					status,
					search,
					date_from: dateFrom,
					date_to: dateTo,
					...(manual ? { refresh_status: '1' } : {}),
				});
				const res = await apiRequest(`/admin/logs?${qs.toString()}`);
				setData(res);
				setLastUpdated(new Date());
				const visibleIds = new Set((res.items || []).map((i) => i.id));
				setSelected((prev) => (silent ? prev.filter((id) => visibleIds.has(id)) : []));
				if (manual && Number(inspectLogId) > 0) {
					apiRequest(`/admin/logs/${inspectLogId}`)
						.then((d) => setDetail(d))
						.catch(() => {});
				}
			} catch (e) {
				if (!silent || manual) {
					notify(e.message, 'error');
				}
			} finally {
				inFlightRef.current = false;
				if (!silent) setLoading(false);
				if (manual) setRefreshing(false);
			}
		},
		[page, status, search, dateFrom, dateTo, inspectLogId, notify]
	);

	useEffect(() => {
		loadLogs({ silent: false });
	}, [loadLogs]);

	useEffect(() => {
		if (!autoRefresh) return undefined;
		const tick = () => {
			if (typeof document !== 'undefined' && document.visibilityState === 'hidden') return;
			loadLogs({ silent: true });
		};
		const timer = setInterval(tick, 5000);
		return () => clearInterval(timer);
	}, [autoRefresh, loadLogs]);

	useEffect(() => {
		const onSync = () => loadLogs({ silent: true });
		const onVisible = () => {
			if (typeof document === 'undefined' || document.visibilityState !== 'hidden') {
				loadLogs({ silent: true });
			}
		};
		const unsub = subscribeLogsUpdated(onSync);
		if (typeof document !== 'undefined') {
			document.addEventListener('visibilitychange', onVisible);
		}
		if (typeof window !== 'undefined') {
			window.addEventListener('focus', onSync);
		}
		return () => {
			unsub();
			if (typeof document !== 'undefined') {
				document.removeEventListener('visibilitychange', onVisible);
			}
			if (typeof window !== 'undefined') {
				window.removeEventListener('focus', onSync);
			}
		};
	}, [loadLogs]);

	useEffect(() => {
		if (!inspectLogId) {
			setDetail(null);
			return;
		}
		let cancelled = false;
		setDetailLoading(true);
		apiRequest(`/admin/logs/${inspectLogId}`)
			.then((res) => {
				if (!cancelled) {
					setDetail(res);
					setResendCustomOpen(false);
					setResendCustomTo((res.people?.to || []).join(', '));
				}
			})
			.catch((e) => notify(e.message, 'error'))
			.finally(() => {
				if (!cancelled) setDetailLoading(false);
			});
		return () => {
			cancelled = true;
		};
	}, [inspectLogId, notify]);

	const toggleSelectAll = (checked) => {
		setSelected(checked ? (data.items || []).map((i) => i.id) : []);
	};

	const toggleRow = (id) => {
		setSelected((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));
	};

	const runBulk = async (action) => {
		setConfirmAction(null);
		try {
			await apiRequest('/admin/logs/bulk', {
				method: 'POST',
				body: { action, ids: selected },
			});
			notify(
				action === 'resend' ? 'Selected emails queued/resent.' : 'Email logs deleted.',
				'success'
			);
			await loadLogs({ silent: true });
			notifyLogsUpdated();
		} catch (e) {
			notify(e.message, 'error');
		}
	};

	const resendSingle = async (id, overrideTo = null) => {
		setResendSending(true);
		try {
			const payload = overrideTo ? { to: overrideTo } : {};
			const res = await apiRequest(`/admin/logs/${id}/resend`, { method: 'POST', body: payload });
			notify(res.ok ? 'Email resent successfully.' : (res.message || 'Failed to resend email.'), res.ok ? 'success' : 'error');
			if (res.ok && overrideTo) {
				setResendCustomOpen(false);
			}
			await loadLogs({ silent: true });
			notifyLogsUpdated();
		} catch (e) {
			notify(e.message, 'error');
		} finally {
			setResendSending(false);
		}
	};

	const recheckSingle = async (id) => {
		setRecheckingId(id);
		try {
			const res = await apiRequest(`/admin/logs/${id}/recheck`, { method: 'POST' });
			if (Number(inspectLogId) === Number(id)) {
				setDetail(res);
			}
			loadLogs({ silent: true });
			const eng = [Number(res.opens) > 0 ? `${res.opens} open` : '', Number(res.clicks) > 0 ? `${res.clicks} click` : '']
				.filter(Boolean)
				.join(', ');
			notify(`Status: ${res.status_label}${eng ? ` (${eng})` : ''}`, res.status === 3 ? 'success' : 'info');
		} catch (e) {
			notify(e.message, 'error');
		} finally {
			setRecheckingId(null);
		}
	};

	const deleteSingle = async (id) => {
		setConfirmAction(null);
		try {
			await apiRequest(`/admin/logs/${id}`, { method: 'DELETE' });
			if (inspectLogId === id) setInspectLogId(null);
			notify('Log entry deleted.', 'success');
			await loadLogs({ silent: true });
			notifyLogsUpdated();
		} catch (e) {
			notify(e.message, 'error');
		}
	};

	return (
		<div className="space-y-5">
			<div className="flex flex-wrap items-center justify-between gap-3">
				<div>
					<h1 className="text-xl font-bold text-slate-900 m-0">Email Log</h1>
					<p className="text-sm text-slate-500 mt-0.5 mb-0">
						Inspect headers, bodies, attachments, opens, clicks, and resend failed messages.
					</p>
				</div>
				<div className="flex flex-wrap items-center gap-2">
					<button
						type="button"
						onClick={() => setAutoRefresh((v) => !v)}
						title="Automatically check for new or updated email logs every 5 seconds"
						className={`inline-flex items-center gap-1.5 rounded-xl border px-3 py-1.5 text-xs font-medium cursor-pointer transition-colors ${
							autoRefresh
								? 'bg-emerald-50 border-emerald-200 text-emerald-700 hover:bg-emerald-100/70'
								: 'bg-zinc-100 border-zinc-200 text-zinc-600 hover:bg-zinc-200/70'
						}`}
					>
						<span className={`w-2 h-2 rounded-full ${autoRefresh ? 'bg-emerald-500 animate-pulse' : 'bg-zinc-400'}`} />
						{autoRefresh ? 'Live Auto-Sync' : 'Auto-Sync Off'}
					</button>
					{lastUpdated && (
						<span className="text-xs text-slate-400 tabular-nums hidden sm:inline">
							Updated {lastUpdated.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' })}
						</span>
					)}
					<Button
						variant="secondary"
						size="sm"
						disabled={refreshing}
						onClick={() => loadLogs({ silent: true, manual: true })}
					>
						<RefreshCw className={`w-3.5 h-3.5 ${refreshing ? 'animate-spin' : ''}`} />
						Refresh
					</Button>
					<Button
						variant="danger"
						size="sm"
						disabled={!data.total}
						onClick={() =>
							setConfirmAction({
								title: 'Delete All Email Logs?',
								message: 'This permanently deletes every email log entry, stored attachment, and tracking event.',
								onConfirm: () => runBulk('delete_all'),
							})
						}
					>
						<Trash2 className="w-3.5 h-3.5" />
						Delete All
					</Button>
				</div>
			</div>

			<Card>
				<div className="flex flex-wrap items-center justify-between gap-4 pb-4 border-b border-zinc-100">
					<div className="flex flex-wrap items-center gap-1 bg-zinc-100 border border-zinc-200/80 p-1 rounded-xl">
						{STATUS_TABS.map((t) => (
							<button
								key={t.value}
								type="button"
								onClick={() => {
									setStatus(t.value);
									setPage(1);
								}}
								className={`px-3 py-1.5 text-xs font-medium rounded-lg border-0 cursor-pointer transition-all ${
									status === t.value ? 'bg-violet-600 text-white shadow-xs' : 'bg-transparent text-zinc-600 hover:text-zinc-900 hover:bg-white/60'
								}`}
							>
								{t.label}
							</button>
						))}
					</div>

					<form
						onSubmit={(e) => {
							e.preventDefault();
							setPage(1);
							loadLogs();
						}}
						className="flex flex-wrap items-center gap-2"
					>
						<input
							type="date"
							value={dateFrom}
							onChange={(e) => setDateFrom(e.target.value)}
							className="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs"
						/>
						<input
							type="date"
							value={dateTo}
							onChange={(e) => setDateTo(e.target.value)}
							className="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs"
						/>
						<div className="relative">
							<Search className="w-4 h-4 text-slate-400 absolute left-2.5 top-2.5 pointer-events-none" />
							<input
								type="search"
								value={search}
								onChange={(e) => setSearch(e.target.value)}
								placeholder="Search subject, email, source..."
								className="rounded-lg border border-slate-300 pl-8 pr-3 py-1.5 text-sm w-56"
							/>
						</div>
						<Button type="submit" variant="secondary" size="sm">Filter</Button>
					</form>
				</div>

				{selected.length > 0 && (
					<div className="mt-4 px-4 py-2.5 bg-violet-50 border border-violet-200 rounded-xl flex flex-wrap items-center justify-between gap-2">
						<span className="text-sm font-medium text-violet-900">{selected.length} email(s) selected</span>
						<div className="flex items-center gap-2">
							<Button size="sm" variant="secondary" onClick={() => runBulk('resend')}>
								<RotateCw className="w-3.5 h-3.5" /> Resend Selected
							</Button>
							<Button
								size="sm"
								variant="danger"
								onClick={() =>
									setConfirmAction({
										title: 'Delete Selected Logs?',
										message: `Delete ${selected.length} selected log record(s)?`,
										onConfirm: () => runBulk('delete'),
									})
								}
							>
								<Trash2 className="w-3.5 h-3.5" /> Delete Selected
							</Button>
						</div>
					</div>
				)}

				{data.tracking && !data.tracking.open && !data.tracking.click && (
					<div className="mt-4 px-3.5 py-2.5 rounded-xl border border-zinc-200 bg-zinc-50 text-xs text-zinc-700 flex items-center gap-2">
						<Eye className="w-4 h-4 text-zinc-500 shrink-0" />
						<span>
							Open &amp; Click tracking are currently disabled. Enable them under <strong>Settings → Logging &amp; Webhooks</strong> to track engagement on future HTML emails.
						</span>
					</div>
				)}

				<div className="overflow-x-auto -mx-6 mt-4">
					{loading ? (
						<LogsSkeleton />
					) : (
						<table className="w-full text-left border-collapse text-sm">
							<thead>
								<tr className="border-b border-slate-200 text-xs uppercase text-slate-500 bg-slate-50/70">
									<th className="py-2.5 pl-5 pr-2 w-10">
										<Checkbox
											size="sm"
											ariaLabel="Select all email logs"
											checked={data.items.length > 0 && selected.length === data.items.length}
											indeterminate={selected.length > 0 && selected.length < data.items.length}
											onChange={toggleSelectAll}
										/>
									</th>
									<th className="py-2.5 px-3 font-medium">Status</th>
									<th className="py-2.5 px-3 font-medium">Subject</th>
									<th className="py-2.5 px-3 font-medium">To</th>
									<th className="py-2.5 px-3 font-medium">Mailer</th>
									<th className="py-2.5 px-3 font-medium">Source</th>
									<th
										className="py-2.5 px-3 font-medium"
										title="Open count (eye icon) and link click count (cursor icon)"
									>
										Tracking
									</th>
									<th className="py-2.5 pr-5 pl-3 font-medium">Date</th>
								</tr>
							</thead>
							<tbody className="divide-y divide-slate-100">
								{!data.items.length ? (
									<tr>
										<td colSpan={8} className="py-10 px-5 text-center text-slate-500">
											No email logs match your current filters.
										</td>
									</tr>
								) : (
									data.items.map((row) => (
										<tr key={row.id} className="hover:bg-slate-50 transition-colors">
											<td className="py-3 pl-5 pr-2">
												<Checkbox
													size="sm"
													ariaLabel={`Select log #${row.id}`}
													checked={selected.includes(row.id)}
													onChange={() => toggleRow(row.id)}
												/>
											</td>
											<td className="py-3 px-3">
												<div className="inline-flex items-center gap-1.5">
													<StatusBadge
														status={row.status}
														label={row.status_label}
														title={Number(row.status) === 0 ? row.error_text || 'Mail sending failed' : undefined}
													/>
													{Number(row.status) === 2 && (
														<button
															type="button"
															onClick={() => recheckSingle(row.id)}
															disabled={recheckingId === row.id}
															title="Check delivery status with provider now"
															aria-label={`Check delivery status for log #${row.id}`}
															className="p-1 rounded-md text-amber-700 hover:bg-amber-100/80 bg-transparent border-0 cursor-pointer disabled:opacity-50"
														>
															<RefreshCw className={`w-3.5 h-3.5 ${recheckingId === row.id ? 'animate-spin' : ''}`} />
														</button>
													)}
												</div>
											</td>
											<td className="py-3 px-3">
												<button
													type="button"
													onClick={() => setInspectLogId(row.id)}
													className="font-medium text-zinc-900 hover:text-violet-700 text-left bg-transparent border-0 p-0 cursor-pointer"
												>
													{row.subject || '(No Subject)'}
												</button>
											</td>
											<td className="py-3 px-3 text-slate-600 max-w-[180px] truncate">
												{(row.to || []).join(', ') || '—'}
											</td>
											<td className="py-3 px-3 text-slate-600">
												<span className="inline-flex items-center gap-1.5">
													<MailerLogo slug={row.mailer} size="xs" />
													<span>{row.mailer}</span>
												</span>
											</td>
											<td className="py-3 px-3 text-slate-500 text-xs">{row.initiator_name || '—'}</td>
											<td className="py-3 px-3 text-xs tabular-nums">
												<span
													title={
														Number(row.opens) === 1
															? 'Opened: 1 time'
															: Number(row.opens) > 0
																? `Opened: ${row.opens} times`
																: 'Not opened yet'
													}
													aria-label={
														Number(row.opens) === 1
															? 'Opened 1 time'
															: Number(row.opens) > 0
																? `Opened ${row.opens} times`
																: 'Not opened yet'
													}
													className={`inline-flex items-center gap-1 mr-2 px-1.5 py-0.5 rounded-md ${
														Number(row.opens) > 0
															? 'bg-emerald-50 text-emerald-700 font-semibold'
															: 'text-zinc-500'
													}`}
												>
													<Eye className="w-3.5 h-3.5" /> {row.opens}
												</span>
												<span
													title={
														Number(row.clicks) === 1
															? 'Clicked: 1 time'
															: Number(row.clicks) > 0
																? `Clicked: ${row.clicks} times`
																: 'No link clicks yet'
													}
													aria-label={
														Number(row.clicks) === 1
															? 'Clicked 1 time'
															: Number(row.clicks) > 0
																? `Clicked ${row.clicks} times`
																: 'No link clicks yet'
													}
													className={`inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md ${
														Number(row.clicks) > 0
															? 'bg-violet-50 text-violet-700 font-semibold'
															: 'text-zinc-500'
													}`}
												>
													<MousePointerClick className="w-3.5 h-3.5" /> {row.clicks}
												</span>
											</td>
											<td className="py-3 pr-5 pl-3 text-xs text-slate-500 tabular-nums whitespace-nowrap">
												{row.date_formatted || row.date_sent}
											</td>
										</tr>
									))
								)}
							</tbody>
						</table>
					)}
				</div>

				<div className="flex items-center justify-between pt-4 mt-2 border-t border-slate-100 text-xs text-slate-600">
					<span>
						Showing page {page} of {data.total_pages} ({data.total} total)
					</span>
					<div className="flex items-center gap-1.5">
						<Button size="sm" variant="secondary" disabled={page <= 1} onClick={() => setPage((p) => p - 1)}>
							<ChevronLeft className="w-3.5 h-3.5" /> Prev
						</Button>
						<Button
							size="sm"
							variant="secondary"
							disabled={page >= data.total_pages}
							onClick={() => setPage((p) => p + 1)}
						>
							Next <ChevronRight className="w-3.5 h-3.5" />
						</Button>
					</div>
				</div>
			</Card>

			{Number(inspectLogId) > 0 && (
				<div
					className="core-smtp-drawer-backdrop fixed inset-x-0 bottom-0 top-8 z-[100100] flex justify-end bg-slate-900/40 backdrop-blur-xs"
					onClick={() => setInspectLogId(null)}
				>
					<aside
						className="w-full max-w-3xl bg-white h-full shadow-2xl border-l border-slate-200 flex flex-col overflow-hidden"
						onClick={(e) => e.stopPropagation()}
					>
						<div className="px-6 py-4 border-b border-slate-200 flex items-center justify-between gap-3 bg-slate-50">
							<div className="min-w-0">
								<h2 className="text-base font-bold text-slate-900 m-0 truncate">
									{detail?.subject || `Email Log #${inspectLogId}`}
								</h2>
								<p className="text-xs text-slate-500 m-0 mt-0.5">
									Log #{inspectLogId} · {detail?.date_formatted || detail?.date_sent || ''}
								</p>
							</div>
							<button
								type="button"
								onClick={() => setInspectLogId(null)}
								className="p-1.5 rounded-lg text-slate-500 hover:bg-slate-200 bg-transparent border-0 cursor-pointer"
							>
								<X className="w-5 h-5" />
							</button>
						</div>

						{detailLoading || !detail ? (
							<LogDetailSkeleton />
						) : (
							<div className="flex-1 overflow-y-auto p-6 space-y-5">
								<div className="flex flex-wrap items-center justify-between gap-2">
									<div className="flex items-center gap-2">
										<StatusBadge
											status={detail.status}
											label={detail.status_label}
											title={Number(detail.status) === 0 ? detail.error_text || 'Mail sending failed' : undefined}
										/>
										<span className="text-xs px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700 font-medium">
											Mailer: {detail.mailer}
										</span>
										{detail.parent_id > 0 && (
											<span className="text-xs px-2.5 py-0.5 rounded-full bg-amber-50 text-amber-700 border border-amber-200">
												Backup for #{detail.parent_id}
											</span>
										)}
									</div>
									<div className="flex flex-wrap items-center gap-1.5">
										<Button size="sm" variant="primary" loading={resendSending && !resendCustomOpen} onClick={() => resendSingle(detail.id)}>
											<RotateCw className="w-3.5 h-3.5" /> Resend
										</Button>
										<Button
											size="sm"
											variant="secondary"
											onClick={() => {
												setResendCustomOpen((v) => !v);
												setResendCustomTo((detail.people?.to || []).join(', '));
											}}
										>
											Resend to...
										</Button>
										{(detail.status === 2 || detail.can_verify_status) && (
											<Button size="sm" variant="secondary" loading={recheckingId === detail.id} onClick={() => recheckSingle(detail.id)}>
												<RefreshCw className="w-3.5 h-3.5" /> {detail.status === 2 ? 'Re-check' : 'Sync Status'}
											</Button>
										)}
										<Button size="sm" variant="secondary" href={detail.print_url} target="_blank">
											<Printer className="w-3.5 h-3.5" /> Print
										</Button>
										<Button size="sm" variant="secondary" href={detail.export_eml}>
											<Download className="w-3.5 h-3.5" /> EML
										</Button>
										<Button
											size="sm"
											variant="danger"
											onClick={() =>
												setConfirmAction({
													title: 'Delete Email Log?',
													message: `Permanently delete log #${detail.id}?`,
													onConfirm: () => deleteSingle(detail.id),
												})
											}
										>
											<Trash2 className="w-3.5 h-3.5" />
										</Button>
									</div>
								</div>

								{resendCustomOpen && (
									<form
										onSubmit={(e) => {
											e.preventDefault();
											resendSingle(detail.id, resendCustomTo);
										}}
										className="p-3.5 rounded-xl bg-violet-50 border border-violet-200 flex flex-wrap items-center gap-2"
									>
										<label htmlFor="core-smtp-resend-to" className="text-xs font-semibold text-violet-900">
											Recipient(s):
										</label>
										<input
											id="core-smtp-resend-to"
											type="text"
											required
											value={resendCustomTo}
											onChange={(e) => setResendCustomTo(e.target.value)}
											placeholder="customer@example.com"
											className="flex-1 min-w-[200px] rounded-lg border border-violet-300 bg-white px-3 py-1.5 text-sm text-slate-900"
										/>
										<Button type="submit" size="sm" loading={resendSending}>Send Copy</Button>
										<Button type="button" size="sm" variant="secondary" onClick={() => setResendCustomOpen(false)}>Cancel</Button>
									</form>
								)}

								{detail.error_text && (
									<div className="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-sm text-rose-800">
										<strong>Error:</strong> {detail.error_text}
									</div>
								)}

								<div className="grid grid-cols-1 sm:grid-cols-2 gap-3 p-4 rounded-xl bg-slate-50 border border-slate-200 text-xs">
									<div><span className="text-slate-500">From:</span> <strong className="text-slate-800">{detail.people?.from || '—'}</strong></div>
									<div><span className="text-slate-500">To:</span> <strong className="text-slate-800">{(detail.people?.to || []).join(', ') || '—'}</strong></div>
									<div><span className="text-slate-500">Source:</span> <strong className="text-slate-800">{detail.initiator_name || 'Unknown'}</strong></div>
									<div><span className="text-slate-500">Engagement:</span> <strong className="text-slate-800">{detail.opens} opens · {detail.clicks} clicks</strong></div>
								</div>

								<div>
									<h3 className="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-2">
										Sandboxed Email Preview
									</h3>
									<iframe
										src={detail.preview_url}
										title={`Preview ${detail.id}`}
										sandbox="allow-same-origin"
										className="w-full h-80 border border-slate-200 rounded-xl bg-white"
									/>
								</div>

								{detail.attachments?.length > 0 && (
									<div>
										<h3 className="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-2">
											Attachments ({detail.attachments.length})
										</h3>
										<ul className="space-y-1.5 m-0 list-none p-0">
											{detail.attachments.map((att, i) => (
												<li key={i} className="inline-flex items-center gap-2 text-xs px-3 py-1.5 rounded-lg bg-slate-100 text-slate-700 mr-2">
													<Paperclip className="w-3.5 h-3.5" /> {att.filename} ({att.size})
												</li>
											))}
										</ul>
									</div>
								)}

								<div>
									<h3 className="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-2">
										Technical Headers
									</h3>
									<pre className="text-xs bg-slate-900 text-slate-100 p-4 rounded-xl overflow-x-auto max-h-48 m-0">
										{(detail.headers || []).join('\n') || '(none)'}
									</pre>
								</div>
							</div>
						)}
					</aside>
				</div>
			)}

			<ConfirmModal
				open={Boolean(confirmAction)}
				title={confirmAction?.title || ''}
				message={confirmAction?.message || ''}
				onConfirm={confirmAction?.onConfirm}
				onCancel={() => setConfirmAction(null)}
			/>
		</div>
	);
}
