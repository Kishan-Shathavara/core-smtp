<?php
/**
 * Email Logs Admin Pages (SPA Archive/Drawer mount, CSP-Sandboxed Preview, Print View).
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Admin;

use CoreSMTP\Helpers\Helpers;
use CoreSMTP\Helpers\WP;
use CoreSMTP\Logs\Attachments\Attachments;
use CoreSMTP\Logs\DeliveryVerification\DeliveryVerification;
use CoreSMTP\Logs\Email;
use CoreSMTP\Logs\Logs;
use CoreSMTP\Logs\Tracking\Tracking;
use CoreSMTP\Providers\Loader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Coordinates email log iframe preview, standalone print view, and React SPA mount.
 */
class LogsPage {

	/**
	 * Handle `mode=preview`, `mode=print`, `mode=delete`, and `recheck` actions on `admin_init`.
	 */
	public function handle_actions(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 'core-smtp-logs' !== $page || ! current_user_can( core_smtp()->get_capability_manage_options() ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$mode     = isset( $_GET['mode'] ) ? sanitize_key( wp_unslash( $_GET['mode'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$email_id = isset( $_GET['email_id'] ) ? absint( $_GET['email_id'] ) : 0;

		if ( 'preview' === $mode && $email_id > 0 ) {
			check_admin_referer( 'core_smtp_log_preview_' . $email_id );
			$email = Logs::get_email( $email_id );
			if ( $email ) {
				Logs::render_preview( $email );
			}
			exit;
		}

		if ( 'print' === $mode && $email_id > 0 ) {
			check_admin_referer( 'core_smtp_log_print_' . $email_id );
			$email = Logs::get_email( $email_id );
			if ( ! $email ) {
				wp_die( esc_html__( 'Email log not found.', 'core-smtp' ), 404 );
			}
			header( 'Content-Type: text/html; charset=utf-8' );
			echo $this->render_print_html( $email ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			exit;
		}

		if ( 'delete' === $mode && $email_id > 0 ) {
			check_admin_referer( 'core_smtp_log_delete_' . $email_id );
			Logs::delete( [ $email_id ] );
			wp_safe_redirect( add_query_arg( [ 'page' => 'core-smtp-logs', 'deleted' => 1 ], admin_url( 'admin.php' ) ) );
			exit;
		}

		if ( 'recheck' === $mode && $email_id > 0 ) {
			check_admin_referer( 'core_smtp_log_recheck_' . $email_id );
			( new DeliveryVerification() )->recheck_now( $email_id );
			wp_safe_redirect( add_query_arg( [ 'page' => 'core-smtp-logs', 'email_id' => $email_id ], admin_url( 'admin.php' ) ) );
			exit;
		}
	}

	/**
	 * Render Email Logs SPA mount.
	 */
	public function render(): void {
		echo '<div id="core-smtp-root" class="wrap"></div>';
	}

	/**
	 * Render a standalone, full-height, `@media print`-optimized document for an email log.
	 *
	 * @param Email $email Email log entity.
	 *
	 * @return string Complete standalone HTML document.
	 */
	public function render_print_html( Email $email ): string {
		$back_url    = admin_url( 'admin.php?page=core-smtp-logs&email_id=' . $email->id );
		$subject     = '' !== $email->subject ? $email->subject : __( '(No Subject)', 'core-smtp' );
		$status_lbl  = $email->get_status_label();
		$from_addr   = (string) ( $email->people['from'] ?? '' );
		$to_addrs    = implode( ', ', (array) ( $email->people['to'] ?? [] ) );
		$cc_addrs    = implode( ', ', (array) ( $email->people['cc'] ?? [] ) );
		$bcc_addrs   = implode( ', ', (array) ( $email->people['bcc'] ?? [] ) );
		$date_str    = WP::datetime_format( $email->date_sent );
		$mailer_name = $email->mailer;

		if ( 'php-mail' === $email->mailer ) {
			$mailer_name = __( 'Raw PHP mail()', 'core-smtp' );
		} elseif ( 'wp-mail-external' === $email->mailer ) {
			$mailer_name = __( 'External wp_mail()', 'core-smtp' );
		} elseif ( '' !== $email->mailer ) {
			$mailer_name = Loader::get_mailer_title( $email->mailer );
		}

		$counts      = Tracking::get_counts_for_email( $email->id );
		$attachments = ( new Attachments() )->get_for_email( $email->id );
		$body_html   = '' !== trim( $email->content_html )
			? '<div class="core-smtp-print-body">' . Logs::sanitize_print_html( $email->content_html ) . '</div>'
			: '<pre class="core-smtp-print-plain">' . esc_html( '' !== $email->content_plain ? $email->content_plain : __( '(No email body stored)', 'core-smtp' ) ) . '</pre>';

		$status_styles = [
			Email::STATUS_DELIVERED => 'background:#ecfdf5;color:#065f46;border-color:#a7f3d0;',
			Email::STATUS_SENT      => 'background:#eef2ff;color:#3730a3;border-color:#c7d2fe;',
			Email::STATUS_WAITING   => 'background:#fffbeb;color:#92400e;border-color:#fde68a;',
			Email::STATUS_BLOCKED   => 'background:#f4f4f5;color:#3f3f46;border-color:#d4d4d8;',
			Email::STATUS_UNSENT    => 'background:#fff1f2;color:#9f1239;border-color:#fecdd3;',
		];
		$badge_css = $status_styles[ $email->status ] ?? $status_styles[ Email::STATUS_UNSENT ];

		ob_start();
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php echo esc_html( sprintf( '%s — %s #%d', $subject, __( 'Core SMTP Log', 'core-smtp' ), $email->id ) ); ?></title>
	<style>
		@page { size: auto; margin: 14mm; }
		* { box-sizing: border-box; }
		html, body {
			margin: 0;
			padding: 0;
			background: #f4f4f5;
			color: #18181b;
			font-family: -apple-system, BlinkMacSystemFont, "Inter", "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
			font-size: 14px;
			line-height: 1.5;
			-webkit-print-color-adjust: exact;
			print-color-adjust: exact;
		}
		.print-toolbar {
			position: sticky;
			top: 0;
			z-index: 20;
			display: flex;
			flex-wrap: wrap;
			align-items: center;
			justify-content: space-between;
			gap: 12px;
			padding: 12px 24px;
			background: #18181b;
			color: #ffffff;
			border-bottom: 3px solid #7c3aed;
			box-shadow: 0 2px 10px rgba(0, 0, 0, 0.12);
		}
		.toolbar-brand {
			display: flex;
			align-items: center;
			gap: 10px;
			font-weight: 600;
			font-size: 14px;
		}
		.toolbar-pill {
			font-size: 11px;
			font-weight: 600;
			padding: 2px 8px;
			border-radius: 999px;
			background: #3b0764;
			color: #ddd6fe;
			border: 1px solid #6d28d9;
		}
		.toolbar-actions {
			display: flex;
			flex-wrap: wrap;
			align-items: center;
			gap: 10px;
		}
		.toolbar-toggle {
			display: inline-flex;
			align-items: center;
			gap: 6px;
			font-size: 12px;
			color: #e4e4e7;
			cursor: pointer;
			user-select: none;
			margin-right: 4px;
		}
		.btn {
			display: inline-flex;
			align-items: center;
			gap: 6px;
			padding: 8px 14px;
			border-radius: 8px;
			font-size: 13px;
			font-weight: 600;
			cursor: pointer;
			text-decoration: none;
			border: 1px solid transparent;
			line-height: 1.2;
		}
		.btn-primary { background: #7c3aed; color: #ffffff; }
		.btn-primary:hover { background: #6d28d9; }
		.btn-close { background: #27272a; color: #f4f4f5; border-color: #3f3f46; }
		.btn-close:hover { background: #3f3f46; }
		.print-sheet {
			max-width: 820px;
			margin: 24px auto 40px;
			background: #ffffff;
			border: 1px solid #e4e4e7;
			border-radius: 14px;
			box-shadow: 0 4px 18px rgba(24, 24, 27, 0.06);
			overflow: hidden;
		}
		.sheet-header {
			padding: 22px 26px 18px;
			border-bottom: 1px solid #e4e4e7;
		}
		.sheet-top-row {
			display: flex;
			flex-wrap: wrap;
			align-items: center;
			justify-content: space-between;
			gap: 10px;
			margin-bottom: 10px;
		}
		.sheet-id {
			font-size: 12px;
			font-weight: 600;
			color: #71717a;
			text-transform: uppercase;
			letter-spacing: 0.05em;
		}
		.status-badge {
			display: inline-block;
			font-size: 12px;
			font-weight: 600;
			padding: 2px 10px;
			border-radius: 999px;
			border: 1px solid;
		}
		.sheet-subject {
			margin: 0;
			font-size: 20px;
			font-weight: 700;
			color: #09090b;
			line-height: 1.3;
			word-break: break-word;
		}
		.meta-grid {
			display: grid;
			grid-template-columns: repeat(2, minmax(0, 1fr));
			gap: 10px 20px;
			padding: 16px 26px;
			background: #fafafa;
			border-bottom: 1px solid #e4e4e7;
			font-size: 13px;
		}
		.meta-item { min-width: 0; word-break: break-word; }
		.meta-label { color: #71717a; font-weight: 600; margin-right: 6px; }
		.meta-error {
			margin: 16px 26px 0;
			padding: 12px 14px;
			border-radius: 8px;
			background: #fff1f2;
			border: 1px solid #fecdd3;
			color: #9f1239;
			font-size: 13px;
		}
		.sheet-content { padding: 22px 26px; }
		.section-title {
			margin: 0 0 10px;
			font-size: 11px;
			font-weight: 700;
			text-transform: uppercase;
			letter-spacing: 0.06em;
			color: #71717a;
		}
		.core-smtp-print-body {
			max-width: 100%;
			overflow-x: auto;
			word-break: break-word;
		}
		.core-smtp-print-body img { max-width: 100%; height: auto; }
		.core-smtp-print-plain {
			margin: 0;
			padding: 16px;
			background: #fafafa;
			border: 1px solid #e4e4e7;
			border-radius: 8px;
			font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
			font-size: 13px;
			white-space: pre-wrap;
			word-break: break-word;
		}
		.sheet-section {
			padding: 16px 26px;
			border-top: 1px solid #e4e4e7;
		}
		.headers-pre {
			margin: 0;
			padding: 14px;
			border-radius: 8px;
			background: #f4f4f5;
			border: 1px solid #e4e4e7;
			font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
			font-size: 12px;
			white-space: pre-wrap;
			word-break: break-word;
		}
		.is-hidden { display: none; }
		@media (max-width: 640px) {
			.meta-grid { grid-template-columns: 1fr; }
			.print-sheet { margin: 12px; }
		}
		@media print {
			.no-print { display: none !important; }
			html, body { background: #ffffff !important; }
			.print-sheet {
				max-width: 100% !important;
				width: 100% !important;
				margin: 0 !important;
				border: 0 !important;
				border-radius: 0 !important;
				box-shadow: none !important;
			}
			.sheet-header, .meta-grid, .sheet-section { page-break-inside: avoid; }
		}
	</style>
</head>
<body>
	<div class="print-toolbar no-print">
		<div class="toolbar-brand">
			<span>Core SMTP</span>
			<span class="toolbar-pill"><?php echo esc_html( sprintf( __( 'Print Preview · Log #%d', 'core-smtp' ), $email->id ) ); ?></span>
		</div>
		<div class="toolbar-actions">
			<label class="toolbar-toggle">
				<input type="checkbox" id="core-smtp-toggle-headers">
				<?php esc_html_e( 'Include Technical Headers', 'core-smtp' ); ?>
			</label>
			<button type="button" id="core-smtp-print-btn" class="btn btn-primary" onclick="window.print();">
				<?php esc_html_e( 'Print', 'core-smtp' ); ?>
			</button>
			<button type="button" id="core-smtp-print-close" class="btn btn-close" data-back-url="<?php echo esc_url( $back_url ); ?>">
				<?php esc_html_e( 'Close', 'core-smtp' ); ?>
			</button>
		</div>
	</div>

	<main class="print-sheet">
		<header class="sheet-header">
			<div class="sheet-top-row">
				<span class="sheet-id"><?php echo esc_html( sprintf( __( 'Email Log #%d', 'core-smtp' ), $email->id ) ); ?></span>
				<span class="status-badge" style="<?php echo esc_attr( $badge_css ); ?>"><?php echo esc_html( $status_lbl ); ?></span>
			</div>
			<h1 class="sheet-subject"><?php echo esc_html( $subject ); ?></h1>
		</header>

		<section class="meta-grid">
			<div class="meta-item"><span class="meta-label"><?php esc_html_e( 'From:', 'core-smtp' ); ?></span><?php echo esc_html( '' !== $from_addr ? $from_addr : '—' ); ?></div>
			<div class="meta-item"><span class="meta-label"><?php esc_html_e( 'Date:', 'core-smtp' ); ?></span><?php echo esc_html( $date_str ); ?></div>
			<div class="meta-item"><span class="meta-label"><?php esc_html_e( 'To:', 'core-smtp' ); ?></span><?php echo esc_html( '' !== $to_addrs ? $to_addrs : '—' ); ?></div>
			<div class="meta-item"><span class="meta-label"><?php esc_html_e( 'Mailer:', 'core-smtp' ); ?></span><?php echo esc_html( $mailer_name ?: '—' ); ?></div>
			<?php if ( '' !== $cc_addrs ) : ?>
			<div class="meta-item"><span class="meta-label"><?php esc_html_e( 'Cc:', 'core-smtp' ); ?></span><?php echo esc_html( $cc_addrs ); ?></div>
			<?php endif; ?>
			<?php if ( '' !== $bcc_addrs ) : ?>
			<div class="meta-item"><span class="meta-label"><?php esc_html_e( 'Bcc:', 'core-smtp' ); ?></span><?php echo esc_html( $bcc_addrs ); ?></div>
			<?php endif; ?>
			<div class="meta-item"><span class="meta-label"><?php esc_html_e( 'Source:', 'core-smtp' ); ?></span><?php echo esc_html( '' !== $email->initiator_name ? $email->initiator_name : __( 'Unknown', 'core-smtp' ) ); ?></div>
			<div class="meta-item"><span class="meta-label"><?php esc_html_e( 'Tracking:', 'core-smtp' ); ?></span><?php echo esc_html( sprintf( __( '%1$d opens · %2$d clicks', 'core-smtp' ), $counts['opens'], $counts['clicks'] ) ); ?></div>
		</section>

		<?php if ( '' !== trim( $email->error_text ) ) : ?>
		<div class="meta-error">
			<strong><?php esc_html_e( 'Delivery Error:', 'core-smtp' ); ?></strong> <?php echo esc_html( $email->error_text ); ?>
		</div>
		<?php endif; ?>

		<section class="sheet-content">
			<h2 class="section-title no-print"><?php esc_html_e( 'Message Content', 'core-smtp' ); ?></h2>
			<?php echo $body_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</section>

		<?php if ( ! empty( $attachments ) ) : ?>
		<section class="sheet-section">
			<h2 class="section-title"><?php echo esc_html( sprintf( __( 'Attachments (%d)', 'core-smtp' ), count( $attachments ) ) ); ?></h2>
			<ul style="margin:0;padding-left:18px;font-size:13px;">
				<?php foreach ( $attachments as $att ) : ?>
					<li><?php echo esc_html( $att['filename'] . ' (' . Helpers::format_bytes( (int) $att['size'] ) . ')' ); ?></li>
				<?php endforeach; ?>
			</ul>
		</section>
		<?php endif; ?>

		<section id="core-smtp-print-headers" class="sheet-section is-hidden">
			<h2 class="section-title"><?php esc_html_e( 'Technical Headers', 'core-smtp' ); ?></h2>
			<pre class="headers-pre"><?php echo esc_html( ! empty( $email->headers ) ? implode( "\n", $email->headers ) : __( '(none)', 'core-smtp' ) ); ?></pre>
		</section>
	</main>

	<script>
		(function () {
			var closeBtn = document.getElementById('core-smtp-print-close');
			var hdrToggle = document.getElementById('core-smtp-toggle-headers');
			var hdrBox = document.getElementById('core-smtp-print-headers');

			function closePrintView() {
				var backUrl = closeBtn ? closeBtn.getAttribute('data-back-url') : '';
				try { window.close(); } catch (e) {}
				setTimeout(function () {
					if (!window.closed && backUrl) {
						window.location.href = backUrl;
					}
				}, 150);
			}

			if (closeBtn) {
				closeBtn.addEventListener('click', closePrintView);
			}
			if (hdrToggle && hdrBox) {
				hdrToggle.addEventListener('change', function () {
					hdrBox.classList.toggle('is-hidden', !hdrToggle.checked);
				});
			}
			document.addEventListener('keydown', function (e) {
				if (e.key === 'Escape') {
					closePrintView();
				}
			});
		})();
	</script>
</body>
</html>
		<?php
		return (string) ob_get_clean();
	}
}
