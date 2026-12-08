# Changelog

All notable changes to **Core SMTP** are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions correspond to the project's GSD (Get Shit Done) milestones and phases tracked in [`.planning/ROADMAP.md`](.planning/ROADMAP.md).

---

## [5.2.0] — 2026-12-08 — Mailer API Setup Guides, Responsive SPA Redesign, Admin UI Polish & CI/CD Workflows

### Added
- **Interactive Mailer Credential & API Setup Guides (Plugin + Showcase SPA)** ([`mailerSetupGuides.js`](assets/src/data/mailerSetupGuides.js), [`MailerSetupGuide.jsx`](assets/src/components/MailerSetupGuide.jsx), [`SettingsView.jsx`](assets/src/views/SettingsView.jsx), [`WizardView.jsx`](assets/src/views/WizardView.jsx), [`DocsView.jsx`](assets/src/views/DocsView.jsx), [`MailerExplorer.jsx`](showcase/src/components/MailerExplorer.jsx)):
  - Added collapsible setup instructions, exact **API Used** platform/endpoint badges (including Bird Open Platform vs. legacy SparkPost, Microsoft Graph v1.0, Mailchimp Transactional Mandrill, Zoho ZeptoMail v1.1 vs. Zoho Mail OAuth2, and Mailtrap Live vs. Sandbox APIs), tips, and direct external developer console links across all **22** mailers.
- **GitHub Actions CI/CD & Standalone Test Runner Support** ([`release-plugin.yml`](.github/workflows/release-plugin.yml), [`deploy-showcase.yml`](.github/workflows/deploy-showcase.yml), [`run-tests.php`](tests/run-tests.php)):
  - Added Node.js 24-native workflows to run JS/SSR tests, fetch WordPress `PHPMailer` for standalone PHP CI runs (`WP_ROOT` lookup), run all 130 PHP tests and 492 WPCS checks, package `core-smtp-<version>.zip`, publish GitHub Releases with dynamic installation notes, and deploy Showcase SPA (`docs/`) to GitHub Pages.

### Changed & Fixed
- **Admin UI Button Contrast & Documentation Navigation** ([`UI.jsx`](assets/src/components/UI.jsx), [`styles.css`](assets/src/styles.css), [`SettingsView.jsx`](assets/src/views/SettingsView.jsx), [`DocsView.jsx`](assets/src/views/DocsView.jsx)):
  - Added bordered surface styling for `ghost` buttons, introduced a dedicated `dangerOutline` variant for rose-tinted actions (**Reset Mailer**, **Remove**, Smart Routing delete), and framed the Setup Guide toggle pill.
  - Replaced the wrapping Documentation tab bar with a clean 6-column single-row chapter strip matching sidebar labels and widened search placeholder fit.
- **Showcase SPA Redesign & Responsive UAT Fixes** ([`App.jsx`](showcase/src/App.jsx), [`AdminTour.jsx`](showcase/src/components/AdminTour.jsx), [`MailerExplorer.jsx`](showcase/src/components/MailerExplorer.jsx), [`PipelineSimulator.jsx`](showcase/src/components/PipelineSimulator.jsx), [`DeveloperSection.jsx`](showcase/src/components/DeveloperSection.jsx), [`showcaseData.js`](showcase/src/data/showcaseData.js)):
  - Redesigned the Hero with a 3-mode interactive dark glass preview stage and unified 5-KPI border ribbon, moved **7 Real-Time Failure & Bounce Alert Channels** and **Ready to Upgrade WordPress Email Delivery?** into distinct full-width edge-to-edge bands, upgraded Header & Footer colors, and added `scroll-mt-20` anchor offsets.
  - Replaced horizontal tab scrolling in Admin Workspace Tour on mobile/tablet with an expandable 9-screen grid deck + carousel capsule dots, added stacked mobile log cards in Pipeline Simulator, wrapped `API Used` mono URLs cleanly in modals, converted Tailwind v4 `space-y-*` + `m-0` collisions to `flex flex-col gap-*`, updated Amazon SES & Outlook statuses to **Card Check Needed**, and sorted **Tested & Working** mailers first.

---

## [5.1.0] — 2026-12-08 — Delivery Telemetry, Bird Email, Mailer Fixes & Public Showcase SPA

### Added
- **GitHub Pages Public Showcase SPA** ([`showcase/`](showcase/), [`docs/index.html`](docs/index.html), [`package.json`](package.json)):
  - Added a standalone public product showcase SPA built with **React 19**, **Tailwind CSS v4**, **Lucide**, and **esbuild** outputting zero-dependency static assets into `/docs` (`npm run showcase:build`, `npm run showcase:preview` on `http://127.0.0.1:4173/`).
  - Features sticky glass navigation, Light/Dark theme switcher matching Core SMTP's Violet/Fuchsia/Zinc palette, 9-screen **Interactive Admin Workspace Tour** with zoom lightbox (`assets/images/docs/*.avif`), searchable/filterable **22 Mailers Explorer** with real WebP/SVG logos and copyable `wp-config.php` constants, live **Email Pipeline & Tracking Simulator**, **Developer Reference** (`wp-config.php`, WP-CLI, REST API, Abilities API), and **Download Plugin** release CTAs (`https://github.com/Kishan-Shathavara/core-smtp/releases/latest`).
- **Reset Mailer Action, Authentic WebP/SVG Provider Logos & Brand Updates** ([`Options.php`](src/Options.php), [`RestController.php`](src/Admin/RestController.php), [`SettingsView.jsx`](assets/src/views/SettingsView.jsx), [`MailerLogo.jsx`](assets/src/components/MailerLogo.jsx)):
  - Added `POST /core-smtp/v1/admin/settings/reset-mailer` and a confirmation-guarded **Reset Mailer** button to erase configured credentials, API keys, SMTP passwords, and OAuth tokens while reverting cleanly to Default PHP `mail()` and preserving sender identity.
  - Replaced legacy PNG mailer icons with lightweight WebP/SVG assets (`assets/images/mailers/*.webp`, `*.svg`) and updated acquired brand titles (**SendGrid (Twilio)**, **SparkPost (Bird Email)**, **Mailgun (Sinch)**, **Mailjet (Sinch)**, **Postmark (ActiveCampaign)**, **MailerSend (MailerLite)**, **Mandrill (Mailchimp)**, **ZeptoMail (Zoho)**).
- **SparkPost (Bird Email) Open Platform API Support** ([`SparkPost/Mailer.php`](src/Providers/SparkPost/Mailer.php), [`Preflight.php`](src/Providers/Preflight.php), [`DeliveryVerification.php`](src/Logs/DeliveryVerification/DeliveryVerification.php)):
  - Added automatic detection (`is_bird_key()`, `get_bird_base_url()`) for modern Bird `bk_*` / `bm_*` workspace API keys, routing to `https://<region>.platform.bird.com/v1/email/messages` with `Authorization: Bearer <key>`, top-level Bird JSON payload formatting, HTTP `200`/`201`/`202` ID extraction, and `error.message` parsing while keeping legacy SparkPost keys working seamlessly.
- **Automatic Delivery Verification, Provider Open/Click Sync & 12 Webhooks** ([`DeliveryVerification.php`](src/Logs/DeliveryVerification/DeliveryVerification.php), [`Tracking.php`](src/Logs/Tracking/Tracking.php), [`Webhooks.php`](src/Logs/Webhooks/Webhooks.php), [`Logs.php`](src/Logs/Logs.php), [`RestController.php`](src/Admin/RestController.php), [`LogsView.jsx`](assets/src/views/LogsView.jsx)):
  - Expanded active delivery verification pollers from 12 to **14** (`sendgrid` with clean HTTP `401`/`403`/`404` fallback to `Sent`, plus `scaleway`), shortened progressive retry delays (`15s` → `60s` → `180s`), and prevented non-polled mailers (`gmail`, `outlook`, `zoho`, `amazonses`, `zeptomail`, `mailtrap`) from getting trapped in `Awaiting Confirmation`.
  - Added throttled live auto-verification (`verify_pending_for_emails()`) inside Dashboard, Email Log list (`?refresh_status=1`), and Log Detail endpoints so provider delivery and engagement updates propagate automatically without waiting for WP-Cron or email opens, plus an inline row re-check button.
  - Added `Tracking::sync_provider_counts()` and expanded [`Webhooks.php`](src/Logs/Webhooks/Webhooks.php) to **12** providers (adding **SendGrid** Event Webhook and **Bird** payloads plus `open`/`click` webhook ingestion across all 12 webhook mailers) so provider-reported opens/clicks sync idempotently into the **Tracking** column.
  - Added native `title` tooltips on **Failed** status badges showing exact `error_text` failure reasons (`LogsView.jsx`, `DashboardView.jsx`, `UI.jsx`) and descriptive **Tracking** tooltips for Opens and Clicks.

### Fixed
- **Email Log Export Link Expiration** ([`RestController.php`](src/Admin/RestController.php), [`Handler.php`](src/Logs/Export/Handler.php)): Normalized export download tokens to lowercase (`strtolower( wp_generate_password( 24, false, false ) )`) so tokens match `sanitize_key()` during `check_admin_referer()` and transient retrieval, resolving `"The link you followed has expired."` errors.
- **Mailgun, Mailjet & Zoho Transport Fixes**: Resolved Mailgun multipart attachment boundary formatting, Mailjet disallowed header sanitization (`X-Mailer`, `Return-Path`), and Zoho Mail OAuth2 authorization callback & regional `accountId` resolution.
- **Bounce Suppression List, Interactive Queue Retries, Custom Resend, Dark Mode, Lazy Splitting & 3 New Mailers** (`Phases 21–26`):
  - **Bounce Suppression List** ([`Suppression.php`](src/Logs/Suppression/Suppression.php), [`SuppressionMigration.php`](src/Logs/Suppression/SuppressionMigration.php)): Automatically suppresses hard-bounced recipients from webhooks/verifiers, blocks future non-test sends cleanly in `MailCatcher`, adds `general.auto_suppression` toggle, and provides a full **Tools → Suppressions** management screen.
  - **Interactive Queue Monitor & Exponential Retry Backoff** ([`Queue.php`](src/Queue/Queue.php), [`QueueMigration.php`](src/Queue/QueueMigration.php), [`ToolsView.jsx`](assets/src/views/ToolsView.jsx)): Retries transient errors at `2m`, `10m`, and `30m` backoff (max 3 attempts), lists queued rows with attempts/errors, and adds per-row **Send Now** and **Cancel** actions.
  - **Resend to Custom Recipient** ([`Logs.php`](src/Logs/Logs.php), [`RestController.php`](src/Admin/RestController.php), [`LogsView.jsx`](assets/src/views/LogsView.jsx)): Added **"Resend to..."** inline recipient override in the Email Log drawer.
  - **Multisite Subsite Switcher & Frontend `wp-i18n`** ([`Multisite.php`](src/Multisite/Multisite.php), [`Shell.jsx`](assets/src/components/Shell.jsx), [`i18n.js`](assets/src/utils/i18n.js)): Added **Inspect Subsite** dropdown for Network Admins and wired `wp.i18n` translations + `wp_set_script_translations()`.
  - **ESM Code-Splitting, Dark Mode, 3 New Mailers & 1-Click Webhook Registration** ([`App.jsx`](assets/src/App.jsx), [`styles.css`](assets/src/styles.css), [`Loader.php`](src/Providers/Loader.php), [`Webhooks.php`](src/Logs/Webhooks/Webhooks.php)): Switched to `React.lazy()` ESM view chunks (`type="module"`), added Light/Dark theme toggle, expanded providers from 19 to **22** (`ZeptoMail`, `Mailtrap API`, `Scaleway TEM`), added 1-click **Auto-Register Webhook** (Mailgun/Brevo/Resend/Postmark), and replaced the WP admin menu dashicon with the custom Core SMTP SVG logo.
- **Codebase Hardening, PHP 8.4/8.5 Parity, Multisite Menus & i18n Catalog** (`Phase 20`, [`Webhooks.php`](src/Logs/Webhooks/Webhooks.php), [`RestController.php`](src/Admin/RestController.php), [`Multisite.php`](src/Multisite/Multisite.php), [`ToolsView.jsx`](assets/src/views/ToolsView.jsx), [`core-smtp.pot`](languages/core-smtp.pot), [`readme.txt`](readme.txt)):
  - Enforced fail-closed HMAC-derived site webhook token validation (`?token=` / `X-Core-SMTP-Webhook-Token`) across all 11 inbound webhook providers alongside Mailgun HMAC-SHA256 verification.
  - Resolved PHP 8.4/8.5 implicit nullable parameter deprecation in `RestController::send_test_alerts( ?\WP_REST_Request $request = null )`.
  - Added partial-update retention preservation for `debug_events` and a **Retention Period** selector inside **Tools → Debug Events** + Copy Webhook URL button in **Settings → Logging & Webhooks**.
  - Added full Network Admin submenus (**Dashboard**, **Settings**, **Email Log**, **Email Reports**, **Tools**, **Documentation**) in `Multisite::register_network_menu()`.
  - Generated gettext translation template [`languages/core-smtp.pot`](languages/core-smtp.pot) (355 extracted PHP strings) and standard WordPress [`readme.txt`](readme.txt).
- **Built-In Documentation Hub & Screenshot Guide** (`Phase 19`, [`DocsView.jsx`](assets/src/views/DocsView.jsx), [`Shell.jsx`](assets/src/components/Shell.jsx), [`App.jsx`](assets/src/App.jsx), [`Area.php`](src/Admin/Area.php), [`RestController.php`](src/Admin/RestController.php)):
  - Added the **Documentation** submenu (`admin.php?page=core-smtp-docs`) and 6-section sidebar workspace (**Overview & Dashboard**, **Mailers & Routing**, **Logs, Tracking & Print**, **Alerts, Limits & Controls**, **Tools, DNS & Reports**, **Constants, CLI & API**).
  - Bundled 9 anonymized, optimized `1280x800` AVIF screenshots (`assets/images/docs/*.avif`, `326.8 KB` total, `example.com` demo data) with annotated step callouts, click-to-zoom Lightbox (`Esc`/Close), live cross-section search, complete 19-mailer & settings tables, copyable `wp-config.php` constants & WP-CLI snippets, and direct SPA quick-jump buttons.
- **Standalone Email Log Print View & Auto-Sync Refresh Controls** (`Phase 18`, [`LogsPage.php`](src/Admin/LogsPage.php), [`Logs.php`](src/Logs/Logs.php), [`RestController.php`](src/Admin/RestController.php), [`LogsView.jsx`](assets/src/views/LogsView.jsx)):
  - Dispatched `mode=print` early on `admin_init` with `core_smtp_log_print_{id}` nonce verification so the print document no longer renders inside WordPress Admin chrome.
  - Replaced the clipped fixed `500px` `<iframe>` with DOMDocument-sanitized full-height print HTML (`Logs::sanitize_print_html()`), structured summary metadata grid, `@media print` styling, **Include Technical Headers** toggle, **Print** button, and **Close** button (`window.close()` with return-URL fallback and `Escape` key support).
  - Added silent 5-second **Live Auto-Sync**, cross-tab `BroadcastChannel`/`CustomEvent` updates, and a manual **Refresh** button in **Email Log**.
- **Draggable & Resizable Dashboard Widgets** ([`DashboardView.jsx`](assets/src/views/DashboardView.jsx), [`RestController.php`](src/Admin/RestController.php), [`UI.jsx`](assets/src/components/UI.jsx)):
  - Converted all 7 Dashboard sections (`metrics`, `delivery_volume`, `domain_status`, `recent_activity`, `connections`, `queue_status`, `top_sources`) into a 12-column interactive grid (`[data-widget-drag-handle]` and `[data-widget-resize-handle]`).
  - Added pointer and keyboard drag-to-reorder plus corner resize (`3`–`12` columns wide, `180px`–`900px` height, double-click corner to reset height) with a live dimension indicator and responsive KPI layout inside `metrics`.
  - Added `POST /core-smtp/v1/admin/dashboard/layout` (`save_dashboard_layout`) storing sanitized layouts in `core_smtp_dashboard_layout` user meta with `localStorage` hydration and a **Reset Layout** header action.
- **Dashboard Current Domain Status Widget** ([`DashboardView.jsx`](assets/src/views/DashboardView.jsx), [`RestController.php`](src/Admin/RestController.php), [`DomainChecker.php`](src/Admin/DomainChecker.php)):
  - Displays the active sending domain (Primary `from_email` domain or `WP::get_site_domain()`), source pill (`From Email` / `Site Domain`), WordPress site caption when distinct, overall **`Pass` / `Issue`** badge, and per-record **MX / SPF / DKIM / DMARC** status rows.
  - Caches automatic dashboard DNS lookups for 15 minutes (`core_smtp_dash_dns_*`) and adds a balanced 2-button footer (**Re-check DNS** via `?refresh_dns=1` and **DNS Checker**).
- **Local DNS Domain Checker URL & Input Validation** ([`DomainChecker.php`](src/Admin/DomainChecker.php), [`RestController.php`](src/Admin/RestController.php), [`ToolsView.jsx`](assets/src/views/ToolsView.jsx)):
  - Fixed `DomainChecker::extract_domain()` so URLs such as `https://example.com/` are parsed via `wp_parse_url()` rather than stripped into invalid strings (`httpsexample.com`).
  - Added `DomainChecker::validate_input()` and `DomainChecker::is_valid_domain()` alongside client-side `validateDnsInput()` to reject full URLs, paths, spaces, missing TLDs, malformed emails, and invalid DKIM selectors, returning HTTP `400` from `/admin/tools/domain-check` and offering a 1-click **`Use "<domain>"`** button in the UI.
- **Test Alerts Audit & Reliability Fixes** ([`Alerts.php`](src/Alerts/Alerts.php), [`RestController.php`](src/Admin/RestController.php), [`SettingsView.jsx`](assets/src/views/SettingsView.jsx)):
  - Added `no_channels` detection with an explicit warning when zero alert channels are enabled, synced unsaved UI form edits on **Test Alerts**, added `esc_url_raw()` sanitization for alert webhook URLs via `build_alerts_update()`, added a **Direct Email Alert** connection selector with recursion prevention and error capture, and replaced raw `<pre>` JSON output with structured per-channel status cards.

---

## [5.0.0] — 2026-12-02 — Milestone v5.0: Unified Controls & Zinc-Violet Theme

### Phase 16: Unified Checkbox/Toggle System & Zinc-Violet Theme (`16-01`)
- Built accessible custom `<Checkbox />` primitive in `assets/src/components/UI.jsx` matching `<Toggle />` geometry, focus rings, and state tokens; replaced all raw browser checkboxes across `LogsView` and `ToolsView`.
- Rolled out the unified **Zinc Neutral + Royal Violet (`#6D28D9` / `#7C3AED`)** palette across the vertical sidebar, bar charts, skeletons, cards, buttons, and all 6 SPA views.
- Standardized heading-to-content spacing and button consistency across admin views.

### Phase 17: Cross-PHP Tests, UI Review & Live Chrome UAT (`17-01`)
- Verified automated PHP tests (`tests/run-tests.php`), WPCS static audit (`tests/wpcs-audit.php`), and React SSR tests (`tests/frontend-tests.mjs`).
- Completed `.planning/phases/17-v5-verification-and-uat/17-UI-REVIEW.md` and live Chrome UAT in `17-UAT.md`.

---

## [4.0.0] — 2026-12-02 — Milestone v4.0: Vertical Sidebar Navigation & Unified Theme

### Phase 14: Vertical Sidebar Navigation, Unified Theme & View Updates (`14-01`)
- Replaced horizontal top tab navigation in `Shell.jsx` with a responsive vertical sidebar workspace and mobile drawer, including nested sub-navigation for **Settings** and **Tools**.
- Synchronized SPA tab routing cleanly with browser URL query parameters (`page`, `tab`) and WordPress admin sidebar submenu active states.
- Unified button, card, chart, and skeleton tokens across all views (`v4.0.0`).

### Phase 15: Multi-PHP Verification, UI Audit & Live Chrome UAT (`15-01`)
- Executed multi-PHP test verification, desktop/mobile UI review (`15-UI-REVIEW.md`), and live Chrome UAT (`15-UAT.md`).

---

## [3.0.0] — 2026-12-02 — Milestone v3.0: Contemporary Redesign, Fresh-Install Wizard & Hardening

### Phase 10: UI Design Spec v3, Fresh-Install Wizard & Codebase Optimization (`10-01`)
- Enforced strict **fresh-install-only** Setup Wizard behavior: activates redirect transient on new installs only, persists completion via `core_smtp_wizard_completed` on complete/dismiss, and clears redirect transients on plugin upgrades (`on_upgrader_process_complete`) so the wizard never reappears during updates.
- Removed legacy v1.0 unused assets/dead methods and optimized admin asset loading (`Area.php`, `Core.php`, `RestController.php`).

### Phase 11: Contemporary UI Redesign, 19 Provider Logos & Tailwind Skeletons (`11-01`)
- Added inline SVG provider marks for all 19 mailers in `assets/src/components/MailerLogo.jsx`.
- Added Tailwind `animate-pulse` skeleton loaders (`AppBootSkeleton`, `DashboardSkeleton`, `SettingsSkeleton`, `LogsSkeleton`, `ReportsSkeleton`, `ToolsSkeleton`) in `assets/src/components/Skeletons.jsx`.
- Refreshed typography, card spacing, `BarChart.jsx`, and all 6 SPA views.

### Phase 12: WPCS Audit, Cross-PHP Compatibility (8.3/8.4/8.5) & UI Review (`12-01`)
- Added static WordPress Coding Standards, security (`ABSPATH`, sanitization, nonces), and conflict/footprint audit suite in `tests/wpcs-audit.php`.
- Verified compatibility across PHP 8.3, 8.4, and 8.5 (`tests/run-tests.php`), JS/SSR tests, and `12-UI-REVIEW.md`.

### Phase 13: Live WordPress Fresh-Install & Browser UAT (`13-01`)
- Executed live WordPress fresh-install and upgrade simulation plus Chrome DevTools visual/functional UAT (`13-UAT.md`).

---

## [2.0.0] — 2026-12-02 — Milestone v2.0: Modern React 19 + Tailwind CSS v4 UX/UI & UAT

### Phase 6: UI Design Contract & Admin REST API Backend (`06-01`)
- Authored `06-UI-SPEC.md` and implemented `src/Admin/RestController.php` (`core-smtp/v1`) covering bootstrap telemetry, dashboard analytics, settings, preflight diagnostics, connection management, OAuth disconnect, Amazon SES identities, email logs CRUD/resend/recheck, reports, test email, DNS check, exports, importers, debug events, queue controls, and wizard endpoints.

### Phase 7: React 19 + Tailwind CSS v4 Frontend & Build System (`07-01`)
- Configured `package.json` with `react@19`, `react-dom@19`, `lucide-react`, `@tailwindcss/cli` v4, and `esbuild`.
- Scoped Tailwind CSS utilities cleanly to `#core-smtp-root` (`assets/src/styles.css`) and built `DashboardView`, `SettingsView`, `LogsView`, `ReportsView`, `ToolsView`, and `WizardView` compiling to `assets/build/admin.css` and `assets/build/admin.js`.

### Phase 8: Industrial Testing, PHP/JS Verification & GSD UI Review (`08-01`)
- Expanded `tests/run-tests.php` to cover REST API permissions, payload masking, routing persistence, connections, and wizard lifecycle.
- Added `tests/frontend-tests.mjs` for bundle scoping, REST client error handling, and React 19 SSR smoke verification; recorded `08-UI-REVIEW.md`.

### Phase 9: Live WordPress Activation & End-to-End Browser UAT (`09-01`)
- Activated plugin on live WordPress instance and completed full end-to-end browser UAT (`09-UAT.md`).

---

## [1.0.0] — 2026-12-02 — Milestone v1.0: Core Engine & Parity

### Phase 1: Core Architecture, Pipeline, Routing, Queue & Email Controls (`01-01`)
- Implemented PSR-4 plugin bootstrap (`core-smtp.php`, `src/Core.php`), `wp_mail()` interception (`MailCatcher`, `Processor`), PHP Sodium (`sodium_crypto_secretbox`) encrypted options (`Crypto`, `Options`), and `CORE_SMTP_ON` `wp-config.php` constants support.
- Implemented Additional Connections, automatic Backup Connection failover, OR-of-AND Conditional Smart Routing, Async Email Queue (`core_smtp_queue`), Optimized Email Sending, sliding-window Rate Limiting, Debug Events, and 26 granular WordPress Core Email Controls.

### Phase 2: Mailers, Preflight, Delivery Verification & Webhooks (`02-01`)
- Implemented all 19 independent mailers including pure-PHP AWS SigV4 (Amazon SES), direct Google & Microsoft Graph OAuth2 (zero third-party proxy servers), Zoho Mail (7 regions), SMTP, and 12+ transactional API providers.
- Added Preflight diagnostics, 12 delivery verification pollers, and 11 signed inbound webhooks.

### Phase 3: Email Logs, Tracking, Exports, Importers, Alerts & Reports (`03-01`)
- Implemented Email Logs & MD5-deduplicated Attachments, HMAC-SHA256 open & click tracking, formula-safe CSV / native OOXML XLSX / zipped RFC 2822 EML exports, WP Mail Logging & plugin settings importers, Weekly Summary Reports, and 7-channel SSRF-protected Failure/Bounce Alerts.

### Phase 4: Admin UI, Dashboard, Wizard, Tools, Multisite, CLI & Compatibility (`04-01`)
- Added Admin menu/submenus, Dashboard Widget, Setup Wizard, Local DNS Domain Checker (`dns_get_record`), Multisite network-wide configuration, WP Site Health checks, WP-CLI commands (`wp core-smtp`), and WordPress Abilities API (`AbilityRegistrar`).

### Phase 5: Automated Testing, Syntax Verification & Hardening (`05-01`)
- Established `php -l` syntax checks and standalone PHP verification suite (`tests/run-tests.php`).
