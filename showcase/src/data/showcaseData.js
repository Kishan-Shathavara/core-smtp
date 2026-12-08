export const HERO_STATS = [
	{ value: '22', label: 'Mailers Built In', sub: 'Zero external proxies' },
	{ value: '14', label: 'Delivery Verifiers', sub: 'Live open & click sync' },
	{ value: '12', label: 'Inbound Webhooks', sub: 'HMAC & token guarded' },
	{ value: '7', label: 'Failure Alert Channels', sub: 'Email, Slack, SMS, WA' },
	{ value: '26', label: 'WP Email Controls', sub: 'Granular mute switches' },
];

export const MAILERS = [
	{
		slug: 'sparkpost',
		name: 'SparkPost (Bird Email)',
		vendor: 'Bird / SparkPost',
		category: 'api',
		icon: './assets/mailers/sparkpost.svg',
		auth: 'API Key & Region (US / EU)',
		regions: ['US', 'EU', 'Bird bk_* / bm_* auto-region'],
		verifier: true,
		webhook: true,
		testing: {
			kind: 'verified',
			badge: 'Tested & Working',
			note: 'Verified live end-to-end using SparkPost (Bird Email).',
		},
		summary: 'Dual-mode enterprise engine supporting both Bird Open Platform keys (bk_*/bm_* with Bearer auth on /v1/email/messages) and legacy SparkPost keys.',
		constants: "define( 'CORE_SMTP_SPARKPOST_API_KEY', 'bk_eu1_...' );\ndefine( 'CORE_SMTP_SPARKPOST_REGION', 'EU' );",
	},
	{
		slug: 'sendgrid',
		name: 'SendGrid (Twilio)',
		vendor: 'Twilio SendGrid',
		category: 'api',
		icon: './assets/mailers/sendgrid.webp',
		auth: 'API Key & Optional Sending Domain',
		regions: ['Global'],
		verifier: true,
		webhook: true,
		testing: {
			kind: 'verified',
			badge: 'Tested & Working',
			note: 'Verified live end-to-end with Twilio SendGrid.',
		},
		summary: 'High-volume v3/mail/send API with X-Message-Id capture, Email Activity status checks, free-tier Event Webhook parsing, and inline attachment CIDs.',
		constants: "define( 'CORE_SMTP_SENDGRID_API_KEY', 'SG.xxx' );",
	},
	{
		slug: 'mailgun',
		name: 'Mailgun (Sinch)',
		vendor: 'Sinch Mailgun',
		category: 'api',
		icon: './assets/mailers/mailgun.webp',
		auth: 'Private API Key, Domain & Region',
		regions: ['US', 'EU'],
		verifier: true,
		webhook: true,
		testing: {
			kind: 'verified',
			badge: 'Tested & Working',
			note: 'Verified live end-to-end across US and EU regions.',
		},
		summary: 'Pure-PHP multipart/form-data builder with safe attachment streaming, events polling, and HMAC-SHA256 webhook signature verification.',
		constants: "define( 'CORE_SMTP_MAILGUN_API_KEY', 'key-...' );\ndefine( 'CORE_SMTP_MAILGUN_DOMAIN', 'mg.example.com' );\ndefine( 'CORE_SMTP_MAILGUN_REGION', 'US' );",
	},
	{
		slug: 'postmark',
		name: 'Postmark',
		vendor: 'ActiveCampaign',
		category: 'api',
		icon: './assets/mailers/postmark.webp',
		auth: 'Server API Token & Message Stream',
		regions: ['Global'],
		verifier: true,
		webhook: true,
		testing: {
			kind: 'gated',
			badge: 'Card Check Needed',
			note: 'Provider requires payment card verification on your account before live test emails.',
		},
		summary: 'Built for transactional inbox speed with Message Stream routing, one-click webhook registration, bounce details, and open/click event sync.',
		constants: "define( 'CORE_SMTP_POSTMARK_SERVER_API_TOKEN', 'pm-token' );\ndefine( 'CORE_SMTP_POSTMARK_MESSAGE_STREAM', 'outbound' );",
	},
	{
		slug: 'brevo',
		name: 'Brevo',
		vendor: 'Brevo (Sendinblue)',
		category: 'api',
		icon: './assets/mailers/brevo.webp',
		auth: 'API Key & Optional Domain',
		regions: ['EU / Global'],
		verifier: true,
		webhook: true,
		testing: {
			kind: 'gated',
			badge: 'Paid Plan Needed',
			note: 'Live developer verification requires an active paid Brevo account.',
		},
		summary: 'Popular transactional & marketing platform featuring automatic webhook creation, statistical event polling, and bounce suppression sync.',
		constants: "define( 'CORE_SMTP_BREVO_API_KEY', 'xkeysib-...' );",
	},
	{
		slug: 'resend',
		name: 'Resend',
		vendor: 'Resend',
		category: 'api',
		icon: './assets/mailers/resend.webp',
		auth: 'API Key',
		regions: ['Global'],
		verifier: true,
		webhook: true,
		testing: {
			kind: 'gated',
			badge: 'Own Domain Needed',
			note: 'Requires your own verified domain (free public emails like Gmail are not accepted).',
		},
		summary: 'Developer-first modern email API with one-click webhook subscription, delivered/opened/clicked event telemetry, and clean error reporting.',
		constants: "define( 'CORE_SMTP_RESEND_API_KEY', 're_...' );",
	},
	{
		slug: 'amazonses',
		name: 'Amazon SES',
		vendor: 'Amazon Web Services',
		category: 'cloud',
		icon: './assets/mailers/amazonses.webp',
		auth: 'IAM Access Key, Secret Key & Region',
		regions: ['us-east-1', 'us-west-2', 'eu-west-1', 'ap-south-1', '+20 more'],
		verifier: false,
		webhook: false,
		testing: {
			kind: 'gated',
			badge: 'Card Check Needed',
			note: 'AWS account requires payment card verification before live test emails.',
		},
		summary: 'Zero-SDK pure PHP AWS Signature Version 4 (SigV4) request signing with inline Verified Identities manager right inside Core SMTP.',
		constants: "define( 'CORE_SMTP_AMAZONSES_CLIENT_ID', 'AKIA...' );\ndefine( 'CORE_SMTP_AMAZONSES_CLIENT_SECRET', '...' );\ndefine( 'CORE_SMTP_AMAZONSES_REGION', 'us-east-1' );",
	},
	{
		slug: 'gmail',
		name: 'Google / Gmail',
		vendor: 'Google Workspace',
		category: 'cloud',
		icon: './assets/mailers/gmail.webp',
		auth: 'Direct Google OAuth 2.0 (Client ID & Secret)',
		regions: ['Global'],
		verifier: false,
		webhook: false,
		testing: {
			kind: 'verified',
			badge: 'Tested & Working',
			note: 'Verified live end-to-end using direct Google sign-in.',
		},
		summary: 'Connects directly to Google REST APIs (gmail.googleapis.com) using encrypted OAuth refresh tokens with zero external broker servers.',
		constants: "define( 'CORE_SMTP_GMAIL_CLIENT_ID', 'xxx.apps.googleusercontent.com' );\ndefine( 'CORE_SMTP_GMAIL_CLIENT_SECRET', '...' );",
	},
	{
		slug: 'outlook',
		name: 'Microsoft 365 / Outlook',
		vendor: 'Microsoft Graph',
		category: 'cloud',
		icon: './assets/mailers/outlook.webp',
		auth: 'Direct Microsoft OAuth 2.0 (Client ID & Secret)',
		regions: ['Global'],
		verifier: false,
		webhook: false,
		testing: {
			kind: 'gated',
			badge: 'Card Check Needed',
			note: 'Microsoft / Azure account requires payment card verification before live test emails.',
		},
		summary: 'Sends via Microsoft Graph /me/sendMail with automatic chunked upload sessions for large email attachments.',
		constants: "define( 'CORE_SMTP_OUTLOOK_CLIENT_ID', '...' );\ndefine( 'CORE_SMTP_OUTLOOK_CLIENT_SECRET', '...' );",
	},
	{
		slug: 'zoho',
		name: 'Zoho Mail',
		vendor: 'Zoho Corp',
		category: 'cloud',
		icon: './assets/mailers/zoho.webp',
		auth: 'Zoho OAuth 2.0 & Data Center',
		regions: ['US', 'EU', 'IN', 'AU', 'JP', 'CA', 'CN'],
		verifier: false,
		webhook: false,
		testing: {
			kind: 'verified',
			badge: 'Tested & Working',
			note: 'Verified live end-to-end with Zoho OAuth sign-in.',
		},
		summary: 'Direct OAuth2 integration with automatic Zoho Mail API domain routing and organization accountId resolution across all 7 regions.',
		constants: "define( 'CORE_SMTP_ZOHO_DOMAIN', 'in' );\ndefine( 'CORE_SMTP_ZOHO_CLIENT_ID', '1000...' );\ndefine( 'CORE_SMTP_ZOHO_CLIENT_SECRET', '...' );",
	},
	{
		slug: 'sendlayer',
		name: 'SendLayer',
		vendor: 'SendLayer',
		category: 'api',
		icon: './assets/mailers/sendlayer.webp',
		auth: 'API Key',
		regions: ['Global'],
		verifier: true,
		webhook: true,
		testing: {
			kind: 'gated',
			badge: 'Paid Plan Needed',
			note: 'Requires a paid SendLayer subscription to run live sending tests.',
		},
		summary: 'Reliable transactional API mailer featuring automated delivery status verification and webhook event ingestion.',
		constants: "define( 'CORE_SMTP_SENDLAYER_API_KEY', '...' );",
	},
	{
		slug: 'smtpcom',
		name: 'SMTP.com',
		vendor: 'SMTP.com',
		category: 'api',
		icon: './assets/mailers/smtpcom.webp',
		auth: 'API Key & Channel Name',
		regions: ['Global'],
		verifier: true,
		webhook: true,
		testing: {
			kind: 'gated',
			badge: 'Provider Maintenance',
			note: 'Live provider test returned a 403 error during ongoing SMTP.com maintenance.',
		},
		summary: 'High-reputation enterprise relay API with channel attribution, header ID parsing, delivery polling, and webhook receivers.',
		constants: "define( 'CORE_SMTP_SMTPCOM_API_KEY', '...' );\ndefine( 'CORE_SMTP_SMTPCOM_CHANNEL', 'default' );",
	},
	{
		slug: 'mailersend',
		name: 'MailerSend',
		vendor: 'MailerLite (Vercom)',
		category: 'api',
		icon: './assets/mailers/mailersend.svg',
		auth: 'API Token & Pro Plan Toggle',
		regions: ['Global'],
		verifier: true,
		webhook: true,
		testing: {
			kind: 'verified',
			badge: 'Tested (Sandbox)',
			note: 'Tested and working cleanly using MailerSend’s sandbox test environment.',
		},
		summary: 'Modern transactional email suite with attachment sanitization, delivery confirmation polling, and activity webhooks.',
		constants: "define( 'CORE_SMTP_MAILERSEND_API_KEY', 'mlsn...' );",
	},
	{
		slug: 'mailjet',
		name: 'Mailjet (Sinch)',
		vendor: 'Sinch Mailjet',
		category: 'api',
		icon: './assets/mailers/mailjet.webp',
		auth: 'API Key & Secret Key',
		regions: ['Global / EU'],
		verifier: true,
		webhook: true,
		testing: {
			kind: 'verified',
			badge: 'Tested & Working',
			note: 'Verified live end-to-end with Mailjet.',
		},
		summary: 'v3.1 Send API with dedicated CustomID / reserved-header sanitization and automatic opened/clicked/bounced state tracking.',
		constants: "define( 'CORE_SMTP_MAILJET_API_KEY', '...' );\ndefine( 'CORE_SMTP_MAILJET_SECRET_KEY', '...' );",
	},
	{
		slug: 'mandrill',
		name: 'Mandrill',
		vendor: 'Mailchimp Transactional',
		category: 'api',
		icon: './assets/mailers/mandrill.webp',
		auth: 'API Key',
		regions: ['Global'],
		verifier: true,
		webhook: true,
		testing: {
			kind: 'gated',
			badge: 'Own Domain Needed',
			note: 'Requires your own custom domain (free public email domains are blocked).',
		},
		summary: 'Mailchimp Transactional API support with message info polling (`opens`, `clicks`, `state`) and Mandrill webhook decoding.',
		constants: "define( 'CORE_SMTP_MANDRILL_API_KEY', 'md-...' );",
	},
	{
		slug: 'elasticemail',
		name: 'Elastic Email',
		vendor: 'Elastic Email',
		category: 'api',
		icon: './assets/mailers/elasticemail.webp',
		auth: 'API Key',
		regions: ['Global'],
		verifier: true,
		webhook: false,
		testing: {
			kind: 'gated',
			badge: 'Card Check Needed',
			note: 'Provider requires payment card verification on your account before live sending.',
		},
		summary: 'Cost-effective v4 HTTP email API supporting attachments, delivery verification, and open/click telemetry checks.',
		constants: "define( 'CORE_SMTP_ELASTICEMAIL_API_KEY', '...' );",
	},
	{
		slug: 'smtp2go',
		name: 'SMTP2GO',
		vendor: 'SMTP2GO',
		category: 'api',
		icon: './assets/mailers/smtp2go.webp',
		auth: 'API Key',
		regions: ['US', 'EU', 'AU'],
		verifier: true,
		webhook: true,
		testing: {
			kind: 'verified',
			badge: 'Tested & Working',
			note: 'Verified live end-to-end with SMTP2GO.',
		},
		summary: 'Global transactional delivery API with search verification, webhook bounce ingestion, and inline engagement counts.',
		constants: "define( 'CORE_SMTP_SMTP2GO_API_KEY', 'api-...' );",
	},
	{
		slug: 'zeptomail',
		name: 'ZeptoMail (Zoho)',
		vendor: 'Zoho ZeptoMail',
		category: 'api',
		icon: './assets/mailers/zeptomail.webp',
		auth: 'Send Mail Token & Region',
		regions: ['US', 'EU', 'IN', 'AU', 'JP', 'CA', 'CN'],
		verifier: false,
		webhook: false,
		testing: {
			kind: 'gated',
			badge: 'Pay-As-You-Go Plan',
			note: 'Requires a pay-as-you-go ZeptoMail account to run live sending tests.',
		},
		summary: 'Dedicated Zoho transactional email API separated from personal mailbox traffic across all 7 Zoho regional endpoints.',
		constants: "define( 'CORE_SMTP_ZEPTOMAIL_API_KEY', 'Zoho-enczapikey ...' );\ndefine( 'CORE_SMTP_ZEPTOMAIL_REGION', 'in' );",
	},
	{
		slug: 'mailtrap',
		name: 'Mailtrap',
		vendor: 'Railsware Mailtrap',
		category: 'api',
		icon: './assets/mailers/mailtrap.webp',
		auth: 'API Token & Optional Sandbox Inbox ID',
		regions: ['Production & Sandbox'],
		verifier: false,
		webhook: false,
		testing: {
			kind: 'verified',
			badge: 'Tested & Working',
			note: 'Tested and working in both staging sandbox and live mode (live sending requires DNS domain verification).',
		},
		summary: 'Switch seamlessly between live transactional sending and safe Mailtrap Email Testing sandboxes with a single Inbox ID field.',
		constants: "define( 'CORE_SMTP_MAILTRAP_API_KEY', '...' );\ndefine( 'CORE_SMTP_MAILTRAP_SANDBOX_INBOX_ID', '123456' );",
	},
	{
		slug: 'scaleway',
		name: 'Scaleway TEM',
		vendor: 'Scaleway Cloud',
		category: 'api',
		icon: './assets/mailers/scaleway.webp',
		auth: 'Secret Key, Project ID & EU Region',
		regions: ['fr-par (Paris)', 'nl-ams (Amsterdam)', 'pl-waw (Warsaw)'],
		verifier: true,
		webhook: false,
		testing: {
			kind: 'gated',
			badge: 'Pay-As-You-Go Plan',
			note: 'Requires a pay-as-you-go Scaleway billing account to run live sending tests.',
		},
		summary: 'GDPR-native European transactional email engine with Scaleway v1alpha1 API status polling.',
		constants: "define( 'CORE_SMTP_SCALEWAY_SECRET_KEY', '...' );\ndefine( 'CORE_SMTP_SCALEWAY_PROJECT_ID', '...' );\ndefine( 'CORE_SMTP_SCALEWAY_REGION', 'fr-par' );",
	},
	{
		slug: 'smtp',
		name: 'Other SMTP',
		vendor: 'Any RFC SMTP Server',
		category: 'standard',
		icon: null,
		auth: 'Host, Port (587/465), TLS/SSL & Auth',
		regions: ['Custom Host'],
		verifier: false,
		webhook: false,
		testing: {
			kind: 'verified',
			badge: 'Tested & Working',
			note: 'Verified live with standard SMTP relay servers.',
		},
		summary: 'Universal SMTP relay for cPanel, Postal, Exchange, Proton Bridge, or Gmail App Passwords with Socket Preflight testing.',
		constants: "define( 'CORE_SMTP_HOST', 'smtp.example.com' );\ndefine( 'CORE_SMTP_PORT', 587 );\ndefine( 'CORE_SMTP_SSL', 'tls' );",
	},
	{
		slug: 'mail',
		name: 'Default PHP mail()',
		vendor: 'WordPress Native',
		category: 'standard',
		icon: null,
		auth: 'No Credentials Required',
		regions: ['Local Server'],
		verifier: false,
		webhook: false,
		testing: {
			kind: 'verified',
			badge: 'Tested & Working',
			note: 'Verified live with built-in server mail delivery.',
		},
		summary: 'Fallback native server transport with full Core SMTP logging, open/click tracking, rate limiting, and alert interception still active.',
		constants: "define( 'CORE_SMTP_MAILER', 'mail' );",
	},
];

export const SCREENSHOT_TOUR = [
	{
		id: 'dashboard',
		title: 'Customizable 12-Col Dashboard',
		tag: 'Workspace Overview',
		image: './assets/docs/dashboard.avif',
		summary: 'Drag-and-drop, resize, and persist 7 live widgets—delivery metrics, stacked bar charts, Current Domain DNS Health (MX/SPF/DKIM/DMARC), connections, and recent logs.',
		highlights: ['Pointer + keyboard widget reordering', 'Per-user saved layout', 'Live 15m cached DNS health card'],
	},
	{
		id: 'settings-mailer',
		title: '22 Mailers & One-Click Reset',
		tag: 'Settings → Primary Mailer',
		image: './assets/docs/settings-mailer.avif',
		summary: 'Configure any of 22 mailers with encrypted PHP Sodium credential storage, preflight credential verification before saving, and a clean Reset Mailer safeguard.',
		highlights: ['Sodium encrypted secrets at rest', 'Pre-save API / SMTP preflight probe', 'wp-config.php constant lock badges'],
	},
	{
		id: 'settings-routing',
		title: 'Smart Routing & Backup Failover',
		tag: 'Settings → Smart Routing',
		image: './assets/docs/settings-routing.avif',
		summary: 'Route transactional, receipt, or plugin-specific emails to secondary connections via OR-of-AND rule groups—plus automatic Backup Connection failover if Primary fails.',
		highlights: ['OR-of-AND rule builder across 8 fields', 'Automatic backup rescue & logging', 'Unlimited named additional connections'],
	},
	{
		id: 'email-log-drawer',
		title: 'Live Email Log & Inspection Drawer',
		tag: 'Email Log',
		image: './assets/docs/email-log-drawer.avif',
		summary: '5-second Live Auto-Sync updates Delivery Status, Opens, and Clicks automatically from providers & tracking—with CSP-sandboxed HTML preview, headers, and custom-recipient Resend.',
		highlights: ['Failed badge tooltips showing exact reason', 'Automatic provider open/click telemetry sync', 'Bulk Resend, EML export, and Sandbox preview'],
	},
	{
		id: 'print-view',
		title: 'Clean Print & Archive Sheet',
		tag: 'Email Log → Print View',
		image: './assets/docs/print-view.avif',
		summary: 'Dedicated standalone print-ready page stripping tracking pixels and unsafe scripts so receipts, WooCommerce orders, and compliance copies print without iframe clipping.',
		highlights: ['XSS & pixel sanitized output', '@media print clean page margins', 'Full headers & attachment metadata'],
	},
	{
		id: 'settings-logs',
		title: 'Tracking, Webhooks & Auto-Retention',
		tag: 'Settings → Logging & Webhooks',
		image: './assets/docs/settings-logs.avif',
		summary: 'Enable HMAC-SHA256 open/click tracking, copy site-unique webhook callback URLs across 12 providers, store deduplicated attachments, and auto-prune logs by age.',
		highlights: ['MD5 attachment deduplication', 'One-click webhook auto-registration', 'Staging Do Not Send safety mode'],
	},
	{
		id: 'settings-alerts',
		title: '7-Channel Instant Failure Alerts',
		tag: 'Settings → Alerts',
		image: './assets/docs/settings-alerts.avif',
		summary: 'Receive instant notifications on send errors or hard bounces via Direct Email, Slack, Discord, Microsoft Teams, SSRF-protected Webhook, Twilio SMS, or WhatsApp Cloud API.',
		highlights: ['5-minute alert dedup throttling', 'Built-in Test Alerts diagnostics', 'Connection fallback recursion guard'],
	},
	{
		id: 'reports',
		title: 'Delivery Analytics & Weekly Digest',
		tag: 'Reports',
		image: './assets/docs/reports.avif',
		summary: 'Inspect 7, 30, or 90-day delivered vs. failed trends, engagement rates, top WordPress initiator plugins, and a preview of Monday morning’s Weekly Summary email.',
		highlights: ['Source attribution by WP plugin/theme', 'Deliverability & engagement ratios', 'Configurable weekly admin digest'],
	},
	{
		id: 'tools-test-dns',
		title: 'Test Email & Local DNS Health Checker',
		tag: 'Tools → Test Email & DNS',
		image: './assets/docs/tools-test-dns.avif',
		summary: 'Send styled HTML or plain-text test emails with diagnostic headers and run live PHP dns_get_record() checks for MX, SPF, DKIM (with custom selector), and DMARC.',
		highlights: ['Rejects full URLs & suggests clean domain', 'Zero external DNS lookup services', 'Side-by-side CSV, XLSX & EML exports'],
	},
];

export const FEATURE_BLOCKS = [
	{
		title: 'Pure PHP Zero-Proxy Architecture',
		desc: 'Direct AWS SigV4 signing, direct Google/Microsoft/Zoho OAuth2, and direct provider APIs. Zero license phone-home or middleware.',
		badge: 'Independent',
		tone: 'violet',
	},
	{
		title: 'Smart Routing & Backup Rescue',
		desc: 'Assign marketing, store receipts, or form mail to dedicated connections with OR-of-AND rules plus automatic backup failover.',
		badge: 'Resilience',
		tone: 'emerald',
	},
	{
		title: 'Background Queue & Rate Limits',
		desc: 'Dispatch up to 50 queued emails/min via WP-Cron with exponential retry backoff (2m/10m/30m) and per-minute to per-month caps.',
		badge: 'Performance',
		tone: 'amber',
	},
	{
		title: 'CSV, Native XLSX & EML Exports',
		desc: 'Generate formula-safe spreadsheets, native OOXML Excel files, or zipped RFC 2822 EML archives with lowercase tamper-proof tokens.',
		badge: 'Compliance',
		tone: 'sky',
	},
	{
		title: '6 Importers + 36 Conflict Guards',
		desc: 'Migrate in one click from WP Mail SMTP, Easy WP SMTP, Post SMTP, FluentSMTP, Solid Mail, SMTP Mailer, and WP Mail Logging.',
		badge: 'Migration',
		tone: 'fuchsia',
	},
	{
		title: '26 Core WP Email Controls',
		desc: 'Silence noisy comment moderation, password reset, GDPR privacy, user registration, or auto-update notifications cleanly.',
		badge: 'Governance',
		tone: 'zinc',
	},
];

export const ALERT_CHANNELS = [
	{ name: 'Direct Email', desc: 'Send alerts via Primary or alternate connection with recursion guard' },
	{ name: 'Slack Webhook', desc: 'Formatted workspace failure & hard bounce notifications' },
	{ name: 'Discord Webhook', desc: 'Real-time embed alerts in developer/ops Discord channels' },
	{ name: 'Microsoft Teams', desc: 'Actionable Teams channel cards for failed deliveries' },
	{ name: 'Custom JSON Webhook', desc: 'SSRF-hardened webhook with IPv4/IPv6 private-range blocking' },
	{ name: 'Twilio SMS', desc: 'Instant SMS escalation when critical transactional mail fails' },
	{ name: 'WhatsApp Cloud API', desc: 'Direct Meta WhatsApp template notifications on outage' },
];

export const DEV_TABS = {
	constants: {
		label: 'wp-config.php Constants',
		code: `// Activate constant-locked credentials across deployments
define( 'CORE_SMTP_ON', true );
define( 'CORE_SMTP_MAILER', 'sparkpost' );
define( 'CORE_SMTP_MAIL_FROM', 'noreply@example.com' );
define( 'CORE_SMTP_MAIL_FROM_FORCE', true );

// Supports Bird Open Platform (bk_*) or SparkPost legacy keys
define( 'CORE_SMTP_SPARKPOST_API_KEY', 'bk_eu1_your_key' );
define( 'CORE_SMTP_SPARKPOST_REGION', 'EU' );

// Optional staging safety lock & async optimization
define( 'CORE_SMTP_DO_NOT_SEND', false );
define( 'CORE_SMTP_OPTIMIZED_EMAIL_SENDING_ENABLED', true );`,
	},
	wpcli: {
		label: 'WP-CLI Commands',
		code: `# Send an HTML or plain-text test email from CLI
wp core-smtp test --to=ops@example.com

# Inspect active decrypted connection configuration
wp core-smtp option get

# Inspect & process background email queue
wp core-smtp queue

# Query recent WordPress email log entries
wp core-smtp logs`,
	},
	rest: {
		label: 'REST API (core-smtp/v1)',
		code: `# Authenticated Admin SPA Routes (X-WP-Nonce + manage_options)
GET  /wp-json/core-smtp/v1/admin/bootstrap
GET  /wp-json/core-smtp/v1/admin/dashboard?days=30
POST /wp-json/core-smtp/v1/admin/settings
POST /wp-json/core-smtp/v1/admin/preflight
GET  /wp-json/core-smtp/v1/admin/logs?page=1&per_page=20
POST /wp-json/core-smtp/v1/admin/logs/{id}/recheck
POST /wp-json/core-smtp/v1/admin/tools/domain-check
POST /wp-json/core-smtp/v1/admin/tools/export

# Public Provider Webhooks & Signed HMAC Tracking
POST /wp-json/core-smtp/v1/webhooks/{mailer}?token=...
GET  /wp-json/core-smtp/v1/e/{hmac_signed_token}`,
	},
	abilities: {
		label: 'WP Abilities API',
		code: `// Registered under category 'core-smtp' for WordPress 6.9+ AI/Admin agents
core-smtp/get-debug-events   // Query SMTP & API failure events
core-smtp/list-email-logs    // Filter logs by status, search, date
core-smtp/get-email-log      // Inspect full email headers, body & tracking
core-smtp/get-email-stats    // Aggregate delivery, bounce & engagement KPIs`,
	},
};
