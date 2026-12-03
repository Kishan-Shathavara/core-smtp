/**
 * Lightweight WordPress i18n helper wrapping `wp.i18n` with safe fallback in SSR/standalone environments.
 */

export function __(text) {
	const fn = typeof window !== 'undefined' ? window?.wp?.i18n?.__ : null;
	return typeof fn === 'function' ? fn(text, 'core-smtp') : text;
}

export function _n(single, plural, number) {
	const fn = typeof window !== 'undefined' ? window?.wp?.i18n?._n : null;
	if (typeof fn === 'function') {
		return fn(single, plural, Number(number), 'core-smtp');
	}
	return Number(number) === 1 ? single : plural;
}

export function sprintf(format, ...args) {
	const fn = typeof window !== 'undefined' ? window?.wp?.i18n?.sprintf : null;
	if (typeof fn === 'function') {
		return fn(format, ...args);
	}
	let i = 0;
	return String(format).replace(/%[sd]/g, () => (i < args.length ? String(args[i++]) : ''));
}
