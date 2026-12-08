<?php
/**
 * Uninstall handler for Core SMTP.
 *
 * Removes all Core SMTP options, user metadata, transients, custom tables,
 * and upload directories when the "Uninstall" setting is enabled.
 *
 * @package CoreSMTP
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/core-smtp.php';

global $wpdb;

$cleanup_site = static function () use ( $wpdb ): void {
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'core\_smtp%'" ); // phpcs:ignore WordPress.DB
	$wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE 'core\_smtp\_%'" ); // phpcs:ignore WordPress.DB
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_core\_smtp\_%'" ); // phpcs:ignore WordPress.DB
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_site\_transient\_core\_smtp\_%'" ); // phpcs:ignore WordPress.DB
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_timeout\_core\_smtp\_%'" ); // phpcs:ignore WordPress.DB
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_site\_transient\_timeout\_core\_smtp\_%'" ); // phpcs:ignore WordPress.DB

	$tables = [
		\CoreSMTP\DebugEvents\DebugEvents::get_table_name(),
		\CoreSMTP\Queue\Queue::get_table_name(),
		\CoreSMTP\Logs\Logs::get_table_name(),
		\CoreSMTP\Logs\Attachments\Attachments::get_attachment_files_table_name(),
		\CoreSMTP\Logs\Attachments\Attachments::get_email_attachments_table_name(),
		\CoreSMTP\Logs\Tracking\Tracking::get_events_table_name(),
		\CoreSMTP\Logs\Tracking\Tracking::get_links_table_name(),
		\CoreSMTP\Logs\Suppression\Suppression::get_table_name(),
	];

	foreach ( $tables as $table ) {
		if ( ! empty( $table ) ) {
			$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // phpcs:ignore WordPress.DB
		}
	}

	foreach ( \CoreSMTP\Core::CRON_HOOKS as $hook ) {
		wp_clear_scheduled_hook( $hook );
	}

	\CoreSMTP\Helpers\Uploads::delete_upload_dir();
};

if ( is_multisite() ) {
	$main_settings     = get_blog_option( get_main_site_id(), 'core_smtp', [] );
	$network_wide      = ! empty( $main_settings['general']['network_wide'] );
	$network_uninstall = ! empty( $main_settings['general']['uninstall'] );

	foreach ( get_sites( [ 'fields' => 'ids' ] ) as $site_id ) {
		$settings = get_blog_option( (int) $site_id, 'core_smtp', [] );
		if ( ( $network_wide && ! $network_uninstall ) || ( ! $network_wide && empty( $settings['general']['uninstall'] ) ) ) {
			continue;
		}
		switch_to_blog( (int) $site_id );
		$cleanup_site();
		restore_current_blog();
	}
} else {
	$settings = get_option( 'core_smtp', [] );
	if ( ! empty( $settings['general']['uninstall'] ) ) {
		$cleanup_site();
	}
}
