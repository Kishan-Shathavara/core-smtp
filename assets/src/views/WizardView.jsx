import React, { useEffect, useState } from 'react';
import { Check, ArrowRight, ArrowLeft, Sparkles, Send, X } from 'lucide-react';
import { apiRequest, notifyLogsUpdated } from '../api';
import { Card, Button, Field, Toggle } from '../components/UI';
import MailerLogo from '../components/MailerLogo';
import MailerSetupGuide from '../components/MailerSetupGuide';

const STEPS = [
	{ num: 1, title: 'Choose Mailer' },
	{ num: 2, title: 'Credentials & Identity' },
	{ num: 3, title: 'Logging & Alerts' },
	{ num: 4, title: 'Verify & Finish' },
];

export default function WizardView({ bootstrap, onNavigate, notify, refreshBootstrap }) {
	const [step, setStep] = useState(1);
	const [mailer, setMailer] = useState('smtp');
	const [fromEmail, setFromEmail] = useState(bootstrap?.admin_email || '');
	const [fromName, setFromName] = useState(bootstrap?.site_name || 'WordPress');
	const [providerFields, setProviderFields] = useState({});
	const [enableLogs, setEnableLogs] = useState(true);
	const [testRecipient, setTestRecipient] = useState(bootstrap?.admin_email || '');
	const [submitting, setSubmitting] = useState(false);
	const [dismissing, setDismissing] = useState(false);
	const [result, setResult] = useState(null);

	useEffect(() => {
		apiRequest('/admin/settings?connection_id=primary')
			.then((res) => {
				if (res.mail?.mailer) setMailer(res.mail.mailer);
				if (res.mail?.from_email) setFromEmail(res.mail.from_email);
				if (res.mail?.from_name) setFromName(res.mail.from_name);
				if (res.providers) setProviderFields(res.providers);
				if (res.logs?.enabled !== undefined) setEnableLogs(Boolean(res.logs.enabled));
			})
			.catch(() => {});
	}, []);

	const providers = bootstrap?.providers || [];
	const currentProvider = providers.find((p) => p.slug === mailer);

	const dismissWizard = async () => {
		setDismissing(true);
		try {
			await apiRequest('/admin/wizard/dismiss', { method: 'POST' });
			await refreshBootstrap();
			onNavigate('dashboard');
		} catch (e) {
			notify(e.message, 'error');
		} finally {
			setDismissing(false);
		}
	};

	const finish = async () => {
		setSubmitting(true);
		try {
			const res = await apiRequest('/admin/wizard/complete', {
				method: 'POST',
				body: {
					connection_id: 'primary',
					mail: { mailer, from_email: fromEmail, from_name: fromName },
					providers: { [mailer]: providerFields[mailer] || {} },
					logs: { enabled: enableLogs, log_email_content: true, log_blocked_emails: true, save_attachments: true },
					test_recipient: testRecipient,
				},
			});
			setResult(res);
			notify('Core SMTP configured successfully!', res.preflight?.ok ? 'success' : 'warning');
			notifyLogsUpdated();
			await refreshBootstrap();
		} catch (e) {
			notify(e.message, 'error');
		} finally {
			setSubmitting(false);
		}
	};

	return (
		<div className="max-w-4xl mx-auto space-y-6">
			<div className="flex flex-wrap items-center justify-between gap-4">
				<div className="flex flex-col gap-1.5 items-start">
					<span className="inline-flex items-center gap-1.5 text-xs font-semibold px-3 py-1 rounded-full bg-violet-50 text-violet-700 border border-violet-200/80">
						<Sparkles className="w-3.5 h-3.5" /> First-Time Setup
					</span>
					<h1 className="text-2xl font-bold tracking-tight text-zinc-900 m-0">Configure Core SMTP in Minutes</h1>
					<p className="text-sm text-slate-500 m-0">
						Self-hosted setup with zero third-party proxy servers or recurring license checks.
					</p>
				</div>
				<Button variant="ghost" size="sm" onClick={dismissWizard} loading={dismissing}>
					<X className="w-4 h-4" /> Skip Setup Wizard
				</Button>
			</div>

			<div className="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
				{STEPS.map((s) => {
					const done = step > s.num;
					const active = step === s.num;
					return (
						<div
							key={s.num}
							className={`p-3 rounded-xl border text-xs font-medium flex items-center gap-2.5 transition-all ${
								active
									? 'bg-violet-600 text-white border-violet-600 shadow-xs'
									: done
										? 'bg-emerald-50 text-emerald-800 border-emerald-200'
										: 'bg-white text-zinc-500 border-zinc-200/80'
							}`}
						>
							<span
								className={`w-5 h-5 rounded-full flex items-center justify-center text-[11px] font-bold shrink-0 ${
									active ? 'bg-white/20 text-white' : done ? 'bg-emerald-200/80 text-emerald-900' : 'bg-slate-100 text-slate-600'
								}`}
							>
								{done ? <Check className="w-3.5 h-3.5" /> : s.num}
							</span>
							<span className="truncate">{s.title}</span>
						</div>
					);
				})}
			</div>

			<Card>
				{step === 1 && (
					<div className="space-y-4">
						<div>
							<h2 className="text-base font-semibold text-slate-900 m-0">Select Your Email Transport</h2>
							<p className="text-xs text-slate-500 mt-0.5 mb-0">Choose an SMTP server or transactional API provider below.</p>
						</div>
						<div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3">
							{providers.map((p) => {
								const active = mailer === p.slug;
								return (
									<button
										key={p.slug}
										type="button"
										onClick={() => setMailer(p.slug)}
										className={`p-3.5 rounded-xl border text-left cursor-pointer transition-all flex items-center gap-3 ${
											active
												? 'border-violet-600 bg-violet-50/80 ring-2 ring-violet-600/20'
												: 'border-zinc-200/80 bg-white hover:border-zinc-300 hover:bg-zinc-50/80'
										}`}
									>
										<MailerLogo slug={p.slug} size="md" />
										<div className="min-w-0 flex-1">
											<div className={`text-sm font-semibold truncate ${active ? 'text-violet-800' : 'text-zinc-900'}`}>
												{p.title}
											</div>
											{p.recommended ? (
												<span className="inline-block mt-0.5 text-[10px] font-semibold uppercase tracking-wide px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-700">
													Recommended
												</span>
											) : (
												<span className="block text-[11px] text-slate-400 truncate">{p.slug}</span>
											)}
										</div>
									</button>
								);
							})}
						</div>
					</div>
				)}

				{step === 2 && (
					<div className="space-y-5">
						<div className="flex items-center gap-3 pb-3 border-b border-slate-100">
							<MailerLogo slug={mailer} size="md" />
							<div>
								<h2 className="text-base font-semibold text-slate-900 m-0">
									Sender Identity & {currentProvider?.title} Settings
								</h2>
								<p className="text-xs text-slate-500 m-0">{currentProvider?.description}</p>
							</div>
						</div>

						<MailerSetupGuide
							key={mailer}
							slug={mailer}
							title={currentProvider?.title}
							compact
						/>

						<div className="grid grid-cols-1 md:grid-cols-2 gap-4">
							<Field label="From Email">
								<input
									type="email"
									value={fromEmail}
									onChange={(e) => setFromEmail(e.target.value)}
									className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
								/>
							</Field>
							<Field label="From Name">
								<input
									type="text"
									value={fromName}
									onChange={(e) => setFromName(e.target.value)}
									className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
								/>
							</Field>
						</div>

						{currentProvider && Object.keys(currentProvider.fields || {}).length > 0 && (
							<div className="grid grid-cols-1 md:grid-cols-2 gap-4 pt-4 border-t border-slate-100">
								{Object.entries(currentProvider.fields).map(([key, schema]) => {
									const val = providerFields[mailer]?.[key] ?? schema.default ?? '';
									const update = (v) =>
										setProviderFields({
											...providerFields,
											[mailer]: { ...(providerFields[mailer] || {}), [key]: v },
										});
									if (schema.type === 'toggle') {
										return (
											<div key={key} className="md:col-span-2">
												<Toggle checked={Boolean(val)} onChange={update} label={schema.label} />
											</div>
										);
									}
									if (schema.type === 'select' || schema.type === 'radio') {
										return (
											<Field key={key} label={schema.label}>
												<select
													value={String(val)}
													onChange={(e) => update(e.target.value)}
													className="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm"
												>
													{Object.entries(schema.options || {}).map(([ov, ol]) => (
														<option key={ov} value={ov}>
															{ol}
														</option>
													))}
												</select>
											</Field>
										);
									}
									return (
										<Field key={key} label={schema.label}>
											<input
												type={schema.sensitive ? 'password' : schema.type === 'number' ? 'number' : 'text'}
												value={String(val)}
												onChange={(e) => update(schema.type === 'number' ? Number(e.target.value) : e.target.value)}
												className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
											/>
										</Field>
									);
								})}
							</div>
						)}
					</div>
				)}

				{step === 3 && (
					<div className="flex flex-col gap-4">
						<h2 className="text-base font-semibold text-zinc-900 m-0">Observability & Reliability</h2>
						<Toggle
							checked={enableLogs}
							onChange={setEnableLogs}
							label="Enable Full Email Logging"
							description="Log every email sent from WordPress, track delivery status, and enable one-click resend."
						/>
					</div>
				)}

				{step === 4 && (
					<div className="flex flex-col gap-4">
						<h2 className="text-base font-semibold text-zinc-900 m-0">Save, Verify & Send Test Email</h2>
						<Field label="Send Test Email To (optional)">
							<input
								type="email"
								value={testRecipient}
								onChange={(e) => setTestRecipient(e.target.value)}
								className="w-full max-w-md rounded-xl border border-slate-300 px-3 py-2 text-sm"
							/>
						</Field>

						{result && (
							<div className="space-y-2 pt-2">
								{result.preflight && (
									<div
										className={`p-3.5 rounded-xl border text-sm ${
											result.preflight.ok ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-amber-50 border-amber-200 text-amber-800'
										}`}
									>
										Preflight: {result.preflight.message}
									</div>
								)}
								{result.test && (
									<div
										className={`p-3.5 rounded-xl border text-sm ${
											result.test.ok ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-rose-50 border-rose-200 text-rose-800'
										}`}
									>
										{result.test.ok ? 'Test email delivered successfully!' : `Test email failed: ${result.test.error}`}
									</div>
								)}
							</div>
						)}
					</div>
				)}

				<div className="flex items-center justify-between pt-6 mt-6 border-t border-slate-100">
					<Button variant="secondary" disabled={step === 1} onClick={() => setStep((s) => s - 1)}>
						<ArrowLeft className="w-4 h-4" /> Back
					</Button>
					<div className="flex items-center gap-2">
						{step < 4 ? (
							<Button onClick={() => setStep((s) => s + 1)}>
								Next <ArrowRight className="w-4 h-4" />
							</Button>
						) : (
							<Button onClick={finish} loading={submitting}>
								<Send className="w-4 h-4" /> Save & Finish Setup
							</Button>
						)}
					</div>
				</div>
			</Card>
		</div>
	);
}
