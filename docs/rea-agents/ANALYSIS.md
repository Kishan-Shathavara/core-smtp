# Reverse-Engineering Analysis Report (WP Mail SMTP Pro v4.10.3 -> Core SMTP)

## REA Agents v7.0.0 Retention & Environment Note

- **Retained Package References**: Copied from `rea-agents@7.0.0` (`https://github.com/morluto/rea`) into `docs/rea-agents/`:
  - `SKILL.md`
  - `REA-PACKAGE-README.md`
  - `references/` (`android-applications.md`, `connection-and-recovery.md`, `desktop-build.md`, `environments.md`, `evidence-workflows.md`, `javascript-applications.md`, `native-and-artifacts.md`, `runtime-observation.md`)
- **Runtime Note**: `rea-agents@7.0.0` enforces `engines.node`: `^22.23.4 || ^24.22.1 || >=26.12.1` in `scripts/lib/runtime-admission.mjs`, whereas the host environment has Node.js `v26.7.0` and `v22.21.1`. In accordance with `docs/rea-agents/SKILL.md` ("Skip REA for ordinary source-repository architecture analysis"), the full uncompiled PHP (`src/`) and unminified JavaScript (`assets/js/`) source tree of `wp-mail-smtp-pro` v4.10.3 was analyzed directly.

## Architectural Blueprint Extracted

1. **Mail Interception & Dispatch**: `MailCatcher` (`\PHPMailer\PHPMailer\PHPMailer` subclass) + `Processor` hooking `wp_mail`, `wp_mail_from`, `wp_mail_from_name`, `phpmailer_init`. Distinguishes SMTP/mail transports (`smtp_send`) from REST/HTTP API transports (`api_send` running `preSend()` then `MailerAbstract::send()`).
2. **Options, Constants & Crypto**: Grouped option storage (`core_smtp`), `CORE_SMTP_ON` gate for `wp-config.php` constants, and `sodium_crypto_secretbox` authenticated encryption (`CORE_SMTP_CRYPTO_KEY` or persisted base64 key).
3. **Connections & Routing**: Primary + Additional Connections (`core_smtp_additional_connections`), automatic Backup Connection fallback on primary failure, and Smart Routing with OR-of-AND conditional rules across 11 email/initiator attributes and 6 operators (`==`, `!=`, `c`, `!c`, `^`, `~`).
4. **Queue & Rate Limiting**: Custom `{prefix}core_smtp_queue` table, attachment staging, Optimized Email Sending (async WP-Cron dispatch), and sliding-window Rate Limiting (minute/hour/day/week/month).
5. **Email Controls**: 26 toggleable WordPress core emails across 7 categories, including pluggable `wp_new_user_notification()`.
6. **19 Active Mailers + Preflight + Delivery Verification + Webhooks**:
   - `mail`, `smtp`, `sendlayer`, `smtpcom`, `brevo`, `amazonses`, `gmail`, `outlook`, `zoho`, `mailgun`, `sendgrid`, `postmark`, `sparkpost`, `mailersend`, `mailjet`, `mandrill`, `resend`, `elasticemail`, `smtp2go`.
   - Third-party OAuth proxies (`api.wpmailsmtp.com`, `connect.wpmailsmtp.com`) replaced with direct OAuth2 flows and pure PHP AWS SigV4.
7. **Logging, Tracking, Export, Importers, Alerts & Reports**:
   - 5 MySQL tables (`logs`, `attachment_files`, `email_attachments`, `tracking_events`, `tracking_links`) + `debug_events` + `queue`.
   - HMAC-SHA256 REST tracking (`/wp-json/core-smtp/v1/e/{token}`), CSV/XLSX/EML exports, WP Mail Logging & third-party SMTP settings importers, SSRF-safe webhook & messaging alerts (Direct Email, Slack, Discord, Teams, Custom Webhook, Twilio SMS, WhatsApp Cloud API), and Weekly Summary Email reports.
8. **Commercial Bloat Excluded**:
   - License keys, license gates, product API client, updater, upsell banners/modals, partner plugin installers (`WPVibe`, `WPCode`, `WPConsent`, `ActiveLayer`, `Duplicator`, `Universally`), remote notification feeds, usage telemetry, newsletter/review nags, SendLayer Email Detective lead gate, and hosted external setup wizard.
