import React from 'react';
import { CheckCircle2, AlertTriangle, XCircle, Info, X, Loader2, Lock, Check, Minus } from 'lucide-react';

export function Card({ title, subtitle, icon: Icon, headerLeft = null, action, children, className = '', bodyClassName = '', style = undefined }) {
	return (
		<section
			style={style}
			className={`bg-white border border-zinc-200/85 rounded-2xl shadow-[0_1px_2px_rgba(24,24,27,0.04)] overflow-hidden flex flex-col ${className}`}
		>
			{(title || action || headerLeft) && (
				<div className="px-6 py-4 border-b border-zinc-100 flex flex-wrap items-center justify-between gap-3 shrink-0">
					<div className="flex items-center gap-2.5 min-w-0">
						{headerLeft}
						{Icon && (
							<span className="w-8 h-8 rounded-xl bg-violet-50 text-violet-700 border border-violet-100 flex items-center justify-center shrink-0">
								<Icon className="w-4 h-4" />
							</span>
						)}
						<div className="min-w-0">
							{title && <h2 className="text-[15px] font-semibold text-zinc-900 tracking-tight m-0">{title}</h2>}
							{subtitle && <p className="text-xs text-zinc-500 mt-0.5 mb-0">{subtitle}</p>}
						</div>
					</div>
					{action && <div className="flex items-center gap-2">{action}</div>}
				</div>
			)}
			<div className={`p-6 flex-1 min-h-0 ${bodyClassName}`}>{children}</div>
		</section>
	);
}

export function Button({
	variant = 'primary',
	size = 'md',
	loading = false,
	disabled = false,
	href = null,
	children,
	className = '',
	type = 'button',
	...props
}) {
	const variants = {
		primary: 'bg-violet-600 text-white hover:bg-violet-700 border-violet-600 hover:border-violet-700 shadow-xs',
		secondary: 'bg-white text-zinc-700 hover:bg-zinc-50 hover:text-zinc-900 border-zinc-300 shadow-xs',
		danger: 'bg-rose-600 text-white hover:bg-rose-700 border-rose-600 hover:border-rose-700 shadow-xs',
		dangerOutline: 'bg-rose-50/70 text-rose-700 hover:bg-rose-100/80 hover:text-rose-800 border-rose-200 hover:border-rose-300 shadow-2xs',
		ghost: 'bg-zinc-50 text-zinc-700 hover:bg-zinc-100 hover:text-zinc-900 border-zinc-200 hover:border-zinc-300 shadow-2xs',
		success: 'bg-emerald-600 text-white hover:bg-emerald-700 border-emerald-600 hover:border-emerald-700 shadow-xs',
		dark: 'bg-zinc-900 text-white hover:bg-zinc-800 border-zinc-900 shadow-xs',
	};
	const sizes = {
		sm: 'px-3 py-1.5 text-xs',
		md: 'px-4 py-2 text-sm',
		lg: 'px-5 py-2.5 text-sm',
	};

	const cls = `inline-flex items-center justify-center gap-1.5 font-medium leading-snug rounded-xl border border-solid transition-all cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed ${variants[variant] || variants.primary} ${sizes[size] || sizes.md} ${className}`;

	if (href) {
		return (
			<a href={href} className={`${cls} no-underline`} {...props}>
				{loading && <Loader2 className="w-4 h-4 animate-spin shrink-0" />}
				{children}
			</a>
		);
	}

	return (
		<button
			type={type}
			disabled={disabled || loading}
			className={cls}
			{...props}
		>
			{loading && <Loader2 className="w-4 h-4 animate-spin shrink-0" />}
			{children}
		</button>
	);
}

export function StatusBadge({ status, label, title }) {
	const map = {
		3: 'bg-emerald-50 text-emerald-700 border-emerald-200/80',
		1: 'bg-violet-50 text-violet-700 border-violet-200/80',
		2: 'bg-amber-50 text-amber-700 border-amber-200/80',
		0: 'bg-rose-50 text-rose-700 border-rose-200/80',
		4: 'bg-zinc-100 text-zinc-700 border-zinc-200',
	};
	const dot = {
		3: 'bg-emerald-500',
		1: 'bg-violet-600',
		2: 'bg-amber-500',
		0: 'bg-rose-500',
		4: 'bg-zinc-400',
	};
	const cls = map[Number(status)] || map[4];
	const dotCls = dot[Number(status)] || dot[4];
	return (
		<span
			title={title || undefined}
			className={`inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-medium border ${cls}${title ? ' cursor-help' : ''}`}
		>
			<span className={`w-1.5 h-1.5 rounded-full ${dotCls}`} />
			{label}
		</span>
	);
}

export function Toggle({ checked, onChange, label, description, disabled = false }) {
	const isOn = Boolean(checked);
	return (
		<label className={`flex items-start gap-3 ${disabled ? 'opacity-55 cursor-not-allowed' : 'cursor-pointer'}`}>
			<button
				type="button"
				role="switch"
				aria-checked={isOn}
				disabled={disabled}
				onClick={() => !disabled && onChange(!isOn)}
				className={`relative inline-flex h-5 w-9 shrink-0 items-center rounded-full border p-0 leading-none transition-all cursor-pointer mt-0.5 ${
					isOn
						? 'bg-violet-600 border-violet-600 hover:bg-violet-700 shadow-xs'
						: 'bg-zinc-200/90 border-zinc-300 hover:border-violet-400'
				}`}
			>
				<span
					className={`inline-block h-3.5 w-3.5 transform rounded-full bg-white shadow-xs transition-transform ${
						isOn ? 'translate-x-[18px]' : 'translate-x-[2px]'
					}`}
				/>
			</button>
			{(label || description) && (
				<span className="flex flex-col">
					{label && <span className="text-sm font-medium text-zinc-800 leading-snug">{label}</span>}
					{description && <span className="text-xs text-zinc-500 mt-0.5">{description}</span>}
				</span>
			)}
		</label>
	);
}

export function Checkbox({
	checked,
	indeterminate = false,
	onChange,
	label,
	description,
	disabled = false,
	size = 'md',
	ariaLabel,
}) {
	const isChecked = Boolean(checked);
	const isActive = isChecked || indeterminate;
	const boxDim = size === 'sm' ? 'w-4 h-4' : 'w-[18px] h-[18px]';
	const iconDim = size === 'sm' ? 'w-3 h-3' : 'w-3.5 h-3.5';

	const control = (
		<button
			type="button"
			role="checkbox"
			aria-checked={indeterminate ? 'mixed' : isChecked}
			aria-label={ariaLabel || label}
			disabled={disabled}
			onClick={(e) => {
				e.stopPropagation();
				if (!disabled) onChange(!isChecked);
			}}
			className={`inline-flex ${boxDim} shrink-0 items-center justify-center rounded-md border p-0 leading-none transition-all cursor-pointer ${
				isActive
					? 'bg-violet-600 border-violet-600 hover:bg-violet-700 text-white shadow-xs'
					: 'bg-white border-zinc-300 hover:border-violet-500 text-transparent'
			} ${disabled ? 'opacity-55 cursor-not-allowed' : ''}`}
		>
			{indeterminate ? (
				<Minus className={`${iconDim} shrink-0 stroke-[2.75]`} />
			) : isChecked ? (
				<Check className={`${iconDim} shrink-0 stroke-[2.75]`} />
			) : null}
		</button>
	);

	if (!label && !description) {
		return control;
	}

	return (
		<label className={`flex items-start gap-2.5 ${disabled ? 'opacity-55 cursor-not-allowed' : 'cursor-pointer'}`}>
			<span className="mt-0.5 inline-flex">{control}</span>
			<span className="flex flex-col">
				{label && <span className="text-sm font-medium text-zinc-800 leading-snug">{label}</span>}
				{description && <span className="text-xs text-zinc-500 mt-0.5">{description}</span>}
			</span>
		</label>
	);
}

export function Field({ label, hint, locked = false, children }) {
	return (
		<div className="space-y-1.5">
			{label && (
				<div className="flex items-center justify-between gap-2">
					<label className="block text-sm font-medium text-zinc-700">{label}</label>
					{locked && (
						<span className="inline-flex items-center gap-1 text-[11px] font-medium px-2 py-0.5 rounded-md bg-amber-50 text-amber-700 border border-amber-200">
							<Lock className="w-3 h-3" /> Locked in wp-config.php
						</span>
					)}
				</div>
			)}
			{children}
			{hint && <p className="text-xs text-zinc-500 m-0">{hint}</p>}
		</div>
	);
}

export function StatCard({ label, value, sub, tone = 'violet', icon: Icon }) {
	const tones = {
		violet: 'text-violet-700 bg-violet-50 border-violet-100',
		teal: 'text-violet-700 bg-violet-50 border-violet-100',
		indigo: 'text-violet-700 bg-violet-50 border-violet-100',
		blue: 'text-violet-700 bg-violet-50 border-violet-100',
		emerald: 'text-emerald-700 bg-emerald-50 border-emerald-100',
		red: 'text-rose-600 bg-rose-50 border-rose-100',
		amber: 'text-amber-700 bg-amber-50 border-amber-100',
		slate: 'text-zinc-600 bg-zinc-100 border-zinc-200/70',
	};
	return (
		<div className="bg-white border border-zinc-200/85 rounded-2xl p-5 shadow-[0_1px_2px_rgba(24,24,27,0.04)] flex items-start justify-between gap-3 transition-shadow hover:shadow-sm">
			<div>
				<p className="text-[11px] font-semibold uppercase tracking-wider text-zinc-500 m-0">{label}</p>
				<p className="text-2xl font-bold text-zinc-950 tabular-nums mt-1.5 mb-0 tracking-tight">{value}</p>
				{sub && <p className="text-xs text-zinc-500 mt-1 mb-0">{sub}</p>}
			</div>
			{Icon && (
				<div className={`p-2.5 rounded-xl border ${tones[tone] || tones.violet}`}>
					<Icon className="w-5 h-5" />
				</div>
			)}
		</div>
	);
}

export function ToastContainer({ toasts, onDismiss }) {
	if (!toasts.length) return null;
	const styles = {
		success: { cls: 'bg-zinc-950 text-white border-emerald-500/40', iconCls: 'text-emerald-400', Icon: CheckCircle2 },
		error: { cls: 'bg-zinc-950 text-white border-rose-500/40', iconCls: 'text-rose-400', Icon: XCircle },
		warning: { cls: 'bg-zinc-950 text-white border-amber-500/40', iconCls: 'text-amber-400', Icon: AlertTriangle },
		info: { cls: 'bg-zinc-950 text-white border-violet-500/40', iconCls: 'text-violet-400', Icon: Info },
	};
	return (
		<div className="fixed bottom-5 right-5 z-50 flex flex-col gap-2 max-w-sm w-full pointer-events-none">
			{toasts.map((t) => {
				const cfg = styles[t.type] || styles.info;
				const Icon = cfg.Icon;
				return (
					<div
						key={t.id}
						role="status"
						className={`pointer-events-auto flex items-start gap-2.5 px-4 py-3 rounded-xl border shadow-xl text-sm ${cfg.cls}`}
					>
						<Icon className={`w-4 h-4 shrink-0 mt-0.5 ${cfg.iconCls}`} />
						<span className="flex-1">{t.message}</span>
						<button
							type="button"
							onClick={() => onDismiss(t.id)}
							className="opacity-70 hover:opacity-100 cursor-pointer bg-transparent border-0 text-current p-0"
						>
							<X className="w-4 h-4" />
						</button>
					</div>
				);
			})}
		</div>
	);
}

export function ConfirmModal({ open, title, message, confirmLabel = 'Confirm', variant = 'danger', onConfirm, onCancel }) {
	if (!open) return null;
	return (
		<div className="fixed inset-0 z-50 flex items-center justify-center bg-zinc-950/60 backdrop-blur-xs p-4">
			<div className="bg-white rounded-2xl border border-zinc-200 shadow-2xl max-w-md w-full p-6 flex flex-col gap-4">
				<h3 className="text-base font-semibold text-zinc-900 m-0">{title}</h3>
				<p className="text-sm text-zinc-600 m-0">{message}</p>
				<div className="flex justify-end gap-2 pt-2">
					<Button variant="secondary" onClick={onCancel}>Cancel</Button>
					<Button variant={variant} onClick={onConfirm}>{confirmLabel}</Button>
				</div>
			</div>
		</div>
	);
}

export function Skeleton({ className = 'h-24 w-full' }) {
	return <div className={`animate-pulse bg-zinc-200/80 rounded-xl ${className}`} />;
}
