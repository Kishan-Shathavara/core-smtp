import React, { useEffect, useState, useCallback } from 'react';
import { Send, Globe, Download, Upload, Bug, Clock, ShieldAlert, CheckCircle2, AlertTriangle, XCircle, Trash2 } from 'lucide-react';
import { apiRequest, notifyLogsUpdated } from '../api';
import { Card, Button, Field, Toggle, Checkbox, ConfirmModal } from '../components/UI';
import { ToolsSkeleton } from '../components/Skeletons';

const TOOL_TABS = [
	{ id: 'test', label: 'Test Email & DNS', icon: Send },
	{ id: 'export', label: 'Export Logs', icon: Download },
	{ id: 'importers', label: 'Importers', icon: Upload },
	{ id: 'debug-events', label: 'Debug Events', icon: Bug },
	{ id: 'queue', label: 'Queue Monitor', icon: Clock },
	{ id: 'suppressions', label: 'Suppressions', icon: ShieldAlert },
];

const DNS_DOMAIN_RE = /^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9]{2,59})$/i;
const DNS_EMAIL_RE = /^[^\s@]+@([^\s@]+\.[^\s@]+)$/;

function validateDnsInput(rawDomain, rawSelector = '') {
	const raw = String(rawDomain || '').trim();
	if (!raw) {
		return {
			valid: false,
			suggestedDomain: '',
			error: 'Please enter a domain name (e.g. example.com) or email address (e.g. user@example.com).',
		};
	}
	if (/\s/.test(raw)) {
		return {
			valid: false,
			suggestedDomain: '',
			error: 'Spaces are not allowed. Enter a domain name (e.g. example.com) or email address.',
		};
	}
	if (/^[a-z][a-z0-9+\-.]*:\/\/|[/\?#:]/i.test(raw)) {
		let suggestedDomain = '';
		try {
			const parsed = new URL(/^[a-z][a-z0-9+\-.]*:\/\//i.test(raw) ? raw : `https://${raw.replace(/^\/+/, '')}`);
			const host = parsed.hostname.toLowerCase().replace(/^\.+|\.+$/g, '');
			if (DNS_DOMAIN_RE.test(host)) {
				suggestedDomain = host;
			}
		} catch {
			// Ignore unparseable URL input.
		}
		return {
			valid: false,
			suggestedDomain,
			error: suggestedDomain
				? `Do not include http://, https://, or URL paths. Enter only the domain name (e.g. ${suggestedDomain}).`
				: 'URLs and paths are not accepted. Enter only a domain name (e.g. example.com) or email address (e.g. user@example.com).',
		};
	}
	if (raw.includes('@')) {
		const m = raw.match(DNS_EMAIL_RE);
		if (!m || !DNS_DOMAIN_RE.test(m[1])) {
			return {
				valid: false,
				suggestedDomain: '',
				error: 'Please enter a valid email address (e.g. user@example.com) or plain domain name.',
			};
		}
	} else {
		const cleanDomain = raw.toLowerCase().replace(/^\.+|\.+$/g, '');
		if (!DNS_DOMAIN_RE.test(cleanDomain)) {
			return {
				valid: false,
				suggestedDomain: '',
				error: 'Please enter a valid domain name with a TLD (e.g. example.com) or email address (e.g. user@example.com).',
			};
		}
	}
	const sel = String(rawSelector || '').trim();
	if (sel && !/^[a-zA-Z0-9._-]+$/.test(sel)) {
		return {
			valid: false,
			suggestedDomain: '',
			error: 'DKIM selector may only contain letters, numbers, dots, hyphens, and underscores.',
		};
	}
	return { valid: true, suggestedDomain: '', error: '' };
}

export default function ToolsView({ bootstrap, activeSubTab, setActiveSubTab, notify }) {
	const [testTo, setTestTo] = useState(bootstrap?.admin_email || '');
	const [testConn, setTestConn] = useState('primary');
	const [testHtml, setTestHtml] = useState(true);
	const [testSending, setTestSending] = useState(false);
	const [testRes, setTestRes] = useState(null);

	const [dnsDomain, setDnsDomain] = useState(bootstrap?.site_domain || '');
	const [dnsSelector, setDnsSelector] = useState('');
	const [dnsRes, setDnsRes] = useState(null);
	const [dnsLoading, setDnsLoading] = useState(false);
	const [dnsValidation, setDnsValidation] = useState(null);

	const [exportCfg, setExportCfg] = useState({
		format: 'csv',
		date_from: '',
		date_to: '',
		search: '',
		fields: Object.keys(bootstrap?.export_columns || {}),
	});
	const [exporting, setExporting] = useState(false);

	const [importProgress, setImportProgress] = useState(null);
	const [debugEvents, setDebugEvents] = useState([]);
	const [debugLoading, setDebugLoading] = useState(false);
	const [emailDebugEnabled, setEmailDebugEnabled] = useState(false);
	const [debugRetention, setDebugRetention] = useState(2592000);
	const [queueState, setQueueState] = useState({ enabled: false, pending: 0, items: [] });
	const [queueLoading, setQueueLoading] = useState(false);
	const [confirmClearDebug, setConfirmClearDebug] = useState(false);
	const [suppressions, setSuppressions] = useState({ items: [], total: 0 });
	const [suppLoading, setSuppLoading] = useState(false);
	const [suppSearch, setSuppSearch] = useState('');
	const [suppEmail, setSuppEmail] = useState('');
	const [suppReason, setSuppReason] = useState('');

	const loadDebug = useCallback(async () => {
		setDebugLoading(true);
		try {
			const [ev, st] = await Promise.all([
				apiRequest('/admin/tools/debug-events'),
				apiRequest('/admin/settings?connection_id=primary'),
			]);
			setDebugEvents(ev.items || []);
			setEmailDebugEnabled(Boolean(st.debug_events?.email_debug));
			setDebugRetention(Number(st.debug_events?.retention_period ?? 2592000));
		} catch (e) {
			notify(e.message, 'error');
		} finally {
			setDebugLoading(false);
		}
	}, [notify]);

	const loadQueue = useCallback(async () => {
		setQueueLoading(true);
		try {
			const res = await apiRequest('/admin/tools/queue');
			setQueueState(res);
		} catch (e) {
			notify(e.message, 'error');
		} finally {
			setQueueLoading(false);
		}
	}, [notify]);

	const loadSuppressions = useCallback(async (searchTerm = suppSearch) => {
		setSuppLoading(true);
		try {
			const res = await apiRequest(`/admin/tools/suppressions?search=${encodeURIComponent(searchTerm || '')}`);
			setSuppressions({ items: res.items || [], total: res.total || 0 });
		} catch (e) {
			notify(e.message, 'error');
		} finally {
			setSuppLoading(false);
		}
	}, [notify, suppSearch]);

	useEffect(() => {
		if (activeSubTab === 'debug-events') loadDebug();
		if (activeSubTab === 'queue') loadQueue();
		if (activeSubTab === 'suppressions') loadSuppressions();
	}, [activeSubTab, loadDebug, loadQueue, loadSuppressions]);

	const sendTest = async (e) => {
		e.preventDefault();
		setTestSending(true);
		try {
			const res = await apiRequest('/admin/tools/test-email', {
				method: 'POST',
				body: { to: testTo, connection_id: testConn, is_html: testHtml },
			});
			setTestRes(res);
			notify(res.ok ? 'Test email delivered!' : `Test email failed: ${res.error}`, res.ok ? 'success' : 'error');
			notifyLogsUpdated();
		} catch (err) {
			notify(err.message, 'error');
		} finally {
			setTestSending(false);
		}
	};

	const executeDnsCheck = async (targetDomain, targetSelector = dnsSelector) => {
		const check = validateDnsInput(targetDomain, targetSelector);
		if (!check.valid) {
			setDnsValidation({ error: check.error, suggestedDomain: check.suggestedDomain });
			setDnsRes(null);
			notify(check.error, 'warning');
			return;
		}
		setDnsValidation(null);
		setDnsLoading(true);
		try {
			const res = await apiRequest('/admin/tools/domain-check', {
				method: 'POST',
				body: { domain: targetDomain.trim(), selector: String(targetSelector || '').trim() },
			});
			setDnsRes(res);
		} catch (err) {
			setDnsRes(null);
			setDnsValidation({ error: err.message, suggestedDomain: '' });
			notify(err.message, 'error');
		} finally {
			setDnsLoading(false);
		}
	};

	const runDnsCheck = async (e) => {
		e.preventDefault();
		await executeDnsCheck(dnsDomain, dnsSelector);
	};

	const runExport = async (e) => {
		e.preventDefault();
		setExporting(true);
		try {
			const res = await apiRequest('/admin/tools/export', { method: 'POST', body: exportCfg });
			notify(`Export ready (${res.count} log entries).`, 'success');
			if (res.download_url) window.location.href = res.download_url;
		} catch (err) {
			notify(err.message, 'error');
		} finally {
			setExporting(false);
		}
	};

	const importSettings = async (source) => {
		try {
			await apiRequest('/admin/tools/import-settings', { method: 'POST', body: { source } });
			notify(`Imported settings from ${source}.`, 'success');
		} catch (err) {
			notify(err.message, 'error');
		}
	};

	const importWpmlLogs = async () => {
		let lastId = 0;
		let total = 0;
		setImportProgress({ running: true, imported: 0 });
		try {
			while (true) {
				const res = await apiRequest('/admin/tools/import-logs', {
					method: 'POST',
					body: { last_id: lastId },
				});
				total += res.imported || 0;
				lastId = res.last_id || lastId;
				setImportProgress({ running: !res.done, imported: total });
				if (res.done) break;
			}
			notify(`Imported ${total} log entries from WP Mail Logging.`, 'success');
		} catch (err) {
			setImportProgress({ running: false, imported: total });
			notify(err.message, 'error');
		}
	};

	const saveDebugToggle = async (val) => {
		setEmailDebugEnabled(val);
		try {
			await apiRequest('/admin/settings', {
				method: 'POST',
				body: { debug_events: { email_debug: val } },
			});
			notify('Debug settings updated.', 'success');
		} catch (err) {
			notify(err.message, 'error');
		}
	};

	const saveDebugRetention = async (seconds) => {
		const next = Number(seconds);
		setDebugRetention(next);
		try {
			await apiRequest('/admin/settings', {
				method: 'POST',
				body: { debug_events: { retention_period: next } },
			});
			notify('Debug retention updated.', 'success');
		} catch (err) {
			notify(err.message, 'error');
		}
	};

	const clearDebugEvents = async () => {
		setConfirmClearDebug(false);
		try {
			await apiRequest('/admin/tools/debug-events', { method: 'DELETE' });
			setDebugEvents([]);
			notify('Debug events cleared.', 'success');
		} catch (err) {
			notify(err.message, 'error');
		}
	};

	const processQueueNow = async () => {
		try {
			const res = await apiRequest('/admin/tools/queue/process', { method: 'POST' });
			setQueueState({ enabled: queueState.enabled, pending: res.pending, items: res.items || [] });
			notify(`Processed ${res.processed} queued email(s).`, 'success');
			notifyLogsUpdated();
		} catch (err) {
			notify(err.message, 'error');
		}
	};

	const sendQueueItemNow = async (id) => {
		try {
			const res = await apiRequest(`/admin/tools/queue/${id}/send`, { method: 'POST' });
			setQueueState((prev) => ({ ...prev, pending: res.pending, items: res.items || [] }));
			notify(res.ok ? `Queued email #${id} sent.` : `Queued email #${id} failed or scheduled for retry.`, res.ok ? 'success' : 'error');
			notifyLogsUpdated();
		} catch (err) {
			notify(err.message, 'error');
		}
	};

	const deleteQueueItem = async (id) => {
		try {
			const res = await apiRequest(`/admin/tools/queue/${id}`, { method: 'DELETE' });
			setQueueState((prev) => ({ ...prev, pending: res.pending, items: res.items || [] }));
			notify(`Queued email #${id} cancelled.`, 'success');
		} catch (err) {
			notify(err.message, 'error');
		}
	};

	const addSuppression = async (e) => {
		e.preventDefault();
		try {
			const res = await apiRequest('/admin/tools/suppressions', {
				method: 'POST',
				body: { email: suppEmail, reason: suppReason },
			});
			setSuppressions({ items: res.items || [], total: res.total || 0 });
			setSuppEmail('');
			setSuppReason('');
			notify('Recipient added to Suppression List.', 'success');
		} catch (err) {
			notify(err.message, 'error');
		}
	};

	const removeSuppression = async (id) => {
		try {
			await apiRequest(`/admin/tools/suppressions/${id}`, { method: 'DELETE' });
			await loadSuppressions();
			notify('Recipient unblocked from Suppression List.', 'success');
		} catch (err) {
			notify(err.message, 'error');
		}
	};

	return (
		<div className="space-y-6">
			{activeSubTab === 'test' && (
				<div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
					<Card title="Send a Test Email" subtitle="Verify live delivery across any configured connection.">
						<form onSubmit={sendTest} className="space-y-4">
							<Field label="Recipient Email">
								<input
									type="email"
									required
									value={testTo}
									onChange={(e) => setTestTo(e.target.value)}
									className="w-full rounded-xl border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 focus:border-violet-500 focus:outline-none"
								/>
							</Field>
							<Field label="Connection">
								<select
									value={testConn}
									onChange={(e) => setTestConn(e.target.value)}
									className="w-full rounded-xl border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 focus:border-violet-500 focus:outline-none"
								>
									{(bootstrap?.connections || []).map((c) => (
										<option key={c.id} value={c.id}>{c.title}</option>
									))}
								</select>
							</Field>
							<Toggle
								checked={testHtml}
								onChange={setTestHtml}
								label="Send HTML Test Email"
								description="Disable to test plain-text delivery."
							/>
							{testRes && (
								<div className={`p-3.5 rounded-xl border text-sm space-y-2 ${testRes.ok ? 'bg-emerald-50 border-emerald-200 text-emerald-900' : 'bg-rose-50 border-rose-200 text-rose-900'}`}>
									<div className="font-medium">
										{testRes.ok ? 'Test email sent successfully!' : `Failed: ${testRes.error}`}
									</div>
									{testRes.diagnostics && (
										<div className="text-xs space-y-1.5 pt-1 border-t border-black/10">
											<div className="flex flex-wrap gap-x-4 gap-y-1">
												<span>
													<strong>Mailer:</strong> {testRes.diagnostics.mailer_title || testRes.diagnostics.actual_mailer} ({testRes.diagnostics.actual_mailer})
												</span>
												<span>
													<strong>From:</strong> {testRes.diagnostics.from_email || '—'}
												</span>
												{testRes.diagnostics.smtp_host && (
													<span>
														<strong>SMTP:</strong> {testRes.diagnostics.smtp_host}:{testRes.diagnostics.smtp_port}
														{testRes.diagnostics.smtp_encryption ? ` (${testRes.diagnostics.smtp_encryption})` : ''}
													</span>
												)}
												{testRes.diagnostics.smtp_user && (
													<span>
														<strong>Auth User:</strong> {testRes.diagnostics.smtp_user}
													</span>
												)}
												<span>
													<strong>Handler:</strong> {testRes.diagnostics.phpmailer_class || 'Bypassed (pre_wp_mail)'}
												</span>
											</div>
											{testRes.diagnostics.enqueued && (
												<p className="m-0 text-amber-800">
													<strong>Notice:</strong> This email was placed into the Core SMTP async Queue instead of sending immediately. Run Queue processing or check <strong>Tools → Queue Monitor</strong>.
												</p>
											)}
											{!testRes.diagnostics.phpmailer_init_ran && (
												<p className="m-0 text-amber-800">
													<strong>Warning:</strong> WordPress <code>phpmailer_init</code> did not run—another plugin or mu-plugin intercepted <code>wp_mail()</code> via <code>pre_wp_mail</code> before Core SMTP could send it.
												</p>
											)}
											{testRes.ok && testRes.diagnostics.actual_mailer === 'mail' && (
												<p className="m-0 text-amber-800">
													PHP <code>mail()</code> only confirms your server accepted the message into its local mail queue—check Spam/Junk or configure an authenticated SMTP / API mailer if the inbox does not receive it.
												</p>
											)}
											{testRes.ok && testRes.diagnostics.actual_mailer === 'smtp' && (
												<p className="m-0 text-slate-700">
													Check the SMTP server response below to confirm the remote server (not a hosting proxy) returned <code>250 OK</code>, and check your Spam/Junk folder or ensure From Email matches your SMTP domain.
												</p>
											)}
											{/^wordpress@/i.test(testRes.diagnostics.from_email || '') && (
												<p className="m-0 text-amber-800">
													<strong>Note:</strong> From Email is still WordPress default (<code>{testRes.diagnostics.from_email}</code>). Many live hosts (such as SiteGround) silently drop or reject messages unless <strong>From Email</strong> in Settings matches a real mailbox / authenticated SMTP username and <strong>Force From Email</strong> is enabled.
												</p>
											)}
											{Array.isArray(testRes.diagnostics.smtp_transcript) && testRes.diagnostics.smtp_transcript.length > 0 ? (
												<details open className="mt-1">
													<summary className="cursor-pointer font-semibold select-none">
														SMTP Transcript ({testRes.diagnostics.smtp_transcript.length} lines)
													</summary>
													<pre className="mt-1.5 p-2 rounded-lg bg-slate-900 text-slate-100 text-[11px] overflow-x-auto max-h-44 whitespace-pre-wrap">
														{testRes.diagnostics.smtp_transcript.join('\n')}
													</pre>
												</details>
											) : (
												testRes.diagnostics.actual_mailer === 'smtp' && (
													<p className="m-0 text-amber-800">
														<strong>SMTP Transcript:</strong> 0 lines captured (<code>phpmailer_init_ran={String(Boolean(testRes.diagnostics.phpmailer_init_ran))}</code>, <code>smtp_send_called={String(Boolean(testRes.diagnostics.smtp_send_called))}</code>, handler=<code>{testRes.diagnostics.phpmailer_class || 'none'}</code>). Another plugin/host relay may have intercepted <code>wp_mail()</code> or suppressed PHPMailer debug output.
													</p>
												)
											)}
										</div>
									)}
								</div>
							)}
							<Button type="submit" loading={testSending}>
								<Send className="w-4 h-4" /> Send Test Email
							</Button>
						</form>
					</Card>

					<Card title="Local DNS Domain Checker" subtitle="Inspects MX, SPF, DKIM, and DMARC directly via PHP DNS lookup.">
						<form onSubmit={runDnsCheck} noValidate className="space-y-4">
							<div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
								<div className="sm:col-span-2">
									<Field
										label="Domain or Email"
										hint="Enter a domain name (e.g. example.com) or email address (e.g. user@example.com). Do not include http://, https://, or /."
									>
										<input
											type="text"
											aria-invalid={Boolean(dnsValidation)}
											value={dnsDomain}
											onChange={(e) => {
												const val = e.target.value;
												setDnsDomain(val);
												if (/^[a-z][a-z0-9+\-.]*:\/\/|[/\?#:]/i.test(val.trim())) {
													const check = validateDnsInput(val, dnsSelector);
													setDnsValidation(check.valid ? null : { error: check.error, suggestedDomain: check.suggestedDomain });
												} else if (dnsValidation) {
													const check = validateDnsInput(val, dnsSelector);
													setDnsValidation(check.valid ? null : { error: check.error, suggestedDomain: check.suggestedDomain });
												}
											}}
											placeholder="example.com or user@example.com"
											className={`w-full rounded-xl border px-3 py-2 text-sm text-zinc-900 placeholder:text-zinc-400 focus:outline-none ${
												dnsValidation
													? 'border-rose-400 bg-rose-50/40 focus:border-rose-500'
													: 'border-zinc-300 bg-white focus:border-violet-500'
											}`}
										/>
									</Field>
								</div>
								<Field label="DKIM Selector" hint="Optional (e.g. google, selector1, resend).">
									<input
										type="text"
										value={dnsSelector}
										onChange={(e) => {
											const val = e.target.value;
											setDnsSelector(val);
											if (dnsValidation) {
												const check = validateDnsInput(dnsDomain, val);
												setDnsValidation(check.valid ? null : { error: check.error, suggestedDomain: check.suggestedDomain });
											}
										}}
										placeholder="optional"
										className="w-full rounded-xl border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 placeholder:text-zinc-400 focus:border-violet-500 focus:outline-none"
									/>
								</Field>
							</div>

							{dnsValidation?.error && (
								<div
									role="alert"
									className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-rose-200 bg-rose-50/80 px-3.5 py-2.5 text-xs text-rose-900"
								>
									<div className="flex items-start gap-2 min-w-0 flex-1">
										<XCircle className="w-4 h-4 text-rose-600 shrink-0 mt-0.5" />
										<span>{dnsValidation.error}</span>
									</div>
									{dnsValidation.suggestedDomain && (
										<Button
											size="sm"
											variant="secondary"
											onClick={() => {
												const suggested = dnsValidation.suggestedDomain;
												setDnsDomain(suggested);
												executeDnsCheck(suggested, dnsSelector);
											}}
										>
											Use &ldquo;{dnsValidation.suggestedDomain}&rdquo;
										</Button>
									)}
								</div>
							)}

							<Button type="submit" variant="secondary" loading={dnsLoading}>
								<Globe className="w-4 h-4" /> Run DNS Check
							</Button>
						</form>

						{dnsRes?.checks && Object.keys(dnsRes.checks).length > 0 && (
							<div className="mt-5 space-y-2.5">
								{dnsRes.domain && (
									<div className="text-xs font-medium text-zinc-600">
										DNS records for <span className="font-semibold text-zinc-900">{dnsRes.domain}</span>
									</div>
								)}
								{Object.values(dnsRes.checks).map((chk) => {
									const Icon = chk.state === 'ok' ? CheckCircle2 : chk.state === 'error' ? XCircle : AlertTriangle;
									const cls = chk.state === 'ok' ? 'bg-emerald-50 border-emerald-200 text-emerald-900' : chk.state === 'error' ? 'bg-rose-50 border-rose-200 text-rose-900' : 'bg-amber-50 border-amber-200 text-amber-900';
									return (
										<div key={chk.title} className={`p-3 rounded-xl border text-xs ${cls}`}>
											<div className="flex items-center gap-1.5 font-semibold">
												<Icon className="w-4 h-4" />
												<span>{chk.title}</span>
											</div>
											<p className="m-0 mt-1">{chk.message}</p>
											{chk.records?.length > 0 && (
												<code className="block mt-1.5 p-1.5 rounded bg-white/70 text-[11px] break-all">
													{chk.records.join(' | ')}
												</code>
											)}
										</div>
									);
								})}
							</div>
						)}
					</Card>
				</div>
			)}

			{activeSubTab === 'export' && (
				<Card title="Export Email Logs" subtitle="Generate formula-safe CSV, native OOXML XLSX, or zipped RFC 2822 EML archives.">
					<form onSubmit={runExport} className="space-y-5">
						<div className="flex flex-wrap gap-2">
							{[
								['csv', 'CSV Spreadsheet'],
								['xlsx', 'Excel (.xlsx)'],
								['eml', 'EML Archive (.zip)'],
							].map(([fmt, lbl]) => (
								<Button
									key={fmt}
									size="md"
									variant={exportCfg.format === fmt ? 'primary' : 'secondary'}
									onClick={() => setExportCfg({ ...exportCfg, format: fmt })}
								>
									{lbl}
								</Button>
							))}
						</div>

						<div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
							<Field label="From Date">
								<input type="date" value={exportCfg.date_from} onChange={(e) => setExportCfg({ ...exportCfg, date_from: e.target.value })} className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
							</Field>
							<Field label="To Date">
								<input type="date" value={exportCfg.date_to} onChange={(e) => setExportCfg({ ...exportCfg, date_to: e.target.value })} className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
							</Field>
							<Field label="Search Filter">
								<input type="text" value={exportCfg.search} onChange={(e) => setExportCfg({ ...exportCfg, search: e.target.value })} placeholder="Subject or recipient..." className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
							</Field>
						</div>

						{exportCfg.format !== 'eml' && (
							<div>
								<p className="text-sm font-medium text-zinc-700 mb-2.5">Included Columns</p>
								<div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
									{Object.entries(bootstrap?.export_columns || {}).map(([k, lbl]) => (
										<Checkbox
											key={k}
											size="sm"
											label={lbl}
											checked={exportCfg.fields.includes(k)}
											onChange={(isChecked) => {
												const next = isChecked
													? [...exportCfg.fields, k]
													: exportCfg.fields.filter((x) => x !== k);
												setExportCfg({ ...exportCfg, fields: next });
											}}
										/>
									))}
								</div>
							</div>
						)}

						<Button type="submit" loading={exporting}>
							<Download className="w-4 h-4" /> Download Export
						</Button>
					</form>
				</Card>
			)}

			{activeSubTab === 'importers' && (
				<div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
					<Card title="SMTP Settings Importers" subtitle="Migrate configuration from existing WordPress SMTP plugins.">
						{!Object.keys(bootstrap?.import_sources || {}).length ? (
							<p className="text-sm text-slate-500 m-0">No competing SMTP plugin configurations detected in wp_options.</p>
						) : (
							<div className="space-y-2.5">
								{Object.entries(bootstrap.import_sources).map(([slug, meta]) => (
									<div key={slug} className="flex items-center justify-between p-3 rounded-lg border border-slate-200 bg-slate-50">
										<span className="text-sm font-medium text-slate-800">{meta.name}</span>
										<Button size="sm" variant="secondary" onClick={() => importSettings(slug)}>
											Import Settings
										</Button>
									</div>
								))}
							</div>
						)}
					</Card>

					<Card title="WP Mail Logging Importer" subtitle="Import historical logs from {prefix}wpml_mails.">
						{!(bootstrap?.wp_mail_logging_count > 0) ? (
							<p className="text-sm text-slate-500 m-0">No WP Mail Logging records detected.</p>
						) : (
							<div className="space-y-4">
								<p className="text-sm text-slate-700 m-0">
									Detected <strong>{bootstrap.wp_mail_logging_count}</strong> log record(s) ready to import.
								</p>
								{importProgress && (
									<div className="p-3 rounded-xl bg-violet-50 border border-violet-200 text-xs text-violet-900">
										Imported {importProgress.imported} entries {importProgress.running ? '(in progress...)' : '— Complete!'}
									</div>
								)}
								<Button onClick={importWpmlLogs} loading={importProgress?.running}>
									Import Logs Now
								</Button>
							</div>
						)}
					</Card>
				</div>
			)}

			{activeSubTab === 'debug-events' && (
				debugLoading ? <ToolsSkeleton /> : (
				<Card
					title="Debug Events"
					subtitle="Capture detailed transport errors and optional backtrace diagnostics."
					action={
						<Button variant="danger" size="sm" onClick={() => setConfirmClearDebug(true)}>
							<Trash2 className="w-3.5 h-3.5" /> Clear All
						</Button>
					}
				>
					<div className="mb-5 pb-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-4">
						<Toggle
							checked={emailDebugEnabled}
							onChange={saveDebugToggle}
							label="Debug Email Sending"
							description="Record verbose backtraces and non-error debug telemetry."
						/>
						<div className="flex items-center gap-2">
							<label htmlFor="core-smtp-debug-retention" className="text-xs font-medium text-slate-600">
								Retention Period
							</label>
							<select
								id="core-smtp-debug-retention"
								value={debugRetention}
								onChange={(e) => saveDebugRetention(e.target.value)}
								className="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-800"
							>
								<option value={0}>Forever</option>
								<option value={86400}>1 Day</option>
								<option value={604800}>1 Week</option>
								<option value={2592000}>1 Month</option>
								<option value={15552000}>6 Months</option>
								<option value={31536000}>1 Year</option>
							</select>
						</div>
					</div>

					<div className="overflow-x-auto -mx-5">
						<table className="w-full text-left border-collapse text-sm">
							<thead>
								<tr className="border-b border-slate-200 text-xs uppercase text-slate-500 bg-slate-50/70">
									<th className="py-2.5 px-5 font-medium">ID</th>
									<th className="py-2.5 px-3 font-medium">Type</th>
									<th className="py-2.5 px-3 font-medium">Content</th>
									<th className="py-2.5 px-5 font-medium">Timestamp</th>
								</tr>
							</thead>
							<tbody className="divide-y divide-slate-100">
								{!debugEvents.length ? (
									<tr><td colSpan={4} className="py-8 px-5 text-center text-slate-500">No debug events recorded.</td></tr>
								) : (
									debugEvents.map((ev) => (
										<tr key={ev.id}>
											<td className="py-3 px-5 tabular-nums text-xs text-slate-500">#{ev.id}</td>
											<td className="py-3 px-3">
												<span className={`text-xs font-medium px-2 py-0.5 rounded-full ${ev.event_type === 0 ? 'bg-rose-50 text-rose-700' : 'bg-violet-50 text-violet-700'}`}>
													{ev.type}
												</span>
											</td>
											<td className="py-3 px-3 text-slate-800">{ev.content}</td>
											<td className="py-3 px-5 text-xs text-slate-500 tabular-nums whitespace-nowrap">{ev.created_at}</td>
										</tr>
									))
								)}
							</tbody>
						</table>
					</div>
				</Card>
				)
			)}

			{activeSubTab === 'queue' && (
				queueLoading ? <ToolsSkeleton /> : (
				<Card
					title="Email Queue Monitor"
					subtitle="Inspect pending asynchronous sends, retry attempts, and dispatch or cancel individual rows."
					action={<Button onClick={processQueueNow}>Process Queue Now</Button>}
				>
					<div className="flex flex-wrap items-center justify-between gap-4 p-4 rounded-xl bg-slate-50 border border-slate-200 mb-5">
						<div>
							<p className="text-sm font-semibold text-slate-900 m-0">
								Queue Engine: {queueState.enabled ? 'Enabled' : 'Disabled'}
							</p>
							<p className="text-xs text-slate-500 m-0 mt-0.5">
								{queueState.pending} queued email(s) awaiting dispatch (transient errors auto-retry up to 3 times)
							</p>
						</div>
					</div>

					<div className="overflow-x-auto -mx-5">
						<table className="w-full text-left border-collapse text-sm">
							<thead>
								<tr className="border-b border-slate-200 text-xs uppercase text-slate-500 bg-slate-50/70">
									<th className="py-2.5 px-5 font-medium">ID</th>
									<th className="py-2.5 px-3 font-medium">Subject</th>
									<th className="py-2.5 px-3 font-medium">Recipients</th>
									<th className="py-2.5 px-3 font-medium">Retries / Next Run</th>
									<th className="py-2.5 px-5 font-medium text-right">Actions</th>
								</tr>
							</thead>
							<tbody className="divide-y divide-slate-100">
								{!(queueState.items || []).length ? (
									<tr><td colSpan={5} className="py-8 px-5 text-center text-slate-500">No pending emails in the queue.</td></tr>
								) : (
									queueState.items.map((item) => (
										<tr key={item.id}>
											<td className="py-3 px-5 tabular-nums text-xs text-slate-500">#{item.id}</td>
											<td className="py-3 px-3 text-slate-800 font-medium">
												<div>{item.subject}</div>
												<div className="text-[11px] text-slate-500 font-normal">{item.initiator} · {item.date_enqueued}</div>
												{item.last_error && (
													<div className="text-[11px] text-rose-600 font-normal mt-0.5">{item.last_error}</div>
												)}
											</td>
											<td className="py-3 px-3 text-xs text-slate-600">{(item.recipients || []).join(', ') || '—'}</td>
											<td className="py-3 px-3 text-xs text-slate-600 tabular-nums">
												{item.attempts > 0 ? (
													<span>
														Attempt {item.attempts}/3{item.next_retry_at ? ` · ${item.next_retry_at}` : ''}
													</span>
												) : 'Queued'}
											</td>
											<td className="py-3 px-5 text-right whitespace-nowrap space-x-1.5">
												<Button size="sm" variant="secondary" onClick={() => sendQueueItemNow(item.id)}>
													Send Now
												</Button>
												<Button size="sm" variant="danger" onClick={() => deleteQueueItem(item.id)}>
													Cancel
												</Button>
											</td>
										</tr>
									))
								)}
							</tbody>
						</table>
					</div>
				</Card>
				)
			)}

			{activeSubTab === 'suppressions' && (
				suppLoading ? <ToolsSkeleton /> : (
				<div className="space-y-6">
					<Card title="Bounce & Manual Suppression List" subtitle="Recipients on this list are blocked automatically from future non-test emails to protect your domain reputation.">
						<form onSubmit={addSuppression} className="grid grid-cols-1 sm:grid-cols-3 gap-3 mb-5 pb-5 border-b border-slate-100 items-end">
							<Field label="Email Address to Block">
								<input
									type="email"
									required
									placeholder="bounced@example.com"
									value={suppEmail}
									onChange={(e) => setSuppEmail(e.target.value)}
									className="w-full rounded-xl border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900"
								/>
							</Field>
							<Field label="Reason (optional)">
								<input
									type="text"
									placeholder="Hard bounce / unsubscribed"
									value={suppReason}
									onChange={(e) => setSuppReason(e.target.value)}
									className="w-full rounded-xl border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900"
								/>
							</Field>
							<div>
								<Button type="submit" className="w-full sm:w-auto">Add to Suppression List</Button>
							</div>
						</form>

						<div className="flex flex-wrap items-center justify-between gap-3 mb-4">
							<span className="text-xs text-slate-600">{suppressions.total} suppressed address(es)</span>
							<div className="flex gap-2">
								<input
									type="search"
									value={suppSearch}
									onChange={(e) => setSuppSearch(e.target.value)}
									placeholder="Search email or reason..."
									className="rounded-xl border border-zinc-300 bg-white px-3 py-1.5 text-sm text-zinc-900"
								/>
								<Button size="sm" variant="secondary" onClick={() => loadSuppressions(suppSearch)}>Search</Button>
							</div>
						</div>

						<div className="overflow-x-auto -mx-5">
							<table className="w-full text-left border-collapse text-sm">
								<thead>
									<tr className="border-b border-slate-200 text-xs uppercase text-slate-500 bg-slate-50/70">
										<th className="py-2.5 px-5 font-medium">Email</th>
										<th className="py-2.5 px-3 font-medium">Source</th>
										<th className="py-2.5 px-3 font-medium">Reason</th>
										<th className="py-2.5 px-3 font-medium">Added</th>
										<th className="py-2.5 px-5 font-medium text-right">Action</th>
									</tr>
								</thead>
								<tbody className="divide-y divide-slate-100">
									{!suppressions.items.length ? (
										<tr><td colSpan={5} className="py-8 px-5 text-center text-slate-500">No suppressed recipients recorded.</td></tr>
									) : (
										suppressions.items.map((item) => (
											<tr key={item.id}>
												<td className="py-3 px-5 font-medium text-slate-900">{item.email}</td>
												<td className="py-3 px-3 text-xs uppercase text-violet-700 font-semibold">{item.source}</td>
												<td className="py-3 px-3 text-xs text-slate-600">{item.reason || '—'}</td>
												<td className="py-3 px-3 text-xs text-slate-500 tabular-nums whitespace-nowrap">{item.created_at}</td>
												<td className="py-3 px-5 text-right">
													<Button size="sm" variant="secondary" onClick={() => removeSuppression(item.id)}>Unblock</Button>
												</td>
											</tr>
										))
									)}
								</tbody>
							</table>
						</div>
					</Card>
				</div>
				)
			)}

			<ConfirmModal
				open={confirmClearDebug}
				title="Delete All Debug Events?"
				message="Permanently truncate all recorded debug and error events?"
				onConfirm={clearDebugEvents}
				onCancel={() => setConfirmClearDebug(false)}
			/>
		</div>
	);
}
