<?php
/**
 * WordPress Admin Bar status indicator for Core SMTP.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Admin;

use CoreSMTP\EmailSendingDebug;
use CoreSMTP\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Surfaces live email delivery failures in the WordPress Admin Bar.
 */
class AdminBarMenu {

	public function hooks(): void {
		add_action( 'admin_bar_menu', [ $this, 'register_menu' ], 999 );
	}

	/**
	 * Add Admin Bar node when active regular sending failures exist.
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar Admin bar object.
	 */
	public function register_menu( $wp_admin_bar ): void {
		if ( ! current_user_can( core_smtp()->get_capability_manage_options() ) ) {
			return;
		}
		if ( Options::init()->get( 'general', 'email_delivery_errors_hidden', false ) ) {
			return;
		}

		$failed = EmailSendingDebug::get_failed( 'regular' );
		if ( empty( $failed ) ) {
			return;
		}

		$wp_admin_bar->add_node(
			[
				'id'    => 'core-smtp-menu',
				'title' => sprintf(
					'<span style="background:#d63638;color:#fff;padding:2px 6px;border-radius:10px;font-weight:600;">Core SMTP: %d Error</span>',
					count( $failed )
				),
				'href'  => admin_url( 'admin.php?page=core-smtp-tools&tab=debug-events' ),
			]
		);
	}
}
