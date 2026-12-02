<?php
/**
 * WordPress Multisite network-wide settings & subsite selector support.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Multisite;

use CoreSMTP\Helpers\WP;
use CoreSMTP\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages network-wide settings delegation and Network Admin subsite switching.
 */
class Multisite {

	const USER_META_SITE = 'core_smtp_network_admin_site';

	public function hooks(): void {
		if ( ! is_multisite() ) {
			return;
		}
		add_action( 'network_admin_menu', [ $this, 'register_network_menu' ] );
		add_action( 'admin_init', [ $this, 'guard_child_site_pages' ] );
	}

	/**
	 * Register Core SMTP menu inside Network Admin.
	 */
	public function register_network_menu(): void {
		if ( ! WP::use_global_plugin_settings() ) {
			return;
		}
		add_menu_page(
			__( 'Core SMTP', 'core-smtp' ),
			__( 'Core SMTP', 'core-smtp' ),
			'manage_network_options',
			'core-smtp',
			[ core_smtp()->get_admin(), 'render_dashboard_page' ],
			'dashicons-email-alt',
			98
		);
		add_submenu_page(
			'core-smtp',
			__( 'Settings', 'core-smtp' ),
			__( 'Settings', 'core-smtp' ),
			'manage_network_options',
			'core-smtp-settings',
			[ core_smtp()->get_admin(), 'render_settings_page' ]
		);
	}

	/**
	 * Block direct child-site settings access when network-wide mode is enabled.
	 */
	public function guard_child_site_pages(): void {
		if ( ! WP::use_global_plugin_settings() || is_network_admin() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 'core-smtp-settings' === $page && ! current_user_can( 'manage_network_options' ) ) {
			wp_die( esc_html__( 'Core SMTP settings are managed network-wide by the Network Administrator.', 'core-smtp' ), 403 );
		}
	}

	/**
	 * Selected subsite ID for Network Admin inspection when network-wide mode is off.
	 *
	 * @return int
	 */
	public static function get_selected_site_id(): int {
		$saved = (int) get_user_meta( get_current_user_id(), self::USER_META_SITE, true );
		return $saved > 0 ? $saved : get_main_site_id();
	}
}
