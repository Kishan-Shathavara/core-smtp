<?php
/**
 * Local 4-step Setup Wizard (zero external hosted SPA).
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Admin;

use CoreSMTP\Options;
use CoreSMTP\Providers\Loader;
use CoreSMTP\Providers\Preflight;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Guided local Setup Wizard for configuring Primary Mailer, From identity, and running a live test email.
 */
class SetupWizard {

	/**
	 * Handle wizard form submission.
	 */
	public function handle_post(): string {
		if ( empty( $_POST['core_smtp_wizard_save'] ) ) {
			return '';
		}
		check_admin_referer( 'core_smtp_wizard_save' );
		if ( ! current_user_can( core_smtp()->get_capability_manage_options() ) ) {
			return '';
		}

		$mailer     = sanitize_key( (string) ( $_POST['mailer'] ?? 'smtp' ) );
		$from_email = sanitize_email( (string) ( $_POST['from_email'] ?? '' ) );
		$from_name  = sanitize_text_field( (string) ( $_POST['from_name'] ?? '' ) );

		$payload = [
			'mail' => [
				'mailer'     => $mailer,
				'from_email' => $from_email,
				'from_name'  => $from_name,
			],
			'logs' => [
				'enabled' => ! empty( $_POST['enable_logs'] ),
			],
		];

		if ( isset( $_POST['provider'] ) && is_array( $_POST['provider'] ) ) {
			$provider_data = wp_unslash( $_POST['provider'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$clean         = [];
			foreach ( $provider_data as $k => $v ) {
				$clean[ sanitize_key( (string) $k ) ] = is_string( $v ) ? trim( $v ) : $v;
			}
			if ( 'smtp' === $mailer ) {
				$clean['auth']    = ! empty( $provider_data['auth'] );
				$clean['autotls'] = ! empty( $provider_data['autotls'] );
				$clean['port']    = (int) ( $provider_data['port'] ?? 587 );
			}
			$payload[ $mailer ] = $clean;
		}

		Options::init()->set( $payload );
		update_option( 'core_smtp_wizard_completed', 1, false );

		$conn      = core_smtp()->get_connections_manager()->get_primary_connection();
		$preflight = ( new Preflight() )->check( $conn );
		$test_to   = sanitize_email( (string) ( $_POST['test_recipient'] ?? '' ) );

		if ( '' !== $test_to ) {
			$tester = ( new TestEmail() )->with_connection( $conn )->with_context( 'CoreSMTP/Admin/SetupWizard/Test' );
			if ( $tester->send( $test_to ) ) {
				return '<div class="notice notice-success"><p>' . esc_html__( 'Setup saved and test email sent successfully!', 'core-smtp' ) . '</p></div>';
			}
			return '<div class="notice notice-error"><p>' . esc_html( __( 'Setup saved, but test email failed: ', 'core-smtp' ) . $tester->get_last_error() ) . '</p></div>';
		}

		$cls = $preflight['ok'] ? 'notice-success' : 'notice-warning';
		return '<div class="notice ' . esc_attr( $cls ) . '"><p>' . esc_html( $preflight['message'] ) . '</p></div>';
	}

	/**
	 * Render local Setup Wizard page (mounted via React SPA).
	 */
	public function render(): void {
		$notice = $this->handle_post();
		if ( '' !== $notice ) {
			echo wp_kses_post( $notice );
		}
		echo '<div id="core-smtp-root" class="wrap"></div>';
	}
}
