<?php
/**
 * Email Logs Admin Pages (SPA Archive/Drawer mount, CSP-Sandboxed Preview, Print View).
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Admin;

use CoreSMTP\Helpers\WP;
use CoreSMTP\Logs\DeliveryVerification\DeliveryVerification;
use CoreSMTP\Logs\Logs;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Coordinates email log iframe preview, print view, and React SPA mount.
 */
class LogsPage {

	/**
	 * Handle `mode=preview`, `mode=delete`, and `recheck` actions on `admin_init`.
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

		if ( 'delete' === $mode && $email_id > 0 ) {
			check_admin_referer( 'core_smtp_log_delete_' . $email_id );
			Logs::delete( [ $email_id ] );
			wp_safe_redirect( add_query_arg( [ 'page' => 'core-smtp-logs', 'deleted' => 1 ], admin_url( 'admin.php' ) ) );
			exit;
		}

		if ( 'recheck' === $mode && $email_id > 0 ) {
			check_admin_referer( 'core_smtp_log_recheck_' . $email_id );
			( new DeliveryVerification() )->process( $email_id, 1 );
			wp_safe_redirect( add_query_arg( [ 'page' => 'core-smtp-logs', 'email_id' => $email_id ], admin_url( 'admin.php' ) ) );
			exit;
		}
	}

	/**
	 * Render Email Logs page (React SPA Archive/Drawer or Print).
	 */
	public function render(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$mode     = isset( $_GET['mode'] ) ? sanitize_key( wp_unslash( $_GET['mode'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$email_id = isset( $_GET['email_id'] ) ? absint( $_GET['email_id'] ) : 0;

		if ( 'print' === $mode && $email_id > 0 ) {
			$this->render_print( $email_id );
			return;
		}

		echo '<div id="core-smtp-root" class="wrap"></div>';
	}

	private function render_print( int $email_id ): void {
		$email = Logs::get_email( $email_id );
		if ( ! $email ) {
			return;
		}
		$preview_url = wp_nonce_url( admin_url( 'admin.php?page=core-smtp-logs&mode=preview&email_id=' . $email->id ), 'core_smtp_log_preview_' . $email->id );
		?>
		<!DOCTYPE html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>">
			<title><?php echo esc_html( $email->subject ); ?></title>
		</head>
		<body>
			<div class="wrap" style="max-width:800px;margin:20px auto;background:#fff;padding:24px;border:1px solid #dcdcde;font-family:sans-serif;">
				<h1><?php echo esc_html( $email->subject ); ?></h1>
				<p><strong><?php esc_html_e( 'From:', 'core-smtp' ); ?></strong> <?php echo esc_html( (string) ( $email->people['from'] ?? '' ) ); ?><br>
				<strong><?php esc_html_e( 'To:', 'core-smtp' ); ?></strong> <?php echo esc_html( implode( ', ', (array) ( $email->people['to'] ?? [] ) ) ); ?><br>
				<strong><?php esc_html_e( 'Date:', 'core-smtp' ); ?></strong> <?php echo esc_html( WP::datetime_format( $email->date_sent ) ); ?></p>
				<iframe src="<?php echo esc_url( $preview_url ); ?>" style="width:100%;height:500px;border:1px solid #e5e7eb;" sandbox="allow-same-origin"></iframe>
				<p><button type="button" class="button button-primary" onclick="window.print();"><?php esc_html_e( 'Print', 'core-smtp' ); ?></button></p>
			</div>
		</body>
		</html>
		<?php
	}
}
