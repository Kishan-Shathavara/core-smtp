=== Core SMTP ===
Contributors: coresmtp
Tags: smtp, wp mail smtp, transactional email, email log, email tracking
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 8.0
Stable tag: 5.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Independent WordPress SMTP and transactional email suite with 19 mailers, smart routing, backup connections, email logs, tracking, alerts, and reports.

== Description ==

**Core SMTP** makes WordPress email delivery fast, observable, and reliable—100% self-contained inside your site with zero external OAuth proxies or third-party license servers.

= Key Features =

* **19 Built-In Mailer Transports**: Default PHP mail(), Other SMTP (with Auto TLS & Gmail App Passwords), direct Google/Gmail OAuth2, Microsoft 365/Outlook OAuth2, Zoho Mail OAuth2 (7 data centers), Amazon SES (pure-PHP AWS SigV4 + inline Verified Identities manager), SendLayer, SMTP.com, Brevo, Mailgun, SendGrid, Postmark, SparkPost, MailerSend, Mailjet, Mandrill, Resend, Elastic Email, and SMTP2GO.
* **Smart Routing & Backup Connections**: Route emails conditionally using OR-of-AND rule groups across 8 message attributes and 6 operators, and configure a secondary Backup Connection for automatic failover.
* **Email Log, Tracking & Print View**: Live 5-second Auto-Sync, 5 lifecycle filters (Delivered, Sent, Awaiting Confirmation, Failed, Blocked), sandboxed HTML preview, HMAC-SHA256 open/click tracking, MD5-deduplicated attachment archival, bulk resend, EML export, and standalone full-height Print View.
* **Token-Verified Webhooks & 12 Delivery Poll Verifiers**: Real-time bounce/delivery reconciliation across 11 webhook providers (authenticated via HMAC signatures and site-unique webhook tokens) plus 12 automated API poll verifiers.
* **7 Failure & Hard-Bounce Alert Channels**: Direct Email, Slack, Discord, Microsoft Teams, Twilio SMS, WhatsApp Cloud API, and SSRF-protected Custom JSON Webhooks with 5-minute flood cooldown and live Test Alerts.
* **Queue, Rate Limiting & 26 Core Email Controls**: Async background queue, sliding-window rate caps (minute/hour/day/week/month), Staging "Do Not Send" mode, and 26 granular switches for WordPress system notifications.
* **Built-In Tools, Reports & User Guide**: Branded HTML/plain test emailer, pure-PHP MX/SPF/DKIM/DMARC DNS checker, CSV/XLSX/EML exports, 6 SMTP settings importers + WP Mail Logging importer, Debug Events, Queue Monitor, Reports, WP-CLI (`wp core-smtp`), WordPress Abilities API, and searchable Documentation tab with optimized AVIF screenshots.

== Installation ==

1. Upload `core-smtp.zip` in **Plugins → Add New Plugin → Upload Plugin**, or extract the `core-smtp` folder into `/wp-content/plugins/`.
2. Activate **Core SMTP** through the **Plugins** screen in WordPress.
3. Follow the one-time **Setup Wizard** or go to **Core SMTP → Settings** to configure your From Email and primary mailer.
4. Send a test email under **Core SMTP → Tools → Test Email & DNS**.

== Frequently Asked Questions ==

= Does Core SMTP intercept built-in WordPress emails cleanly? =
Yes. Core SMTP hooks WordPress `wp_mail()` and replaces global `$phpmailer` while respecting third-party `pre_wp_mail` short-circuits, logging every outgoing WordPress email accurately.

= Does Core SMTP require an external OAuth proxy server? =
No. Gmail, Microsoft 365 / Outlook, and Zoho Mail use your own OAuth2 Client ID & Secret directly between your WordPress site and Google/Microsoft/Zoho.

= Can I lock settings in wp-config.php? =
Yes. Define `CORE_SMTP_ON` as `true` alongside any `CORE_SMTP_*` constants listed under **Documentation → Advanced & CLI** in your WordPress admin dashboard.

== Changelog ==

= 5.0.0 =
* Full React 19 + Tailwind CSS v4 Admin SPA with Dashboard, Settings, Email Log, Reports, Tools, Setup Wizard, and Documentation Hub.
* Hardened webhook token/signature enforcement, PHP 8.4/8.5 compatibility, Multisite Network Admin full menu parity, Debug Retention UI selector, and gettext `.pot` translation template.
