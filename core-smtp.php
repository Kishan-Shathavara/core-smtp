<?php
/**
 * Plugin Name:       Core SMTP
 * Plugin URI:        https://kishan-shathavara.github.io/core-smtp/
 * Description:       Independent, full-featured WordPress SMTP and transactional email suite with multi-mailer support, smart routing, backup connections, logging, tracking, alerts, and reports.
 * Version:           5.1.0
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Kishan Shathavara
 * Author URI:        https://github.com/Kishan-Shathavara
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       core-smtp
 * Domain Path:       /languages
 * Network:           true
 *
 * @package CoreSMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'CORE_SMTP_VERSION' ) ) {
	define( 'CORE_SMTP_VERSION', '5.1.0' );
}
if ( ! defined( 'CORE_SMTP_PHP_VER' ) ) {
	define( 'CORE_SMTP_PHP_VER', '8.0' );
}
if ( ! defined( 'CORE_SMTP_WP_VER' ) ) {
	define( 'CORE_SMTP_WP_VER', '6.0' );
}
if ( ! defined( 'CORE_SMTP_PLUGIN_FILE' ) ) {
	define( 'CORE_SMTP_PLUGIN_FILE', __FILE__ );
}
if ( ! defined( 'CORE_SMTP_PLUGIN_DIR' ) ) {
	define( 'CORE_SMTP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'CORE_SMTP_PLUGIN_URL' ) ) {
	define( 'CORE_SMTP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
}

if ( version_compare( PHP_VERSION, CORE_SMTP_PHP_VER, '<' ) ) {
	add_action(
		'admin_notices',
		static function (): void {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: 1: Required PHP version, 2: Current PHP version. */
						__( 'Core SMTP requires PHP %1$s or higher. Your site is running PHP %2$s.', 'core-smtp' ),
						CORE_SMTP_PHP_VER,
						PHP_VERSION
					)
				)
			);
		}
	);
	return;
}

if ( version_compare( get_bloginfo( 'version' ), CORE_SMTP_WP_VER, '<' ) ) {
	add_action(
		'admin_notices',
		static function (): void {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: %s: Minimum WordPress version. */
						__( 'Core SMTP requires WordPress %s or higher.', 'core-smtp' ),
						CORE_SMTP_WP_VER
					)
				)
			);
		}
	);
	return;
}

// PSR-4 autoloader for CoreSMTP\* classes under src/.
spl_autoload_register(
	static function ( string $class ): void {
		$prefix = 'CoreSMTP\\';
		if ( strncmp( $class, $prefix, strlen( $prefix ) ) !== 0 ) {
			return;
		}

		$relative = substr( $class, strlen( $prefix ) );
		$file     = CORE_SMTP_PLUGIN_DIR . 'src/' . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

// Load pluggable WordPress core email overrides before wp-includes/pluggable.php runs.
if ( is_readable( CORE_SMTP_PLUGIN_DIR . 'src/Control/functions.php' ) ) {
	require_once CORE_SMTP_PLUGIN_DIR . 'src/Control/functions.php';
}

/**
 * Retrieve the singleton CoreSMTP\Core instance.
 *
 * @return \CoreSMTP\Core
 */
function core_smtp(): \CoreSMTP\Core {
	return \CoreSMTP\Core::instance();
}

/**
 * Render a plugin template and return its markup.
 *
 * @param string $template Path relative to templates/, without .php extension.
 * @param array  $args     Variables passed to template.
 * @param bool   $extract  Whether to extract keys as local variables.
 *
 * @return string
 */
function core_smtp_render( string $template, array $args = [], bool $extract = false ): string {
	return \CoreSMTP\Helpers\Templates::get_html( $template, $args, $extract );
}

core_smtp();
