<?php
/**
 * WordPress Core Email Controls (26 granular notification toggles).
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Control;

use CoreSMTP\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Disables selected WordPress core notification emails via filters and hook removals.
 */
class Control {

	/**
	 * Return structured sections and keys for all 26 controllable WordPress core emails.
	 *
	 * @return array<string, array{title: string, multisite?: bool, items: array<string, string>}>
	 */
	public static function get_sections(): array {
		return [
			'comments'        => [
				'title' => __( 'Comments', 'core-smtp' ),
				'items' => [
					'dis_comments_awaiting_moderation' => __( 'Awaiting Moderation (notify moderator)', 'core-smtp' ),
					'dis_comments_published'           => __( 'Published (notify post author)', 'core-smtp' ),
				],
			],
			'admin_email'     => [
				'title' => __( 'Change of Admin Email', 'core-smtp' ),
				'items' => [
					'dis_admin_email_attempt'         => __( 'Site Admin Email Change Attempt', 'core-smtp' ),
					'dis_admin_email_changed'         => __( 'Site Admin Email Changed', 'core-smtp' ),
					'dis_admin_email_network_attempt' => __( 'Network Admin Email Change Attempt (Multisite)', 'core-smtp' ),
					'dis_admin_email_network_changed' => __( 'Network Admin Email Changed (Multisite)', 'core-smtp' ),
				],
			],
			'user_details'    => [
				'title' => __( 'Change of User Email or Password', 'core-smtp' ),
				'items' => [
					'dis_user_details_password_reset_request' => __( 'Reset Password Request', 'core-smtp' ),
					'dis_user_details_password_reset'         => __( 'Password Reset Notice (to Admin)', 'core-smtp' ),
					'dis_user_details_password_changed'       => __( 'Password Changed (to User)', 'core-smtp' ),
					'dis_user_details_email_change_attempt'   => __( 'Email Change Request (to User)', 'core-smtp' ),
					'dis_user_details_email_changed'          => __( 'Email Changed (to User)', 'core-smtp' ),
				],
			],
			'personal_data'   => [
				'title' => __( 'Personal Data Requests', 'core-smtp' ),
				'items' => [
					'dis_personal_data_user_confirmed'  => __( 'User Confirmed Export / Erasure Request', 'core-smtp' ),
					'dis_personal_data_erased_data'     => __( 'Personal Data Erased Confirmation', 'core-smtp' ),
					'dis_personal_data_sent_export_link' => __( 'Admin Sent Personal Data Export Link', 'core-smtp' ),
				],
			],
			'auto_updates'    => [
				'title' => __( 'Automatic Updates', 'core-smtp' ),
				'items' => [
					'dis_auto_updates_plugin_status' => __( 'Plugin Update Status', 'core-smtp' ),
					'dis_auto_updates_theme_status'  => __( 'Theme Update Status', 'core-smtp' ),
					'dis_auto_updates_status'        => __( 'WordPress Core Update Status', 'core-smtp' ),
					'dis_auto_updates_full_log'      => __( 'Full Update Debug Log', 'core-smtp' ),
				],
			],
			'new_user'        => [
				'title' => __( 'New User', 'core-smtp' ),
				'items' => [
					'dis_new_user_created_to_admin'           => __( 'Created (Admin Notification)', 'core-smtp' ),
					'dis_new_user_created_to_user'            => __( 'Created (User Notification)', 'core-smtp' ),
					'dis_new_user_invited_to_site_network'    => __( 'Invited to Site (Multisite)', 'core-smtp' ),
					'dis_new_user_created_network'            => __( 'Created on Network (Multisite Admin)', 'core-smtp' ),
					'dis_new_user_added_activated_network'    => __( 'Added / Activated on Network (Multisite User)', 'core-smtp' ),
				],
			],
			'network_new_site' => [
				'title'     => __( 'New Site (Multisite)', 'core-smtp' ),
				'multisite' => true,
				'items'     => [
					'dis_new_site_user_registered_site_network'            => __( 'User Registered New Site', 'core-smtp' ),
					'dis_new_site_user_added_activated_site_in_network_to_admin' => __( 'Site Created / Activated (Network Admin)', 'core-smtp' ),
					'dis_new_site_user_added_activated_site_in_network_to_site'  => __( 'Site Created / Activated (Site Admin)', 'core-smtp' ),
				],
			],
		];
	}

	/**
	 * Return flat list of all 26 control keys.
	 *
	 * @return string[]
	 */
	public static function get_all_keys(): array {
		$keys = [];
		foreach ( self::get_sections() as $section ) {
			foreach ( array_keys( $section['items'] ) as $key ) {
				$keys[] = $key;
			}
		}
		return $keys;
	}

	/**
	 * Check whether a specific core email control is disabled.
	 *
	 * @param string $key Control option key.
	 *
	 * @return bool
	 */
	public static function is_disabled( string $key ): bool {
		return (bool) Options::init()->get( 'control', $key, false );
	}

	/**
	 * Apply all enabled email suppression filters and hook removals.
	 */
	public function hooks(): void {
		// Filter-based controls (applied immediately).
		$filter_map = [
			'dis_comments_published'                                     => [ 'notify_post_author' ],
			'dis_admin_email_changed'                                    => [ 'send_site_admin_email_change_email' ],
			'dis_admin_email_network_changed'                            => [ 'send_network_admin_email_change_email' ],
			'dis_user_details_password_reset_request'                    => [ 'retrieve_password_message' ],
			'dis_user_details_password_changed'                          => [ 'send_password_change_email' ],
			'dis_user_details_email_changed'                             => [ 'send_email_change_email' ],
			'dis_auto_updates_plugin_status'                             => [ 'auto_plugin_update_send_email' ],
			'dis_auto_updates_theme_status'                              => [ 'auto_theme_update_send_email' ],
			'dis_auto_updates_status'                                    => [ 'auto_core_update_send_email', 'send_core_update_notification_email' ],
			'dis_auto_updates_full_log'                                  => [ 'automatic_updates_send_debug_email', 'automatic_updates_send_debug_email ' ],
			'dis_new_user_invited_to_site_network'                       => [ 'wpmu_signup_user_notification' ],
			'dis_new_user_added_activated_network'                       => [ 'wpmu_welcome_user_notification' ],
			'dis_new_site_user_registered_site_network'                  => [ 'wpmu_signup_blog_notification' ],
			'dis_new_site_user_added_activated_site_in_network_to_site'  => [ 'wpmu_welcome_notification' ],
		];

		foreach ( $filter_map as $key => $filters ) {
			if ( self::is_disabled( $key ) ) {
				foreach ( $filters as $hook ) {
					add_filter( $hook, '__return_false', PHP_INT_MAX );
				}
			}
		}

		// Action-hook removals.
		if ( self::is_disabled( 'dis_comments_awaiting_moderation' ) ) {
			remove_action( 'comment_post', 'wp_new_comment_notify_moderator' );
		}
		if ( self::is_disabled( 'dis_comments_published' ) ) {
			remove_action( 'comment_post', 'wp_new_comment_notify_postauthor' );
		}
		if ( self::is_disabled( 'dis_user_details_password_reset' ) ) {
			remove_action( 'after_password_reset', 'wp_password_change_notification' );
		}
		if ( self::is_disabled( 'dis_personal_data_user_confirmed' ) ) {
			remove_action( 'user_request_action_confirmed', '_wp_privacy_send_request_confirmation_notification', 12 );
		}
		if ( self::is_disabled( 'dis_new_user_created_network' ) ) {
			remove_action( 'wpmu_new_user', 'newuser_notify_siteadmin' );
		}
		if ( self::is_disabled( 'dis_new_site_user_added_activated_site_in_network_to_admin' ) ) {
			remove_action( 'wp_initialize_site', 'newblog_notify_siteadmin', 100 );
		}

		add_action( 'admin_init', [ $this, 'remove_admin_init_hooks' ] );
	}

	/**
	 * Remove admin-only WordPress core email hooks.
	 */
	public function remove_admin_init_hooks(): void {
		if ( self::is_disabled( 'dis_admin_email_attempt' ) ) {
			remove_action( 'add_option_new_admin_email', 'update_option_new_admin_email' );
			remove_action( 'update_option_new_admin_email', 'update_option_new_admin_email' );
		}
		if ( self::is_disabled( 'dis_admin_email_network_attempt' ) ) {
			remove_action( 'add_site_option_new_admin_email', 'update_network_option_new_admin_email' );
			remove_action( 'update_site_option_new_admin_email', 'update_network_option_new_admin_email' );
		}
		if ( self::is_disabled( 'dis_user_details_email_change_attempt' ) ) {
			remove_action( 'personal_options_update', 'send_confirmation_on_profile_email' );
		}
		if ( self::is_disabled( 'dis_personal_data_erased_data' ) ) {
			remove_action( 'wp_privacy_personal_data_erased', '_wp_privacy_send_erasure_fulfillment_notification' );
		}
		if ( self::is_disabled( 'dis_personal_data_sent_export_link' ) ) {
			remove_action( 'wp_privacy_personal_data_export_page', 'wp_privacy_process_personal_data_export_page' );
		}
	}
}
