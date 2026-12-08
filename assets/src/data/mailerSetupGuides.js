/**
 * Shared credential setup & integration guide data for all 22 Core SMTP transports.
 * Accurately documents the exact REST API / parent platform API and auth headers used by PHP mailers.
 * Used by both the WordPress Admin SPA (Settings, Wizard, Docs) and the Showcase SPA (docs/).
 */
export const MAILER_SETUP_GUIDES = {
	sendlayer: {
		badge: 'API Key',
		api: 'SendLayer REST API v1 (console.sendlayer.com/api/v1/email · Bearer Auth)',
		summary: 'Create a SendLayer v1 API key after authorizing your sending domain.',
		steps: [
			'Sign in to your SendLayer dashboard and authorize your sending domain via DNS records.',
			'Open Settings -> API Keys and copy the generated API key.',
			'Paste it into API Key, use a From Email on that authorized domain, and click Save Settings.',
		],
		links: [
			{ label: 'SendLayer Dashboard', url: 'https://app.sendlayer.com/' },
			{ label: 'SendLayer Docs', url: 'https://sendlayer.com/docs/' },
		],
	},
	smtpcom: {
		badge: 'API Key & Channel',
		api: 'SMTP.com v4 Messages API (api.smtp.com/v4/messages · Bearer Auth)',
		summary: 'Generate an SMTP.com v4 API key and enter your approved Sender Name / Channel.',
		steps: [
			'Log in to My SMTP.com and go to Account -> API Settings to create or copy your API Key.',
			'Open Account -> My Senders to note your exact approved Sender Name (channel).',
			'Paste both into API Key and Sender Name / Channel, verify domain SPF/DKIM, and save.',
		],
		links: [
			{ label: 'SMTP.com Portal', url: 'https://my.smtp.com/' },
			{ label: 'SMTP.com Support', url: 'https://www.smtp.com/support/' },
		],
	},
	brevo: {
		badge: 'API Key v3 (xkeysib-)',
		api: 'Brevo (formerly Sendinblue) Transactional Email v3 API (api.brevo.com/v3/smtp/email · api-key header)',
		summary: 'Create a Brevo v3 REST API key (xkeysib-*) — not an SMTP relay key (xsmtpsib-*).',
		steps: [
			'Open Brevo -> SMTP & API -> API Keys (not the SMTP tab) and click Generate a new API key.',
			'Copy the v3 key (starts with xkeysib-) and paste it into API Key.',
			'Verify your sending domain under Senders, Domains & Dedicated IPs so emails pass SPF/DKIM/DMARC.',
		],
		tip: 'Core SMTP connects over Brevo v3 REST API (HTTPS), so an SMTP password key (xsmtpsib-) will be rejected.',
		links: [
			{ label: 'Brevo API Keys', url: 'https://app.brevo.com/settings/keys/api' },
			{ label: 'Sending Domains', url: 'https://app.brevo.com/senders/domain' },
		],
	},
	amazonses: {
		badge: 'AWS IAM + SigV4',
		api: 'Amazon SES v2 Outbound Email API (email.{region}.amazonaws.com/v2/email/outbound-emails · AWS SigV4)',
		summary: 'Create an AWS IAM Access Key with SES v2 permissions and verify your sender identity.',
		steps: [
			'In AWS IAM, create a user with AmazonSESFullAccess (or ses:SendEmail, ses:SendRawEmail, and ses:ListEmailIdentities).',
			'Go to Security credentials -> Access keys -> Create access key and copy Access Key ID and Secret Access Key.',
			'Choose the same AWS Region here, and verify your From Email or Domain under SES Verified Identities.',
		],
		tip: 'New AWS SES accounts start in Sandbox mode and only send to verified recipients until AWS approves Production access.',
		links: [
			{ label: 'AWS IAM Console', url: 'https://console.aws.amazon.com/iam/' },
			{ label: 'Amazon SES Console', url: 'https://console.aws.amazon.com/ses/' },
		],
	},
	gmail: {
		badge: 'Google OAuth 2.0',
		api: 'Google Gmail REST API v1 (gmail.googleapis.com/gmail/v1/users/me/messages/send · OAuth2 Bearer)',
		summary: 'Create a Web Application OAuth client in Google Cloud with Gmail API enabled.',
		steps: [
			'Open Google Cloud Console, enable the Gmail API, and set up the OAuth consent screen (add your mailbox under Test users if in Testing status).',
			'Go to Credentials -> Create Credentials -> OAuth client ID -> Web application.',
			"Copy Core SMTP's Authorized Redirect URI into Google Cloud's Authorized redirect URIs, then create the client.",
			'Paste Client ID & Client Secret into Core SMTP, save settings, and click Authorize Gmail.',
		],
		tip: 'Google blocks .test / .local redirect URIs. On local dev sites, choose Other SMTP (smtp.gmail.com:587) with a Google App Password instead.',
		links: [
			{ label: 'Google Cloud Credentials', url: 'https://console.cloud.google.com/apis/credentials' },
			{ label: 'Google App Passwords', url: 'https://myaccount.google.com/apppasswords' },
		],
	},
	outlook: {
		badge: 'Microsoft Graph OAuth 2.0',
		api: 'Microsoft Graph REST API v1.0 (graph.microsoft.com/v1.0/me/sendMail · Microsoft Entra ID OAuth2)',
		summary: 'Register an app in Microsoft Entra ID (formerly Azure AD) with Microsoft Graph Mail.Send permissions.',
		steps: [
			'Open Microsoft Entra App Registrations (portal.azure.com) -> New registration.',
			"Under Redirect URI, select Web and paste Core SMTP's Authorized Redirect URI.",
			'Copy Application (Client) ID from Overview, then open Certificates & secrets -> New client secret and copy the secret Value (not Secret ID).',
			'Under API permissions, confirm Microsoft Graph delegated permissions include Mail.Send, Mail.ReadWrite, User.Read, and offline_access — then save in Core SMTP and click Authorize.',
		],
		tip: 'This uses Microsoft Graph REST API (not Exchange Basic SMTP). Supports large attachments via Graph Upload Sessions on Microsoft 365 Work/School mailboxes.',
		links: [
			{ label: 'Entra App Registrations', url: 'https://portal.azure.com/#view/Microsoft_AAD_RegisteredApps/ApplicationsListBlade' },
			{ label: 'Entra App Docs', url: 'https://learn.microsoft.com/en-us/entra/identity-platform/quickstart-register-app' },
		],
	},
	zoho: {
		badge: 'Zoho Mail OAuth 2.0',
		api: 'Zoho Mail REST API (mail.zoho.{region}/api/accounts/{id}/messages · Zoho-oauthtoken)',
		summary: 'Create a Server-based Application in the Zoho API Console matching your Zoho Data Center.',
		steps: [
			'Pick your Zoho Region / Domain first (.com, .eu, .in, .com.au, .jp, .com.cn, or Canada zohocloud.ca), then open that region’s Zoho API Console.',
			"Choose Server-based Applications, add Core SMTP's Authorized Redirect URI, and create the client.",
			'Paste Client ID and Client Secret into Core SMTP (requests scopes ZohoMail.messages.CREATE & ZohoMail.accounts.READ), save, and click Authorize Zoho Mail.',
		],
		tip: 'If you have a dedicated Zoho ZeptoMail transactional account (Send Mail Token / Zoho-enczapikey), select the ZeptoMail mailer instead of Zoho Mail.',
		links: [
			{ label: 'Zoho API Console', url: 'https://api-console.zoho.com/' },
			{ label: 'Zoho Mail API Docs', url: 'https://www.zoho.com/mail/help/api/' },
		],
	},
	mailgun: {
		badge: 'Sinch Mailgun Key',
		api: 'Sinch Mailgun Messages API v3 (api.mailgun.net/v3 or api.eu.mailgun.net/v3 · Basic Auth)',
		summary: 'Copy your Mailgun Private API Key (Sinch) and match your verified domain and US/EU region.',
		steps: [
			'Open Mailgun (by Sinch) -> Account -> API Security and copy or create a Private API Key (not your Public Validation Key or SMTP password).',
			'Go to Send -> Sending -> Domains to verify your sending domain DNS records.',
			'Enter Private API Key and exact Domain Name, pick US or EU matching your Mailgun domain region, and save.',
		],
		tip: 'Webhook Signing Key is optional and only needed when verifying inbound Mailgun tracking webhooks.',
		links: [
			{ label: 'Mailgun API Security', url: 'https://app.mailgun.com/settings/api_security' },
			{ label: 'Mailgun Domains', url: 'https://app.mailgun.com/mg/sending/domains' },
		],
	},
	sendgrid: {
		badge: 'Twilio SendGrid Key',
		api: 'Twilio SendGrid Mail Send v3 API (api.sendgrid.com/v3/mail/send · Bearer Auth)',
		summary: 'Create a SendGrid v3 API key (SG.*) with Mail Send permissions and verify your sender.',
		steps: [
			'Open Twilio SendGrid -> Settings -> API Keys and click Create API Key.',
			'Choose Restricted Access with Mail Send enabled (or Full Access) and copy the key (starts with SG.).',
			'Verify your From Email or Domain under Settings -> Sender Authentication, then paste the key into API Key.',
		],
		links: [
			{ label: 'SendGrid API Keys', url: 'https://app.sendgrid.com/settings/api_keys' },
			{ label: 'Sender Authentication', url: 'https://app.sendgrid.com/settings/sender_auth' },
		],
	},
	postmark: {
		badge: 'Server API Token',
		api: 'ActiveCampaign Postmark API (api.postmarkapp.com/email · X-Postmark-Server-Token)',
		summary: 'Copy your Server API Token from the Postmark (ActiveCampaign) Server you want to send through.',
		steps: [
			'Open Postmark -> Servers, select your server (or create one), and open its API Tokens tab.',
			'Copy the Server API Token (NOT your Account API Token) and paste it into Server API Token.',
			'Leave Message Stream ID as outbound unless sending via a custom stream, and verify your domain under Sender Signatures.',
		],
		links: [
			{ label: 'Postmark Servers', url: 'https://account.postmarkapp.com/servers' },
			{ label: 'Sender Signatures', url: 'https://account.postmarkapp.com/signature_domains' },
		],
	},
	sparkpost: {
		badge: 'Bird or SparkPost Key',
		api: 'Dual API: Bird Open Platform API ({region}.platform.bird.com/v1/email/messages · Bearer) OR Legacy SparkPost v1 (api.sparkpost.com/api/v1/transmissions)',
		summary: 'Auto-switches between Bird Email Platform API (for bk_* / bm_* keys) and legacy SparkPost v1 API.',
		steps: [
			'Using Bird Platform (recommended — SparkPost is now Bird): open Bird -> Organization Settings -> Access Keys, create a key (bk_eu1_* / bk_us1_* / bm_*) with Email sending permissions, and paste it into API Key — Core SMTP automatically routes to Bird API with Bearer auth.',
			'Using Legacy SparkPost: open Account -> API Keys -> Create API Key with Transmissions: Read/Write and choose US or EU matching your account.',
			'Verify your From Email domain under Sending Domains in Bird or SparkPost before sending.',
		],
		tip: 'Keys starting with bk_ or bm_ encode the Bird region (e.g., bk_eu1_ -> eu1.platform.bird.com) and switch payload format automatically.',
		links: [
			{ label: 'Bird Platform', url: 'https://app.bird.com/' },
			{ label: 'SparkPost Keys (US)', url: 'https://app.sparkpost.com/account/api-keys' },
		],
	},
	mailersend: {
		badge: 'API Token',
		api: 'MailerSend (MailerLite) REST API v1 (api.mailersend.com/v1/email · Bearer Auth)',
		summary: 'Generate an API Token inside your verified MailerSend (MailerLite / Vercom) domain.',
		steps: [
			'In MailerSend, open Domains, verify your domain DNS records, and click Manage.',
			'Open API Tokens (or Integrations -> API tokens) and create a token with Email Sending / Full Access permission.',
			'Paste the token into API Token; keep Pro Plan disabled unless your MailerSend plan supports custom headers.',
		],
		links: [
			{ label: 'MailerSend Domains', url: 'https://app.mailersend.com/domains' },
			{ label: 'MailerSend Help', url: 'https://www.mailersend.com/help' },
		],
	},
	mailjet: {
		badge: 'API Key & Secret',
		api: 'Sinch Mailjet Send API v3.1 (api.mailjet.com/v3.1/send · HTTP Basic Auth)',
		summary: 'Copy both the primary API Key and Secret Key from Sinch Mailjet.',
		steps: [
			'Log in to Mailjet and open Account Settings -> API Key Management (Master or Sub-account keys).',
			'Copy both your API Key and Secret Key — Core SMTP combines them via HTTP Basic auth for v3.1 Send API.',
			'Paste both fields and verify your From Email or Domain under Sender Domains & Addresses.',
		],
		links: [
			{ label: 'Mailjet API Keys', url: 'https://app.mailjet.com/account/apikeys' },
			{ label: 'Mailjet Senders', url: 'https://app.mailjet.com/account/sender' },
		],
	},
	mandrill: {
		badge: 'Mailchimp Transactional Key',
		api: 'Mailchimp Transactional (Mandrill) API v1.0 (mandrillapp.com/api/1.0/messages/send · JSON key)',
		summary: 'Use a Mandrill / Mailchimp Transactional API Key — NOT a regular Mailchimp Marketing API key.',
		steps: [
			'Open Mailchimp -> Automations / Transactional Email (or log in directly to mandrillapp.com) and go to Settings.',
			'Click + New API Key in Mandrill and copy the Transactional API key.',
			'Verify your SPF & DKIM DNS records under Sending Domains in Mandrill before testing.',
		],
		tip: 'Standard Mailchimp Marketing keys (ending in -us1, -us2, etc.) do NOT work; Mandrill requires a Mailchimp Transactional Email key.',
		links: [
			{ label: 'Mandrill Settings', url: 'https://mandrillapp.com/settings' },
			{ label: 'Mailchimp Transactional Docs', url: 'https://mailchimp.com/developer/transactional/docs/' },
		],
	},
	resend: {
		badge: 'API Key (re_*)',
		api: 'Resend Emails REST API (api.resend.com/emails · Bearer Auth)',
		summary: 'Create a Resend API key (re_*) with Sending access for your verified domain.',
		steps: [
			'Open Resend -> API Keys and click Create API Key with Sending access.',
			'Copy the key (starts with re_) and paste it into API Key.',
			'Add and verify your custom sending domain under Resend -> Domains (public addresses like @gmail.com cannot send via Resend).',
		],
		links: [
			{ label: 'Resend API Keys', url: 'https://resend.com/api-keys' },
			{ label: 'Resend Domains', url: 'https://resend.com/domains' },
		],
	},
	elasticemail: {
		badge: 'API Key (v4)',
		api: 'Elastic Email Transactional API v4 (api.elasticemail.com/v4/emails/transactional · X-ElasticEmail-ApiKey)',
		summary: 'Generate an Elastic Email v4 API key with Email API / Send permissions.',
		steps: [
			'Open Elastic Email -> Settings -> Manage API Keys -> Create.',
			'Enable Email API / Transactional Send permissions and copy the API key.',
			'Paste it into API Key and verify your sender domain under Settings -> Domains.',
		],
		links: [
			{ label: 'Elastic Email API Keys', url: 'https://app.elasticemail.com/marketing/settings/new/manage-api' },
			{ label: 'Developer Docs', url: 'https://elasticemail.com/developers' },
		],
	},
	smtp2go: {
		badge: 'API Key (api-*)',
		api: 'SMTP2GO REST API v3 (api.smtp2go.com/v3/email/send · X-Smtp2go-Api-Key)',
		summary: 'Create an SMTP2GO REST API key with /email/send permission enabled.',
		steps: [
			'Open SMTP2GO -> Sending -> API Keys -> Add API Key.',
			'Enable Emails (/email/send) permission and copy the key (starts with api-).',
			'Verify your From Email or domain under Sending -> Verified Senders, then paste the key into API Key.',
		],
		links: [
			{ label: 'SMTP2GO API Keys', url: 'https://app.smtp2go.com/settings/apikeys/' },
			{ label: 'Verified Senders', url: 'https://app.smtp2go.com/settings/verified_senders/' },
		],
	},
	zeptomail: {
		badge: 'Zoho Send Mail Token',
		api: 'Zoho ZeptoMail REST API v1.1 (api.zeptomail.{region}/v1.1/email · Zoho-enczapikey Auth)',
		summary: 'Uses Zoho ZeptoMail API — copy the Mail Agent Send Mail Token, NOT a Zoho Mail OAuth client.',
		steps: [
			'Open ZeptoMail (Zoho) -> Mail Agents -> pick your Mail Agent -> Setup Info (SMTP / API tab).',
			'Copy the Send Mail Token (Zoho-enczapikey ... — do not paste a Zoho OAuth Client Secret here).',
			'Select the exact Data Center Region matching your ZeptoMail URL (.com, .eu, .in, .com.au, .jp, .ca, .com.cn) and verify your domain.',
		],
		tip: 'ZeptoMail is separate from regular Zoho Mail OAuth and uses Zoho-enczapikey token authentication.',
		links: [
			{ label: 'ZeptoMail Console', url: 'https://zeptomail.zoho.com/' },
			{ label: 'ZeptoMail Docs', url: 'https://www.zoho.com/zeptomail/help/' },
		],
	},
	mailtrap: {
		badge: 'Sending or Sandbox Token',
		api: 'Dual API: Mailtrap Sending API (send.api.mailtrap.io/api/send) OR Testing Sandbox API (sandbox.api.mailtrap.io/api/send/{inbox_id} · Bearer)',
		summary: 'Uses the Email Sending API by default, or switches to Sandbox Testing API if Inbox ID is set.',
		steps: [
			'Open Mailtrap -> Sending Domains (for live delivery) or Email Testing -> Inboxes (for safe test trapping).',
			'Go to Settings -> API Tokens and create an API Token with Admin/Sending permission for that domain or inbox.',
			'Leave Sandbox Inbox ID empty for real live delivery, OR paste a numeric Sandbox Inbox ID to send via Mailtrap Testing API instead.',
		],
		links: [
			{ label: 'Sending Domains', url: 'https://mailtrap.io/sending/domains' },
			{ label: 'Sandbox Inboxes', url: 'https://mailtrap.io/inboxes' },
		],
	},
	scaleway: {
		badge: 'IAM Secret & Project ID',
		api: 'Scaleway Transactional Email v1alpha1 API (api.scaleway.com/transactional-email/v1alpha1/regions/{region}/emails · X-Auth-Token)',
		summary: 'Create a Scaleway IAM API Secret Key and pair it with your Project ID and EU region.',
		steps: [
			'Open Scaleway Console -> Transactional Email -> Domains and verify your domain DNS records.',
			'Open IAM & API Keys -> API Keys -> Generate API key with TransactionalEmailFullAccess on your project.',
			'Paste the IAM Secret Key and your Project ID (from Project Settings), and pick your matching Scaleway Region (fr-par, nl-ams, or pl-waw).',
		],
		links: [
			{ label: 'Scaleway TEM', url: 'https://console.scaleway.com/transactional-email/domains' },
			{ label: 'Scaleway API Keys', url: 'https://console.scaleway.com/iam/api-keys' },
		],
	},
	smtp: {
		badge: 'Direct SMTP Relay',
		api: 'Standard SMTP / SMTPS via PHPMailer (Ports 587 STARTTLS, 465 SSL/TLS, or 25)',
		summary: 'Connect directly over SMTP — works with cPanel hosts, Gmail/Outlook App Passwords, or SMTP relays.',
		steps: [
			'Enter your mail server SMTP Host and Port (port 587 with TLS + Auto TLS ON, or port 465 with SSL).',
			'Turn Authentication ON and enter your full email address or SMTP username.',
			'For Gmail, Microsoft, Yahoo, or iCloud accounts with 2FA, generate a 16-character App Password instead of your account login password.',
		],
		links: [
			{ label: 'Google App Passwords', url: 'https://myaccount.google.com/apppasswords' },
			{ label: 'Microsoft Security', url: 'https://account.live.com/proofs/Manage/additional' },
		],
	},
	mail: {
		badge: 'Server Native',
		api: 'Local Server PHP mail() / sendmail (no external API or token)',
		summary: "Uses your web server's built-in PHP mail() function without external credentials.",
		steps: [
			'Relies on local server sendmail / Postfix configuration and lacks provider API delivery verification.',
			'For reliable inbox delivery, switch to one of the 20 REST/OAuth mailers or Other SMTP above.',
		],
		links: [],
	},
};
