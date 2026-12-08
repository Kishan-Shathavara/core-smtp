<?php
/**
 * WordPress Multisite network-wide settings & subsite selector support.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Multisite;

use CoreSMTP\Admin\Area;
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
	 * Register full Core SMTP menu inside Network Admin when network-wide mode is enabled.
	 */
	public function register_network_menu(): void {
		if ( ! WP::use_global_plugin_settings() ) {
			return;
		}
		$admin = core_smtp()->get_admin();
		add_menu_page(
			__( 'Core SMTP', 'core-smtp' ),
			__( 'Core SMTP', 'core-smtp' ),
			'manage_network_options',
			'core-smtp',
			[ $admin, 'render_dashboard_page' ],
			Area::get_menu_icon(),
			98
		);
		add_submenu_page( 'core-smtp', __( 'Dashboard', 'core-smtp' ), __( 'Dashboard', 'core-smtp' ), 'manage_network_options', 'core-smtp', [ $admin, 'render_dashboard_page' ] );
		add_submenu_page( 'core-smtp', __( 'Settings', 'core-smtp' ), __( 'Settings', 'core-smtp' ), 'manage_network_options', 'core-smtp-settings', [ $admin, 'render_settings_page' ] );
		add_submenu_page( 'core-smtp', __( 'Email Log', 'core-smtp' ), __( 'Email Log', 'core-smtp' ), 'manage_network_options', 'core-smtp-logs', [ $admin, 'render_logs_page' ] );
		add_submenu_page( 'core-smtp', __( 'Email Reports', 'core-smtp' ), __( 'Email Reports', 'core-smtp' ), 'manage_network_options', 'core-smtp-reports', [ $admin, 'render_reports_page' ] );
		add_submenu_page( 'core-smtp', __( 'Tools', 'core-smtp' ), __( 'Tools', 'core-smtp' ), 'manage_network_options', 'core-smtp-tools', [ $admin, 'render_tools_page' ] );
		add_submenu_page( 'core-smtp', __( 'Documentation', 'core-smtp' ), __( 'Documentation', 'core-smtp' ), 'manage_network_options', 'core-smtp-docs', [ $admin, 'render_docs_page' ] );
		add_submenu_page( '', __( 'Setup Wizard', 'core-smtp' ), __( 'Setup Wizard', 'core-smtp' ), 'manage_network_options', 'core-smtp-wizard', [ $admin, 'render_wizard_page' ] );
	}

	/**
	 * Block direct child-site Core SMTP admin access when network-wide mode is enabled.
	 */
	public function guard_child_site_pages(): void {
		if ( ! WP::use_global_plugin_settings() || is_network_admin() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$restricted = [ 'core-smtp-settings', 'core-smtp-logs', 'core-smtp-reports', 'core-smtp-tools', 'core-smtp-docs', 'core-smtp-wizard' ];
		if ( in_array( $page, $restricted, true ) && ! current_user_can( 'manage_network_options' ) ) {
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

	/**
	 * Save selected subsite ID for Network Admin inspection.
	 *
	 * @param int $site_id Target blog ID.
	 */
	public static function set_selected_site_id( int $site_id ): void {
		if ( get_current_user_id() > 0 && $site_id > 0 ) {
			update_user_meta( get_current_user_id(), self::USER_META_SITE, $site_id );
		}
	}

	/**
	 * Return list of subsites formatted for the Network Admin site selector.
	 *
	 * @return array<int, array{id: int, name: string, domain: string, path: string}>
	 */
	public static function get_sites_list(): array {
		if ( ! is_multisite() || ! function_exists( 'get_sites' ) ) {
			return [];
		}
		$out = [];
		foreach ( get_sites( [ 'number' => 100 ] ) as $site ) {
			$blog_id = (int) ( $site->blog_id ?? 0 );
			if ( $blog_id <= 0 ) {
				continue;
			}
			$details = function_exists( 'get_blog_details' ) ? get_blog_details( $blog_id ) : null;
			$out[]   = [
				'id'     => $blog_id,
				'name'   => $details ? (string) $details->blogname : (string) ( $site->domain ?? "Site #{$blog_id}" ),
				'domain' => (string) ( $site->domain ?? '' ),
				'path'   => (string) ( $site->path ?? '/' ),
			];
		}
		return $out;
	}
}
