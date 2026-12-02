=== Core SMTP ===
Contributors: coresmtp
Tags: smtp, email, wp_mail, mailer, email log, email routing
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Independent, self-contained WordPress SMTP and transactional email suite with 19 mailers, smart routing, backup connections, logging, tracking, alerts, and reports.

== Description ==

Core SMTP delivers reliable WordPress emails via SMTP or REST APIs without paid activation keys, license gates, or third-party OAuth/telemetry proxy servers.

* 19 Mailers: Default PHP mail(), Other SMTP, SendLayer, SMTP.com, Brevo, Amazon SES (pure PHP SigV4), Gmail (direct OAuth2), Microsoft 365 / Outlook (direct OAuth2 + large upload sessions), Zoho Mail (7 regions), Mailgun, SendGrid, Postmark, SparkPost, MailerSend, Mailjet, Mandrill, Resend, Elastic Email, and SMTP2GO.
* Additional Connections, Backup Connection fallback, and Smart Routing with OR-of-AND conditional rules.
* Email Logging with MD5-deduplicated attachments, open/click tracking, CSV/XLSX/EML exports, and WP Mail Logging / settings importers.
* Async Email Queue, Optimized Email Sending, and sliding-window Rate Limiting.
* 26 granular WordPress Core Email Controls.
* Multi-channel Alerts (Direct Email, Slack, Discord, Microsoft Teams, SSRF-safe Custom Webhooks, Twilio SMS, WhatsApp Cloud API).
* Local DNS Domain Checker (MX, SPF, DKIM, DMARC), Multisite support, Site Health, WP-CLI (`wp core-smtp`), and WordPress Abilities API.
