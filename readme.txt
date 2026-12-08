=== Core SMTP ===
Contributors: coresmtp
Tags: smtp, wp mail smtp, transactional email, email log, email tracking
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 8.0
Stable tag: 5.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Transactional and SMTP email plugin with 22 mailers, smart routing, backup connections, bounce suppressions, interactive queue retries, logs, tracking, alerts, and reports.

== Description ==

**Core SMTP** makes WordPress email delivery fast, observable, and reliable—100% self-contained inside your site with zero external OAuth proxies or third-party license servers.

= Key Features =

* **22 Built-In Mailer Transports**: Default PHP mail(), Other SMTP (with Auto TLS & Gmail App Passwords), direct Google/Gmail OAuth2, Microsoft 365/Outlook OAuth2, Zoho Mail OAuth2 (7 data centers), Amazon SES (pure-PHP AWS SigV4 + inline Verified Identities manager), SendLayer, SMTP.com, Brevo, Mailgun, SendGrid, Postmark, SparkPost, MailerSend, Mailjet, Mandrill, Resend, Elastic Email, SMTP2GO, ZeptoMail, Mailtrap API, and Scaleway TEM.
* **Smart Routing & Backup Connections**: Route emails conditionally using OR-of-AND rule groups across 8 message attributes and 6 operators, and configure a secondary Backup Connection for automatic failover.
* **Bounce Suppression List**: Automatically add hard-bounced addresses from webhooks/verifiers to `{prefix}core_smtp_suppressions`, manage/unblock entries in Tools → Suppressions, and block non-test sends to suppressed inboxes before hurting domain reputation.
* **Interactive Queue Monitor & Exponential Retry Backoff**: Inspect queued items, send or cancel individual rows, and automatically reschedule transient 4xx/5xx/timeout errors with exponential backoff (`2m` / `10m` / `30m`).
* **Email Log, Custom Resend, Tracking & Print View**: Live 5-second Auto-Sync, 5 lifecycle filters, sandboxed HTML preview, Resend to custom recipient override, HMAC-SHA256 open/click tracking, MD5-deduplicated attachments, bulk resend, EML export, and standalone full-height Print View.
* **Token-Verified Webhooks & 1-Click Auto-Registration**: Real-time bounce/delivery reconciliation across 12 webhook providers (authenticated via Mailgun HMAC or site-unique tokens) plus 1-click API webhook registration for Mailgun, Brevo, Resend, and Postmark.
* **Multisite Switcher, Dark Mode, ESM Lazy Chunks & WordPress i18n**: Code-split React 19 views, Light/Dark mode toggle, Network Admin Subsite Inspector dropdown, and full `languages/core-smtp.pot` translation support.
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

= 5.2.0 =
* Added interactive API-accurate Mailer Setup Guides (`MailerSetupGuide` & `mailerSetupGuides.js`) across Settings → Primary Mailer / Connections, Setup Wizard Step 2, Documentation, and the Showcase SPA for all 22 transports.
* Fixed admin button contrast & Tailwind CSS v4 cascade conflicts (`ghost` bordered pills, dedicated `dangerOutline` variant for Reset Mailer / Remove), and redesigned Documentation chapter tabs into a single balanced 6-column row.
* Upgraded Showcase SPA: redesigned Hero with an interactive 3-mode dark glass stage and unified 5-KPI ribbon, moved the 7 Alert Channels and Release CTA into distinct full-width sections, upgraded Header & Footer colors, sorted Tested & Working mailers first, updated Amazon SES & Outlook card verification status, and fixed responsive spacing across mobile, tablet, and desktop.
* Added Node.js 24 GitHub Actions CI/CD workflows (`.github/workflows/release-plugin.yml` & `deploy-showcase.yml`) with automatic `core-smtp-5.2.0.zip` release packaging and GitHub Pages deployment.

= 5.1.0 =
* Added dual-mode SparkPost (Bird Email) support for modern `bk_*` / `bm_*` Open Platform API keys alongside legacy SparkPost keys.
* Expanded automatic delivery verification pollers from 12 to 14 (SendGrid & Scaleway), added progressive retries (`15s` / `60s` / `180s`), and wired live throttled auto-sync into Dashboard and Email Log views.
* Added idempotent provider open/click telemetry sync into Email Log Tracking (`DeliveryVerification` & 12 inbound `Webhooks` incl. SendGrid & Bird), plus hover tooltips on Tracking counts and `Failed` badges.
* Added one-click Reset Mailer confirmation action, authentic WebP/SVG mailer logos, and updated acquired brand labels (`SendGrid (Twilio)`, `SparkPost (Bird Email)`, etc.).
* Fixed Mailgun multipart headers, Mailjet disallowed headers, Zoho Mail OAuth2 authorization/account resolution, and Export Email Logs lowercase download token validation.
* Added standalone public GitHub Pages Showcase SPA (`showcase/` -> `docs/`).

= 5.0.0 =
* Full React 19 + Tailwind CSS v4 Admin SPA with Dashboard, Settings, Email Log, Reports, Tools, Setup Wizard, and Documentation Hub.
* Hardened webhook token/signature enforcement, PHP 8.4/8.5 compatibility, Multisite Network Admin full menu parity, Debug Retention UI selector, and gettext `.pot` translation template.
