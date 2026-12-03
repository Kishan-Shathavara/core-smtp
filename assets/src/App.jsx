import React, { useEffect, useState, useCallback, lazy, Suspense } from 'react';
import { apiRequest, getConfig } from './api';
import Shell from './components/Shell';
import { ToastContainer } from './components/UI';
import { AppBootSkeleton } from './components/Skeletons';

const DashboardView = lazy(() => import('./views/DashboardView'));
const SettingsView = lazy(() => import('./views/SettingsView'));
const LogsView = lazy(() => import('./views/LogsView'));
const ReportsView = lazy(() => import('./views/ReportsView'));
const ToolsView = lazy(() => import('./views/ToolsView'));
const DocsView = lazy(() => import('./views/DocsView'));
const WizardView = lazy(() => import('./views/WizardView'));

const PAGE_SLUGS = {
	dashboard: 'core-smtp',
	settings: 'core-smtp-settings',
	logs: 'core-smtp-logs',
	reports: 'core-smtp-reports',
	tools: 'core-smtp-tools',
	docs: 'core-smtp-docs',
};

function syncBrowserAndWpMenu(view, subTab = null) {
	if (typeof window === 'undefined' || !PAGE_SLUGS[view]) return;
	try {
		const url = new URL(window.location.href);
		url.searchParams.set('page', PAGE_SLUGS[view]);
		url.searchParams.delete('email_id');
		if ((view === 'settings' || view === 'tools' || view === 'docs') && subTab) {
			url.searchParams.set('tab', subTab);
		} else {
			url.searchParams.delete('tab');
		}
		window.history.replaceState({}, '', url.toString());

		const submenu = document.querySelector('#toplevel_page_core-smtp .wp-submenu');
		if (submenu) {
			submenu.querySelectorAll('li').forEach((li) => {
				li.classList.remove('current');
				const link = li.querySelector('a');
				if (link) {
					link.classList.remove('current');
					const href = link.getAttribute('href') || '';
					const match = href.includes(`page=${PAGE_SLUGS[view]}`) && (view !== 'dashboard' || !href.includes('core-smtp-'));
					if (match) {
						li.classList.add('current');
						link.classList.add('current');
					}
				}
			});
		}
	} catch {
		// Ignore URL/DOM sync failures in isolated test environments.
	}
}

export default function App() {
	const cfg = getConfig();
	const [activeView, setActiveView] = useState(
		cfg.wizardCompleted && cfg.initialView === 'wizard' ? 'dashboard' : cfg.initialView || 'dashboard'
	);
	const [settingsTab, setSettingsTab] = useState(cfg.initialView === 'settings' && cfg.initialTab ? cfg.initialTab : 'general');
	const [toolsTab, setToolsTab] = useState(cfg.initialView === 'tools' && cfg.initialTab ? cfg.initialTab : 'test');
	const [docsTab, setDocsTab] = useState(cfg.initialView === 'docs' && cfg.initialTab ? cfg.initialTab : 'overview');
	const [inspectLogId, setInspectLogId] = useState(cfg.initialLogId ? Number(cfg.initialLogId) : null);
	const [bootstrap, setBootstrap] = useState(null);
	const [toasts, setToasts] = useState([]);
	const [theme, setTheme] = useState(() => {
		try {
			return typeof window !== 'undefined' ? window.localStorage?.getItem('core_smtp_theme') || 'light' : 'light';
		} catch {
			return 'light';
		}
	});

	const notify = useCallback((message, type = 'info') => {
		const id = `${Date.now()}-${Math.random()}`;
		setToasts((prev) => [...prev, { id, message, type }]);
		setTimeout(() => {
			setToasts((prev) => prev.filter((t) => t.id !== id));
		}, 4500);
	}, []);

	const refreshBootstrap = useCallback(async () => {
		try {
			const res = await apiRequest('/admin/bootstrap');
			setBootstrap(res);
			if (res.theme && (res.theme === 'light' || res.theme === 'dark')) {
				setTheme(res.theme);
				try {
					window.localStorage?.setItem('core_smtp_theme', res.theme);
				} catch {
					// Ignore storage restrictions.
				}
			}
			if (res.wizard_completed) {
				setActiveView((cur) => (cur === 'wizard' ? 'dashboard' : cur));
			}
		} catch (e) {
			notify(e.message, 'error');
		}
	}, [notify]);

	const handleToggleTheme = useCallback(async () => {
		const next = theme === 'dark' ? 'light' : 'dark';
		setTheme(next);
		try {
			window.localStorage?.setItem('core_smtp_theme', next);
		} catch {
			// Ignore storage restrictions.
		}
		try {
			await apiRequest('/admin/settings', {
				method: 'POST',
				body: { general: { theme: next } },
			});
		} catch {
			// Optimistic local toggle still persists in localStorage cleanly.
		}
	}, [theme]);

	const handleSelectSite = useCallback(async (siteId) => {
		try {
			await apiRequest('/admin/multisite/select-site', {
				method: 'POST',
				body: { site_id: siteId },
			});
			await refreshBootstrap();
			notify(`Switched active Multisite target to Site #${siteId}.`, 'success');
		} catch (e) {
			notify(e.message, 'error');
		}
	}, [refreshBootstrap, notify]);

	useEffect(() => {
		refreshBootstrap();
	}, [refreshBootstrap]);

	const navigate = useCallback((view, subTab = null) => {
		if (view === 'wizard' && bootstrap?.wizard_completed) {
			setActiveView('dashboard');
			syncBrowserAndWpMenu('dashboard');
			return;
		}
		setActiveView(view);
		let resolvedSub = subTab;
		if (view === 'settings') {
			resolvedSub = subTab || settingsTab;
			if (subTab) setSettingsTab(subTab);
		} else if (view === 'tools') {
			resolvedSub = subTab || toolsTab;
			if (subTab) setToolsTab(subTab);
		} else if (view === 'docs') {
			resolvedSub = subTab || docsTab;
			if (subTab) setDocsTab(subTab);
		}
		syncBrowserAndWpMenu(view, resolvedSub);
	}, [bootstrap?.wizard_completed, settingsTab, toolsTab, docsTab]);

	const handleInspectLog = useCallback((logId) => {
		setInspectLogId(logId);
		setActiveView('logs');
		syncBrowserAndWpMenu('logs');
	}, []);

	const effectiveView = bootstrap?.wizard_completed && activeView === 'wizard' ? 'dashboard' : activeView;
	const activeSubTab =
		effectiveView === 'settings'
			? settingsTab
			: effectiveView === 'tools'
				? toolsTab
				: effectiveView === 'docs'
					? docsTab
					: null;

	return (
		<Shell
			activeView={effectiveView}
			activeSubTab={activeSubTab}
			onNavigate={navigate}
			bootstrap={bootstrap}
			theme={theme}
			onToggleTheme={handleToggleTheme}
			onSelectSite={handleSelectSite}
		>
			{!bootstrap ? (
				<AppBootSkeleton />
			) : (
				<Suspense fallback={<AppBootSkeleton />}>
					{effectiveView === 'dashboard' && (
						<DashboardView onNavigate={navigate} onInspectLog={handleInspectLog} notify={notify} />
					)}
					{effectiveView === 'settings' && (
						<SettingsView
							bootstrap={bootstrap}
							activeSubTab={settingsTab}
							setActiveSubTab={(tab) => navigate('settings', tab)}
							notify={notify}
							refreshBootstrap={refreshBootstrap}
						/>
					)}
					{effectiveView === 'logs' && (
						<LogsView inspectLogId={inspectLogId} setInspectLogId={setInspectLogId} notify={notify} />
					)}
					{effectiveView === 'reports' && <ReportsView bootstrap={bootstrap} notify={notify} />}
					{effectiveView === 'tools' && (
						<ToolsView
							bootstrap={bootstrap}
							activeSubTab={toolsTab}
							setActiveSubTab={(tab) => navigate('tools', tab)}
							notify={notify}
						/>
					)}
					{effectiveView === 'docs' && (
						<DocsView
							bootstrap={bootstrap}
							activeSubTab={docsTab}
							setActiveSubTab={(tab) => navigate('docs', tab)}
							onNavigate={navigate}
							notify={notify}
						/>
					)}
					{effectiveView === 'wizard' && (
						<WizardView
							bootstrap={bootstrap}
							onNavigate={navigate}
							notify={notify}
							refreshBootstrap={refreshBootstrap}
						/>
					)}
				</Suspense>
			)}
			<ToastContainer toasts={toasts} onDismiss={(id) => setToasts((prev) => prev.filter((t) => t.id !== id))} />
		</Shell>
	);
}
