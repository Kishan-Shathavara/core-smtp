import React, { useEffect, useState, useCallback } from 'react';
import {
	Mail,
	Layers,
	GitBranch,
	FileText,
	Bell,
	Sliders,
	Cog,
	Plus,
	Trash2,
	ArrowUpCircle,
	CheckCircle2,
	AlertTriangle,
	XCircle,
	Copy,
	Send,
	ShieldCheck,
	RotateCcw,
} from 'lucide-react';
import { apiRequest, notifyLogsUpdated } from '../api';
import { Card, Button, Toggle, Field, ConfirmModal } from '../components/UI';
import { SettingsSkeleton } from '../components/Skeletons';
import MailerLogo from '../components/MailerLogo';
import MailerSetupGuide from '../components/MailerSetupGuide';

const SUB_TABS = [
	{ id: 'general', label: 'Primary Mailer', icon: Mail },
	{ id: 'connections', label: 'Connections', icon: Layers },
	{ id: 'routing', label: 'Smart Routing', icon: GitBranch },
	{ id: 'logs', label: 'Logging & Webhooks', icon: FileText },
	{ id: 'alerts', label: 'Alerts', icon: Bell },
	{ id: 'control', label: 'Email Controls', icon: Sliders },
	{ id: 'misc', label: 'Misc & Rate Limits', icon: Cog },
];

export default function SettingsView({ bootstrap, activeSubTab, setActiveSubTab, notify, refreshBootstrap }) {
	const [connectionId, setConnectionId] = useState('primary');
	const [settings, setSettings] = useState(null);
	const [loading, setLoading] = useState(true);
	const [saving, setSaving] = useState(false);
	const [resetting, setResetting] = useState(false);
	const [preflight, setPreflight] = useState(null);
	const [newConn, setNewConn] = useState({ name: '', mailer: 'smtp', from_email: '' });
	const [sesInput, setSesInput] = useState('');
	const [confirmAction, setConfirmAction] = useState(null);
	const [alertResults, setAlertResults] = useState(null);
	const [testingAlerts, setTestingAlerts] = useState(false);

	const load = useCallback(async (cid = connectionId) => {
		setLoading(true);
		try {
			const res = await apiRequest(`/admin/settings?connection_id=${encodeURIComponent(cid)}`);
			setSettings(res);
			if (res?.oauth_notice?.message) {
				notify(res.oauth_notice.message, res.oauth_notice.ok ? 'success' : 'error');
			}
		} catch (e) {
			notify(e.message, 'error');
		} finally {
			setLoading(false);
		}
	}, [connectionId, notify]);

	useEffect(() => {
		load(connectionId);
	}, [connectionId, load]);

	const save = async (partialPayload = null) => {
		if (!settings) return;
		setSaving(true);
		try {
			const payload = partialPayload || {
				connection_id: connectionId,
				connection_name: settings.connection_name,
				mail: settings.mail,
				providers: settings.providers,
				backup_connection: settings.backup_connection,
				smart_routing: settings.smart_routing,
				logs: settings.logs,
				alerts: settings.alerts,
				control: settings.control,
				general: settings.general,
				rate_limit: settings.rate_limit,
				debug_events: settings.debug_events,
			};
			const res = await apiRequest('/admin/settings', { method: 'POST', body: payload });
			setSettings(res);
			await refreshBootstrap();
			notify('Settings saved successfully.', 'success');
		} catch (e) {
			notify(e.message, 'error');
		} finally {
			setSaving(false);
		}
	};

	const performResetMailer = async () => {
		setConfirmAction(null);
		setResetting(true);
		try {
			const res = await apiRequest('/admin/settings/reset-mailer', {
				method: 'POST',
				body: { connection_id: connectionId },
			});
			setSettings(res);
			setPreflight(null);
			await refreshBootstrap();
			notify('All mailer settings deleted and reset to Default (none).', 'success');
		} catch (e) {
			notify(e.message || 'Failed to reset mailer configuration.', 'error');
		} finally {
			setResetting(false);
		}
	};

	const runPreflight = async () => {
		setPreflight({ loading: true });
		try {
			const res = await apiRequest('/admin/preflight', {
				method: 'POST',
				body: { connection_id: connectionId },
			});
			setPreflight(res);
			notify(res.message, res.ok ? 'success' : 'warning');
		} catch (e) {
			setPreflight({ ok: false, message: e.message });
			notify(e.message, 'error');
		}
	};

	const createAdditionalConnection = async (e) => {
		e.preventDefault();
		if (!newConn.name.trim()) return;
		try {
			const res = await apiRequest('/admin/connections', { method: 'POST', body: newConn });
			setNewConn({ name: '', mailer: 'smtp', from_email: '' });
			await refreshBootstrap();
			setConnectionId(res.id);
			setActiveSubTab('general');
			notify('Additional connection created. Configure its credentials below.', 'success');
		} catch (e2) {
			notify(e2.message, 'error');
		}
	};

	const promoteConnection = async (id) => {
		try {
			await apiRequest(`/admin/connections/${encodeURIComponent(id)}/promote`, { method: 'POST' });
			await refreshBootstrap();
			setConnectionId('primary');
			await load('primary');
			notify('Connection promoted to Primary.', 'success');
		} catch (e) {
			notify(e.message, 'error');
		}
	};

	const deleteConnection = async (id) => {
		setConfirmAction(null);
		try {
			await apiRequest(`/admin/connections/${encodeURIComponent(id)}`, { method: 'DELETE' });
			await refreshBootstrap();
			if (connectionId === id) setConnectionId('primary');
			await load('primary');
			notify('Connection deleted.', 'success');
		} catch (e) {
			notify(e.message, 'error');
		}
	};

	const disconnectOAuth = async (provider) => {
		try {
			await apiRequest(`/admin/oauth/${provider}/disconnect`, {
				method: 'POST',
				body: { connection_id: connectionId },
			});
			await load(connectionId);
			notify('OAuth connection disconnected.', 'info');
		} catch (e) {
			notify(e.message, 'error');
		}
	};

	const sesAction = async (action, identity = '') => {
		try {
			const res = await apiRequest('/admin/amazonses/identities', {
				method: 'POST',
				body: { connection_id: connectionId, action, identity },
			});
			if (action === 'create' && res.ok) {
				setSesInput('');
				notify(`Identity ${identity} submitted for verification.`, 'success');
			}
			await load(connectionId);
		} catch (e) {
			notify(e.message, 'error');
		}
	};

	const testAlerts = async () => {
		if (testingAlerts) return;
		setTestingAlerts(true);
		try {
			const res = await apiRequest('/admin/tools/test-alerts', {
				method: 'POST',
				body: { alerts: settings?.alerts || {} },
			});
			setAlertResults(res);
			if (res.no_channels) {
				notify(res.message || 'No alert channels are enabled.', 'warning');
			} else if (res.ok) {
				notify(res.message || 'Test alerts delivered.', 'success');
			} else if ((res.passed_count || 0) > 0) {
				notify(res.message || 'Some test alerts failed.', 'warning');
			} else {
				notify(res.message || 'Test alert delivery failed.', 'error');
			}
			notifyLogsUpdated();
		} catch (e) {
			notify(e.message || 'Failed to run test alerts.', 'error');
		} finally {
			setTestingAlerts(false);
		}
	};

	const providers = bootstrap?.providers || [];
	const currentMailer = settings?.mail?.mailer || 'mail';
	const currentProviderObj = providers.find((p) => p.slug === currentMailer);
	const additionalConns = (settings?.connections || bootstrap?.connections || []).filter((c) => !c.is_primary);

	if (loading && !settings) {
		return <SettingsSkeleton />;
	}

	return (
		<div className="space-y-6">
				{activeSubTab === 'general' && settings && (
					<>
						<Card
							title={settings.is_primary ? 'Primary Connection' : `Editing: ${settings.connection_name}`}
							subtitle="Configure sender identity, choose your mailer transport, and verify connectivity."
							action={
								<div className="flex items-center gap-2">
									<select
										value={connectionId}
										onChange={(e) => setConnectionId(e.target.value)}
										className="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-medium"
									>
										{(settings.connections || []).map((c) => (
											<option key={c.id} value={c.id}>
												{c.title}
											</option>
										))}
									</select>
									<Button variant="secondary" size="sm" onClick={runPreflight} loading={preflight?.loading}>
										<ShieldCheck className="w-3.5 h-3.5" /> Verify
									</Button>
								</div>
							}
						>
							{preflight && !preflight.loading && (
								<div
									className={`mb-5 p-3.5 rounded-lg border text-sm flex items-start gap-2.5 ${
										preflight.ok
											? 'bg-emerald-50 border-emerald-200 text-emerald-800'
											: 'bg-amber-50 border-amber-200 text-amber-800'
									}`}
								>
									{preflight.ok ? <CheckCircle2 className="w-4 h-4 mt-0.5 shrink-0" /> : <AlertTriangle className="w-4 h-4 mt-0.5 shrink-0" />}
									<div>
										<p className="m-0 font-medium">{preflight.message}</p>
										{(preflight.warnings || []).map((w, idx) => (
											<p key={idx} className="m-0 mt-1 text-xs">{w}</p>
										))}
									</div>
								</div>
							)}

							<div className="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
								{!settings.is_primary && (
									<div className="md:col-span-2">
										<Field label="Connection Nickname">
											<input
												type="text"
												value={settings.connection_name || ''}
												onChange={(e) => setSettings({ ...settings, connection_name: e.target.value })}
												className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
											/>
										</Field>
									</div>
								)}
								<Field label="From Email" locked={Boolean(settings.const_locked?.['mail.from_email'])}>
									<input
										type="email"
										value={settings.mail?.from_email || ''}
										onChange={(e) => setSettings({ ...settings, mail: { ...settings.mail, from_email: e.target.value } })}
										className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
									/>
									<div className="pt-1.5">
										<Toggle
											checked={settings.mail?.from_email_force}
											onChange={(v) => setSettings({ ...settings, mail: { ...settings.mail, from_email_force: v } })}
											label="Force From Email"
										/>
									</div>
								</Field>
								<Field label="From Name" locked={Boolean(settings.const_locked?.['mail.from_name'])}>
									<input
										type="text"
										value={settings.mail?.from_name || ''}
										onChange={(e) => setSettings({ ...settings, mail: { ...settings.mail, from_name: e.target.value } })}
										className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
									/>
									<div className="pt-1.5">
										<Toggle
											checked={settings.mail?.from_name_force}
											onChange={(v) => setSettings({ ...settings, mail: { ...settings.mail, from_name_force: v } })}
											label="Force From Name"
										/>
									</div>
								</Field>
							</div>

							<div className="mb-6">
								<Toggle
									checked={settings.mail?.return_path}
									onChange={(v) => setSettings({ ...settings, mail: { ...settings.mail, return_path: v } })}
									label="Return Path"
									description="Set the bounce return-path to match the From Email address."
								/>
							</div>

							<div className="mb-6 flex flex-col gap-3.5">
								<h3 className="text-sm font-semibold text-zinc-900 m-0">Select Mailer Transport</h3>
								<div className="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-2.5">
									{providers.map((p) => {
										const active = currentMailer === p.slug;
										return (
											<button
												key={p.slug}
												type="button"
												onClick={() => setSettings((prev) => ({ ...prev, mail: { ...(prev?.mail || {}), mailer: p.slug } }))}
												className={`p-3 rounded-xl border text-left transition-all cursor-pointer flex items-center gap-2.5 ${
													active
														? 'border-violet-600 bg-violet-50/80 ring-2 ring-violet-600/20'
														: 'border-zinc-200/85 bg-white hover:border-zinc-300 hover:bg-zinc-50'
												}`}
											>
												<MailerLogo slug={p.slug} size="sm" />
												<div className="min-w-0 flex-1">
													<span className={`block text-sm font-semibold truncate ${active ? 'text-violet-800' : 'text-zinc-800'}`}>
														{p.title}
													</span>
													{p.recommended && (
														<span className="inline-block mt-0.5 text-[10px] font-semibold uppercase tracking-wide px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-700">
															Recommended
														</span>
													)}
												</div>
											</button>
										);
									})}
								</div>
							</div>

							{currentProviderObj && (
								<div className="p-5 rounded-2xl bg-slate-50/80 border border-slate-200/80 space-y-4">
									<div className="flex items-center gap-3">
										<MailerLogo slug={currentMailer} size="md" />
										<div>
											<h3 className="text-sm font-semibold text-slate-900 m-0">{currentProviderObj.title} Configuration</h3>
											<p className="text-xs text-slate-500 mt-0.5 mb-0">{currentProviderObj.description}</p>
										</div>
									</div>

									<MailerSetupGuide
										key={currentMailer}
										slug={currentMailer}
										title={currentProviderObj.title}
									/>

									<div className="grid grid-cols-1 md:grid-cols-2 gap-4">
										{Object.entries(currentProviderObj.fields || {}).map(([key, schema]) => {
											const val = settings.providers?.[currentMailer]?.[key] ?? schema.default ?? '';
											const locked = Boolean(settings.const_locked?.[`${currentMailer}.${key}`]);
											const updateField = (nextVal) =>
												setSettings((prev) => ({
													...prev,
													providers: {
														...(prev?.providers || {}),
														[currentMailer]: {
															...(prev?.providers?.[currentMailer] || {}),
															[key]: nextVal,
														},
													},
												}));

											if (schema.type === 'toggle') {
												return (
													<div key={key} className="md:col-span-2">
														<Toggle checked={Boolean(val)} onChange={updateField} label={schema.label} disabled={locked} />
													</div>
												);
											}

											if (schema.type === 'select' || schema.type === 'radio') {
												return (
													<Field key={key} label={schema.label} locked={locked}>
														<select
															value={String(val)}
															disabled={locked}
															onChange={(e) => updateField(e.target.value)}
															className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
														>
															{Object.entries(schema.options || {}).map(([ov, ol]) => (
																<option key={ov} value={ov}>{ol}</option>
															))}
														</select>
													</Field>
												);
											}

											return (
												<Field key={key} label={schema.label} locked={locked}>
													<input
														type={schema.sensitive ? 'password' : schema.type === 'number' ? 'number' : 'text'}
														value={String(val)}
														disabled={locked}
														onChange={(e) => updateField(schema.type === 'number' ? Number(e.target.value) : e.target.value)}
														className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
													/>
												</Field>
											);
										})}
									</div>

									{currentProviderObj.has_oauth && settings.oauth?.[currentMailer] && (
										<div className="pt-3 border-t border-slate-200 space-y-2">
											<div className="flex flex-wrap items-center gap-2 text-xs text-slate-600">
												<span>Authorized Redirect URI:</span>
												<code className="px-2 py-1 rounded bg-white border border-slate-200 text-slate-800">
													{settings.oauth[currentMailer].redirect_uri}
												</code>
												<Button
													size="sm"
													variant="ghost"
													aria-label="Copy Redirect URI"
													onClick={() => {
														navigator.clipboard?.writeText(settings.oauth[currentMailer].redirect_uri);
														notify('Redirect URI copied.', 'info');
													}}
												>
													<Copy className="w-3.5 h-3.5" />
												</Button>
											</div>
											<div className="flex flex-wrap items-center gap-2">
												{settings.oauth[currentMailer].connected ? (
													<>
														<span className="text-xs font-semibold px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-700">
															OAuth Connected
														</span>
														{settings.oauth[currentMailer].user_details?.email && (
															<span className="text-xs text-slate-600 font-medium">
																{settings.oauth[currentMailer].user_details.email}
															</span>
														)}
														<Button size="sm" variant="secondary" onClick={() => disconnectOAuth(currentMailer)}>
															Disconnect
														</Button>
													</>
												) : settings.oauth[currentMailer].auth_url ? (
													<div className="flex flex-wrap items-center gap-2.5">
														<Button variant="primary" size="md" href={settings.oauth[currentMailer].auth_url}>
															Authorize {currentProviderObj.title}
														</Button>
														<span className="text-xs text-amber-700 font-medium">
															Authorization required before sending emails. Save credentials first if edited above.
														</span>
													</div>
												) : (
													<span className="text-xs text-slate-500">
														Save your Client ID and Client Secret first to generate the OAuth authorization link.
													</span>
												)}
											</div>
										</div>
									)}

									{currentMailer === 'amazonses' && (
										<div className="pt-4 border-t border-zinc-200 flex flex-col gap-3">
											<h4 className="text-xs font-semibold uppercase tracking-wide text-zinc-600 m-0">
												Amazon SES Verified Identities
											</h4>
											<div className="flex gap-2">
												<input
													type="text"
													value={sesInput}
													onChange={(e) => setSesInput(e.target.value)}
													placeholder="domain.com or sender@domain.com"
													className="flex-1 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm"
												/>
												<Button size="sm" variant="secondary" onClick={() => sesAction('create', sesInput)}>
													Verify Identity
												</Button>
											</div>
											{(settings.ses_identities?.identities || []).length > 0 && (
												<ul className="space-y-1.5 m-0 list-none p-0 text-xs">
													{settings.ses_identities.identities.map((idObj) => (
														<li key={idObj.IdentityName} className="flex items-center justify-between p-2 rounded bg-white border border-slate-200">
															<span>
																<strong>{idObj.IdentityName}</strong> · {idObj.SendingEnabled ? 'Verified' : 'Pending'}
															</span>
															<Button
																size="sm"
																variant="dangerOutline"
																onClick={() => sesAction('delete', idObj.IdentityName)}
															>
																Remove
															</Button>
														</li>
													))}
												</ul>
											)}
										</div>
									)}
								</div>
							)}

							{settings.is_primary && (
								<div className="mt-6 pt-5 border-t border-slate-200">
									<Field label="Backup Fallback Connection" hint="Automatically retries failed sends through this secondary connection.">
										<select
											value={settings.backup_connection?.connection_id || ''}
											onChange={(e) => setSettings({ ...settings, backup_connection: { connection_id: e.target.value } })}
											className="w-full max-w-md rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
										>
											<option value="">None (disabled)</option>
											{additionalConns.map((c) => (
												<option key={c.id} value={c.id}>{c.title}</option>
											))}
										</select>
									</Field>
								</div>
							)}

							<div className="mt-6 flex flex-wrap items-center justify-between gap-3">
								<Button
									variant="dangerOutline"
									loading={resetting}
									disabled={saving || resetting || Boolean(settings.const_locked?.['mail.mailer'])}
									onClick={() =>
										setConfirmAction({
											title: 'Reset Mailer Configuration?',
											message:
												'This will permanently delete all configured mailer credentials, API keys, SMTP passwords, and OAuth tokens for this connection and reset the active mailer to Default (none).',
											confirmLabel: 'Reset Mailer',
											variant: 'danger',
											onConfirm: performResetMailer,
										})
									}
								>
									<RotateCcw className="w-3.5 h-3.5" /> Reset Mailer
								</Button>
								<Button onClick={() => save()} loading={saving} disabled={resetting}>Save Settings</Button>
							</div>
						</Card>
					</>
				)}

				{activeSubTab === 'connections' && settings && (
					<div className="space-y-6">
						<Card title="Additional Connections" subtitle="Create secondary transports for Smart Routing or Backup fallback.">
							{!additionalConns.length ? (
								<p className="text-sm text-slate-500 m-0">No additional connections yet.</p>
							) : (
								<div className="space-y-2.5">
									{additionalConns.map((c) => (
										<div key={c.id} className="flex flex-wrap items-center justify-between gap-3 p-3.5 rounded-xl border border-slate-200/80 bg-slate-50/60">
											<div className="flex items-center gap-3">
												<MailerLogo slug={c.mailer} size="sm" />
												<div>
													<p className="text-sm font-semibold text-slate-900 m-0">{c.name}</p>
													<p className="text-xs text-slate-500 m-0">{c.title}</p>
												</div>
											</div>
											<div className="flex items-center gap-2">
												<Button
													size="sm"
													variant="secondary"
													onClick={() => {
														setConnectionId(c.id);
														setActiveSubTab('general');
													}}
												>
													Configure
												</Button>
												<Button size="sm" variant="secondary" onClick={() => promoteConnection(c.id)}>
													<ArrowUpCircle className="w-3.5 h-3.5" /> Make Primary
												</Button>
												<Button
													size="sm"
													variant="danger"
													onClick={() =>
														setConfirmAction({
															title: 'Delete Connection?',
															message: `Delete "${c.name}"? Any Smart Routing or Backup rules pointing to it will be cleaned up.`,
															onConfirm: () => deleteConnection(c.id),
														})
													}
												>
													<Trash2 className="w-3.5 h-3.5" />
												</Button>
											</div>
										</div>
									))}
								</div>
							)}
						</Card>

						<Card title="Create Additional Connection">
							<form onSubmit={createAdditionalConnection} className="grid grid-cols-1 md:grid-cols-3 gap-4">
								<Field label="Connection Nickname">
									<input
										type="text"
										required
										placeholder="e.g. Marketing Resend"
										value={newConn.name}
										onChange={(e) => setNewConn({ ...newConn, name: e.target.value })}
										className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
									/>
								</Field>
								<Field label="Mailer">
									<select
										value={newConn.mailer}
										onChange={(e) => setNewConn({ ...newConn, mailer: e.target.value })}
										className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
									>
										{providers.map((p) => (
											<option key={p.slug} value={p.slug}>{p.title}</option>
										))}
									</select>
								</Field>
								<Field label="From Email">
									<input
										type="email"
										placeholder="news@example.com"
										value={newConn.from_email}
										onChange={(e) => setNewConn({ ...newConn, from_email: e.target.value })}
										className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
									/>
								</Field>
								<div className="md:col-span-3 flex justify-end">
									<Button type="submit">
										<Plus className="w-4 h-4" /> Create Connection
									</Button>
								</div>
							</form>
						</Card>
					</div>
				)}

				{activeSubTab === 'routing' && settings && (
					<SmartRoutingPanel
						settings={settings}
						setSettings={setSettings}
						bootstrap={bootstrap}
						additionalConns={additionalConns}
						onSave={() => save()}
						saving={saving}
					/>
				)}

				{activeSubTab === 'logs' && settings && (
					<Card title="Email Log & Webhook Settings">
						<div className="space-y-4">
							<Toggle
								checked={settings.logs?.enabled}
								onChange={(v) => setSettings({ ...settings, logs: { ...settings.logs, enabled: v } })}
								label="Enable Email Logging"
								description="Record metadata and delivery status for every outgoing WordPress email."
							/>
							<Toggle
								checked={settings.logs?.log_email_content}
								onChange={(v) => setSettings({ ...settings, logs: { ...settings.logs, log_email_content: v } })}
								label="Log Email Content"
								description="Store HTML and plain-text email bodies for inspection and resending."
							/>
							<Toggle
								checked={settings.logs?.log_blocked_emails}
								onChange={(v) => setSettings({ ...settings, logs: { ...settings.logs, log_blocked_emails: v } })}
								label="Log Blocked Emails"
								description="Record emails blocked while Do Not Send mode is active."
							/>
							<Toggle
								checked={settings.logs?.save_attachments}
								onChange={(v) => setSettings({ ...settings, logs: { ...settings.logs, save_attachments: v } })}
								label="Save Attachments"
								description="Store MD5-deduplicated email attachments in protected uploads storage."
							/>
							<Toggle
								checked={settings.logs?.open_email_tracking}
								onChange={(v) => setSettings({ ...settings, logs: { ...settings.logs, open_email_tracking: v } })}
								label="Open Email Tracking"
								description="Embed an HMAC-signed 1x1 tracking pixel in HTML emails."
							/>
							<Toggle
								checked={settings.logs?.click_link_tracking}
								onChange={(v) => setSettings({ ...settings, logs: { ...settings.logs, click_link_tracking: v } })}
								label="Click Link Tracking"
								description="Wrap HTML links with HMAC-signed tracking redirects."
							/>
							{(settings.logs?.open_email_tracking || settings.logs?.click_link_tracking) &&
								/(^localhost$|^127\.|\.(?:test|local|localhost|example|invalid)$)/i.test(bootstrap?.site_domain || '') && (
									<div className="flex items-start gap-2.5 rounded-xl border border-amber-200 bg-amber-50/80 px-3.5 py-2.5 text-xs text-amber-900">
										<AlertTriangle className="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
										<span>
											This site uses a local domain (<strong>{bootstrap?.site_domain}</strong>). External email inboxes (Gmail, Outlook, Yahoo) cannot reach local tracking URLs—tracking events will only record when opened on this machine or on a public site domain.
										</span>
									</div>
								)}
							<Field label="Log Retention Period">
								<select
									value={Number(settings.logs?.log_retention_period || 0)}
									onChange={(e) => setSettings({ ...settings, logs: { ...settings.logs, log_retention_period: Number(e.target.value) } })}
									className="w-full max-w-xs rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
								>
									<option value={0}>Forever</option>
									<option value={86400}>1 Day</option>
									<option value={604800}>1 Week</option>
									<option value={2592000}>1 Month</option>
									<option value={15552000}>6 Months</option>
									<option value={31536000}>1 Year</option>
								</select>
							</Field>
							{currentProviderObj?.webhook_url && (
								<div className="p-3.5 rounded-lg bg-slate-50 border border-slate-200 text-xs space-y-2">
									<div className="flex flex-wrap items-center justify-between gap-2">
										<p className="font-semibold text-slate-700 m-0">Webhook Callback URL ({currentProviderObj.title})</p>
										<div className="flex items-center gap-1.5">
											<Button
												size="sm"
												variant="ghost"
												onClick={() => {
													navigator.clipboard?.writeText(currentProviderObj.webhook_url);
													notify('Secured webhook URL copied.', 'info');
												}}
											>
												<Copy className="w-3.5 h-3.5" /> Copy URL
											</Button>
											{currentProviderObj?.can_auto_register_webhook && (
												<Button
													size="sm"
													variant="secondary"
													onClick={async () => {
														try {
															const res = await apiRequest(`/admin/webhooks/${currentProviderObj.slug}/register`, {
																method: 'POST',
																body: { connection_id: selectedConn },
															});
															notify(res.message || 'Webhook registered!', res.ok ? 'success' : 'error');
														} catch (err) {
															notify(err.message, 'error');
														}
													}}
												>
													Auto-Register Webhook
												</Button>
											)}
										</div>
									</div>
									<code className="block break-all text-slate-900">{currentProviderObj.webhook_url}</code>
									<p className="text-[11px] text-slate-500 m-0">
										Includes a unique security token—keep this callback URL private.
									</p>
								</div>
							)}
						</div>
						<div className="mt-6 flex justify-end">
							<Button onClick={() => save()} loading={saving}>Save Log Settings</Button>
						</div>
					</Card>
				)}

				{activeSubTab === 'alerts' && settings && (
					<Card
						title="Alerts & Failure Notifications"
						subtitle="Get notified within seconds across 7 direct channels with built-in 5-minute deduplication."
						action={
							<Button variant="secondary" size="sm" onClick={testAlerts} loading={testingAlerts}>
								<Send className="w-3.5 h-3.5" /> Test Alerts
							</Button>
						}
					>
						<div className="space-y-5">
							<Toggle
								checked={settings.alerts?.alert_events?.email_hard_bounced}
								onChange={(v) =>
									setSettings({
										...settings,
										alerts: { ...settings.alerts, alert_events: { email_hard_bounced: v } },
									})
								}
								label="Alert on Hard Bounce Detection"
								description="Fire alert notifications when webhooks or verification detect a hard bounce."
							/>

							{alertResults && (
								alertResults.no_channels ? (
									<div
										role="status"
										className="flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50/80 px-4 py-3 text-sm text-amber-900"
									>
										<AlertTriangle className="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
										<div className="space-y-0.5">
											<div className="font-semibold">No Alert Channels Enabled</div>
											<div className="text-xs text-amber-800">{alertResults.message}</div>
										</div>
									</div>
								) : (
									<div className="rounded-xl border border-zinc-200 bg-zinc-50/70 p-4 space-y-3">
										<div className="flex flex-wrap items-center justify-between gap-2">
											<div className="flex items-center gap-2 text-sm font-semibold text-zinc-900">
												{alertResults.ok ? (
													<CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
												) : (alertResults.passed_count || 0) > 0 ? (
													<AlertTriangle className="w-4 h-4 text-amber-600 shrink-0" />
												) : (
													<XCircle className="w-4 h-4 text-rose-600 shrink-0" />
												)}
												<span>{alertResults.message || 'Test alert results'}</span>
											</div>
											<span className="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border border-zinc-200 bg-white text-zinc-700">
												{alertResults.passed_count || 0}/{alertResults.total_count || 0} passed
											</span>
										</div>
										<div className="space-y-2">
											{Object.entries(alertResults.results || {}).map(([slug, r]) => (
												<div
													key={slug}
													className="flex items-start justify-between gap-3 rounded-xl border border-zinc-200/85 bg-white px-3.5 py-2.5"
												>
													<div className="min-w-0">
														<div className="text-xs font-semibold text-zinc-900">{r.label || slug}</div>
														{!r.ok && r.error && (
															<div className="text-xs text-rose-700 mt-0.5 break-words">{r.error}</div>
														)}
													</div>
													<span
														className={`shrink-0 inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold border ${
															r.ok
																? 'bg-emerald-50 text-emerald-700 border-emerald-200'
																: 'bg-rose-50 text-rose-700 border-rose-200'
														}`}
													>
														{r.ok ? 'Delivered' : 'Failed'}
													</span>
												</div>
											))}
										</div>
									</div>
								)
							)}

							<div className="grid grid-cols-1 gap-4">
								<AlertChannelBox
									title="Direct Email Alert"
									enabled={settings.alerts?.alert_email?.enabled}
									onToggle={(v) => setSettings({ ...settings, alerts: { ...settings.alerts, alert_email: { ...settings.alerts.alert_email, enabled: v } } })}
								>
									<div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
										<input
											type="text"
											aria-label="Direct Email Alert recipients"
											placeholder="alerts@example.com (comma-separated, max 3)"
											value={settings.alerts?.alert_email?.send_to || ''}
											onChange={(e) => setSettings({ ...settings, alerts: { ...settings.alerts, alert_email: { ...settings.alerts.alert_email, send_to: e.target.value } } })}
											className="w-full rounded-xl border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 placeholder:text-zinc-400 focus:border-violet-500 focus:outline-none"
										/>
										<select
											aria-label="Direct Email Alert connection"
											value={settings.alerts?.alert_email?.connection_id || ''}
											onChange={(e) => setSettings({ ...settings, alerts: { ...settings.alerts, alert_email: { ...settings.alerts.alert_email, connection_id: e.target.value } } })}
											className="w-full rounded-xl border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 focus:border-violet-500 focus:outline-none"
										>
											<option value="">Auto (PHP mail() + configured fallback)</option>
											{(settings.connections || bootstrap?.connections || []).map((c) => (
												<option key={c.id} value={c.id}>
													{c.title}
												</option>
											))}
										</select>
									</div>
								</AlertChannelBox>

								{[
									['alert_slack_webhook', 'Slack Incoming Webhook'],
									['alert_discord_webhook', 'Discord Webhook'],
									['alert_teams_webhook', 'Microsoft Teams Webhook'],
									['alert_custom_webhook', 'Custom JSON Webhook (SSRF-Protected)'],
								].map(([key, label]) => (
									<AlertChannelBox
										key={key}
										title={label}
										enabled={settings.alerts?.[key]?.enabled}
										onToggle={(v) => setSettings({ ...settings, alerts: { ...settings.alerts, [key]: { ...settings.alerts[key], enabled: v } } })}
									>
										<input
											type="url"
											placeholder="https://..."
											value={settings.alerts?.[key]?.webhook_url || ''}
											onChange={(e) => setSettings({ ...settings, alerts: { ...settings.alerts, [key]: { ...settings.alerts[key], webhook_url: e.target.value } } })}
											className="w-full rounded-xl border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 placeholder:text-zinc-400 focus:border-violet-500 focus:outline-none"
										/>
									</AlertChannelBox>
								))}

								<AlertChannelBox
									title="Twilio SMS"
									enabled={settings.alerts?.alert_twilio_sms?.enabled}
									onToggle={(v) => setSettings({ ...settings, alerts: { ...settings.alerts, alert_twilio_sms: { ...settings.alerts.alert_twilio_sms, enabled: v } } })}
								>
									<div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
										{[
											['account_sid', 'Account SID', 'text'],
											['auth_token', 'Auth Token', 'password'],
											['from_phone_number', 'From (+1...)', 'text'],
											['to_phone_number', 'To (+1...)', 'text'],
										].map(([fk, ph, tp]) => (
											<input
												key={fk}
												type={tp}
												placeholder={ph}
												value={settings.alerts?.alert_twilio_sms?.[fk] || ''}
												onChange={(e) => setSettings({ ...settings, alerts: { ...settings.alerts, alert_twilio_sms: { ...settings.alerts.alert_twilio_sms, [fk]: e.target.value } } })}
												className="rounded-xl border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 placeholder:text-zinc-400 focus:border-violet-500 focus:outline-none"
											/>
										))}
									</div>
								</AlertChannelBox>

								<AlertChannelBox
									title="WhatsApp Cloud API"
									enabled={settings.alerts?.alert_whatsapp?.enabled}
									onToggle={(v) => setSettings({ ...settings, alerts: { ...settings.alerts, alert_whatsapp: { ...settings.alerts.alert_whatsapp, enabled: v } } })}
								>
									<div className="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
										{[
											['access_token', 'Access Token', 'password'],
											['phone_number_id', 'Phone Number ID', 'text'],
											['to_phone_number', 'Recipient Phone', 'text'],
										].map(([fk, ph, tp]) => (
											<input
												key={fk}
												type={tp}
												placeholder={ph}
												value={settings.alerts?.alert_whatsapp?.[fk] || ''}
												onChange={(e) => setSettings({ ...settings, alerts: { ...settings.alerts, alert_whatsapp: { ...settings.alerts.alert_whatsapp, [fk]: e.target.value } } })}
												className="rounded-xl border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 placeholder:text-zinc-400 focus:border-violet-500 focus:outline-none"
											/>
										))}
									</div>
								</AlertChannelBox>
							</div>
						</div>
						<div className="mt-6 flex justify-end">
							<Button onClick={() => save()} loading={saving}>Save Alert Settings</Button>
						</div>
					</Card>
				)}

				{activeSubTab === 'control' && settings && (
					<Card title="WordPress Core Email Controls" subtitle="Toggle ON to suppress specific automatic WordPress core notification emails.">
						<div className="flex flex-col gap-6">
							{Object.entries(bootstrap?.control_sections || {}).map(([secKey, sec]) => {
								if (sec.multisite && !bootstrap?.is_multisite) return null;
								return (
									<div key={secKey} className="flex flex-col gap-3.5 pb-5 border-b border-zinc-100 last:border-b-0 last:pb-0">
										<h3 className="text-sm font-semibold text-zinc-900 m-0">{sec.title}</h3>
										<div className="grid grid-cols-1 md:grid-cols-2 gap-3.5">
											{Object.entries(sec.items || {}).map(([k, label]) => (
												<Toggle
													key={k}
													checked={Boolean(settings.control?.[k])}
													onChange={(v) => setSettings({ ...settings, control: { ...settings.control, [k]: v } })}
													label={label}
												/>
											))}
										</div>
									</div>
								);
							})}
						</div>
						<div className="mt-6 flex justify-end">
							<Button onClick={() => save()} loading={saving}>Save Email Controls</Button>
						</div>
					</Card>
				)}

				{activeSubTab === 'misc' && settings && (
					<Card title="Miscellaneous, Queue & Rate Limiting">
						<div className="space-y-4">
							<Toggle
								checked={settings.general?.do_not_send}
								onChange={(v) => setSettings({ ...settings, general: { ...settings.general, do_not_send: v } })}
								label="Do Not Send (Staging Safety)"
								description="Block all non-test outgoing WordPress emails."
							/>
							<Toggle
								checked={settings.general?.optimize_email_sending_enabled}
								onChange={(v) => setSettings({ ...settings, general: { ...settings.general, optimize_email_sending_enabled: v } })}
								label="Optimize Email Sending (Async Queue)"
								description="Enqueue web-request emails into the database queue to speed up page responses."
							/>
							<Toggle
								checked={settings.general?.auto_suppression ?? true}
								onChange={(v) => setSettings({ ...settings, general: { ...settings.general, auto_suppression: v } })}
								label="Auto-Suppress Hard Bounced Recipients"
								description="Automatically add hard-bounced addresses from webhooks/verifiers to the Suppression List to protect sender reputation."
							/>
							<Toggle
								checked={settings.general?.summary_report_email_disabled}
								onChange={(v) => setSettings({ ...settings, general: { ...settings.general, summary_report_email_disabled: v } })}
								label="Disable Weekly Summary Email"
							/>
							<Toggle
								checked={settings.general?.dashboard_widget_hidden}
								onChange={(v) => setSettings({ ...settings, general: { ...settings.general, dashboard_widget_hidden: v } })}
								label="Hide WordPress Dashboard Widget"
							/>
							<Toggle
								checked={settings.general?.email_delivery_errors_hidden}
								onChange={(v) => setSettings({ ...settings, general: { ...settings.general, email_delivery_errors_hidden: v } })}
								label="Hide Delivery Error Notices & Admin Bar Badge"
							/>
							{bootstrap?.is_multisite && (
								<Toggle
									checked={settings.general?.network_wide}
									onChange={(v) => setSettings({ ...settings, general: { ...settings.general, network_wide: v } })}
									label="Network-Wide Multisite Control"
								/>
							)}
							<Toggle
								checked={settings.general?.uninstall}
								onChange={(v) => setSettings({ ...settings, general: { ...settings.general, uninstall: v } })}
								label="Remove All Data on Uninstall"
								description="Drop custom tables, options, and uploaded attachments when Core SMTP is uninstalled."
							/>
						</div>

						<div className="mt-6 pt-5 border-t border-slate-200 space-y-4">
							<Toggle
								checked={settings.rate_limit?.enabled}
								onChange={(v) => setSettings({ ...settings, rate_limit: { ...settings.rate_limit, enabled: v } })}
								label="Enable Sliding-Window Rate Limiting"
								description="Throttle queued sends across minute, hour, day, week, and month caps (0 = unlimited)."
							/>
							<div className="grid grid-cols-2 sm:grid-cols-5 gap-3">
								{['minute', 'hour', 'day', 'week', 'month'].map((period) => (
									<Field key={period} label={`Per ${period[0].toUpperCase()}${period.slice(1)}`}>
										<input
											type="number"
											min="0"
											value={Number(settings.rate_limit?.[period] || 0)}
											onChange={(e) =>
												setSettings({
													...settings,
													rate_limit: { ...settings.rate_limit, [period]: Number(e.target.value) },
												})
											}
											className="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm tabular-nums"
										/>
									</Field>
								))}
							</div>
						</div>

						<div className="mt-6 flex justify-end">
							<Button onClick={() => save()} loading={saving}>Save Misc Settings</Button>
						</div>
					</Card>
				)}

			<ConfirmModal
				open={Boolean(confirmAction)}
				title={confirmAction?.title || ''}
				message={confirmAction?.message || ''}
				confirmLabel={confirmAction?.confirmLabel || 'Confirm'}
				variant={confirmAction?.variant || 'danger'}
				onConfirm={confirmAction?.onConfirm}
				onCancel={() => setConfirmAction(null)}
			/>
		</div>
	);
}

function AlertChannelBox({ title, enabled, onToggle, children }) {
	return (
		<div className="p-4 rounded-xl border border-zinc-200/85 bg-zinc-50/60 space-y-3">
			<div className="flex items-center justify-between gap-3">
				<span className="text-sm font-semibold text-zinc-900">{title}</span>
				<Toggle checked={Boolean(enabled)} onChange={onToggle} />
			</div>
			{enabled && <div>{children}</div>}
		</div>
	);
}

function SmartRoutingPanel({ settings, setSettings, bootstrap, additionalConns, onSave, saving }) {
	const sr = settings.smart_routing || { enabled: false, routes: [] };
	const props = bootstrap?.routing_properties || {};
	const ops = bootstrap?.routing_operators || {};

	const updateRoutes = (nextRoutes) =>
		setSettings({ ...settings, smart_routing: { ...sr, routes: nextRoutes } });

	const addRoute = () =>
		updateRoutes([
			...(sr.routes || []),
			{
				connection_id: additionalConns[0]?.id || '',
				conditionals: [[{ property: 'subject', operator: 'c', value: '' }]],
			},
		]);

	return (
		<Card
			title="Smart Routing"
			subtitle="Route emails dynamically to Additional Connections using OR-of-AND conditional rule groups."
			action={
				<Button variant="secondary" size="sm" onClick={addRoute}>
					<Plus className="w-3.5 h-3.5" /> Add Route
				</Button>
			}
		>
			<div className="mb-5">
				<Toggle
					checked={sr.enabled}
					onChange={(v) => setSettings({ ...settings, smart_routing: { ...sr, enabled: v } })}
					label="Enable Smart Routing"
				/>
			</div>

			{!(sr.routes || []).length ? (
				<p className="text-sm text-slate-500">No routes defined yet. Click "Add Route" to create one.</p>
			) : (
				<div className="space-y-4">
					{sr.routes.map((route, rIdx) => (
						<div key={rIdx} className="p-4 rounded-xl border border-slate-200 bg-slate-50/60 space-y-3">
							<div className="flex flex-wrap items-center justify-between gap-3">
								<div className="flex items-center gap-2">
									<span className="text-xs font-semibold uppercase text-slate-500">Route #{rIdx + 1} &rarr; Send via</span>
									<select
										value={route.connection_id || ''}
										onChange={(e) => {
											const next = [...sr.routes];
											next[rIdx] = { ...route, connection_id: e.target.value };
											updateRoutes(next);
										}}
										className="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-sm font-medium"
									>
										<option value="">Select connection...</option>
										{additionalConns.map((c) => (
											<option key={c.id} value={c.id}>{c.title}</option>
										))}
									</select>
								</div>
								<Button
									size="sm"
									variant="dangerOutline"
									aria-label="Remove routing rule"
									onClick={() => updateRoutes(sr.routes.filter((_, i) => i !== rIdx))}
								>
									<Trash2 className="w-3.5 h-3.5" />
								</Button>
							</div>

							<div className="space-y-2">
								{(route.conditionals || []).map((group, gIdx) => (
									<div key={gIdx} className="space-y-2">
										{gIdx > 0 && <div className="text-[11px] font-bold uppercase text-amber-700 px-2">OR</div>}
										<div className="p-3 rounded-lg bg-white border border-slate-200 space-y-2">
											{group.map((rule, ruleIdx) => (
												<div key={ruleIdx} className="flex flex-wrap items-center gap-2">
													{ruleIdx > 0 && <span className="text-[11px] font-bold uppercase text-violet-700">AND</span>}
													<select
														value={rule.property || 'subject'}
														onChange={(e) => {
															const next = structuredClone(sr.routes);
															next[rIdx].conditionals[gIdx][ruleIdx].property = e.target.value;
															updateRoutes(next);
														}}
														className="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs"
													>
														{Object.entries(props).map(([pk, pm]) => (
															<option key={pk} value={pk}>{pm.label}</option>
														))}
													</select>
													<select
														value={rule.operator || 'c'}
														onChange={(e) => {
															const next = structuredClone(sr.routes);
															next[rIdx].conditionals[gIdx][ruleIdx].operator = e.target.value;
															updateRoutes(next);
														}}
														className="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs"
													>
														{Object.entries(ops).map(([ok, ol]) => (
															<option key={ok} value={ok}>{ol}</option>
														))}
													</select>
													<input
														type="text"
														value={rule.value || ''}
														placeholder="Match value..."
														onChange={(e) => {
															const next = structuredClone(sr.routes);
															next[rIdx].conditionals[gIdx][ruleIdx].value = e.target.value;
															updateRoutes(next);
														}}
														className="flex-1 min-w-[140px] rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs"
													/>
													<Button
														size="sm"
														variant="ghost"
														onClick={() => {
															const next = structuredClone(sr.routes);
															next[rIdx].conditionals[gIdx].push({ property: 'subject', operator: 'c', value: '' });
															updateRoutes(next);
														}}
													>
														+ AND
													</Button>
												</div>
											))}
										</div>
									</div>
								))}
								<Button
									size="sm"
									variant="secondary"
									onClick={() => {
										const next = structuredClone(sr.routes);
										next[rIdx].conditionals.push([{ property: 'subject', operator: 'c', value: '' }]);
										updateRoutes(next);
									}}
								>
									+ OR Group
								</Button>
							</div>
						</div>
					))}
				</div>
			)}

			<div className="mt-6 flex justify-end">
				<Button onClick={onSave} loading={saving}>Save Routing Rules</Button>
			</div>
		</Card>
	);
}
