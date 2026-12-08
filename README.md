# Core SMTP

**Independent, full-featured WordPress SMTP and transactional email suite** — engineered with PHP 8.0+, WordPress REST API (`core-smtp/v1`), React 19, and Tailwind CSS v4.

Core SMTP routes all WordPress `wp_mail()` traffic through reliable SMTP or transactional email APIs with **zero license keys, zero external OAuth/telemetry proxy servers, and zero third-party upsells**.

- **Version:** `5.0.0` (plus unreleased Post-v5.0 Delivery Telemetry, Provider & GitHub Showcase SPA enhancements)
- **Requires WordPress:** `6.0+` (Multisite & WordPress Abilities API ready)
- **Requires PHP:** `8.0+` (tested across PHP `8.3`, `8.4`, and `8.5`)
- **License:** [GPL-2.0-or-later](LICENSE)
- **Live Showcase SPA:** [View Showcase & Docs](https://kishan-shathavara.github.io/core-smtp/) · [Source (`showcase/`)](showcase/) · [Built GitHub Pages (`docs/`)](docs/index.html)

---

## Key Features

### 22 Built-In Mailer Transports (Zero Proxies)
Every mailer communicates directly with its official API or SMTP endpoint — including pure-PHP AWS SigV4 signing, automatic **Bird Open Platform (`bk_*` / `bm_*`)** detection for SparkPost (Bird Email), and direct Google/Microsoft/Zoho OAuth2 flows with no intermediary proxy servers. Custom WebP/SVG brand logos and one-click **Reset Mailer** credential wipe are built in.

| Category | Supported Mailers |
| --- | --- |
| **Standard & Custom** | Default PHP `mail()`, Other SMTP (TLS/SSL/StartTLS, AUTH) |
| **Cloud & Enterprise** | Amazon SES (pure PHP AWS SigV4), Google Workspace / Gmail (direct OAuth2), Microsoft 365 / Outlook (direct OAuth2 + chunked Graph uploads), Zoho Mail (7 regional endpoints) |
| **Transactional APIs** | SendLayer, SMTP.com, Brevo, Mailgun (Sinch US/EU), SendGrid (Twilio), Postmark (ActiveCampaign), SparkPost (Bird Email US/EU & `bk_*`/`bm_*`), MailerSend (MailerLite), Mailjet (Sinch), Mandrill (Mailchimp), Resend, Elastic Email, SMTP2GO, ZeptoMail (Zoho), Mailtrap (Production & Sandbox), Scaleway TEM |

### Routing, Resilience & Queuing
- **Additional Connections:** Configure multiple named mailer connections alongside the Primary Connection and promote any connection with one click.
- **Backup Connection Failover:** Automatically retries failed Primary deliveries through a designated backup connection and logs/alerts accurately.
- **Conditional Smart Routing:** Route outgoing emails dynamically using OR-of-AND rule groups across `subject`, `to_email`, `from_email`, `from_name`, headers, `cc`, `bcc`, and initiator source (`==`, `!=`, contains, starts with, ends with, etc.).
- **Async Queue & Optimized Sending:** Offload outgoing emails cleanly via `{prefix}core_smtp_queue` cron workers to prevent slow page loads.
- **Sliding-Window Rate Limiting:** Enforce configurable per-minute, per-hour, per-day, per-week, and per-month quotas.

### Modern React 19 Admin Workspace
- **Responsive Vertical Sidebar & Dark Mode:** Clean two-level navigation across **Dashboard**, **Settings**, **Email Log**, **Reports**, **Tools**, and **Documentation**, synchronized with WordPress submenu state, ESM `React.lazy()` chunks, and a Light/Dark theme toggle.
- **Draggable & Resizable Dashboard Widgets:** Customize the 12-column Dashboard grid (`Overview Metrics`, `Delivery Volume`, `Current Domain Status`, `Recent Email Activity`, `Connections`, `Queue Status`, `Top Email Sources`) via pointer drag-and-drop or keyboard arrows, resize width (`3`–`12` cols) and height (`180px`–`900px`), and persist per-user layouts in WordPress user meta + `localStorage` (with one-click **Reset Layout**).
- **Current Domain Status Dashboard Card:** Displays the active From Email or WordPress site domain DNS health (**MX**, **SPF**, **DKIM**, **DMARC**) with **`Pass` / `Issue`** badges, 15-minute transient caching, and a **Re-check DNS** action.
- **Fresh-Install-Only Setup Wizard:** Guides first-time configuration cleanly after a fresh installation (`core_smtp_wizard_completed`) and never reappears on updates or routine re-activations.
- **Authentic Provider Logos, Built-In Docs & Public Showcase SPA:** Crisp WebP/SVG logos for all 22 mailers, Tailwind `animate-pulse` skeleton loaders, an integrated 6-section **Documentation Hub** (`assets/images/docs/*.avif`), and a standalone GitHub Pages Showcase SPA (`showcase/` → `docs/`).

### Email Logs, Tracking, Exports & Reports
- **Full Email Logging & Failure Tooltips:** Captures recipients, headers, attachments (with MD5 deduplication), delivery status, mailer used, error messages (shown directly on **`Failed`** badge hover tooltips), and WordPress source/initiator attribution.
- **Sanitized Log Inspection, Custom Resend & Print View:** View HTML emails inside a CSP-sandboxed preview iframe, open a clean standalone Print sheet, resend failed emails (including **Resend to...** custom recipient override), or export single `.eml`/`.csv` messages.
- **Open & Click Engagement Tracking + Provider Sync:** HMAC-SHA256 signed tracking pixels and wrapped links with hover tooltips (`Opened` / `Clicked` counts in Tracking), plus idempotent syncing of provider-reported opens/clicks even when third-party clients (such as Thunderbird) block tracking pixels.
- **14 Delivery Verifiers & 12 Inbound Webhooks:** Fast automatic delivery polling (`15s` → `60s` → `180s` + throttled live Email Log auto-sync) across 14 providers (`SendLayer`, `SMTP.com`, `Brevo`, `Mailgun`, `SendGrid`, `Postmark`, `SparkPost (Bird Email)`, `MailerSend`, `Mailjet`, `Mandrill`, `Resend`, `Elastic Email`, `SMTP2GO`, `Scaleway`), paired with 12 HMAC/token-protected inbound webhook receivers (including SendGrid & Bird open/click/delivery/bounce events) and automated **Bounce Suppression List** blocking.
- **Data Exports & Importers:** Formula-safe **CSV**, native OOXML **XLSX**, and zipped RFC 2822 **EML** exports; built-in importers for WP Mail Logging logs and 6 third-party SMTP plugins (plus conflict detection for 36 plugins).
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
- `/admin/settings`, `/admin/settings/reset-mailer`, `/admin/preflight`, `/admin/connections`, `/admin/oauth/{provider}/disconnect`, `/admin/amazonses/identities`, `/admin/webhooks/{mailer}/register`
- `/admin/logs`, `/admin/logs/{id}`, `/admin/logs/{id}/resend`, `/admin/logs/{id}/recheck`, `/admin/logs/bulk`
- `/admin/reports`, `/admin/tools/test-email`, `/admin/tools/domain-check`, `/admin/tools/export`, `/admin/tools/import-settings`, `/admin/tools/import-logs`, `/admin/tools/debug-events`, `/admin/tools/queue`, `/admin/tools/suppressions`, `/admin/tools/test-alerts`
- `/admin/multisite/select-site`, `/admin/wizard/complete`, `/admin/wizard/dismiss`
- Public provider webhooks & engagement tracking: `/webhooks/{mailer}?token=...`, `/e/{hmac_token}`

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
Individual asset & showcase scripts:
- `npm run build:css` — Compiles & minifies scoped Tailwind CSS v4 (`assets/src/styles.css` → `assets/build/admin.css`)
- `npm run build:js` — Bundles & minifies code-split React 19 ESM chunks (`assets/src/index.jsx` → `assets/build/admin.js` + `chunks/`)
- `npm run showcase:build` — Builds the public GitHub Pages Showcase SPA (`showcase/src/` → `docs/`)
- `npm run showcase:preview` — Previews the built `docs/` Showcase SPA locally at `http://127.0.0.1:4173/`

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
│   ├── images/                # Bundled plugin logo, mailer WebP/SVG icons & AVIF screenshots
│   ├── src/                   # React 19 SPA views, components & Tailwind v4 entry CSS
│   └── build/                 # Production minified admin.js, ESM chunks & admin.css bundles
├── docs/                      # Built static GitHub Pages Showcase SPA (index.html, showcase.*)
├── showcase/                  # Showcase SPA React 19 + Tailwind v4 source & build/preview scripts
├── languages/                 # Gettext translation template (`core-smtp.pot`)
├── src/
│   ├── Abilities/             # WordPress Abilities API registrations
│   ├── Admin/                 # Menu, REST controller, Setup Wizard, DomainChecker, Logs UI
│   ├── Alerts/                # 7-channel failure/bounce alert dispatcher
│   ├── Compatibility/         # Site Health & 36-plugin compatibility checks
│   ├── Connections/           # Primary, Additional, Backup & Smart Routing
│   ├── Control/               # 26 WordPress core notification toggles
│   ├── DebugEvents/           # Error & diagnostic event logger
│   ├── Helpers/               # Sodium Crypto, SSRF URL validator & WP helpers
│   ├── Logs/                  # Logs, Attachments, Tracking, Suppressions, Exporters & Importers
│   ├── Multisite/             # Network-wide settings & subsite switcher
│   ├── Providers/             # 22 Mailers, Preflight, Verifiers (14) & Signed Webhooks (12)
│   ├── Queue/                 # Async queue, retry backoff & sliding-window rate limiting
│   ├── Reports/               # Metrics aggregation & weekly summary digests
│   └── WPCLI/                 # `wp core-smtp` CLI subcommands
├── templates/                 # Email templates (weekly report digest)
├── tests/                     # PHP suite (131 checks), React SSR tests (4) & WPCS audit (492)
├── .planning/                 # GSD specs, roadmap, phase plans, UI reviews & UAT logs
├── CHANGELOG.md               # Milestone & feature changelog
├── LICENSE                    # GNU General Public License v2.0 (GPL-2.0-or-later)
├── readme.txt                 # WordPress plugin directory readme
└── README.md
```

---

## License

Core SMTP is licensed under the **GNU General Public License v2.0 or later** (`GPL-2.0-or-later`). See [`LICENSE`](LICENSE) for the full text.
