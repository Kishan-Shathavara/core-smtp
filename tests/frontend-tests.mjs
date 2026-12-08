import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { pathToFileURL } from 'node:url';
import os from 'node:os';
import * as esbuild from 'esbuild';
import React from 'react';
import { renderToStaticMarkup } from 'react-dom/server';

const PLUGIN_ROOT = path.resolve(import.meta.dirname, '..');
const BUILD_DIR = path.join(PLUGIN_ROOT, 'assets', 'build');
const SRC_DIR = path.join(PLUGIN_ROOT, 'assets', 'src');

test('Production CSS & JS bundles exist, are minified, and scope Tailwind to #core-smtp-root', () => {
	const cssPath = path.join(BUILD_DIR, 'admin.css');
	const jsPath = path.join(BUILD_DIR, 'admin.js');

	assert.equal(fs.existsSync(cssPath), true, 'assets/build/admin.css must exist');
	assert.equal(fs.existsSync(jsPath), true, 'assets/build/admin.js must exist');

	const css = fs.readFileSync(cssPath, 'utf8');
	const js = fs.readFileSync(jsPath, 'utf8');

	assert.ok(css.length > 5000, 'Built Tailwind CSS bundle is non-trivial');
	assert.ok(css.includes('#core-smtp-root'), 'CSS bundle scopes utilities/styles inside #core-smtp-root');
	assert.equal(/(^|\n)\s*(body|html)\s*\{/i.test(css), false, 'CSS bundle does not leak bare html/body rules outside scope');

	assert.ok(js.length > 50000, 'Built React 19 entry JS bundle is non-trivial');
	assert.ok(js.includes('core-smtp-root'), 'JS bundle mounts to #core-smtp-root');
	assert.equal(/from\s+["'][^./]/.test(js), false, 'JS bundle has zero unbundled bare package imports');
	const chunksDir = path.join(BUILD_DIR, 'chunks');
	assert.equal(fs.existsSync(chunksDir), true, 'Code-split chunks directory exists');
	const chunks = fs.readdirSync(chunksDir).filter((f) => f.endsWith('.js'));
	assert.ok(chunks.length >= 6, 'Lazy-loaded React views emit split JS chunks');
});

test('api.js builds WordPress REST URLs, injects X-WP-Nonce, and surfaces REST errors', async () => {
	const { getConfig, apiRequest } = await import(pathToFileURL(path.join(SRC_DIR, 'api.js')).href);

	const originalWindow = globalThis.window;
	const originalFetch = globalThis.fetch;

	try {
		globalThis.window = {
			coreSmtpApp: {
				restUrl: 'https://example.test/wp-json/core-smtp/v1/',
				nonce: 'nonce_abc123',
				initialView: 'settings',
				initialTab: 'routing',
				initialLogId: 42,
			},
		};

		const cfg = getConfig();
		assert.equal(cfg.restUrl, 'https://example.test/wp-json/core-smtp/v1/');
		assert.equal(cfg.nonce, 'nonce_abc123');
		assert.equal(cfg.initialView, 'settings');
		assert.equal(cfg.initialTab, 'routing');
		assert.equal(cfg.initialLogId, 42);

		const calls = [];
		globalThis.fetch = async (url, opts) => {
			calls.push({ url, opts });
			return {
				ok: true,
				status: 200,
				text: async () => JSON.stringify({ success: true, total: 7 }),
			};
		};

		const res = await apiRequest('/admin/logs?page=2&status=3');
		assert.equal(res.total, 7);
		assert.equal(calls.length, 1);
		assert.equal(calls[0].url, 'https://example.test/wp-json/core-smtp/v1/admin/logs?page=2&status=3');
		assert.equal(calls[0].opts.headers['X-WP-Nonce'], 'nonce_abc123');

		// Verify error surfacing on non-2xx JSON responses.
		globalThis.fetch = async () => ({
			ok: false,
			status: 403,
			text: async () => JSON.stringify({ message: 'Forbidden capability check' }),
		});

		await assert.rejects(
			() => apiRequest('/admin/settings', { method: 'POST', body: { ok: false } }),
			/Forbidden capability check/
		);
	} finally {
		globalThis.window = originalWindow;
		globalThis.fetch = originalFetch;
	}
});

test('All React 19 UI components and Views compile and SSR-render cleanly with zero runtime errors', async () => {
	const cacheRoot = path.join(PLUGIN_ROOT, 'node_modules', '.cache');
	fs.mkdirSync(cacheRoot, { recursive: true });
	const tmpDir = fs.mkdtempSync(path.join(cacheRoot, 'core-smtp-react-ssr-'));

	try {
		// Compile source modules into node_modules/.cache directory with react/lucide-react externalized so Node resolves packages cleanly.
	await esbuild.build({
		entryPoints: [
			path.join(SRC_DIR, 'components', 'UI.jsx'),
			path.join(SRC_DIR, 'components', 'BarChart.jsx'),
			path.join(SRC_DIR, 'components', 'Shell.jsx'),
			path.join(SRC_DIR, 'components', 'MailerLogo.jsx'),
			path.join(SRC_DIR, 'components', 'MailerSetupGuide.jsx'),
			path.join(SRC_DIR, 'components', 'Skeletons.jsx'),
			path.join(SRC_DIR, 'views', 'DashboardView.jsx'),
			path.join(SRC_DIR, 'views', 'SettingsView.jsx'),
			path.join(SRC_DIR, 'views', 'LogsView.jsx'),
			path.join(SRC_DIR, 'views', 'ReportsView.jsx'),
			path.join(SRC_DIR, 'views', 'ToolsView.jsx'),
			path.join(SRC_DIR, 'views', 'DocsView.jsx'),
			path.join(SRC_DIR, 'views', 'WizardView.jsx'),
			path.join(SRC_DIR, 'App.jsx'),
		],
		outdir: tmpDir,
		outbase: SRC_DIR,
		bundle: true,
		format: 'esm',
		jsx: 'automatic',
		platform: 'node',
		external: ['react', 'react-dom', 'lucide-react'],
	});

	const loadMod = (rel) => import(pathToFileURL(path.join(tmpDir, rel)).href);
	const UI = await loadMod('components/UI.js');
	const { default: BarChart } = await loadMod('components/BarChart.js');
	const { default: Shell } = await loadMod('components/Shell.js');
	const { default: MailerLogo } = await loadMod('components/MailerLogo.js');
	const { default: MailerSetupGuide, MAILER_SETUP_GUIDES } = await loadMod('components/MailerSetupGuide.js');
	const Skeletons = await loadMod('components/Skeletons.js');
	const { default: DashboardView } = await loadMod('views/DashboardView.js');
	const { default: SettingsView } = await loadMod('views/SettingsView.js');
	const { default: LogsView } = await loadMod('views/LogsView.js');
	const { default: ReportsView } = await loadMod('views/ReportsView.js');
	const { default: ToolsView } = await loadMod('views/ToolsView.js');
	const { default: DocsView } = await loadMod('views/DocsView.js');
	const { default: WizardView } = await loadMod('views/WizardView.js');
	const { default: App } = await loadMod('App.js');

	const sampleBootstrap = {
		version: '5.2.0',
		plugin_url: 'https://antigravity-dev.test/wp-content/plugins/core-smtp/',
		site_name: 'Antigravity Test',
		site_domain: 'antigravity-dev.test',
		admin_email: 'admin@antigravity-dev.test',
		is_multisite: false,
		connections: [{ id: 'primary', name: 'Primary', mailer: 'smtp', title: 'Other SMTP', is_primary: true }],
		providers: [
			{
				slug: 'smtp',
				title: 'Other SMTP',
				description: 'Standard SMTP server',
				recommended: false,
				supports: {},
				fields: {
					host: { type: 'text', label: 'SMTP Host', default: '' },
					port: { type: 'number', label: 'SMTP Port', default: 587 },
					auth: { type: 'toggle', label: 'Authentication', default: true },
				},
				has_oauth: false,
				webhook_url: '',
			},
		],
		control_sections: [{ title: 'Updates', fields: { dis_auto_updates_plugin_status: 'Disable plugin update emails' } }],
		routing_properties: { subject: 'Email Subject', to_email: 'To Email' },
		routing_operators: { c: 'Contains', '==': 'Is' },
		alert_channels: { slack: { label: 'Slack', description: 'Webhook', webhook_field: 'webhook_url' } },
		export_columns: { subject: 'Subject', status: 'Status' },
		import_sources: [{ slug: 'easy-wp-smtp', label: 'Easy WP SMTP' }],
		wp_mail_logging_count: 0,
		missing_tables: [],
	};

	const uiHtml = renderToStaticMarkup(
		React.createElement(
			UI.Card,
			{ title: 'System Status' },
			React.createElement(UI.StatCard, { label: 'Delivered', value: 42, tone: 'emerald' }),
			React.createElement(UI.StatusBadge, { status: 3, label: 'Delivered' }),
			React.createElement(UI.Toggle, { label: 'Enable Logging', checked: true, onChange: () => {} }),
			React.createElement(UI.Checkbox, { label: 'Include Subject', checked: true, onChange: () => {} }),
			React.createElement(UI.Checkbox, { ariaLabel: 'Select partial', checked: false, indeterminate: true, onChange: () => {} }),
			React.createElement(UI.Button, { variant: 'primary' }, 'Save Changes'),
			React.createElement(UI.Button, { variant: 'ghost', size: 'sm' }, 'Manage'),
			React.createElement(UI.Button, { variant: 'dangerOutline', size: 'sm' }, 'Reset Mailer'),
			React.createElement(UI.ConfirmModal, { open: true, title: 'Delete All?', message: 'Proceed?', onConfirm: () => {}, onCancel: () => {} })
		)
	);
	assert.ok(uiHtml.includes('System Status') && uiHtml.includes('Delivered') && uiHtml.includes('Save Changes'));
	assert.ok(uiHtml.includes('bg-zinc-50') && uiHtml.includes('border-zinc-200'), 'Ghost buttons render a visible surface and border');
	assert.ok(uiHtml.includes('bg-rose-50/70') && uiHtml.includes('border-rose-200'), 'dangerOutline buttons render crisp rose surface and border');
	assert.equal(uiHtml.includes('border-transparent'), false, 'Buttons do not hide their borders with border-transparent');
	assert.ok(uiHtml.includes('role="switch"') && uiHtml.includes('role="checkbox"') && uiHtml.includes('aria-checked="mixed"'));
	// Ensure both Toggle and Checkbox share consistent active Violet palette tokens.
	assert.equal((uiHtml.match(/bg-violet-600/g) || []).length >= 3, true, 'Toggle and Checkbox share consistent bg-violet-600 active colour');

	const chartHtml = renderToStaticMarkup(
		React.createElement(BarChart, {
			series: [
				{ date: '2026-12-01', delivered: 12, sent: 3, unsent: 1 },
				{ date: '2026-12-02', delivered: 8, sent: 2, unsent: 0 },
			],
		})
	);
	assert.ok(chartHtml.includes('<svg') && chartHtml.includes('Delivered'));

	const shellHtml = renderToStaticMarkup(
		React.createElement(
			Shell,
			{ activeView: 'settings', activeSubTab: 'routing', onNavigate: () => {}, bootstrap: sampleBootstrap },
			React.createElement('div', null, 'Main Slot')
		)
	);
	assert.ok(shellHtml.includes('aria-label="Core SMTP Sidebar"'), 'Shell renders vertical sidebar landmark');
	assert.ok(shellHtml.includes('Open navigation menu'), 'Shell includes responsive mobile navigation drawer trigger');
	assert.ok(shellHtml.includes('Smart Routing') && shellHtml.includes('Primary Mailer'), 'Shell expands Settings sub-navigation cleanly inside vertical sidebar');
	assert.ok(shellHtml.includes('Core SMTP') && shellHtml.includes('Main Slot') && shellHtml.includes('Other SMTP') && shellHtml.includes('Documentation'));
	assert.equal(shellHtml.includes('>Wizard<'), false, 'Shell hides Setup Wizard from persistent navigation during normal usage');

	// Verify all 19 mailer SVG brand logos render cleanly without external image assets.
	const allMailers = [
		'mail', 'smtp', 'sendlayer', 'smtpcom', 'brevo', 'amazonses', 'gmail', 'outlook',
		'mailgun', 'sendgrid', 'postmark', 'sparkpost', 'zoho', 'mailersend', 'mailjet',
		'mandrill', 'resend', 'elasticemail', 'smtp2go',
	];
	for (const slug of allMailers) {
		const logoHtml = renderToStaticMarkup(React.createElement(MailerLogo, { slug, size: 'md' }));
		assert.ok(logoHtml.includes('<svg') && !logoHtml.includes('<img'), `MailerLogo renders inline SVG fallback in bare SSR for ${slug}`);
	}

	const faviconMailers = [
		'sendlayer', 'smtpcom', 'brevo', 'amazonses', 'gmail', 'outlook',
		'mailgun', 'sendgrid', 'postmark', 'sparkpost', 'zoho', 'mailersend', 'mailjet',
		'mandrill', 'resend', 'elasticemail', 'smtp2go', 'zeptomail', 'mailtrap', 'scaleway',
	];
	const origWinForLogo = globalThis.window;
	try {
		globalThis.window = { coreSmtpApp: { pluginUrl: 'https://example.test/wp-content/plugins/core-smtp/' } };
		for (const slug of faviconMailers) {
			const html = renderToStaticMarkup(React.createElement(MailerLogo, { slug, size: 'sm' }));
			const match = html.match(/src="https:\/\/example\.test\/wp-content\/plugins\/core-smtp\/assets\/images\/mailers\/([^"]+\.(?:webp|svg))"/);
			assert.ok(match && match[1], `MailerLogo renders bundled WebP/SVG site favicon for ${slug}`);
			assert.equal(
				fs.existsSync(path.join(PLUGIN_ROOT, 'assets', 'images', 'mailers', match[1])),
				true,
				`Bundled favicon file exists on disk for ${slug}: ${match[1]}`
			);
		}
	} finally {
		globalThis.window = origWinForLogo;
	}

	// Verify MailerSetupGuide covers all 22 transports and renders exact API details + direct console links cleanly.
	for (const slug of [...allMailers, 'zeptomail', 'mailtrap', 'scaleway']) {
		assert.ok(MAILER_SETUP_GUIDES[slug], `MailerSetupGuide defines setup instructions for ${slug}`);
		assert.ok(MAILER_SETUP_GUIDES[slug].api, `MailerSetupGuide documents API Used for ${slug}`);
		const guideHtml = renderToStaticMarkup(React.createElement(MailerSetupGuide, { slug, title: slug }));
		assert.ok(guideHtml.includes(`How to get ${slug} credentials`), `MailerSetupGuide renders heading for ${slug}`);
		if (slug !== 'mail') {
			assert.ok(guideHtml.includes('API Used:'), `MailerSetupGuide renders API Used badge for ${slug}`);
			assert.ok(
				guideHtml.includes('target="_blank"') && guideHtml.includes('https://'),
				`MailerSetupGuide renders external dashboard/docs links for ${slug}`
			);
		}
	}
	assert.ok(MAILER_SETUP_GUIDES.sparkpost.api.includes('Bird Open Platform'), 'SparkPost guide documents Bird Open Platform API');
	assert.ok(MAILER_SETUP_GUIDES.outlook.api.includes('Microsoft Graph'), 'Outlook guide documents Microsoft Graph REST API');
	assert.ok(MAILER_SETUP_GUIDES.mandrill.api.includes('Mailchimp Transactional'), 'Mandrill guide documents Mailchimp Transactional API');

	// Verify Tailwind CSS animate-pulse skeleton states across all views.
	for (const skName of [
		'AppBootSkeleton',
		'DashboardSkeleton',
		'SettingsSkeleton',
		'LogsSkeleton',
		'LogDetailSkeleton',
		'ReportsSkeleton',
		'ToolsSkeleton',
	]) {
		const skHtml = renderToStaticMarkup(React.createElement(Skeletons[skName]));
		assert.ok(skHtml.includes('animate-pulse'), `${skName} renders Tailwind animate-pulse skeleton UI`);
	}

	// Render every lazy/initial view cleanly in SSR mode (initial loading / mount tree).
	for (const [name, Comp, props] of [
		['DashboardView', DashboardView, { bootstrap: sampleBootstrap, onNavigate: () => {}, notify: () => {} }],
		['SettingsView', SettingsView, { bootstrap: sampleBootstrap, activeTab: 'general', onTabChange: () => {}, onBootstrapRefresh: () => {}, notify: () => {} }],
		['LogsView', LogsView, { initialLogId: 0, notify: () => {} }],
		['ReportsView', ReportsView, { notify: () => {} }],
		['ToolsView', ToolsView, { bootstrap: sampleBootstrap, activeTab: 'test', onTabChange: () => {}, onBootstrapRefresh: () => {}, notify: () => {} }],
		['DocsViewOverview', DocsView, { bootstrap: sampleBootstrap, activeSubTab: 'overview', setActiveSubTab: () => {}, onNavigate: () => {}, notify: () => {} }],
		['DocsViewMailers', DocsView, { bootstrap: sampleBootstrap, activeSubTab: 'mailers', setActiveSubTab: () => {}, onNavigate: () => {}, notify: () => {} }],
		['DocsViewLogs', DocsView, { bootstrap: sampleBootstrap, activeSubTab: 'logs', setActiveSubTab: () => {}, onNavigate: () => {}, notify: () => {} }],
		['DocsViewAlerts', DocsView, { bootstrap: sampleBootstrap, activeSubTab: 'alerts', setActiveSubTab: () => {}, onNavigate: () => {}, notify: () => {} }],
		['DocsViewTools', DocsView, { bootstrap: sampleBootstrap, activeSubTab: 'tools', setActiveSubTab: () => {}, onNavigate: () => {}, notify: () => {} }],
		['DocsViewDeveloper', DocsView, { bootstrap: sampleBootstrap, activeSubTab: 'developer', setActiveSubTab: () => {}, onNavigate: () => {}, notify: () => {} }],
		['WizardView', WizardView, { bootstrap: sampleBootstrap, onComplete: () => {}, onBootstrapRefresh: () => {}, notify: () => {} }],
		['App', App, {}],
	]) {
		const html = renderToStaticMarkup(React.createElement(Comp, props));
		assert.equal(typeof html, 'string', `${name} rendered to HTML cleanly`);
		assert.ok(html.length > 20, `${name} produced non-empty HTML output`);
		if (name === 'LogsView') {
			assert.ok(html.includes('Live Auto-Sync') && html.includes('Refresh'), 'LogsView includes Live Auto-Sync toggle and manual Refresh button');
		}
		if (name === 'DocsViewOverview') {
			assert.ok(html.includes('dashboard.avif') && html.includes('WordPress Site Health Check') && html.includes('Duplicate Plugin Detector'), 'DocsView overview covers dashboard, Site Health, and duplicate plugin detector');
		}
		if (name === 'DocsViewMailers') {
			assert.ok(html.includes('settings-mailer.avif') && html.includes('Direct Sign-In') && html.includes('Amazon SES Verified Senders'), 'DocsView mailers covers 19 mailers, direct sign-in, and SES identities');
		}
		if (name === 'DocsViewLogs') {
			assert.ok(html.includes('email-log-drawer.avif') && html.includes('print-view.avif') && html.includes('Automatic Delivery &amp; Bounce Updates'), 'DocsView logs covers auto-sync, tracking, webhooks, verifiers, and print view');
		}
		if (name === 'DocsViewAlerts') {
			assert.ok(html.includes('settings-alerts.avif') && html.includes('26 Controls') && html.includes('Sending Limits (Rate Limiting)'), 'DocsView alerts covers 7 alert channels, queue, rate limiting, misc settings, and 26 controls');
		}
		if (name === 'DocsViewTools') {
			assert.ok(html.includes('tools-test-dns.avif') && html.includes('reports.avif') && html.includes('Queue Monitor'), 'DocsView tools covers test email, DNS, export, importers, debug events, queue monitor, and reports');
		}
		if (name === 'DocsViewDeveloper') {
			assert.ok(html.includes('CORE_SMTP_ON') && html.includes('wp core-smtp test') && html.includes('core_smtp_logs'), 'DocsView developer covers all constants, WP-CLI, REST routes, Abilities, and DB tables');
		}
	}

	// Verify notifyLogsUpdated / subscribeLogsUpdated pub-sub event bus cleanly.
	const { notifyLogsUpdated, subscribeLogsUpdated } = await import(pathToFileURL(path.join(SRC_DIR, 'api.js')).href);
	const origWin = globalThis.window;
	try {
		const listeners = {};
		let calls = 0;
		globalThis.window = {
			addEventListener: (ev, fn) => { listeners[ev] = listeners[ev] || []; listeners[ev].push(fn); },
			removeEventListener: (ev, fn) => { listeners[ev] = (listeners[ev] || []).filter((f) => f !== fn); },
			dispatchEvent: (ev) => { (listeners[ev.type] || []).forEach((fn) => fn(ev)); },
			localStorage: { setItem: () => {} },
		};
		const unsub = subscribeLogsUpdated(() => { calls++; });
		notifyLogsUpdated();
		assert.equal(calls, 1, 'subscribeLogsUpdated triggers callback when notifyLogsUpdated fires');
		unsub();
		notifyLogsUpdated();
		assert.equal(calls, 1, 'unsubscribe stops further log sync callbacks');
	} finally {
		globalThis.window = origWin;
	}
	} finally {
		fs.rmSync(tmpDir, { recursive: true, force: true });
	}
});

test('GitHub Pages Showcase SPA builds into docs/ and SSR-renders cleanly with React 19', async () => {
	const docsDir = path.join(PLUGIN_ROOT, 'docs');
	for (const reqFile of [
		'index.html',
		'.nojekyll',
		'showcase.css',
		'showcase.js',
		'assets/core-smtp-logo.svg',
		'assets/docs/dashboard.avif',
		'assets/mailers/sparkpost.svg',
	]) {
		assert.equal(fs.existsSync(path.join(docsDir, reqFile)), true, `docs/${reqFile} must exist`);
	}

	const scCss = fs.readFileSync(path.join(docsDir, 'showcase.css'), 'utf8');
	const scJs = fs.readFileSync(path.join(docsDir, 'showcase.js'), 'utf8');
	assert.ok(scCss.length > 5000, 'Showcase CSS bundle is non-trivial');
	assert.ok(scJs.length > 30000, 'Showcase JS bundle is non-trivial');

	const cacheRoot = path.join(PLUGIN_ROOT, 'node_modules', '.cache');
	fs.mkdirSync(cacheRoot, { recursive: true });
	const tmpDir = fs.mkdtempSync(path.join(cacheRoot, 'core-smtp-showcase-ssr-'));
	try {
		const outfile = path.join(tmpDir, 'showcase-app.mjs');
		await esbuild.build({
			entryPoints: [path.join(PLUGIN_ROOT, 'showcase', 'src', 'App.jsx')],
			bundle: true,
			format: 'esm',
			platform: 'node',
			jsx: 'automatic',
			outfile,
			packages: 'external',
		});
		const mod = await import(pathToFileURL(outfile).href);
		const html = renderToStaticMarkup(React.createElement(mod.default));
		assert.ok(
			html.includes('Core SMTP')
				&& html.includes('SparkPost (Bird Email)')
				&& html.includes('22')
				&& html.includes('Deliver Every WordPress Email')
				&& html.includes('AWS account requires payment card verification')
				&& html.includes('Microsoft / Azure account requires payment card verification'),
			'Showcase SPA renders Hero, 22 Mailers, Tour, Simulator, card-check statuses, and Dev reference cleanly'
		);
		const mailersSection = html.slice(html.indexOf('id="mailers"'));
		assert.ok(
			mailersSection.indexOf('Default PHP mail()') < mailersSection.indexOf('Postmark'),
			'Tested & Working mailers render before gated mailers in Showcase SPA grid'
		);
		assert.ok(
			html.indexOf('id="features"') < html.indexOf('id="alerts"')
				&& html.indexOf('id="alerts"') < html.indexOf('id="ui-tour"')
				&& html.indexOf('id="mailers"') < html.indexOf('id="cta-upgrade"')
				&& html.indexOf('id="cta-upgrade"') < html.indexOf('id="demo"'),
			'Full-width Alerts and Release CTA sections sit in expected vertical order cleanly'
		);
	} finally {
		fs.rmSync(tmpDir, { recursive: true, force: true });
	}
});
