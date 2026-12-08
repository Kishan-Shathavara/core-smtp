import React, { useState } from 'react';

const SIZES = {
	xs: 'w-6 h-6 rounded-md',
	sm: 'w-8 h-8 rounded-lg',
	md: 'w-10 h-10 rounded-xl',
	lg: 'w-12 h-12 rounded-2xl',
};

const ICON_SIZES = {
	xs: 'w-4 h-4',
	sm: 'w-5 h-5',
	md: 'w-6 h-6',
	lg: 'w-7 h-7',
};

const BRANDS = {
	mail: { bg: 'bg-slate-100 text-slate-700 border-slate-200', title: 'PHP Mail' },
	'wp-mail-external': { bg: 'bg-sky-50 text-sky-700 border-sky-200', title: 'External wp_mail()' },
	smtp: { bg: 'bg-indigo-50 text-indigo-700 border-indigo-200', title: 'SMTP Relay' },
	sendlayer: { bg: 'core-smtp-logo-tile bg-white border-zinc-200/90', file: 'sendlayer.webp', title: 'SendLayer' },
	smtpcom: { bg: 'core-smtp-logo-tile bg-white border-zinc-200/90', file: 'smtpcom.webp', title: 'SMTP.com' },
	brevo: { bg: 'core-smtp-logo-tile bg-white border-zinc-200/90', file: 'brevo.webp', title: 'Brevo' },
	amazonses: { bg: 'core-smtp-logo-tile bg-white border-zinc-200/90', file: 'amazonses.webp', title: 'Amazon SES' },
	gmail: { bg: 'core-smtp-logo-tile bg-white border-zinc-200/90', file: 'gmail.webp', title: 'Google Workspace' },
	outlook: { bg: 'core-smtp-logo-tile bg-white border-zinc-200/90', file: 'outlook.webp', title: 'Microsoft 365' },
	mailgun: { bg: 'core-smtp-logo-tile bg-white border-zinc-200/90', file: 'mailgun.webp', title: 'Mailgun (Sinch)' },
	sendgrid: { bg: 'core-smtp-logo-tile bg-white border-zinc-200/90', file: 'sendgrid.webp', title: 'SendGrid (Twilio)' },
	postmark: { bg: 'core-smtp-logo-tile bg-white border-zinc-200/90', file: 'postmark.webp', title: 'Postmark (ActiveCampaign)' },
	sparkpost: { bg: 'core-smtp-logo-tile bg-white border-zinc-200/90', file: 'sparkpost.svg', title: 'SparkPost (Bird Email)' },
	zoho: { bg: 'core-smtp-logo-tile bg-white border-zinc-200/90', file: 'zoho.webp', title: 'Zoho Mail' },
	mailersend: { bg: 'core-smtp-logo-tile bg-white border-zinc-200/90', file: 'mailersend.svg', title: 'MailerSend (MailerLite)' },
	mailjet: { bg: 'core-smtp-logo-tile bg-white border-zinc-200/90', file: 'mailjet.webp', title: 'Mailjet (Sinch)' },
	mandrill: { bg: 'core-smtp-logo-tile bg-white border-zinc-200/90', file: 'mandrill.webp', title: 'Mandrill (Mailchimp)' },
	resend: { bg: 'core-smtp-logo-tile bg-white border-zinc-200/90', file: 'resend.webp', title: 'Resend' },
	elasticemail: { bg: 'core-smtp-logo-tile bg-white border-zinc-200/90', file: 'elasticemail.webp', title: 'Elastic Email' },
	smtp2go: { bg: 'core-smtp-logo-tile bg-white border-zinc-200/90', file: 'smtp2go.webp', title: 'SMTP2GO' },
	zeptomail: { bg: 'core-smtp-logo-tile bg-white border-zinc-200/90', file: 'zeptomail.webp', title: 'ZeptoMail (Zoho)' },
	mailtrap: { bg: 'core-smtp-logo-tile bg-white border-zinc-200/90', file: 'mailtrap.webp', title: 'Mailtrap' },
	scaleway: { bg: 'core-smtp-logo-tile bg-white border-zinc-200/90', file: 'scaleway.webp', title: 'Scaleway TEM' },
};

function BrandGlyph({ slug, className }) {
	switch (slug) {
		case 'smtp':
			return (
				<svg viewBox="0 0 24 24" fill="none" className={className} aria-hidden="true">
					<rect x="3" y="4" width="18" height="6" rx="1.5" stroke="currentColor" strokeWidth="1.9" />
					<rect x="3" y="14" width="18" height="6" rx="1.5" stroke="currentColor" strokeWidth="1.9" />
					<circle cx="7" cy="7" r="1" fill="currentColor" />
					<circle cx="7" cy="17" r="1" fill="currentColor" />
					<path d="M12 7h5M12 17h5" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" />
				</svg>
			);
		case 'sendlayer':
			return (
				<svg viewBox="0 0 24 24" fill="none" className={className} aria-hidden="true">
					<path d="M12 3L3 8l9 5 9-5-9-5z" fill="currentColor" opacity="0.9" />
					<path d="M3 13l9 5 9-5" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
					<path d="M3 17.5l9 4.5 9-4.5" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" opacity="0.6" />
				</svg>
			);
		case 'smtpcom':
			return (
				<svg viewBox="0 0 24 24" fill="none" className={className} aria-hidden="true">
					<circle cx="12" cy="12" r="8" stroke="currentColor" strokeWidth="2" />
					<path d="M8 12h8M13 8.5L16.5 12 13 15.5" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
				</svg>
			);
		case 'brevo':
			return (
				<svg viewBox="0 0 24 24" fill="none" className={className} aria-hidden="true">
					<path
						d="M7 4h6.2a4.3 4.3 0 0 1 2.7 7.65A4.6 4.6 0 0 1 13.8 20H7V4z"
						stroke="currentColor"
						strokeWidth="2.1"
						strokeLinejoin="round"
					/>
					<path d="M7 11.8h6" stroke="currentColor" strokeWidth="2.1" strokeLinecap="round" />
				</svg>
			);
		case 'amazonses':
			return (
				<svg viewBox="0 0 24 24" fill="none" className={className} aria-hidden="true">
					<path
						d="M6.5 15.5h11.2a3.8 3.8 0 0 0 .4-7.58A5.5 5.5 0 0 0 7.4 6.7 4.2 4.2 0 0 0 6.5 15.5z"
						stroke="currentColor"
						strokeWidth="1.9"
						strokeLinejoin="round"
					/>
					<path d="M5 18.5c4.5 2.4 9.5 2.4 14 0" stroke="currentColor" strokeWidth="2" strokeLinecap="round" />
				</svg>
			);
		case 'gmail':
			return (
				<svg viewBox="0 0 24 24" fill="none" className={className} aria-hidden="true">
					<path d="M3 7v11a1.5 1.5 0 0 0 1.5 1.5H7V11l5 3.7L17 11v8.5h2.5A1.5 1.5 0 0 0 21 18V7" stroke="#EA4335" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
					<path d="M3 7l9 6.5L21 7" stroke="#4285F4" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
					<path d="M17 19.5V11l4-4" stroke="#34A853" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
				</svg>
			);
		case 'outlook':
			return (
				<svg viewBox="0 0 24 24" fill="none" className={className} aria-hidden="true">
					<rect x="3" y="4" width="8.5" height="8.5" rx="1" fill="#0078D4" />
					<rect x="12.5" y="4" width="8.5" height="8.5" rx="1" fill="#28A8EA" />
					<rect x="3" y="13.5" width="8.5" height="6.5" rx="1" fill="#0364B8" />
					<rect x="12.5" y="13.5" width="8.5" height="6.5" rx="1" fill="#50D9FF" />
				</svg>
			);
		case 'mailgun':
			return (
				<svg viewBox="0 0 24 24" fill="none" className={className} aria-hidden="true">
					<circle cx="12" cy="12" r="8" stroke="currentColor" strokeWidth="2" />
					<circle cx="12" cy="12" r="3.2" fill="currentColor" />
					<path d="M12 2v3M12 19v3M2 12h3M19 12h3" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" />
				</svg>
			);
		case 'sendgrid':
			return (
				<svg viewBox="0 0 24 24" fill="none" className={className} aria-hidden="true">
					<rect x="3" y="13" width="6" height="6" fill="currentColor" opacity="0.45" />
					<rect x="9" y="13" width="6" height="6" fill="currentColor" opacity="0.75" />
					<rect x="9" y="7" width="6" height="6" fill="currentColor" />
					<rect x="15" y="3" width="6" height="6" fill="currentColor" />
					<rect x="15" y="9" width="6" height="6" fill="currentColor" opacity="0.65" />
				</svg>
			);
		case 'postmark':
			return (
				<svg viewBox="0 0 24 24" fill="none" className={className} aria-hidden="true">
					<rect x="4" y="4" width="16" height="16" rx="3" stroke="currentColor" strokeWidth="2" />
					<path d="M8 16V8h4.5a2.8 2.8 0 0 1 0 5.6H8" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
				</svg>
			);
		case 'sparkpost':
			return (
				<svg viewBox="0 0 24 24" fill="none" className={className} aria-hidden="true">
					<path d="M13 3L6.5 13h5l-1 8 7-10h-5l.5-8z" fill="currentColor" />
				</svg>
			);
		case 'zoho':
			return (
				<svg viewBox="0 0 24 24" fill="none" className={className} aria-hidden="true">
					<rect x="3" y="6" width="8.5" height="11" rx="1.5" stroke="#E42527" strokeWidth="2" />
					<rect x="12.5" y="7" width="8.5" height="11" rx="1.5" stroke="#089949" strokeWidth="2" />
					<path d="M5.5 10h3.5l-3.5 4h3.5" stroke="#226DB4" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" />
				</svg>
			);
		case 'mailersend':
			return (
				<svg viewBox="0 0 24 24" fill="none" className={className} aria-hidden="true">
					<path d="M21 4L3 11.2l6.8 2.6L19 7l-6.2 8.2 2.4 5.8L21 4z" fill="currentColor" />
				</svg>
			);
		case 'mailjet':
			return (
				<svg viewBox="0 0 24 24" fill="none" className={className} aria-hidden="true">
					<path d="M20.5 4.5L3.5 11l6.5 2.5L13.5 20l7-15.5z" stroke="currentColor" strokeWidth="2" strokeLinejoin="round" />
					<path d="M10 13.5L20.5 4.5" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" />
				</svg>
			);
		case 'mandrill':
			return (
				<svg viewBox="0 0 24 24" fill="none" className={className} aria-hidden="true">
					<circle cx="12" cy="12" r="8" stroke="currentColor" strokeWidth="2" />
					<path d="M7.5 15V9.5L12 13l4.5-3.5V15" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
				</svg>
			);
		case 'resend':
			return (
				<svg viewBox="0 0 24 24" fill="none" className={className} aria-hidden="true">
					<path d="M6.5 19V5h6.2a4.1 4.1 0 0 1 1.6 7.88L18 19" stroke="currentColor" strokeWidth="2.3" strokeLinecap="round" strokeLinejoin="round" />
					<path d="M6.5 13h5.5" stroke="currentColor" strokeWidth="2.3" strokeLinecap="round" />
				</svg>
			);
		case 'elasticemail':
			return (
				<svg viewBox="0 0 24 24" fill="none" className={className} aria-hidden="true">
					<path d="M5 7h14M5 12h11M5 17h14" stroke="currentColor" strokeWidth="2.3" strokeLinecap="round" />
					<circle cx="19" cy="12" r="1.5" fill="currentColor" />
				</svg>
			);
		case 'smtp2go':
			return (
				<svg viewBox="0 0 24 24" fill="none" className={className} aria-hidden="true">
					<circle cx="12" cy="12" r="8.5" stroke="currentColor" strokeWidth="1.9" />
					<path d="M7.5 14.5c2-4 5.5-5.5 9.5-5.5m0 0l-2.5-2.2m2.5 2.2l-2.5 2.5" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round" />
				</svg>
			);
		case 'zeptomail':
			return (
				<svg viewBox="0 0 24 24" fill="none" className={className} aria-hidden="true">
					<path d="M6 6h12L6 18h12" stroke="currentColor" strokeWidth="2.3" strokeLinecap="round" strokeLinejoin="round" />
				</svg>
			);
		case 'mailtrap':
			return (
				<svg viewBox="0 0 24 24" fill="none" className={className} aria-hidden="true">
					<path d="M4 17V7l8 6 8-6v10" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" />
				</svg>
			);
		case 'scaleway':
			return (
				<svg viewBox="0 0 24 24" fill="none" className={className} aria-hidden="true">
					<path d="M12 4l7 4v8l-7 4-7-4V8l7-4z" stroke="currentColor" strokeWidth="2" strokeLinejoin="round" />
					<circle cx="12" cy="12" r="2.2" fill="currentColor" />
				</svg>
			);
		default:
			// Default PHP Mail
			return (
				<svg viewBox="0 0 24 24" fill="none" className={className} aria-hidden="true">
					<rect x="3" y="5" width="18" height="14" rx="2.5" stroke="currentColor" strokeWidth="1.9" />
					<path d="M4.5 7.5L12 13l7.5-5.5" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round" />
				</svg>
			);
	}
}

export default function MailerLogo({ slug = 'mail', size = 'md', className = '' }) {
	const [imgFailed, setImgFailed] = useState(false);
	const meta = BRANDS[slug] || BRANDS.mail;
	const pluginUrl = (typeof window !== 'undefined' && window.coreSmtpApp?.pluginUrl) || '';
	const iconCls = ICON_SIZES[size] || ICON_SIZES.md;

	return (
		<span
			title={meta.title}
			className={`inline-flex items-center justify-center shrink-0 border overflow-hidden ${SIZES[size] || SIZES.md} ${meta.bg} ${className}`}
		>
			{meta.file && pluginUrl && !imgFailed ? (
				<img
					src={`${pluginUrl}assets/images/mailers/${meta.file}`}
					alt=""
					aria-hidden="true"
					loading="lazy"
					decoding="async"
					onError={() => setImgFailed(true)}
					className={`${iconCls} object-contain rounded-[3px]`}
				/>
			) : (
				<BrandGlyph slug={slug} className={iconCls} />
			)}
		</span>
	);
}
