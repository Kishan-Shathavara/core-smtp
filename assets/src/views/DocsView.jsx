import React, { useMemo, useState, useEffect } from 'react';
import {
	BookOpen,
	Search,
	Copy,
	ArrowRight,
	Maximize2,
	X,
	LayoutDashboard,
	Layers,
	Activity,
	Bell,
	Wrench,
	Terminal,
	AlertTriangle,
	Lightbulb,
	ShieldCheck,
	Gauge,
	Clock,
	ExternalLink,
} from 'lucide-react';
import { getConfig } from '../api';
import { Card, Button } from '../components/UI';
import MailerLogo from '../components/MailerLogo';
import { MAILER_SETUP_GUIDES } from '../data/mailerSetupGuides';

const SECTIONS = [
	{ id: 'overview', label: 'Getting Started', icon: LayoutDashboard },
	{ id: 'mailers', label: 'Email Providers', icon: Layers },
	{ id: 'logs', label: 'Logs & Print', icon: Activity },
	{ id: 'alerts', label: 'Alerts & Limits', icon: Bell },
	{ id: 'tools', label: 'Tools & Reports', icon: Wrench },
	{ id: 'developer', label: 'Advanced & CLI', icon: Terminal },
];

const MAILERS_REFERENCE = [
	{ slug: 'mail', category: 'Built-In Default', auth: 'Uses your web host server (no login needed)', notes: 'Uses your server’s built-in PHP mail. Logs and alerts still work, though shared web hosts often block or send these emails to Spam.' },
	{ slug: 'smtp', category: 'Standard SMTP', auth: 'SMTP Host, Port (587 or 465), Username & Password', notes: 'Connects to any email mailbox—such as your web host email, cPanel, SiteGround, or Gmail (using a 16-character Google App Password). Turn on Auto TLS if your server supports encrypted upgrades.' },
	{ slug: 'gmail', category: 'One-Click Sign-In', auth: 'Google Client ID & Secret', notes: 'Connects straight to your Google / Gmail account via Google sign-in—no third-party middleman needed.' },
	{ slug: 'outlook', category: 'One-Click Sign-In', auth: 'Microsoft Client ID & Secret', notes: 'Connects straight to Microsoft 365 / Outlook via Microsoft sign-in, including support for larger attachments.' },
	{ slug: 'zoho', category: 'One-Click Sign-In', auth: 'Zoho Client ID, Secret & Data Region', notes: 'Connects straight to Zoho Mail across all 7 Zoho regional data centers (US, EU, IN, AU, JP, CA, CN).' },
	{ slug: 'amazonses', category: 'Bulk & Low-Cost', auth: 'AWS Access Key, Secret Key & Region', notes: 'Very high reliability at low cost. Includes an inline Verified Identities box so you can verify your sender email or domain right inside Core SMTP.' },
	{ slug: 'sendlayer', category: 'Dedicated Email Service', auth: 'API Key', notes: 'Beginner-friendly email service with automatic delivery confirmation and bounce tracking.' },
	{ slug: 'smtpcom', category: 'Dedicated Email Service', auth: 'API Key & Channel Name', notes: 'Long-running business email service with automatic delivery status checks.' },
	{ slug: 'brevo', category: 'Dedicated Email Service', auth: 'API Key (optional Domain)', notes: 'Popular transactional email service with a free starter tier, automatic delivery checks, and bounce alerts.' },
	{ slug: 'mailgun', category: 'Dedicated Email Service', auth: 'Private API Key, Domain & Region (US/EU)', notes: 'Developer-favorite Sinch email service with US or EU servers, bounce tracking, and optional webhook security key.' },
	{ slug: 'sendgrid', category: 'Dedicated Email Service', auth: 'API Key (optional Domain)', notes: 'High-volume cloud email delivery powered by Twilio SendGrid.' },
	{ slug: 'postmark', category: 'Dedicated Email Service', auth: 'Server API Token & Message Stream', notes: 'ActiveCampaign’s transactional email service known for fast inbox delivery and automatic confirmation.' },
	{ slug: 'sparkpost', category: 'Dedicated Email Service', auth: 'API Key & Region (US/EU)', notes: 'SparkPost joined Bird Email for enterprise transactional delivery with US/EU hosting and bounce tracking.' },
	{ slug: 'mailersend', category: 'Dedicated Email Service', auth: 'API Token (plus Pro plan toggle)', notes: 'Modern transactional email platform by MailerLite (Vercom) with delivery status verification and bounce notifications.' },
	{ slug: 'mailjet', category: 'Dedicated Email Service', auth: 'API Key & Secret Key', notes: 'European-friendly Sinch cloud email service with delivery status tracking.' },
	{ slug: 'mandrill', category: 'Dedicated Email Service', auth: 'Mailchimp Transactional API Key', notes: 'Mailchimp’s dedicated transactional email add-on with bounce and delivery checks.' },
	{ slug: 'resend', category: 'Dedicated Email Service', auth: 'API Key', notes: 'Simple modern email API with fast domain setup and automatic delivery checks.' },
	{ slug: 'elasticemail', category: 'Dedicated Email Service', auth: 'API Key', notes: 'Affordable email API with attachment support and delivery verification.' },
	{ slug: 'smtp2go', category: 'Dedicated Email Service', auth: 'API Key', notes: 'Easy-to-set-up global SMTP & API service with delivery confirmation.' },
	{ slug: 'zeptomail', category: 'Dedicated Email Service', auth: 'Send Mail Token & Zoho Data Center', notes: 'Dedicated transactional email API from Zoho across all 7 regional data centers.' },
	{ slug: 'mailtrap', category: 'Dedicated Email Service', auth: 'API Token & Optional Sandbox Inbox ID', notes: 'Send production transactional email cleanly—or enter a Sandbox Inbox ID to trap test mail.' },
	{ slug: 'scaleway', category: 'Dedicated Email Service', auth: 'Secret Key, Project ID & EU Region', notes: 'GDPR-compliant European transactional email delivery across Paris, Amsterdam, or Warsaw.' },
];

const WP_INTEGRATIONS_ROWS = [
	{ name: 'Guided Setup Wizard', location: 'Starts automatically on first install', desc: 'Helps brand-new installs choose an email provider, enter your sender name/email, and get up and running in a couple of minutes. Never interrupts existing sites when you update the plugin.' },
	{ name: 'WordPress Home Summary Card', location: 'WordPress Dashboard', desc: 'Adds a helpful "Core SMTP — Email Summary" box to your main WordPress Home screen showing how many emails sent or failed in the last 30 days. You can hide this anytime in Settings → Misc & Rate Limits.' },
	{ name: 'Top Toolbar Failure Warning', location: 'Top Black WordPress Bar', desc: 'If regular site emails start failing, a red "Core SMTP Error" badge appears at the top of WordPress so you catch problems early instead of losing customer messages.' },
	{ name: 'WordPress Site Health Check', location: 'WordPress Tools → Site Health', desc: 'Adds two automatic health checks inside WordPress Site Health so WordPress can confirm your email provider and database storage are working properly.' },
	{ name: 'Duplicate Plugin Detector', location: 'Admin Warning Banner', desc: 'Automatically detects 36 other SMTP plugins (such as WP Mail SMTP, Easy WP SMTP, FluentSMTP, Post SMTP, Gravity SMTP, Solid Mail, SureMail) and warns you so two email plugins do not conflict.' },
	{ name: 'WooCommerce Store Ready', location: 'Works automatically', desc: 'Coordinates automatically with WooCommerce when background queuing is turned on so store order emails are never queued twice or delayed.' },
	{ name: 'WordPress Multisite Network Support', location: 'Network Admin / Misc', desc: 'On Multisite networks, the Network Admin can either manage one shared email setup for all sites or let each site configure its own.' },
];

const LOGGING_FEATURES_ROWS = [
	{ name: 'What Each Email Status Means', location: 'Email Log Filter Tabs', desc: 'Delivered (confirmed in recipient inbox/opened/clicked) · Sent (accepted by your provider) · Awaiting Confirmation (checking with your API provider over the next few minutes) · Failed (stopped with an error you can inspect & retry) · Blocked (stopped safely because Do Not Send staging mode is ON).' },
	{ name: 'Live Auto-Sync & Refresh', location: 'Top of Email Log', desc: 'New emails appear automatically every 5 seconds without reloading the page (and sync instantly across open tabs). You can turn Live Auto-Sync off or click Refresh anytime.' },
	{ name: 'View Details, Resend & Bulk Actions', location: 'Email Log Table & Drawer', desc: 'Click any email subject to inspect its full content, recipients, attachments, and error message. Resend to the original recipient, click "Resend to..." to deliver a copy to a different email address, or check multiple boxes to resend/delete in bulk.' },
	{ name: 'Save Email Attachments', location: 'Settings → Logging & Webhooks', desc: 'Keeps a private copy of sent attachments (such as PDF invoices) in a protected folder without storing duplicate copies of identical files.' },
	{ name: 'Open & Click Tracking', location: 'Settings → Logging & Webhooks', desc: 'Counts how many times recipients open your HTML emails and click links inside them. When someone opens or clicks, Core SMTP marks the email as Delivered. Note: external inboxes like Gmail cannot report opens if your site runs on a private local address (.test or .local).' },
	{ name: 'Automatic Delivery & Bounce Updates', location: 'Background Checks & Webhooks', desc: 'For 12 API providers (SendLayer, SMTP.com, Brevo, Mailgun, Postmark, SparkPost, MailerSend, Mailjet, Mandrill, Resend, Elastic Email, SMTP2GO), Core SMTP checks delivery status automatically—and supports real-time notifications (webhooks) protected by a site-unique security token or Mailgun signature for 11 providers.' },
	{ name: 'Auto-Clean Old Logs', location: 'Settings → Logging & Webhooks', desc: 'Set a Log Retention Period (from 1 Day up to 2 Years, or Forever) so old logs clean themselves up automatically and never bloat your database.' },
];

const MISC_SETTINGS_ROWS = [
	{ name: 'Safe Staging Mode (Do Not Send)', location: 'Settings → Misc & Rate Limits', desc: 'Pauses all normal outgoing WordPress emails when you are testing on a staging or copy of your website so real customers never receive test notifications by accident. Test emails still work.' },
	{ name: 'Faster Pages (Async Email Queue)', location: 'Settings → Misc & Rate Limits', desc: 'Instead of making shoppers or form visitors wait while WordPress talks to your mail server, Core SMTP saves the email and sends up to 50 queued emails every minute in the background—with automatic retry backoff (2m / 10m / 30m) on temporary server errors.' },
	{ name: 'Auto-Suppress Hard Bounced Recipients', location: 'Settings → Misc & Rate Limits', desc: 'Automatically places hard-bounced addresses on the Suppression List so future non-test emails skip broken inboxes instead of hurting your sender reputation.' },
	{ name: 'Sending Limits (Rate Limiting)', location: 'Settings → Misc & Rate Limits', desc: 'Set maximum limits per Minute, Hour, Day, Week, or Month (leave 0 for unlimited) so a sudden rush of emails does not get your mail account suspended. Extra emails wait safely in line.' },
	{ name: 'Weekly Summary Email', location: 'Settings → Misc & Rate Limits', desc: 'Emails a friendly weekly report every Monday to your site admin email showing total sent, delivered, failed, and engaged emails. Toggle "Disable Weekly Summary Email" to turn it off.' },
	{ name: 'Hide Dashboard Box or Top Bar Alerts', location: 'Settings → Misc & Rate Limits', desc: 'Clean up your WordPress workspace by hiding the Home screen email summary box or top black bar error badge if you prefer.' },
	{ name: 'Clean Removal on Uninstall', location: 'Settings → Misc & Rate Limits', desc: 'Turned OFF by default so reinstalling never loses your settings or logs. Turn ON "Remove All Data on Uninstall" only if you want deleting Core SMTP to permanently erase all settings, logs, and attachments.' },
];

const EMAIL_CONTROLS_ROWS = [
	{ name: 'Comment Emails (2)', location: 'Settings → Email Controls', desc: 'Stop emails when a comment is waiting for moderation or when a comment is published to a post author.' },
	{ name: 'Admin Email Change Alerts (4)', location: 'Settings → Email Controls', desc: 'Stop confirmation and notification emails when a site or network admin email address changes.' },
	{ name: 'User Password & Email Changes (5)', location: 'Settings → Email Controls', desc: 'Stop password reset requests, admin notices when a user resets a password, password-changed confirmations, and email-change notices.' },
	{ name: 'Privacy / Personal Data Emails (3)', location: 'Settings → Email Controls', desc: 'Stop automatic emails sent during GDPR/personal data export and erasure requests.' },
	{ name: 'Automatic Update Notices (4)', location: 'Settings → Email Controls', desc: 'Stop noisy "Your site updated a plugin/theme/WordPress core" emails (plus debug logs) from filling your inbox.' },
	{ name: 'New User Signups (5)', location: 'Settings → Email Controls', desc: 'Stop new user registration notices to the site admin or welcome emails (including Multisite network invites and activations).' },
	{ name: 'New Site Created — Multisite (3)', location: 'Settings → Email Controls', desc: 'Stop notifications when users register or activate new subsites on a Multisite network.' },
];

const TOOLS_REPORTS_ROWS = [
	{ name: 'Send a Test Email', location: 'Tools → Test Email & DNS', desc: 'Send a styled HTML test email (with click-tracking test buttons) or plain-text test email anytime. Shows easy-to-read server feedback so you can spot wrong passwords or mismatched From addresses.' },
	{ name: 'Domain Health Checker (DNS Check)', location: 'Tools → Test Email & DNS', desc: 'Type your website domain (like example.com) to check the 4 domain records email providers look for: MX, SPF, DKIM, and DMARC. Shows clear green passes or simple instructions when a record is missing.' },
	{ name: 'Download & Export Logs', location: 'Tools → Export Logs', desc: 'Export your email log history as an Excel spreadsheet (.xlsx), CSV file, or a ZIP folder of original .eml email files—filtered by date, status, search keyword, and only the columns you want.' },
	{ name: 'Switch From Another SMTP Plugin (Importers)', location: 'Tools → Importers', desc: 'Already using WP Mail SMTP, Easy WP SMTP, Post SMTP, SMTP Mailer, Solid Mail, or FluentSMTP? Import your existing email settings in one click—and bring over old logs from WP Mail Logging too.' },
	{ name: 'Troubleshooting Log (Debug Events)', location: 'Tools → Debug Events', desc: 'Keeps a clear list of every email error, tells you which plugin or theme triggered the email, and lets you configure Debug Retention (1 Day to Forever) cleanly on the same screen.' },
	{ name: 'Waiting Emails (Queue Monitor)', location: 'Tools → Queue Monitor', desc: 'When Async Queue or Rate Limiting is enabled, inspect queued recipients, retry attempts, and errors—and click Send Now, Cancel, or Process Queue Now.' },
	{ name: 'Bounce Suppression List', location: 'Tools → Suppressions', desc: 'View hard-bounced or manually blocked recipient addresses, search/add addresses to suppress, or click Unblock anytime to allow future emails again.' },
	{ name: 'Charts & Weekly Digest Preview', location: 'Reports', desc: 'See 7, 30, or 90-day charts of Delivered vs. Failed mail, open/click totals, best-performing subject lines, which WordPress plugin sends the most mail, and preview the Weekly Summary email.' },
];

const CONSTANTS_GROUPS_ROWS = [
	{ name: 'Enable Overrides & Custom Encryption Key', location: 'wp-config.php', desc: 'Set CORE_SMTP_ON to true to activate wp-config.php overrides. Optional CORE_SMTP_CRYPTO_KEY lets you supply your own 32-byte key.' },
	{ name: 'Sender & Primary Provider', location: 'mail group', desc: 'CORE_SMTP_MAIL_FROM, CORE_SMTP_MAIL_FROM_FORCE, CORE_SMTP_MAIL_FROM_NAME, CORE_SMTP_MAIL_FROM_NAME_FORCE, CORE_SMTP_MAILER, CORE_SMTP_SET_RETURN_PATH.' },
	{ name: 'SMTP Server Details', location: 'smtp group', desc: 'CORE_SMTP_HOST, CORE_SMTP_PORT, CORE_SMTP_SSL ("tls", "ssl", or "none"), CORE_SMTP_AUTH, CORE_SMTP_AUTOTLS, CORE_SMTP_USER, CORE_SMTP_PASS.' },
	{ name: 'OAuth2 & Amazon SES', location: 'gmail / outlook / zoho / amazonses', desc: 'CORE_SMTP_GMAIL_CLIENT_ID, _SECRET; CORE_SMTP_OUTLOOK_CLIENT_ID, _SECRET; CORE_SMTP_ZOHO_DOMAIN, _CLIENT_ID, _CLIENT_SECRET; CORE_SMTP_AMAZONSES_CLIENT_ID, _CLIENT_SECRET, _REGION.' },
	{ name: 'Cloud API Providers', location: 'API keys & domains', desc: 'CORE_SMTP_SENDLAYER_API_KEY; CORE_SMTP_SMTPCOM_API_KEY, _CHANNEL; CORE_SMTP_BREVO_API_KEY, _DOMAIN; CORE_SMTP_MAILGUN_API_KEY, _DOMAIN, _REGION, _WEBHOOK_SIGNING_KEY; CORE_SMTP_SENDGRID_API_KEY, _DOMAIN; CORE_SMTP_POSTMARK_SERVER_API_TOKEN, _MESSAGE_STREAM; CORE_SMTP_SPARKPOST_API_KEY, _REGION; CORE_SMTP_MAILERSEND_API_KEY, _HAS_PRO_PLAN; CORE_SMTP_MAILJET_API_KEY, _SECRET_KEY; CORE_SMTP_MANDRILL_API_KEY; CORE_SMTP_RESEND_API_KEY; CORE_SMTP_ELASTICEMAIL_API_KEY; CORE_SMTP_SMTP2GO_API_KEY; CORE_SMTP_ZEPTOMAIL_{API_KEY,REGION}; CORE_SMTP_MAILTRAP_{API_KEY,SANDBOX_INBOX_ID}; CORE_SMTP_SCALEWAY_{SECRET_KEY,PROJECT_ID,REGION}.' },
	{ name: 'Logs, Queue, Rate Limits & Safety Locks', location: 'general / logs / debug / rate_limit', desc: 'CORE_SMTP_DO_NOT_SEND, CORE_SMTP_AUTO_SUPPRESSION, CORE_SMTP_SUMMARY_REPORT_EMAIL_DISABLED, CORE_SMTP_OPTIMIZED_EMAIL_SENDING_ENABLED, CORE_SMTP_DEBUG_EVENTS_RETENTION_PERIOD, CORE_SMTP_LOGS_*, and CORE_SMTP_RATE_LIMIT_*.' },
	{ name: 'Alert Channels (All 7)', location: 'alert_* groups', desc: 'CORE_SMTP_ALERT_EMAIL_SEND_TO, CORE_SMTP_ALERT_SLACK_WEBHOOK_URL, CORE_SMTP_ALERT_DISCORD_WEBHOOK_URL, CORE_SMTP_ALERT_TEAMS_WEBHOOK_URL, CORE_SMTP_ALERT_CUSTOM_WEBHOOK_URL, CORE_SMTP_ALERT_TWILIO_SMS_*, CORE_SMTP_ALERT_WHATSAPP_*.' },
];

const WP_CONFIG_CONSTANTS = `// Lock Core SMTP settings inside wp-config.php so nobody changes them in wp-admin
define( 'CORE_SMTP_ON', true );
define( 'CORE_SMTP_MAIL_FROM', 'noreply@example.com' );
define( 'CORE_SMTP_MAIL_FROM_FORCE', true );
define( 'CORE_SMTP_MAIL_FROM_NAME', 'Example Site' );
define( 'CORE_SMTP_MAILER', 'smtp' ); // mail, smtp, gmail, outlook, amazonses, resend, brevo, ...
define( 'CORE_SMTP_HOST', 'smtp.example.com' );
define( 'CORE_SMTP_PORT', 587 );
define( 'CORE_SMTP_SSL', 'tls' ); // tls, ssl, or none
define( 'CORE_SMTP_AUTH', true );
define( 'CORE_SMTP_AUTOTLS', true );
define( 'CORE_SMTP_USER', 'noreply@example.com' );
define( 'CORE_SMTP_PASS', 'your-smtp-password-or-app-password' );
define( 'CORE_SMTP_DO_NOT_SEND', false );`;

const WP_CLI_COMMANDS = `# Send an HTML or plain-text test email from the server terminal
wp core-smtp test admin@example.com
wp core-smtp test admin@example.com --plain --connection=primary

# View or change saved settings
wp core-smtp option list
wp core-smtp option list --show-sensitive
wp core-smtp option get smtp.host
wp core-smtp option set mail.mailer smtp

# View recent emails or send queued emails right away
wp core-smtp logs --limit=20
wp core-smtp queue`;

function ScreenshotFrame({ src, title, caption, steps = [], onZoom }) {
	const [broken, setBroken] = useState(false);

	return (
		<div className="rounded-2xl border border-zinc-200/90 bg-white overflow-hidden shadow-xs">
			<div className="px-4 py-2.5 bg-zinc-50 border-b border-zinc-200/80 flex items-center justify-between gap-2">
				<div className="min-w-0">
					<p className="text-xs font-semibold text-zinc-900 m-0 truncate">{title}</p>
					{caption && <p className="text-[11px] text-zinc-500 m-0 truncate">{caption}</p>}
				</div>
				{!broken && (
					<button
						type="button"
						onClick={() => onZoom({ src, title, caption })}
						className="inline-flex items-center gap-1 rounded-lg border border-zinc-200 bg-white px-2.5 py-1 text-xs font-medium text-zinc-700 hover:bg-zinc-100 cursor-pointer shrink-0"
					>
						<Maximize2 className="w-3 h-3" /> Zoom
					</button>
				)}
			</div>
			{!broken ? (
				<button
					type="button"
					onClick={() => onZoom({ src, title, caption })}
					className="block w-full p-0 border-0 bg-zinc-100 cursor-zoom-in text-left"
				>
					<img
						src={src}
						alt={title}
						loading="lazy"
						onError={() => setBroken(true)}
						className="w-full h-auto block object-cover"
					/>
				</button>
			) : (
				<div className="p-6 text-center text-xs text-zinc-500 bg-zinc-50">
					Preview image unavailable at <code>{src}</code>.
				</div>
			)}
			{steps.length > 0 && (
				<div className="px-4 py-3 border-t border-zinc-100 bg-zinc-50/70 grid grid-cols-1 sm:grid-cols-2 gap-2">
					{steps.map((s, idx) => (
						<div key={idx} className="flex items-start gap-2 text-xs text-zinc-700">
							<span className="inline-flex items-center justify-center w-5 h-5 rounded-full bg-violet-100 text-violet-800 font-bold text-[11px] shrink-0">
								{idx + 1}
							</span>
							<span>{s}</span>
						</div>
					))}
				</div>
			)}
		</div>
	);
}

function CodeBlock({ label, code, onCopy }) {
	return (
		<div className="rounded-xl border border-zinc-200 overflow-hidden bg-zinc-950 text-zinc-100">
			<div className="px-3.5 py-2 bg-zinc-900 border-b border-zinc-800 flex items-center justify-between gap-2">
				<span className="text-xs font-semibold text-zinc-300">{label}</span>
				<button
					type="button"
					onClick={() => onCopy(code)}
					className="inline-flex items-center gap-1 rounded-lg border border-zinc-700 bg-zinc-800 px-2.5 py-1 text-[11px] font-medium text-zinc-200 hover:bg-zinc-700 cursor-pointer"
				>
					<Copy className="w-3 h-3" /> Copy
				</button>
			</div>
			<pre className="p-3.5 m-0 text-xs leading-relaxed overflow-x-auto font-mono whitespace-pre">{code}</pre>
		</div>
	);
}

function SettingTable({ rows }) {
	return (
		<div className="overflow-x-auto -mx-6">
			<table className="w-full text-left border-collapse text-sm">
				<thead>
					<tr className="border-b border-zinc-200 bg-zinc-50/80 text-xs uppercase text-zinc-500">
						<th className="py-2.5 pl-6 pr-3 font-semibold">Feature</th>
						<th className="py-2.5 px-3 font-semibold">Where to Find It</th>
						<th className="py-2.5 pr-6 pl-3 font-semibold">How It Helps You</th>
					</tr>
				</thead>
				<tbody className="divide-y divide-zinc-100">
					{rows.map((r, idx) => (
						<tr key={idx} className="hover:bg-zinc-50/60">
							<td className="py-3 pl-6 pr-3 font-semibold text-zinc-900 whitespace-nowrap align-top">{r.name}</td>
							<td className="py-3 px-3 text-xs text-violet-700 font-medium whitespace-nowrap align-top">{r.location}</td>
							<td className="py-3 pr-6 pl-3 text-xs text-zinc-600 leading-relaxed align-top">{r.desc}</td>
						</tr>
					))}
				</tbody>
			</table>
		</div>
	);
}

export default function DocsView({ bootstrap, activeSubTab = 'overview', setActiveSubTab, onNavigate, notify }) {
	const [query, setQuery] = useState('');
	const [zoomImg, setZoomImg] = useState(null);

	const cfg = getConfig();
	const rawBase = bootstrap?.plugin_url || cfg.pluginUrl || '';
	const imgBase = rawBase ? `${rawBase.replace(/\/$/, '')}/assets/images/docs/` : '';

	const copySnippet = (text) => {
		navigator.clipboard?.writeText(text);
		notify?.('Code snippet copied to clipboard.', 'success');
	};

	useEffect(() => {
		if (!zoomImg || typeof document === 'undefined') return undefined;
		const onKey = (e) => {
			if (e.key === 'Escape') setZoomImg(null);
		};
		document.addEventListener('keydown', onKey);
		return () => document.removeEventListener('keydown', onKey);
	}, [zoomImg]);

	const normQuery = query.trim().toLowerCase();
	const showSection = (id, keywords) => {
		if (!normQuery) return activeSubTab === id;
		return keywords.toLowerCase().includes(normQuery);
	};

	const visibleMailers = useMemo(() => {
		if (!normQuery) return MAILERS_REFERENCE;
		const filtered = MAILERS_REFERENCE.filter(
			(m) =>
				m.slug.includes(normQuery) ||
				m.category.toLowerCase().includes(normQuery) ||
				m.auth.toLowerCase().includes(normQuery) ||
				m.notes.toLowerCase().includes(normQuery)
		);
		return filtered.length > 0 ? filtered : MAILERS_REFERENCE;
	}, [normQuery]);

	const openOverview = showSection(
		'overview',
		'getting started overview dashboard widgets drag drop resize current domain status dns reset layout wizard site health admin bar conflict duplicate woocommerce multisite network setup'
	);
	const openMailers = showSection(
		'mailers',
		'providers mailers smtp gmail outlook zoho amazonses sendlayer smtpcom brevo mailgun sendgrid postmark sparkpost mailersend mailjet mandrill resend elasticemail smtp2go app password oauth sign in redirect uri verified identities autotls connections promote backup failover smart routing conditional rules initiator return path force from'
	);
	const openLogs = showSection(
		'logs',
		'email log status delivered sent awaiting failed blocked auto sync refresh bulk resend delete preview open click tracking link pixel print view close headers attachments save md5 webhooks verifiers eml retention cleanup'
	);
	const openAlerts = showSection(
		'alerts',
		'alerts bounce slack discord teams webhook twilio sms whatsapp direct email test alerts rate limit minute hour day week month queue faster pages do not send staging weekly summary dashboard error notice multisite uninstall clean removal email controls 26 comments moderation admin email password reset privacy personal data auto updates new user new site'
	);
	const openTools = showSection(
		'tools',
		'tools test email html plain smtp transcript domain health dns checker mx spf dkim dmarc selector export excel csv xlsx eml importers wp mail smtp easy wp smtp post smtp smtp mailer solid mail fluentsmtp wp mail logging debug events queue monitor process queue reports charts weekly summary preview'
	);
	const openDeveloper = showSection(
		'developer',
		'advanced developer constants wp-config CORE_SMTP_ON CORE_SMTP_CRYPTO_KEY wp-cli cli terminal rest api abilities get-debug-events list-email-logs get-email-log get-email-stats sodium encryption tables core_smtp_logs core_smtp_queue hooks filters'
	);

	return (
		<div className="space-y-6">
			<div className="flex flex-wrap items-start justify-between gap-4">
				<div>
					<div className="inline-flex items-center gap-1.5 text-xs font-semibold px-2.5 py-0.5 rounded-full bg-violet-50 text-violet-700 border border-violet-200/80 mb-1.5">
						<BookOpen className="w-3.5 h-3.5" /> User Guide &amp; Help Center · v{bootstrap?.version || '5.2.0'}
					</div>
					<h1 className="text-xl font-bold text-zinc-950 m-0">Core SMTP Complete User Guide</h1>
					<p className="text-sm text-zinc-500 mt-0.5 mb-0">
						Simple step-by-step guides, screenshots, and plain-English answers for every setting in Core SMTP.
					</p>
				</div>
				<div className="relative w-full sm:w-80">
					<Search className="w-4 h-4 text-zinc-400 absolute left-3 top-2.5 pointer-events-none" />
					<input
						type="search"
						value={query}
						onChange={(e) => setQuery(e.target.value)}
						placeholder="Search: Gmail, DNS, logs, alerts..."
						className="w-full rounded-xl border border-zinc-300 bg-white pl-9 pr-3 py-2 text-sm text-zinc-900 focus:border-violet-500 focus:outline-none"
					/>
				</div>
			</div>

			{!normQuery && (
				<div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2">
					{SECTIONS.map((sec) => {
						const Icon = sec.icon;
						const active = activeSubTab === sec.id;
						return (
							<button
								key={sec.id}
								type="button"
								onClick={() => setActiveSubTab?.(sec.id)}
								className={`inline-flex items-center justify-center gap-1.5 px-3 py-2.5 rounded-xl text-xs font-medium border border-solid cursor-pointer transition-all whitespace-nowrap ${
									active
										? 'bg-violet-600 text-white border-violet-600 shadow-xs'
										: 'bg-white text-zinc-700 border-zinc-200 hover:bg-zinc-50 hover:text-zinc-900 hover:border-zinc-300 shadow-2xs'
								}`}
							>
								<Icon className="w-3.5 h-3.5 shrink-0" />
								<span>{sec.label}</span>
							</button>
						);
					})}
				</div>
			)}

			{normQuery && !openOverview && !openMailers && !openLogs && !openAlerts && !openTools && !openDeveloper && (
				<Card>
					<p className="text-sm text-zinc-600 m-0">
						No help topics matched <strong>&ldquo;{query}&rdquo;</strong>. Clear the search box to browse all 6 chapters.
					</p>
				</Card>
			)}

			{openOverview && (
				<div className="space-y-6">
					<Card
						title="1. Getting Started & Your Email Dashboard"
						subtitle="Why emails land in Spam by default—and how Core SMTP fixes delivery across your whole WordPress site."
						action={
							<Button size="sm" variant="secondary" onClick={() => onNavigate?.('dashboard')}>
								Open Dashboard <ArrowRight className="w-3.5 h-3.5" />
							</Button>
						}
					>
						<div className="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start mb-6">
							<div className="space-y-3 text-sm text-zinc-600 leading-relaxed">
								<p className="m-0">
									By default, WordPress sends mail straight through your web hosting server without proper authentication, which causes Gmail, Outlook, and Yahoo to block messages or drop them in Spam. <strong>Core SMTP</strong> fixes this automatically by sending every WordPress email through your chosen email provider—and keeping everything self-contained inside your own website with zero outside middleman servers.
								</p>
								<div className="rounded-xl border border-violet-200/80 bg-violet-50/70 p-3 text-xs text-violet-950 space-y-1.5">
									<div className="font-semibold flex items-center gap-1.5">
										<Lightbulb className="w-4 h-4 text-violet-600 shrink-0" /> Quick 3-Step First-Time Setup
									</div>
									<ol className="pl-4 m-0 space-y-1">
										<li>Open <strong>Settings → Primary Mailer</strong>, set your <strong>From Email</strong> &amp; <strong>From Name</strong>, and pick an email provider.</li>
										<li>Enter your provider details (or click Authorize for Gmail/Outlook), then click <strong>Save Settings</strong>.</li>
										<li>Open <strong>Tools → Test Email &amp; DNS</strong> and send yourself a test email to confirm it arrives in your inbox.</li>
									</ol>
								</div>
								<ul className="space-y-2 pl-5 m-0 text-xs text-zinc-700">
									<li><strong>Captures All WordPress Mail:</strong> Contact forms, WooCommerce receipts, password resets, admin alerts, and even built-in PHP <code>mail()</code> sends are logged automatically.</li>
									<li><strong>Drag &amp; Resize Your Dashboard:</strong> Reorder any of the 7 cards by dragging the six-dot handle, resize cards from the bottom-right corner, double-click a corner to reset height, or click <strong>Reset Layout</strong> anytime.</li>
									<li><strong>Current Domain Status Card:</strong> Checks whether your domain has healthy email records (<strong>MX, SPF, DKIM, DMARC</strong>) and lets you click <strong>Re-check DNS</strong> anytime.</li>
								</ul>
								<div className="flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50/80 p-3 text-xs text-amber-900">
									<AlertTriangle className="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
									<span>
										<strong>Scope Note:</strong> Core SMTP manages all emails sent by WordPress (including plugins and themes). Separate custom scripts outside WordPress are intentionally left untouched.
									</span>
								</div>
							</div>

							<ScreenshotFrame
								src={`${imgBase}dashboard.avif`}
								title="Dashboard & Current Domain Status"
								caption="See sent/failed totals, delivery trends, domain health, and recent activity in one place."
								steps={[
									'Drag card headers to rearrange widgets and drag corners to resize them.',
									'Check green Pass or yellow Issue badges inside Current Domain Status.',
									'Click any email subject in Recent Email Activity to view its full details.',
									'Check Active Transport & Queue Status at a glance.',
								]}
								onZoom={setZoomImg}
							/>
						</div>

						<SettingTable rows={WP_INTEGRATIONS_ROWS} />
					</Card>
				</div>
			)}

			{openMailers && (
				<div className="space-y-6">
					<Card
						title="2. Choosing Your Email Provider & Sender Identity"
						subtitle="Pick a provider you already use—or connect a dedicated service so your site emails reliably reach the inbox."
						action={
							<Button size="sm" variant="secondary" onClick={() => onNavigate?.('settings', 'general')}>
								Open Primary Mailer <ArrowRight className="w-3.5 h-3.5" />
							</Button>
						}
					>
						<div className="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start mb-6">
							<ScreenshotFrame
								src={`${imgBase}settings-mailer.avif`}
								title="Settings → Primary Mailer"
								caption="Choose your From Email, From Name, and any of 22 built-in email providers."
								steps={[
									'Set your From Email (example: you@yourdomain.com) and turn Force From Email ON so plugins cannot override it.',
									'Turn Return Path ON so bounced emails return cleanly to your From address.',
									'Pick your email provider below and enter your login details or API key.',
									'Click Verify (top right) to check your connection, then click Save Settings (or Reset Mailer to wipe credentials and revert to Default (none)).',
								]}
								onZoom={setZoomImg}
							/>

							<div className="space-y-3 text-xs text-zinc-700 leading-relaxed">
								<div className="rounded-xl border border-violet-200/80 bg-violet-50/70 p-3 text-violet-950 space-y-1.5">
									<div className="font-semibold flex items-center gap-1.5">
										<Lightbulb className="w-4 h-4 text-violet-600 shrink-0" /> Which Provider Should I Pick?
									</div>
									<ul className="pl-4 m-0 space-y-1">
										<li><strong>Own a custom domain (like example.com)?</strong> Choose a dedicated provider like <strong>SendLayer</strong>, <strong>Brevo</strong> (free starter plan), <strong>Resend</strong>, or <strong>Postmark</strong> for top inbox delivery.</li>
										<li><strong>Using Gmail?</strong> Either choose <strong>Google / Gmail</strong> (direct sign-in), or choose <strong>Other SMTP</strong> with host <code>smtp.gmail.com</code>, port <code>587</code> (TLS), and a 16-digit <strong>Google App Password</strong> (requires 2-Step Verification; normal Gmail passwords are blocked by Google).</li>
										<li><strong>Using your web host email (cPanel / SiteGround)?</strong> Choose <strong>Other SMTP</strong>, set <strong>From Email</strong> to your real mailbox (never leave <code>wordpress@yourdomain</code>), and turn <strong>Force From Email</strong> + <strong>Return Path</strong> ON.</li>
									</ul>
								</div>

								<ul className="space-y-2 pl-5 m-0">
									<li>
										<strong>Host Blocks Email Ports?</strong> If your web host blocks standard email ports (<code>25/465/587</code>), switch to any API provider (Brevo, Resend, Postmark, SendLayer, Mailgun, Amazon SES), which sends over normal web HTTPS traffic (<code>443</code>).
									</li>
									<li>
										<strong>Direct Sign-In (Gmail, Outlook, Zoho):</strong> Copy the shown Redirect URL into your provider’s app setup, save Client ID &amp; Secret, and click <strong>Authorize</strong> to connect directly without third-party servers.
									</li>
									<li>
										<strong>Amazon SES Verified Senders:</strong> Verify new email addresses or domains and remove old ones right under your Amazon SES settings.
									</li>
									<li>
										<strong>Passwords Kept Encrypted:</strong> Saved passwords and API keys are encrypted automatically and masked as <code>********</code> on screen so nobody viewing your dashboard can copy them.
									</li>
								</ul>
							</div>
						</div>

						<SettingTable
							rows={visibleMailers.map((m) => {
								const guide = MAILER_SETUP_GUIDES[m.slug];
								return {
									name: (
										<span className="inline-flex items-center gap-2">
											<MailerLogo slug={m.slug} size="xs" />
											<span>{m.slug}</span>
										</span>
									),
									location: `${m.category} · ${m.auth}`,
									desc: (
										<div className="space-y-1.5">
											<p className="m-0">{m.notes}</p>
											{guide?.api && (
												<p className="m-0 text-[11px] text-slate-600">
													<strong>API Used:</strong>{' '}
													<span className="font-mono">{guide.api}</span>
												</p>
											)}
											{guide?.steps?.length > 0 && (
												<p className="m-0 text-[11px] text-slate-600">
													<strong>Setup:</strong> {guide.steps.join(' ')}
												</p>
											)}
											{guide?.links?.length > 0 && (
												<div className="flex flex-wrap items-center gap-1.5 pt-0.5">
													{guide.links.map((link) => (
														<a
															key={link.url}
															href={link.url}
															target="_blank"
															rel="noopener noreferrer"
															className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-violet-50 border border-violet-200 text-[11px] font-medium text-violet-700 hover:bg-violet-100/70 transition-colors no-underline"
														>
															<span>{link.label}</span>
															<ExternalLink className="w-2.5 h-2.5" />
														</a>
													))}
												</div>
											)}
										</div>
									),
								};
							})}
						/>
					</Card>

					<Card
						title="3. Backup Provider & Smart Routing Rules"
						subtitle="Add a backup sender in case your main one goes down, or send different emails through different services."
						action={
							<Button size="sm" variant="secondary" onClick={() => onNavigate?.('settings', 'routing')}>
								Open Smart Routing <ArrowRight className="w-3.5 h-3.5" />
							</Button>
						}
					>
						<div className="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">
							<div className="space-y-3 text-xs text-zinc-700 leading-relaxed">
								<p className="m-0">
									Add extra email providers under <strong>Settings → Connections</strong>—for example, sending important store receipts through Postmark while sending bulk site notices through Amazon SES or Brevo.
								</p>
								<ul className="space-y-2 pl-5 m-0">
									<li><strong>Backup Safety Net:</strong> Pick a Backup Connection so if your main email provider ever fails temporarily, Core SMTP immediately retries the email once through your backup provider.</li>
									<li><strong>Switch Main Provider in One Click:</strong> Promote any extra connection to be your main Primary Mailer anytime without deleting your setup.</li>
									<li><strong>Simple If/Then Routing Rules:</strong> Under <em>Smart Routing</em>, match emails by Subject, To Email, From Email, CC/BCC, Headers, or Initiator Plugin (e.g., &ldquo;If Subject contains Order, send via Postmark&rdquo;).</li>
								</ul>
							</div>

							<ScreenshotFrame
								src={`${imgBase}settings-routing.avif`}
								title="Settings → Smart Routing"
								caption="Automatically route different types of WordPress emails to different connections."
								steps={[
									'Turn Enable Smart Routing ON and click Add Route.',
									'Choose which Additional Connection should handle matching emails.',
									'Add your conditions (all rules in a group must match, or add OR groups for alternatives).',
								]}
								onZoom={setZoomImg}
							/>
						</div>
					</Card>
				</div>
			)}

			{openLogs && (
				<div className="space-y-6">
					<Card
						title="4. Tracking Sent Emails, Opens, Clicks & Attachments"
						subtitle="See every email your site tried to send in real time, confirm delivery, and resend failed emails."
						action={
							<Button size="sm" variant="secondary" onClick={() => onNavigate?.('logs')}>
								Open Email Log <ArrowRight className="w-3.5 h-3.5" />
							</Button>
						}
					>
						<div className="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start mb-6">
							<ScreenshotFrame
								src={`${imgBase}email-log-drawer.avif`}
								title="Email Log & Slide-Over Details Panel"
								caption="Live 5-second updates, status filter tabs, safe email preview, and one-click Resend / Print."
								steps={[
									'Switch tabs to see Delivered, Sent, Awaiting, Failed, or Blocked emails—or search by subject/email.',
									'Leave Live Auto-Sync ON to watch new emails appear automatically without refreshing the browser.',
									'Click any email subject to inspect its full content, recipients, attachments, and error message.',
									'Use Resend (single or bulk), Re-check (verify API delivery), Download EML, Delete, or Print.',
								]}
								onZoom={setZoomImg}
							/>

							<ScreenshotFrame
								src={`${imgBase}settings-logs.avif`}
								title="Settings → Logging & Webhooks"
								caption="Choose what gets saved, turn on open/click tracking, and set automatic cleanup."
								steps={[
									'Keep Email Logging & Log Email Content ON to view saved messages and resend failed ones.',
									'Turn Open Tracking & Click Link Tracking ON to track recipient engagement.',
									'Emails automatically upgrade to Delivered as soon as a recipient opens or clicks.',
									'Pick how long to keep old logs (1 Month by default) so your site stays fast.',
								]}
								onZoom={setZoomImg}
							/>
						</div>

						<SettingTable rows={LOGGING_FEATURES_ROWS} />
					</Card>

					<Card
						title="5. Clean Full-Page Print View"
						subtitle="Print or save any email as a clean PDF without WordPress menus getting cut off."
					>
						<div className="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">
							<div className="space-y-3 text-xs text-zinc-700 leading-relaxed">
								<p className="m-0">
									When you open any email in <strong>Email Log</strong> and click <strong>Print</strong>, Core SMTP opens a clean, distraction-free printable page in a new tab.
								</p>
								<ul className="space-y-2 pl-5 m-0">
									<li><strong>No Cut-Off Pages:</strong> Long receipts, invoices, and newsletters print cleanly from top to bottom across pages—without WordPress sidebars or scrollbars getting in the way.</li>
									<li><strong>Print, Headers &amp; Close Controls:</strong> Use the top bar to turn <strong>Include Technical Headers</strong> on or off, click <strong>Print</strong> to open your browser’s Print/PDF dialog, or click <strong>Close</strong> (or press <code>Esc</code>) when done.</li>
								</ul>
							</div>

							<ScreenshotFrame
								src={`${imgBase}print-view.avif`}
								title="Standalone Email Log Print View"
								caption="Full-page printable layout with Print button, Close button, and optional headers toggle."
								steps={[
									'The dark top bar hides itself automatically when printing or saving to PDF.',
									'Shows Email ID, Status, Subject, Sender, Recipient, Date, Provider, and Open/Click counts.',
									'Tick Include Technical Headers only if support asks for raw server headers.',
								]}
								onZoom={setZoomImg}
							/>
						</div>
					</Card>
				</div>
			)}

			{openAlerts && (
				<div className="space-y-6">
					<Card
						title="6. Instant Failure & Bounce Alerts"
						subtitle="Get notified within seconds if email delivery breaks or bounces so customer inquiries are never lost."
						action={
							<Button size="sm" variant="secondary" onClick={() => onNavigate?.('settings', 'alerts')}>
								Open Alerts Settings <ArrowRight className="w-3.5 h-3.5" />
							</Button>
						}
					>
						<div className="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">
							<ScreenshotFrame
								src={`${imgBase}settings-alerts.avif`}
								title="Settings → Failure & Bounce Alerts"
								caption="Receive instant notices across 7 channels whenever an email fails or bounces."
								steps={[
									'Keep Alert on Hard Bounce Detection ON so bounced emails alert you right away.',
									'Turn on Direct Email, Slack, Discord, Teams, Twilio SMS, WhatsApp, or Custom Webhook.',
									'Built-in 5-minute cooldown prevents alert flooding if a site sends many failing emails at once.',
									'Click Test Alerts anytime to confirm every enabled channel receives alerts cleanly.',
								]}
								onZoom={setZoomImg}
							/>

							<div className="space-y-4">
								<p className="text-xs text-zinc-600 leading-relaxed m-0">
									Turn on one or multiple channels below so you find out right away whenever an important store order, password reset, or contact form fails to deliver.
								</p>

								<div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
									{[
										{ name: 'Direct Email', desc: 'Alert up to 3 email addresses via an alternate connection or host mail.' },
										{ name: 'Slack', desc: 'Send instant failure notices into a team Slack channel.' },
										{ name: 'Discord', desc: 'Post formatted error alerts to any Discord webhook.' },
										{ name: 'Microsoft Teams', desc: 'Notify IT or support channels inside MS Teams.' },
										{ name: 'Twilio SMS', desc: 'Send text messages straight to mobile phones on outages.' },
										{ name: 'WhatsApp Cloud API', desc: 'Deliver instant WhatsApp Business failure alerts.' },
										{ name: 'Custom JSON Webhook', desc: 'Connect Zapier, Make, n8n, PagerDuty, or your own endpoint.', full: true },
									].map((ch) => (
										<div key={ch.name} className={`rounded-xl border border-zinc-200/90 bg-zinc-50/70 p-3 ${ch.full ? 'sm:col-span-2' : ''}`}>
											<div className="flex items-center gap-2 mb-1">
												<span className="w-2 h-2 rounded-full bg-violet-600 shrink-0" />
												<span className="text-xs font-semibold text-zinc-900">{ch.name}</span>
											</div>
											<p className="text-[11px] text-zinc-600 m-0 leading-snug">{ch.desc}</p>
										</div>
									))}
								</div>

								<div className="rounded-xl border border-violet-200/80 bg-violet-50/70 p-3.5 text-xs text-violet-950 space-y-1.5">
									<div className="font-semibold flex items-center gap-1.5">
										<Lightbulb className="w-4 h-4 text-violet-600 shrink-0" /> Best Practices for Alerts
									</div>
									<ul className="pl-4 m-0 space-y-1">
										<li><strong>Avoid Broken Alert Loops:</strong> Set Direct Email Alert to use a secondary connection (or Slack/Discord) so alerts still get through if your main email provider is down.</li>
										<li><strong>Built-In Flood Protection:</strong> Identical channel alerts automatically pause for 5 minutes after firing so bursts never spam your phone or Slack.</li>
										<li><strong>Verify With Test Alerts:</strong> Click <strong>Test Alerts</strong> at the top right of the Alerts page to test all enabled channels at once.</li>
									</ul>
								</div>
							</div>
						</div>
					</Card>

					<Card
						title="7. Background Queue, Sending Limits & Staging Safety"
						subtitle="Speed up page loads, prevent host rate-limit bans, and block accidental emails on test sites."
						action={
							<Button size="sm" variant="secondary" onClick={() => onNavigate?.('settings', 'misc')}>
								Open Misc &amp; Rate Limits <ArrowRight className="w-3.5 h-3.5" />
							</Button>
						}
					>
						<div className="grid grid-cols-1 md:grid-cols-3 gap-3.5 mb-6">
							<div className="rounded-xl border border-zinc-200 bg-zinc-50/70 p-3.5 space-y-1.5">
								<div className="flex items-center gap-2 text-xs font-semibold text-zinc-900">
									<Clock className="w-4 h-4 text-violet-600 shrink-0" /> Faster Pages (Async Queue)
								</div>
								<p className="text-xs text-zinc-600 m-0 leading-relaxed">
									Checkouts and forms finish instantly while WordPress sends up to 50 queued emails per minute cleanly in the background.
								</p>
							</div>
							<div className="rounded-xl border border-zinc-200 bg-zinc-50/70 p-3.5 space-y-1.5">
								<div className="flex items-center gap-2 text-xs font-semibold text-zinc-900">
									<Gauge className="w-4 h-4 text-emerald-600 shrink-0" /> Safe Sending Limits
								</div>
								<p className="text-xs text-zinc-600 m-0 leading-relaxed">
									Cap sends per Minute, Hour, Day, Week, or Month so bursts wait safely in line instead of exceeding your host’s quota.
								</p>
							</div>
							<div className="rounded-xl border border-amber-200 bg-amber-50/70 p-3.5 space-y-1.5">
								<div className="flex items-center gap-2 text-xs font-semibold text-amber-950">
									<ShieldCheck className="w-4 h-4 text-amber-600 shrink-0" /> Staging Safety Lock
								</div>
								<p className="text-xs text-amber-900/90 m-0 leading-relaxed">
									Turn on <strong>Do Not Send</strong> on staging/dev clones to pause all live site emails cleanly while keeping manual test emails working.
								</p>
							</div>
						</div>

						<SettingTable rows={MISC_SETTINGS_ROWS} />
					</Card>

					<Card
						title="8. Turn Off Noisy WordPress System Emails (26 Controls)"
						subtitle="Silence automatic WordPress notifications (like auto-update notices or password change emails) anytime."
						action={
							<Button size="sm" variant="secondary" onClick={() => onNavigate?.('settings', 'control')}>
								Open Email Controls <ArrowRight className="w-3.5 h-3.5" />
							</Button>
						}
					>
						<SettingTable rows={EMAIL_CONTROLS_ROWS} />
					</Card>
				</div>
			)}

			{openTools && (
				<div className="space-y-6">
					<Card
						title="9. Test Email, Domain Health Check, Exports & Reports"
						subtitle="Test delivery, check your domain’s spam-protection records, download logs, migrate old settings, and track stats."
						action={
							<Button size="sm" variant="secondary" onClick={() => onNavigate?.('tools', 'test')}>
								Open Tools <ArrowRight className="w-3.5 h-3.5" />
							</Button>
						}
					>
						<div className="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start mb-6">
							<ScreenshotFrame
								src={`${imgBase}tools-test-dns.avif`}
								title="Tools → Test Email & Local DNS Domain Checker"
								caption="Send a live test email and check your domain’s MX, SPF, DKIM, and DMARC records."
								steps={[
									'Enter your email address, pick HTML or Plain-Text, and click Send Test Email.',
									'If an email fails (or arrives missing), read the green/amber hints below for exact steps to fix it.',
									'Enter your domain (like example.com) and click Run DNS Check to check spam-protection records.',
									'Use the Tools sub-tabs above for Export Logs, Importers, Debug Events, and Queue Monitor.',
								]}
								onZoom={setZoomImg}
							/>

							<ScreenshotFrame
								src={`${imgBase}reports.avif`}
								title="Email Reports & Weekly Digest"
								caption="Track delivery charts, opens and clicks, top email subjects, and top sending plugins."
								steps={[
									'Switch between Last 7, 30, or 90 Days and search specific email subjects.',
									'Green bars show Delivered mail; red bars show Failed mail at a glance.',
									'See which plugin (WooCommerce, Contact Form, WordPress Core, etc.) sends the most email.',
									'Click Preview Weekly Summary to see what Monday’s admin digest email looks like.',
								]}
								onZoom={setZoomImg}
							/>
						</div>

						<SettingTable rows={TOOLS_REPORTS_ROWS} />
					</Card>
				</div>
			)}

			{openDeveloper && (
				<div className="space-y-6">
					<Card
						title="10. Advanced & Developer Tools (Optional)"
						subtitle="You do not need anything on this tab for everyday WordPress use. Built for agencies, server admins, and developers."
					>
						<div className="space-y-5">
							<div className="flex items-start gap-2 rounded-xl border border-zinc-200 bg-zinc-50 p-3.5 text-xs text-zinc-700">
								<Lightbulb className="w-4 h-4 text-violet-600 shrink-0 mt-0.5" />
								<span>
									<strong>When is this useful?</strong> Use <code>wp-config.php</code> constants if you manage client sites and want to lock SMTP credentials so clients cannot accidentally overwrite them, or use <strong>WP-CLI</strong> to trigger test emails and queued batches from server scripts.
								</span>
							</div>

							<CodeBlock label="Lock Settings in wp-config.php (optional for agencies/hosts)" code={WP_CONFIG_CONSTANTS} onCopy={copySnippet} />
							<CodeBlock label="Server Terminal Commands (WP-CLI: wp core-smtp)" code={WP_CLI_COMMANDS} onCopy={copySnippet} />

							<div>
								<h3 className="text-sm font-semibold text-zinc-900 mb-3 mt-1">All Available wp-config.php Constants</h3>
								<SettingTable rows={CONSTANTS_GROUPS_ROWS} />
							</div>

							<div>
								<h3 className="text-sm font-semibold text-zinc-900 mb-3 mt-1">REST API, WordPress Abilities, Database Tables &amp; Hooks</h3>
								<SettingTable
									rows={[
										{ name: 'Admin REST Endpoints (36+)', location: 'core-smtp/v1/admin/*', desc: 'Powers the admin dashboard behind WordPress permissions and security nonces (/admin/bootstrap, /admin/dashboard, /admin/settings, /admin/preflight, /admin/connections, /admin/logs*, /admin/reports, /admin/tools/suppressions*, /admin/tools/queue*, /admin/webhooks/{mailer}/register, /admin/multisite/select-site, /admin/wizard/*).' },
										{ name: 'WordPress 6.9+ Abilities API', location: 'src/Abilities/AbilityRegistrar.php', desc: 'Registers read-only AI/automation abilities under category core-smtp: core-smtp/get-debug-events, core-smtp/list-email-logs, core-smtp/get-email-log, and core-smtp/get-email-stats.' },
										{ name: '8 Custom Database Tables', location: 'src/Core.php::get_custom_db_tables()', desc: '{prefix}core_smtp_logs, {prefix}core_smtp_attachment_files, {prefix}core_smtp_email_attachments, {prefix}core_smtp_tracking_events, {prefix}core_smtp_tracking_links, {prefix}core_smtp_suppressions, {prefix}core_smtp_debug_events, and {prefix}core_smtp_queue (auto-repairable via Core::repair_db_tables()).' },
										{ name: 'Developer Filter & Action Hooks', location: 'src/MailCatcher.php & Services', desc: 'Actions: core_smtp_mailcatcher_send_blocked, core_smtp_mailcatcher_send_enqueued, core_smtp_mailcatcher_send_failed, core_smtp_trigger_failed_email_alert. Filters: core_smtp_capability_manage_options, core_smtp_queue_is_enabled, core_smtp_queue_process_count, core_smtp_reports_summary_send_to, core_smtp_webhooks_validate_signature.' },
										{ name: 'Security & Isolation', location: 'Built-In Everywhere', desc: 'ABSPATH direct-access guards on every PHP file, SSRF IP filtering on custom webhooks, formula-safe CSV exports, sandboxed email previews, Sodium secret encryption, and Tailwind CSS v4 styles scoped to #core-smtp-root.' },
									]}
								/>
							</div>
						</div>
					</Card>
				</div>
			)}

			{zoomImg && (
				<div
					className="core-smtp-drawer-backdrop fixed inset-0 z-[100100] flex items-center justify-center bg-zinc-950/75 p-4 backdrop-blur-xs"
					onClick={() => setZoomImg(null)}
				>
					<div
						className="w-full max-w-6xl bg-white rounded-2xl border border-zinc-200 shadow-2xl overflow-hidden flex flex-col max-h-[90vh]"
						onClick={(e) => e.stopPropagation()}
					>
						<div className="px-5 py-3.5 border-b border-zinc-200 flex items-center justify-between gap-3 bg-zinc-50">
							<div className="min-w-0">
								<h2 className="text-sm font-bold text-zinc-900 m-0 truncate">{zoomImg.title}</h2>
								{zoomImg.caption && <p className="text-xs text-zinc-500 m-0 truncate">{zoomImg.caption}</p>}
							</div>
							<button
								type="button"
								onClick={() => setZoomImg(null)}
								aria-label="Close screenshot preview"
								className="p-1.5 rounded-lg text-zinc-500 hover:bg-zinc-200 bg-transparent border-0 cursor-pointer"
							>
								<X className="w-5 h-5" />
							</button>
						</div>
						<div className="overflow-auto bg-zinc-100 p-4 flex-1">
							<img src={zoomImg.src} alt={zoomImg.title} className="w-full h-auto rounded-xl border border-zinc-200 shadow-sm block" />
						</div>
					</div>
				</div>
			)}
		</div>
	);
}
