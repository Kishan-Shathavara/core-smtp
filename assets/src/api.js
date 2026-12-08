/**
 * WordPress REST API client for Core SMTP React SPA.
 */
export function getConfig() {
	const win = typeof window !== 'undefined' ? window : {};
	return win.coreSmtpApp || {
		restUrl: '/wp-json/core-smtp/v1',
		nonce: '',
		initialView: 'dashboard',
		initialTab: 'general',
	};
}

export async function apiRequest(path, { method = 'GET', body = null } = {}) {
	const { restUrl, nonce, isNetworkAdmin } = getConfig();
	const base = restUrl.replace(/\/$/, '');
	const cleanPath = path.startsWith('/') ? path : `/${path}`;
	const url = `${base}${cleanPath}`;

	const headers = {
		'X-WP-Nonce': nonce,
		Accept: 'application/json',
	};
	if (isNetworkAdmin) {
		headers['X-Core-SMTP-Network-Admin'] = '1';
	}

	const opts = {
		method,
		credentials: 'same-origin',
		headers,
	};

	if (body !== null && method !== 'GET') {
		headers['Content-Type'] = 'application/json';
		opts.body = JSON.stringify(body);
	}

	const res = await fetch(url, opts);
	const text = await res.text();
	let data = {};
	try {
		data = text ? JSON.parse(text) : {};
	} catch {
		data = { message: text || `HTTP ${res.status}` };
	}

	if (!res.ok) {
		const errMsg = data?.message || data?.error || `Request failed (${res.status})`;
		throw new Error(errMsg);
	}

	return data;
}

const LOGS_CHANNEL_NAME = 'core-smtp-logs';
const LOGS_EVENT_NAME = 'core-smtp:logs-updated';
const LOGS_STORAGE_KEY = 'core_smtp_logs_ping';

/**
 * Notify any mounted or cross-tab Email Log views that email log records changed.
 */
export function notifyLogsUpdated() {
	if (typeof window === 'undefined') return;
	try {
		window.dispatchEvent(new CustomEvent(LOGS_EVENT_NAME));
	} catch {
		// Ignore CustomEvent failures.
	}
	try {
		if (typeof BroadcastChannel !== 'undefined') {
			const bc = new BroadcastChannel(LOGS_CHANNEL_NAME);
			bc.postMessage({ ts: Date.now() });
			bc.close();
		}
	} catch {
		// Ignore BroadcastChannel unavailability.
	}
	try {
		window.localStorage?.setItem(LOGS_STORAGE_KEY, String(Date.now()));
	} catch {
		// Ignore storage restrictions.
	}
}

/**
 * Subscribe to same-tab and cross-tab email log update notifications.
 *
 * @param {Function} onUpdate Callback invoked when logs update.
 * @returns {Function} Unsubscribe cleanup callback.
 */
export function subscribeLogsUpdated(onUpdate) {
	if (typeof window === 'undefined' || typeof onUpdate !== 'function') {
		return () => {};
	}
	const onCustom = () => onUpdate();
	const onStorage = (e) => {
		if (e.key === LOGS_STORAGE_KEY) onUpdate();
	};
	window.addEventListener(LOGS_EVENT_NAME, onCustom);
	window.addEventListener('storage', onStorage);

	let bc = null;
	try {
		if (typeof BroadcastChannel !== 'undefined') {
			bc = new BroadcastChannel(LOGS_CHANNEL_NAME);
			bc.onmessage = () => onUpdate();
		}
	} catch {
		bc = null;
	}

	return () => {
		window.removeEventListener(LOGS_EVENT_NAME, onCustom);
		window.removeEventListener('storage', onStorage);
		try {
			bc?.close();
		} catch {
			// Ignore close errors.
		}
	};
}
