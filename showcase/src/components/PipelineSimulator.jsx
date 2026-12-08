import React, { useState } from 'react';
import {
	Send,
	Eye,
	MousePointerClick,
	ShieldCheck,
	GitBranch,
	RotateCcw,
	CheckCircle2,
	AlertTriangle,
} from 'lucide-react';

const DEMO_SCENARIOS = {
	bird: {
		mailer: 'sparkpost',
		mailerLabel: 'SparkPost (Bird Email)',
		icon: './assets/mailers/sparkpost.svg',
		subject: 'Order #4092 Receipt & Download',
		to: 'customer@example.com',
		route: 'Primary (EU1 Bird Platform)',
		supportsVerify: true,
		failReason: 'Unauthorized. Check Bird bk_eu1_* API key or verified domain.',
	},
	sendgrid: {
		mailer: 'sendgrid',
		mailerLabel: 'SendGrid (Twilio)',
		icon: './assets/mailers/sendgrid.webp',
		subject: 'Password Reset Instructions',
		to: 'member@example.com',
		route: 'Smart Routing → WooCommerce Alerts',
		supportsVerify: true,
		failReason: 'The from address does not match a verified Sender Identity.',
	},
	mailgun: {
		mailer: 'mailgun',
		mailerLabel: 'Mailgun (Sinch EU)',
		icon: './assets/mailers/mailgun.webp',
		subject: 'Weekly Digest & Invoices',
		to: 'billing@company.org',
		route: 'Backup Connection Rescue',
		supportsVerify: true,
		failReason: '401 Forbidden: invalid EU Mailgun domain or private API key.',
	},
	zoho: {
		mailer: 'zoho',
		mailerLabel: 'Zoho Mail (IN)',
		icon: './assets/mailers/zoho.webp',
		subject: 'Contact Form Inquiry',
		to: 'founder@agency.in',
		route: 'Primary (Zoho OAuth2 IN)',
		supportsVerify: false,
		failReason: 'Zoho Mail is not authorized. Re-connect OAuth in Settings.',
	},
};

const INITIAL_LOGS = [
	{
		id: 53,
		subject: 'Core SMTP: HTML Test Email to buyer@example.com',
		to: 'buyer@example.com',
		mailer: 'SparkPost (Bird Email)',
		icon: './assets/mailers/sparkpost.svg',
		status: 3,
		statusLabel: 'Delivered',
		opens: 2,
		clicks: 1,
		errorText: '',
		source: 'Core SMTP Test',
	},
	{
		id: 52,
		subject: 'New Customer Order #8841 Confirmation',
		to: 'alice@shop.org',
		mailer: 'Mailgun (Sinch)',
		icon: './assets/mailers/mailgun.webp',
		status: 3,
		statusLabel: 'Delivered',
		opens: 1,
		clicks: 0,
		errorText: '',
		source: 'WooCommerce',
	},
	{
		id: 51,
		subject: 'Invalid Sender Domain Rejection Sample',
		to: 'ops@example.net',
		mailer: 'SendGrid (Twilio)',
		icon: './assets/mailers/sendgrid.webp',
		status: 0,
		statusLabel: 'Failed',
		opens: 0,
		clicks: 0,
		errorText: 'Sender domain example.org is not verified in provider workspace.',
		source: 'Contact Form 7',
	},
];

function StatusPill({ status, label, errorText }) {
	const styles = {
		3: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-300 dark:border-emerald-800/70',
		1: 'bg-violet-50 text-violet-700 border-violet-200 dark:bg-violet-950/50 dark:text-violet-300 dark:border-violet-800/70',
		2: 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/50 dark:text-amber-300 dark:border-amber-800/70',
		0: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/50 dark:text-rose-300 dark:border-rose-800/70 cursor-help',
		4: 'bg-zinc-100 text-zinc-700 border-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:border-zinc-700',
	};
	const dots = {
		3: 'bg-emerald-500',
		1: 'bg-violet-600',
		2: 'bg-amber-500',
		0: 'bg-rose-500',
		4: 'bg-zinc-400',
	};
	return (
		<span
			title={Number(status) === 0 ? errorText || 'Mail sending failed' : undefined}
			className={`inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-medium border ${styles[status] || styles[4]}`}
		>
			<span className={`w-1.5 h-1.5 rounded-full ${dots[status] || dots[4]}`} />
			{label}
		</span>
	);
}

export default function PipelineSimulator() {
	const [scenarioKey, setScenarioKey] = useState('bird');
	const [stagingMode, setStagingMode] = useState(false);
	const [simulateFail, setSimulateFail] = useState(false);
	const [logs, setLogs] = useState(INITIAL_LOGS);
	const [pipelineNote, setPipelineNote] = useState('Ready: trigger a simulated wp_mail() call to watch routing, verification, and Thunderbird open/click syncing.');

	const scenario = DEMO_SCENARIOS[scenarioKey];

	const dispatchEmail = () => {
		const nextId = (logs[0]?.id || 53) + 1;
		if (stagingMode) {
			const row = {
				id: nextId,
				subject: scenario.subject,
				to: scenario.to,
				mailer: scenario.mailerLabel,
				icon: scenario.icon,
				status: 4,
				statusLabel: 'Blocked',
				opens: 0,
				clicks: 0,
				errorText: '',
				source: 'Staging Mode',
			};
			setLogs((prev) => [row, ...prev.slice(0, 4)]);
			setPipelineNote('Blocked safely because Safe Staging Mode (Do Not Send) is enabled—zero real customer emails left your site.');
			return;
		}

		if (simulateFail) {
			const row = {
				id: nextId,
				subject: scenario.subject,
				to: scenario.to,
				mailer: scenario.mailerLabel,
				icon: scenario.icon,
				status: 0,
				statusLabel: 'Failed',
				opens: 0,
				clicks: 0,
				errorText: scenario.failReason,
				source: scenario.route,
			};
			setLogs((prev) => [row, ...prev.slice(0, 4)]);
			setPipelineNote('Failed: hover over the red Failed badge below to inspect the tooltip error reason + alert dispatch.');
			return;
		}

		const initialStatus = scenario.supportsVerify ? 2 : 1;
		const row = {
			id: nextId,
			subject: scenario.subject,
			to: scenario.to,
			mailer: scenario.mailerLabel,
			icon: scenario.icon,
			status: initialStatus,
			statusLabel: scenario.supportsVerify ? 'Awaiting Confirmation' : 'Sent',
			opens: 0,
			clicks: 0,
			errorText: '',
			source: scenario.route,
		};
		setLogs((prev) => [row, ...prev.slice(0, 4)]);
		setPipelineNote(
			scenario.supportsVerify
				? `Accepted via ${scenario.mailerLabel} → Awaiting Confirmation. Click "Sync Provider Delivery" or wait for auto-poll!`
				: `Accepted via ${scenario.mailerLabel} → Marked Sent immediately (no false Awaiting lock).`
		);
	};

	const syncProviderStatus = () => {
		setLogs((prev) =>
			prev.map((row) =>
				row.status === 2 ? { ...row, status: 3, statusLabel: 'Delivered' } : row
			)
		);
		setPipelineNote('DeliveryVerification polled the mailer API and promoted Awaiting Confirmation → Delivered automatically (no email click needed!).');
	};

	const simulateOpenOrClick = (type) => {
		setLogs((prev) =>
			prev.map((row, idx) => {
				if (idx !== 0 || row.status === 0 || row.status === 4) return row;
				return {
					...row,
					status: 3,
					statusLabel: 'Delivered',
					opens: type === 'open' ? row.opens + 1 : row.opens,
					clicks: type === 'click' ? row.clicks + 1 : row.clicks,
				};
			})
		);
		setPipelineNote(
			type === 'open'
				? 'Provider / Thunderbird open event synced into Tracking column (+1 Open) cleanly without altering the Status badge label.'
				: 'Click link telemetry synced into Tracking column (+1 Click) automatically.'
		);
	};

	const resetDemo = () => {
		setLogs(INITIAL_LOGS);
		setStagingMode(false);
		setSimulateFail(false);
		setPipelineNote('Simulator reset to default state.');
	};

	return (
		<section id="demo" className="scroll-mt-20 py-14 sm:py-20 border-t border-zinc-200/80 dark:border-zinc-800/80">
			<div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
				<div className="flex flex-col gap-3 max-w-2xl mb-8 sm:mb-10">
					<span className="inline-flex self-start items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-violet-50 text-violet-700 border border-violet-200/80 dark:bg-violet-950/60 dark:text-violet-300 dark:border-violet-800/80">
						Interactive Pipeline &amp; Email Log Demo
					</span>
					<h2 className="text-2xl sm:text-3xl font-bold tracking-tight text-zinc-950 dark:text-zinc-50">
						Test Delivery Status &amp; Tracking Sync Live
					</h2>
					<p className="text-sm sm:text-base text-zinc-600 dark:text-zinc-400 leading-relaxed">
						Simulate how Core SMTP dispatches emails, resolves provider delivery confirmation automatically, records Thunderbird / provider opens and clicks in Tracking, and surfaces failure reasons on hover.
					</p>
				</div>

				<div className="bg-white dark:bg-zinc-900 border border-zinc-200/90 dark:border-zinc-800 rounded-3xl shadow-sm overflow-hidden">
					<div className="p-4 sm:p-6 border-b border-zinc-200/80 dark:border-zinc-800 bg-zinc-50/70 dark:bg-zinc-950/60 flex flex-col gap-3">
						<div className="flex flex-wrap items-center justify-between gap-3">
							<div className="flex flex-wrap items-center gap-2">
								{Object.entries(DEMO_SCENARIOS).map(([k, sc]) => {
									const active = scenarioKey === k;
									return (
										<button
											key={k}
											type="button"
											onClick={() => setScenarioKey(k)}
											className={`inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-semibold border transition-all cursor-pointer whitespace-nowrap ${
												active
													? 'bg-violet-50 border-violet-300 text-violet-900 dark:bg-violet-950/70 dark:border-violet-600 dark:text-violet-100'
													: 'bg-white border-zinc-200 text-zinc-600 hover:border-zinc-300 dark:bg-zinc-900 dark:border-zinc-800 dark:text-zinc-300'
											}`}
										>
											<img src={sc.icon} alt="" className="w-4 h-4 object-contain rounded-xs bg-white p-0.5" />
											{sc.mailerLabel}
										</button>
									);
								})}
							</div>

							<div className="flex flex-wrap items-center gap-2">
								<label className="inline-flex items-center gap-2 text-xs font-medium text-zinc-700 dark:text-zinc-300 px-3 py-2 rounded-xl bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 cursor-pointer whitespace-nowrap">
									<input
										id="demo-staging-block"
										name="demo_staging_block"
										type="checkbox"
										checked={stagingMode}
										onChange={(e) => setStagingMode(e.target.checked)}
										className="w-4 h-4 accent-violet-600"
									/>
									Staging Block
								</label>
								<label className="inline-flex items-center gap-2 text-xs font-medium text-zinc-700 dark:text-zinc-300 px-3 py-2 rounded-xl bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 cursor-pointer whitespace-nowrap">
									<input
										id="demo-simulate-error"
										name="demo_simulate_error"
										type="checkbox"
										checked={simulateFail}
										onChange={(e) => setSimulateFail(e.target.checked)}
										className="w-4 h-4 accent-rose-600"
									/>
									Simulate Error
								</label>
							</div>
						</div>

						<div className="flex flex-wrap items-center gap-2">
							<button
								type="button"
								onClick={dispatchEmail}
								className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-semibold bg-gradient-to-r from-violet-600 to-fuchsia-600 text-white hover:brightness-110 shadow-xs border-0 cursor-pointer whitespace-nowrap"
							>
								<Send className="w-3.5 h-3.5" /> Send Test Email
							</button>
							<button
								type="button"
								onClick={syncProviderStatus}
								className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200 hover:bg-emerald-100 dark:bg-emerald-950/60 dark:text-emerald-300 dark:border-emerald-800 cursor-pointer whitespace-nowrap"
							>
								<ShieldCheck className="w-3.5 h-3.5" /> Sync Provider Delivery
							</button>
							<button
								type="button"
								onClick={() => simulateOpenOrClick('open')}
								className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-semibold bg-white text-zinc-700 border border-zinc-200 hover:bg-zinc-100 dark:bg-zinc-800 dark:text-zinc-200 dark:border-zinc-700 cursor-pointer whitespace-nowrap"
							>
								<Eye className="w-3.5 h-3.5" /> +Open
							</button>
							<button
								type="button"
								onClick={() => simulateOpenOrClick('click')}
								className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-semibold bg-white text-zinc-700 border border-zinc-200 hover:bg-zinc-100 dark:bg-zinc-800 dark:text-zinc-200 dark:border-zinc-700 cursor-pointer whitespace-nowrap"
							>
								<MousePointerClick className="w-3.5 h-3.5" /> +Click
							</button>
							<button
								type="button"
								onClick={resetDemo}
								title="Reset simulator"
								aria-label="Reset pipeline simulator"
								className="p-2 rounded-xl bg-white text-zinc-500 border border-zinc-200 hover:text-zinc-900 dark:bg-zinc-800 dark:text-zinc-400 dark:border-zinc-700 cursor-pointer"
							>
								<RotateCcw className="w-4 h-4" />
							</button>
						</div>
					</div>

					<div className="px-6 py-3 bg-violet-50/70 dark:bg-violet-950/40 border-b border-violet-200/70 dark:border-violet-900/60 flex items-center gap-2 text-xs text-violet-900 dark:text-violet-200">
						<GitBranch className="w-4 h-4 shrink-0 text-violet-600 dark:text-violet-400" />
						<span>{pipelineNote}</span>
					</div>

					{/* Mobile Card View so all fields including Tracking are immediately visible without horizontal scrolling */}
					<div className="md:hidden divide-y divide-zinc-100 dark:divide-zinc-800/80">
						{logs.map((row) => (
							<div key={row.id} className="p-4 flex flex-col gap-2.5">
								<div className="flex items-start justify-between gap-2">
									<div className="min-w-0">
										<p className="text-sm font-semibold text-zinc-900 dark:text-zinc-100 m-0 break-words">
											{row.subject}
										</p>
										<p className="text-xs text-zinc-500 dark:text-zinc-400 mt-0.5 mb-0 truncate">
											{row.to}
										</p>
									</div>
									<StatusPill status={row.status} label={row.statusLabel} errorText={row.errorText} />
								</div>
								<div className="flex flex-wrap items-center justify-between gap-2 text-xs">
									<div className="flex flex-wrap items-center gap-2 text-zinc-600 dark:text-zinc-400">
										<span className="inline-flex items-center gap-1.5 font-medium text-zinc-700 dark:text-zinc-300">
											<img src={row.icon} alt="" className="w-4 h-4 rounded bg-white border border-zinc-200 p-0.5 object-contain shrink-0" />
											{row.mailer}
										</span>
										<span>· {row.source}</span>
									</div>
									<div className="flex items-center gap-1.5 tabular-nums shrink-0">
										<span
											className={`inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md ${
												row.opens > 0
													? 'bg-emerald-50 text-emerald-700 font-semibold dark:bg-emerald-950/60 dark:text-emerald-300'
													: 'text-zinc-500 dark:text-zinc-400'
											}`}
										>
											<Eye className="w-3.5 h-3.5" /> {row.opens}
										</span>
										<span
											className={`inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md ${
												row.clicks > 0
													? 'bg-violet-50 text-violet-700 font-semibold dark:bg-violet-950/60 dark:text-violet-300'
													: 'text-zinc-500 dark:text-zinc-400'
											}`}
										>
											<MousePointerClick className="w-3.5 h-3.5" /> {row.clicks}
										</span>
									</div>
								</div>
							</div>
						))}
					</div>

					{/* Tablet & Desktop Table View */}
					<div className="hidden md:block overflow-x-auto">
						<table className="w-full text-left border-collapse text-sm">
							<thead>
								<tr className="border-b border-zinc-200 dark:border-zinc-800 text-xs uppercase text-zinc-500 dark:text-zinc-400 bg-zinc-50/60 dark:bg-zinc-950/40">
									<th className="py-3 px-3 lg:px-5 font-medium whitespace-nowrap">Status</th>
									<th className="py-3 px-3 lg:px-4 font-medium">Subject</th>
									<th className="py-3 px-3 lg:px-4 font-medium hidden xl:table-cell">To</th>
									<th className="py-3 px-3 lg:px-4 font-medium whitespace-nowrap">Mailer</th>
									<th className="py-3 px-3 lg:px-4 font-medium hidden lg:table-cell">Route / Source</th>
									<th className="py-3 px-3 lg:px-5 font-medium whitespace-nowrap" title="Open count (eye icon) and link click count (cursor icon)">
										Tracking
									</th>
								</tr>
							</thead>
							<tbody className="divide-y divide-zinc-100 dark:divide-zinc-800/80">
								{logs.map((row) => (
									<tr key={row.id} className="hover:bg-zinc-50/80 dark:hover:bg-zinc-800/40 transition-colors">
										<td className="py-3.5 px-3 lg:px-5 whitespace-nowrap">
											<StatusPill status={row.status} label={row.statusLabel} errorText={row.errorText} />
										</td>
										<td className="py-3.5 px-3 lg:px-4 font-medium text-zinc-900 dark:text-zinc-100">
											<div className="max-w-[240px] lg:max-w-none truncate">{row.subject}</div>
											<div className="text-[11px] font-normal text-zinc-500 dark:text-zinc-400 xl:hidden truncate">{row.to}</div>
										</td>
										<td className="py-3.5 px-3 lg:px-4 text-zinc-600 dark:text-zinc-400 text-xs hidden xl:table-cell">{row.to}</td>
										<td className="py-3.5 px-3 lg:px-4 whitespace-nowrap">
											<span className="inline-flex items-center gap-2 text-xs font-medium text-zinc-700 dark:text-zinc-300">
												<img src={row.icon} alt="" className="w-5 h-5 rounded-md bg-white border border-zinc-200 p-0.5 object-contain shrink-0" />
												<span>{row.mailer}</span>
											</span>
										</td>
										<td className="py-3.5 px-3 lg:px-4 text-xs text-zinc-500 dark:text-zinc-400 hidden lg:table-cell">{row.source}</td>
										<td className="py-3.5 px-3 lg:px-5 text-xs tabular-nums whitespace-nowrap">
											<span
												title={
													row.opens === 1
														? 'Opened: 1 time'
														: row.opens > 0
															? `Opened: ${row.opens} times`
															: 'Not opened yet'
												}
												className={`inline-flex items-center gap-1 mr-2 px-1.5 py-0.5 rounded-md ${
													row.opens > 0
														? 'bg-emerald-50 text-emerald-700 font-semibold dark:bg-emerald-950/60 dark:text-emerald-300'
														: 'text-zinc-500 dark:text-zinc-400'
												}`}
											>
												<Eye className="w-3.5 h-3.5" /> {row.opens}
											</span>
											<span
												title={
													row.clicks === 1
														? 'Clicked: 1 time'
														: row.clicks > 0
															? `Clicked: ${row.clicks} times`
															: 'No link clicks yet'
												}
												className={`inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md ${
													row.clicks > 0
														? 'bg-violet-50 text-violet-700 font-semibold dark:bg-violet-950/60 dark:text-violet-300'
														: 'text-zinc-500 dark:text-zinc-400'
												}`}
											>
												<MousePointerClick className="w-3.5 h-3.5" /> {row.clicks}
											</span>
										</td>
									</tr>
								))}
							</tbody>
						</table>
					</div>

					<div className="px-6 py-3 bg-zinc-50/70 dark:bg-zinc-950/50 border-t border-zinc-200/80 dark:border-zinc-800 flex flex-wrap items-center justify-between gap-2 text-xs text-zinc-500 dark:text-zinc-400">
						<span className="inline-flex items-center gap-1.5">
							<CheckCircle2 className="w-3.5 h-3.5 text-emerald-600" />
							Hover over <strong className="text-zinc-700 dark:text-zinc-300">Tracking</strong> badges or red{' '}
							<strong className="text-zinc-700 dark:text-zinc-300">Failed</strong> pills to inspect native tooltips.
						</span>
						<span className="inline-flex items-center gap-1.5">
							<AlertTriangle className="w-3.5 h-3.5 text-amber-500" />
							Interactive front-end simulation matching live Core SMTP v5.2 logic.
						</span>
					</div>
				</div>
			</div>
		</section>
	);
}
