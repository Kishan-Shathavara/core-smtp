# Core SMTP

**Independent, full-featured WordPress SMTP and transactional email suite** — engineered with PHP 8.0+, WordPress REST API (`core-smtp/v1`), React 19, and Tailwind CSS v4.

Core SMTP routes all WordPress `wp_mail()` traffic through reliable SMTP or transactional email APIs with **zero license keys, zero external OAuth/telemetry proxy servers, and zero third-party upsells**.

- **Version:** `5.0.0` (plus unreleased Dashboard & Diagnostics enhancements)
- **Requires WordPress:** `6.0+` (Multisite & WordPress Abilities API ready)
- **Requires PHP:** `8.0+` (tested on PHP `8.3`, `8.4`, `8.5`)
- **License:** [GPL-2.0-or-later](LICENSE)

---

## Key Features

### 19 Built-In Mailer Transports (Zero Proxies)
Every mailer communicates directly with its official API or SMTP endpoint — including pure-PHP AWS SigV4 signing and direct Google/Microsoft OAuth2 flows with no intermediary proxy servers.

| Category | Supported Mailers |
| --- | --- |
| **Standard & Custom** | Default PHP `mail()`, Other SMTP (TLS/SSL/StartTLS, AUTH) |
| **Cloud & Enterprise** | Amazon SES (pure PHP AWS SigV4), Google / Gmail (direct OAuth2), Microsoft 365 / Outlook (direct OAuth2 + chunked Graph uploads), Zoho Mail (7 regional endpoints) |
| **Transactional APIs** | SendLayer, SMTP.com, Brevo, Mailgun (US/EU), SendGrid, Postmark, SparkPost (US/EU), MailerSend, Mailjet, Mandrill, Resend, Elastic Email, SMTP2GO |

### Routing, Resilience & Queuing
- **Additional Connections:** Configure multiple named mailer connections alongside the Primary Connection and promote any connection with one click.
- **Backup Connection Failover:** Automatically retries failed Primary deliveries through a designated backup connection and logs/alerts accurately.
- **Conditional Smart Routing:** Route outgoing emails dynamically using OR-of-AND rule groups across `subject`, `to_email`, `from_email`, `from_name`, headers, `cc`, `bcc`, and initiator source (`==`, `!=`, contains, starts with, ends with, etc.).
- **Async Queue & Optimized Sending:** Offload outgoing emails cleanly via `{prefix}core_smtp_queue` cron workers to prevent slow page loads.
- **Sliding-Window Rate Limiting:** Enforce configurable per-minute, per-hour, per-day, per-week, and per-month quotas.

### Modern React 19 Admin Workspace
- **Responsive Vertical Sidebar:** Clean two-level navigation across **Dashboard**, **Settings**, **Email Logs**, **Reports**, **Tools**, and **Setup Wizard**, synchronized with WordPress submenu state and URL query parameters.
- **Draggable & Resizable Dashboard Widgets:** Customize the 12-column Dashboard grid (`Overview Metrics`, `Delivery Volume`, `Current Domain Status`, `Recent Email Activity`, `Connections`, `Queue Status`, `Top Email Sources`) via pointer drag-and-drop or keyboard arrows, resize width (`3`–`12` cols) and height (`180px`–`900px`), and persist per-user layouts in WordPress user meta + `localStorage` (with one-click **Reset Layout**).
- **Current Domain Status Dashboard Card:** Displays the active From Email or WordPress site domain DNS health (**MX**, **SPF**, **DKIM**, **DMARC**) with **`Pass` / `Issue`** badges, 15-minute transient caching, and a **Re-check DNS** action.
- **Fresh-Install-Only Setup Wizard:** Guides first-time configuration cleanly after a fresh installation (`core_smtp_wizard_completed`) and never reappears on updates or routine re-activations.
- **Inline Provider Logos & Skeleton Loaders:** Custom inline SVG marks for all 19 mailers plus Tailwind `animate-pulse` loading skeletons.

### Email Logs, Tracking, Exports & Reports
- **Full Email Logging:** Captures recipients, headers, attachments (with MD5 deduplication), delivery status, mailer used, error messages, and WordPress source/initiator attribution.
- **Sanitized Log Inspection:** View HTML emails inside a CSP-sandboxed preview iframe, resend failed emails, export single `.eml`/`.csv` messages, or re-verify delivery status.
- **Open & Click Engagement Tracking:** HMAC-SHA256 signed tracking pixels and wrapped links.
- **12 Delivery Verifiers & 11 Inbound Webhooks:** Real-time bounce, delivered, and complaint reconciliation with signature verification.
- **Data Exports & Importers:** Formula-safe **CSV**, native OOXML **XLSX**, and zipped RFC 2822 **EML** exports; built-in importers for WP Mail Logging logs and third-party SMTP settings.
- **Weekly Summary Reports & Dashboard Widget:** Scheduled weekly digest emails plus WordPress Dashboard summary widget.

### Diagnostics, Alerts & Email Controls
- **Local DNS Domain Checker:** Direct PHP `dns_get_record()` inspection for **MX**, **SPF**, **DKIM**, and **DMARC** with strict URL/domain validation (rejects `https://` URLs cleanly and offers a one-click **`Use "<domain>"`** fix).
- **7-Channel Failure & Bounce Alerts:** Direct Email (with connection selector, recursion guard, and fallback), Slack, Discord, Microsoft Teams, SSRF-protected Custom JSON Webhooks, Twilio SMS, and WhatsApp Cloud API — with 5-minute deduplication throttling and live **Test Alerts** diagnostics.
- **26 Core Email Controls:** Granular toggles to suppress WordPress core notification emails (comments, password resets, admin email changes, personal data requests, auto-updates, new users).
- **Debug Events & Queue Monitor:** Live error event log and pending queue inspector.

---

## Security & Configuration Architecture

- **Encrypted Credentials:** Sensitive API keys, SMTP passwords, and webhook tokens are encrypted at rest with PHP Sodium (`sodium_crypto_secretbox`) and returned masked (`********`) to the admin SPA.
- **`wp-config.php` Constants (`CORE_SMTP_ON`):** Lock mail host, credentials, sender identity, or SSL settings via PHP constants with locked UI indicators.
- **Strict WordPress Hardening:** `ABSPATH` guards across all PHP files, nonce and capability checks (`manage_options`), URL sanitization (`esc_url_raw`), SSRF protection on custom/alert webhooks, and scoped Tailwind CSS (`#core-smtp-root`) to avoid bleeding into WP Admin styles.
- **Clean Uninstall:** [`uninstall.php`](uninstall.php) removes plugin tables, options, transients, and scheduled hooks cleanly when deleted.

---

## Integrations (REST API, WP-CLI & Abilities API)

### REST API (`core-smtp/v1`)
Admin workspace endpoints (authenticated with WordPress nonces and capability checks) plus inbound provider webhooks and HMAC tracking endpoints. Key admin routes include:
- `/admin/bootstrap`, `/admin/dashboard`, `/admin/dashboard/layout`
- `/admin/settings`, `/admin/preflight`, `/admin/connections`, `/admin/oauth/{provider}/disconnect`, `/admin/amazonses/identities`
- `/admin/logs`, `/admin/logs/{id}`, `/admin/logs/{id}/resend`, `/admin/logs/{id}/recheck`, `/admin/logs/bulk`
- `/admin/reports`, `/admin/tools/test-email`, `/admin/tools/domain-check`, `/admin/tools/export`, `/admin/tools/import-settings`, `/admin/tools/import-logs`, `/admin/tools/debug-events`, `/admin/tools/queue`, `/admin/tools/test-alerts`
- `/admin/wizard/complete`, `/admin/wizard/dismiss`

### WP-CLI (`wp core-smtp`)
Registered via [`src/WPCLI/Bootstrap.php`](src/WPCLI/Bootstrap.php):
```bash
wp core-smtp test --to=user@example.com
wp core-smtp option get
wp core-smtp queue
wp core-smtp logs
```

### WordPress Abilities API
Registered via [`src/Abilities/AbilityRegistrar.php`](src/Abilities/AbilityRegistrar.php) under category `core-smtp`:
- `core-smtp/get-debug-events`
- `core-smtp/list-email-logs`
- `core-smtp/get-email-log`
- `core-smtp/get-email-stats`

---

## Installation

### WordPress Plugin Installation
1. Clone or copy this repository into `wp-content/plugins/core-smtp/` (prebuilt `assets/build/admin.js` and `assets/build/admin.css` are included).
2. Activate **Core SMTP** from **Plugins → Installed Plugins** in WordPress Admin (or Network Admin on Multisite).
3. Complete the one-time **Setup Wizard** or configure your mailer under **Core SMTP → Settings**.

### Development Build Setup
Requires **Node.js 18+** and **PHP 8.0+**:
```bash
npm install
npm run build
```
Individual asset scripts:
- `npm run build:css` — Compiles & minifies scoped Tailwind CSS v4 (`assets/src/styles.css` → `assets/build/admin.css`)
- `npm run build:js` — Bundles & minifies React 19 JSX (`assets/src/index.jsx` → `assets/build/admin.js`)

---

## Automated Testing & Verification

Run all verification suites from the plugin root:

```bash
# Frontend bundle, REST client & React 19 SSR smoke tests
npm test

# Standalone PHP unit & integration suite (Mailers, Crypto, Routing, Backup, Queue, Alerts, DNS, REST)
php tests/run-tests.php

# WordPress Coding Standards, security & independence audit across all PHP files
php tests/wpcs-audit.php
```

---

## Project Structure

```text
core-smtp/
├── core-smtp.php              # Plugin entry point, constants & lifecycle hooks
├── uninstall.php              # Clean uninstall handler
├── assets/
│   ├── src/                   # React 19 SPA views, components & Tailwind v4 entry CSS
│   └── build/                 # Production minified admin.js & admin.css bundles
├── src/
│   ├── Abilities/             # WordPress Abilities API registrations
│   ├── Admin/                 # Menu, REST controller, Setup Wizard, DomainChecker, Logs UI
│   ├── Alerts/                # 7-channel failure/bounce alert dispatcher
│   ├── Compatibility/         # Site Health & compatibility helpers
│   ├── Connections/           # Primary, Additional, Backup & Smart Routing
│   ├── Control/               # 26 WordPress core notification toggles
│   ├── DebugEvents/           # Error & diagnostic event logger
│   ├── Helpers/               # Sodium Crypto, SSRF URL validator & WP helpers
│   ├── Logs/                  # Logs, Attachments, Tracking, Exporters & Importers
│   ├── Multisite/             # Network-wide settings support
│   ├── Providers/             # 19 Mailers, Preflight, Verifiers & Signed Webhooks
│   ├── Queue/                 # Async queue & sliding-window rate limiting
│   ├── Reports/               # Metrics aggregation & weekly summary digests
│   └── WPCLI/                 # `wp core-smtp` CLI subcommands
├── templates/                 # Email templates (weekly report digest)
├── tests/                     # PHP suite, React SSR/frontend tests & WPCS audit
├── .planning/                 # GSD specs, roadmap, phase plans, UI reviews & UAT logs
├── CHANGELOG.md               # GSD milestone & phase changelog
├── LICENSE                    # GNU General Public License v2.0 (GPL-2.0-or-later)
└── README.md
```

---

## License

Core SMTP is licensed under the **GNU General Public License v2.0 or later** (`GPL-2.0-or-later`). See [`LICENSE`](LICENSE) for the full text.
