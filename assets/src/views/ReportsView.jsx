import React, { useEffect, useState, useCallback } from 'react';
import { ExternalLink, Search, Mail, CheckCircle2, AlertCircle, MousePointerClick, BarChart3, Table2 } from 'lucide-react';
import { apiRequest } from '../api';
import { Card, Button, StatCard } from '../components/UI';
import { ReportsSkeleton } from '../components/Skeletons';
import BarChart from '../components/BarChart';

export default function ReportsView({ bootstrap, notify }) {
	const [days, setDays] = useState(30);
	const [search, setSearch] = useState('');
	const [data, setData] = useState(null);
	const [loading, setLoading] = useState(true);

	const load = useCallback(async () => {
		setLoading(true);
		try {
			const qs = new URLSearchParams({ days: String(days), search });
			const res = await apiRequest(`/admin/reports?${qs.toString()}`);
			setData(res);
		} catch (e) {
			notify(e.message, 'error');
		} finally {
			setLoading(false);
		}
	}, [days, search, notify]);

	useEffect(() => {
		load();
	}, [load]);

	const totals = data?.totals || { total: 0, delivered: 0, sent: 0, unsent: 0, opened: 0, clicked: 0 };

	return (
		<div className="space-y-6">
			<div className="flex flex-wrap items-center justify-between gap-3">
				<div>
					<h1 className="text-xl font-bold text-slate-900 m-0">Email Reports</h1>
					<p className="text-sm text-slate-500 mt-0.5 mb-0">
						Deliverability trends, engagement rates, and per-subject performance breakdown.
					</p>
				</div>
				<div className="flex flex-wrap items-center gap-2">
					{bootstrap?.summary_preview_url && (
						<Button size="sm" variant="secondary" href={bootstrap.summary_preview_url} target="_blank" rel="noreferrer">
							<ExternalLink className="w-3.5 h-3.5" /> Preview Weekly Summary
						</Button>
					)}
					<select
						value={days}
						onChange={(e) => setDays(Number(e.target.value))}
						className="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm"
					>
						<option value={7}>Last 7 Days</option>
						<option value={14}>Last 14 Days</option>
						<option value={30}>Last 30 Days</option>
						<option value={90}>Last 90 Days</option>
					</select>
				</div>
			</div>

			{loading && !data ? (
				<ReportsSkeleton />
			) : (
				<>
					<div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
						<StatCard label="Total Volume" value={totals.total} tone="violet" icon={Mail} />
						<StatCard label="Delivered / Sent" value={(totals.delivered || 0) + (totals.sent || 0)} tone="emerald" icon={CheckCircle2} />
						<StatCard label="Failed" value={totals.unsent} tone="red" icon={AlertCircle} />
						<StatCard label="Opened / Clicked" value={`${totals.opened} / ${totals.clicked}`} tone="amber" icon={MousePointerClick} />
					</div>

					<Card icon={BarChart3} title={`Daily Volume (${days} Days)`}>
						<BarChart series={data?.series || []} />
					</Card>

					<Card
						icon={Table2}
						title="Breakdown by Subject"
						action={
							<form
								onSubmit={(e) => {
									e.preventDefault();
									load();
								}}
								className="flex items-center gap-2"
							>
								<div className="relative">
									<Search className="w-4 h-4 text-slate-400 absolute left-2.5 top-2.5 pointer-events-none" />
									<input
										type="search"
										value={search}
										onChange={(e) => setSearch(e.target.value)}
										placeholder="Filter subject..."
										className="rounded-lg border border-slate-300 pl-8 pr-3 py-1.5 text-sm"
									/>
								</div>
								<Button type="submit" variant="secondary" size="sm">Apply</Button>
							</form>
						}
					>
						<div className="overflow-x-auto -mx-5">
							<table className="w-full text-left border-collapse text-sm">
								<thead>
									<tr className="border-b border-slate-200 text-xs uppercase text-slate-500 bg-slate-50/70">
										<th className="py-2.5 px-5 font-medium">Subject</th>
										<th className="py-2.5 px-3 font-medium">Total</th>
										<th className="py-2.5 px-3 font-medium">Delivered</th>
										<th className="py-2.5 px-3 font-medium">Sent</th>
										<th className="py-2.5 px-3 font-medium">Failed</th>
										<th className="py-2.5 px-3 font-medium">Opened</th>
										<th className="py-2.5 px-5 font-medium">Clicked</th>
									</tr>
								</thead>
								<tbody className="divide-y divide-slate-100">
									{!(data?.by_subject || []).length ? (
										<tr>
											<td colSpan={7} className="py-8 px-5 text-center text-slate-500">
												No subject data available for this range.
											</td>
										</tr>
									) : (
										data.by_subject.map((row, idx) => (
											<tr key={idx} className="hover:bg-slate-50">
												<td className="py-3 px-5 font-medium text-zinc-900">{row.subject || '(No Subject)'}</td>
												<td className="py-3 px-3 tabular-nums">{row.total}</td>
												<td className="py-3 px-3 tabular-nums text-emerald-700">{row.delivered}</td>
												<td className="py-3 px-3 tabular-nums text-violet-700">{row.sent}</td>
												<td className="py-3 px-3 tabular-nums text-rose-700">{row.unsent}</td>
												<td className="py-3 px-3 tabular-nums">{row.opened}</td>
												<td className="py-3 px-5 tabular-nums">{row.clicked}</td>
											</tr>
										))
									)}
								</tbody>
							</table>
						</div>
					</Card>
				</>
			)}
		</div>
	);
}
