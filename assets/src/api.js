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
	const { restUrl, nonce } = getConfig();
	const base = restUrl.replace(/\/$/, '');
	const cleanPath = path.startsWith('/') ? path : `/${path}`;
	const url = `${base}${cleanPath}`;

	const headers = {
		'X-WP-Nonce': nonce,
		Accept: 'application/json',
	};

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
