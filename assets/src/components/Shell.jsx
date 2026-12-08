import React, { useState } from 'react';
import {
	LayoutDashboard,
	Settings,
	Mail,
	BarChart3,
	Wrench,
	Send,
	AlertTriangle,
	CheckCircle2,
	Menu,
	X,
	ChevronRight,
	Layers,
	GitBranch,
	FileText,
	Bell,
	Sliders,
	Cog,
	Download,
	Upload,
	Bug,
	Clock,
	ShieldAlert,
	BookOpen,
	Terminal,
	Activity,
	Sun,
	Moon,
	Globe,
} from 'lucide-react';
import { Button } from './UI';
import MailerLogo from './MailerLogo';
import { __ } from '../utils/i18n';

export const SETTINGS_SUB_ITEMS = [
	{ id: 'general', label: 'Primary Mailer', icon: Mail },
	{ id: 'connections', label: 'Connections', icon: Layers },
	{ id: 'routing', label: 'Smart Routing', icon: GitBranch },
	{ id: 'logs', label: 'Logging & Webhooks', icon: FileText },
	{ id: 'alerts', label: 'Alerts', icon: Bell },
	{ id: 'control', label: 'Email Controls', icon: Sliders },
	{ id: 'misc', label: 'Misc & Rate Limits', icon: Cog },
];

export const TOOLS_SUB_ITEMS = [
	{ id: 'test', label: 'Test Email & DNS', icon: Send },
	{ id: 'export', label: 'Export Logs', icon: Download },
	{ id: 'importers', label: 'Importers', icon: Upload },
	{ id: 'debug-events', label: 'Debug Events', icon: Bug },
	{ id: 'queue', label: 'Queue Monitor', icon: Clock },
	{ id: 'suppressions', label: 'Suppressions', icon: ShieldAlert },
];

export const DOCS_SUB_ITEMS = [
	{ id: 'overview', label: 'Getting Started', icon: LayoutDashboard },
	{ id: 'mailers', label: 'Email Providers', icon: Layers },
	{ id: 'logs', label: 'Logs & Print', icon: Activity },
	{ id: 'alerts', label: 'Alerts & Blocking', icon: Bell },
	{ id: 'tools', label: 'Test, DNS & Reports', icon: Wrench },
	{ id: 'developer', label: 'Advanced & CLI', icon: Terminal },
];

const NAV_ITEMS = [
	{ id: 'dashboard', label: 'Dashboard', icon: LayoutDashboard },
	{ id: 'settings', label: 'Settings', icon: Settings, children: SETTINGS_SUB_ITEMS },
	{ id: 'logs', label: 'Email Log', icon: Mail },
	{ id: 'reports', label: 'Reports', icon: BarChart3 },
	{ id: 'tools', label: 'Tools', icon: Wrench, children: TOOLS_SUB_ITEMS },
	{ id: 'docs', label: 'Documentation', icon: BookOpen, children: DOCS_SUB_ITEMS },
];

function SidebarContent({ activeView, activeSubTab, onNavigate, bootstrap, onSelectSite, onCloseMobile }) {
	const primary = (bootstrap?.connections || []).find((c) => c.is_primary);

	const handleNav = (view, subTab = null) => {
		onNavigate(view, subTab);
		if (onCloseMobile) onCloseMobile();
	};

	return (
		<div className="flex flex-col h-full">
			<div className="px-5 py-5 border-b border-zinc-100">
				<div className="flex items-center gap-3">
					<div className="w-9 h-9 rounded-xl bg-gradient-to-br from-violet-600 to-fuchsia-600 text-white flex items-center justify-center shadow-xs shrink-0">
						<Mail className="w-4.5 h-4.5" />
					</div>
					<div className="min-w-0">
						<div className="flex items-center gap-2">
							<span className="text-[15px] font-bold tracking-tight text-zinc-950 truncate">Core SMTP</span>
							<span className="text-[10px] font-semibold px-1.5 py-0.5 rounded-md bg-violet-50 text-violet-700 border border-violet-200/80 tabular-nums">
								v{bootstrap?.version || '5.2.0'}
							</span>
						</div>
						<p className="text-xs text-zinc-500 m-0 truncate">{bootstrap?.site_domain || 'WordPress Mail Engine'}</p>
					</div>
				</div>
			</div>

			<nav className="flex-1 overflow-y-auto px-3 py-4 space-y-1" aria-label="Core SMTP Sidebar">
				{bootstrap?.is_multisite && !bootstrap?.network_wide && (bootstrap?.multisite_sites?.length || 0) > 1 && (
					<div className="mb-3 px-2 py-2 rounded-xl bg-zinc-50 border border-zinc-200/80 space-y-1">
						<label htmlFor="core-smtp-subsite-select" className="flex items-center gap-1.5 text-[10px] font-semibold uppercase tracking-wider text-zinc-500">
							<Globe className="w-3 h-3" /> {__('Inspect Subsite')}
						</label>
						<select
							id="core-smtp-subsite-select"
							value={Number(bootstrap.selected_site_id || 1)}
							onChange={(e) => onSelectSite?.(Number(e.target.value))}
							className="w-full rounded-lg border border-zinc-300 bg-white px-2.5 py-1 text-xs text-zinc-800"
						>
							{bootstrap.multisite_sites.map((st) => (
								<option key={st.id} value={st.id}>
									{st.name} ({st.domain})
								</option>
							))}
						</select>
					</div>
				)}
				<p className="px-3 pb-1 text-[10px] font-semibold uppercase tracking-wider text-zinc-400 m-0">
					{__('Workspace')}
				</p>
				{NAV_ITEMS.map((item) => {
					const Icon = item.icon;
					const isActiveView = activeView === item.id;
					const hasChildren = Boolean(item.children?.length);

					return (
						<div key={item.id} className="space-y-1">
							<button
								type="button"
								onClick={() => handleNav(item.id, hasChildren ? item.children[0].id : null)}
								aria-current={isActiveView && !hasChildren ? 'page' : undefined}
								className={`w-full flex items-center justify-between gap-2.5 px-3 py-2.5 rounded-xl text-sm font-medium border transition-all cursor-pointer text-left ${
									isActiveView
										? 'bg-violet-50/90 text-violet-900 border-violet-200/80 shadow-[0_1px_2px_rgba(109,40,217,0.06)]'
										: 'bg-transparent text-zinc-600 border-transparent hover:bg-zinc-100/80 hover:text-zinc-900'
								}`}
							>
								<span className="flex items-center gap-2.5 min-w-0">
									<Icon className={`w-4 h-4 shrink-0 ${isActiveView ? 'text-violet-700' : 'text-zinc-400'}`} />
									<span className="truncate">{__(item.label)}</span>
								</span>
								{hasChildren && (
									<ChevronRight
										className={`w-3.5 h-3.5 shrink-0 transition-transform ${
											isActiveView ? 'rotate-90 text-violet-600' : 'text-zinc-400'
										}`}
									/>
								)}
							</button>

							{hasChildren && isActiveView && (
								<div className="ml-4 pl-3 border-l border-zinc-200 space-y-0.5 py-0.5">
									{item.children.map((sub) => {
										const SubIcon = sub.icon;
										const isSubActive = activeSubTab === sub.id;
										return (
											<button
												key={sub.id}
												type="button"
												onClick={() => handleNav(item.id, sub.id)}
												aria-current={isSubActive ? 'page' : undefined}
												className={`w-full flex items-center gap-2 px-2.5 py-2 rounded-lg text-[13px] border-0 transition-colors cursor-pointer text-left ${
													isSubActive
														? 'bg-violet-600 text-white font-medium shadow-xs'
														: 'bg-transparent text-zinc-600 hover:bg-zinc-100 hover:text-zinc-900'
												}`}
											>
												<SubIcon className={`w-3.5 h-3.5 shrink-0 ${isSubActive ? 'text-violet-100' : 'text-zinc-400'}`} />
												<span className="truncate">{__(sub.label)}</span>
											</button>
										);
									})}
								</div>
							)}
						</div>
					);
				})}
			</nav>

			<div className="p-3.5 border-t border-zinc-100 space-y-3 bg-zinc-50/60">
				{primary && (
					<button
						type="button"
						onClick={() => handleNav('settings', 'general')}
						className="w-full flex items-center justify-between gap-2 p-2.5 rounded-xl bg-white border border-zinc-200/80 hover:border-violet-300 transition-colors cursor-pointer text-left"
					>
						<div className="flex items-center gap-2.5 min-w-0">
							<MailerLogo slug={primary.mailer} size="sm" />
							<div className="min-w-0">
								<span className="block text-[10px] font-semibold uppercase tracking-wider text-zinc-400">
									{__('Active Transport')}
								</span>
								<span className="block text-xs font-semibold text-zinc-800 truncate">{primary.title}</span>
							</div>
						</div>
						{primary.has_error ? (
							<AlertTriangle className="w-4 h-4 text-rose-500 shrink-0" />
						) : (
							<CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
						)}
					</button>
				)}
				<Button
					variant="primary"
					size="sm"
					className="w-full justify-center"
					onClick={() => handleNav('tools', 'test')}
				>
					<Send className="w-3.5 h-3.5" />
					{__('Send Test Email')}
				</Button>
			</div>
		</div>
	);
}

export default function Shell({ activeView, activeSubTab, onNavigate, bootstrap, theme = 'light', onToggleTheme, onSelectSite, children }) {
	const [mobileOpen, setMobileOpen] = useState(false);
	const primary = (bootstrap?.connections || []).find((c) => c.is_primary);
	const isWizard = activeView === 'wizard';

	const currentParent = NAV_ITEMS.find((i) => i.id === activeView);
	const currentChild = currentParent?.children?.find((s) => s.id === activeSubTab);

	if (isWizard) {
		return (
			<div className={`min-h-screen bg-[#F7F7FA] text-zinc-900 -ml-5 sm:-ml-5 pb-14 ${theme === 'dark' ? 'core-smtp-dark' : ''}`}>
				<header className="bg-white border-b border-zinc-200/85 sticky top-8 z-30">
					<div className="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-3.5 flex items-center justify-between gap-3">
						<div className="flex items-center gap-3">
							<div className="w-9 h-9 rounded-xl bg-gradient-to-br from-violet-600 to-fuchsia-600 text-white flex items-center justify-center shadow-xs">
								<Mail className="w-4.5 h-4.5" />
							</div>
							<div>
								<div className="flex items-center gap-2">
									<span className="text-[15px] font-bold tracking-tight text-zinc-950">Core SMTP</span>
									<span className="text-[10px] font-semibold px-1.5 py-0.5 rounded-md bg-violet-50 text-violet-700 border border-violet-200/80 tabular-nums">
										v{bootstrap?.version || '5.2.0'}
									</span>
								</div>
								<p className="text-xs text-zinc-500 m-0">{bootstrap?.site_domain || 'WordPress Mail Engine'}</p>
							</div>
						</div>
					</div>
				</header>
				<main className="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 pt-8">{children}</main>
			</div>
		);
	}

	return (
		<div className={`min-h-screen bg-[#F7F7FA] text-zinc-900 -ml-5 sm:-ml-5 flex flex-col md:flex-row ${theme === 'dark' ? 'core-smtp-dark' : ''}`}>
			{/* Desktop Vertical Sidebar */}
			<aside className="hidden md:flex md:w-64 md:flex-col shrink-0 bg-white border-r border-zinc-200/85 md:sticky md:top-8 md:h-[calc(100vh-2rem)] z-20">
				<SidebarContent
					activeView={activeView}
					activeSubTab={activeSubTab}
					onNavigate={onNavigate}
					bootstrap={bootstrap}
					onSelectSite={onSelectSite}
				/>
			</aside>

			{/* Mobile Slide-Over Drawer */}
			{mobileOpen && (
				<div
					className="core-smtp-drawer-backdrop fixed inset-0 z-50 flex md:hidden bg-zinc-950/50 backdrop-blur-xs"
					onClick={() => setMobileOpen(false)}
				>
					<aside
						className="w-72 max-w-[85vw] bg-white h-full shadow-2xl border-r border-zinc-200 flex flex-col overflow-hidden"
						onClick={(e) => e.stopPropagation()}
					>
						<div className="flex items-center justify-end px-3 pt-3 md:hidden">
							<button
								type="button"
								onClick={() => setMobileOpen(false)}
								aria-label="Close navigation menu"
								className="p-1.5 rounded-lg text-zinc-500 hover:bg-zinc-100 bg-transparent border-0 cursor-pointer"
							>
								<X className="w-5 h-5" />
							</button>
						</div>
						<SidebarContent
							activeView={activeView}
							activeSubTab={activeSubTab}
							onNavigate={onNavigate}
							bootstrap={bootstrap}
							onSelectSite={onSelectSite}
							onCloseMobile={() => setMobileOpen(false)}
						/>
					</aside>
				</div>
			)}

			{/* Main Content Area */}
			<div className="flex-1 min-w-0 flex flex-col">
				<header className="bg-white/95 backdrop-blur-xs border-b border-zinc-200/85 sticky top-8 z-20 px-4 sm:px-6 lg:px-8 py-3">
					<div className="max-w-6xl mx-auto flex items-center justify-between gap-3">
						<div className="flex items-center gap-3 min-w-0">
							<button
								type="button"
								onClick={() => setMobileOpen(true)}
								aria-expanded={mobileOpen}
								aria-label="Open navigation menu"
								className="md:hidden p-2 rounded-xl border border-zinc-200 bg-white text-zinc-700 hover:bg-zinc-50 cursor-pointer"
							>
								<Menu className="w-4 h-4" />
							</button>
							<div className="flex items-center gap-1.5 text-sm min-w-0">
								<span className="font-semibold text-zinc-950 truncate">
									{__(currentParent?.label || 'Dashboard')}
								</span>
								{currentChild && (
									<>
										<ChevronRight className="w-4 h-4 text-zinc-400 shrink-0" />
										<span className="font-medium text-violet-700 truncate">{__(currentChild.label)}</span>
									</>
								)}
							</div>
						</div>

						<div className="flex items-center gap-2 shrink-0">
							{typeof onToggleTheme === 'function' && (
								<button
									type="button"
									onClick={onToggleTheme}
									aria-label={theme === 'dark' ? __('Switch to Light Mode') : __('Switch to Dark Mode')}
									title={theme === 'dark' ? __('Switch to Light Mode') : __('Switch to Dark Mode')}
									className="p-2 rounded-xl border border-zinc-200 bg-white text-zinc-600 hover:bg-zinc-100 cursor-pointer flex items-center justify-center"
								>
									{theme === 'dark' ? <Sun className="w-4 h-4 text-amber-400" /> : <Moon className="w-4 h-4" />}
								</button>
							)}
							{primary && (
								<div className="hidden sm:flex items-center gap-2 text-xs text-zinc-600 bg-zinc-50 border border-zinc-200/80 pl-1.5 pr-3 py-1 rounded-xl">
									<MailerLogo slug={primary.mailer} size="xs" />
									<span className="font-medium text-zinc-800">{primary.title}</span>
									<span
										className={`w-2 h-2 rounded-full ${
											primary.has_error ? 'bg-rose-500' : primary.complete ? 'bg-emerald-500' : 'bg-amber-500'
										}`}
									/>
								</div>
							)}
						</div>
					</div>
				</header>

				<main className="flex-1 p-4 sm:p-6 lg:p-8">
					<div className="max-w-6xl mx-auto">{children}</div>
				</main>
			</div>
		</div>
	);
}
