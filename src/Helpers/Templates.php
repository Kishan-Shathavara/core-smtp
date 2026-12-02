<?php
/**
 * Template loader for Core SMTP.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Helpers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads and renders PHP templates from the templates/ directory.
 */
class Templates {

	/**
	 * Render a template to string.
	 *
	 * @param string $template Relative template path without .php.
	 * @param array  $args     Data exposed as $args (or extracted variables).
	 * @param bool   $extract  Extract keys into local scope.
	 *
	 * @return string
	 */
	public static function get_html( string $template, array $args = [], bool $extract = false ): string {
		$safe_rel = ltrim( str_replace( [ '..', '\\' ], [ '', '/' ], $template ), '/' );
		$path     = CORE_SMTP_PLUGIN_DIR . 'templates/' . $safe_rel . '.php';

		if ( ! is_readable( $path ) ) {
			return '';
		}

		if ( $extract && ! empty( $args ) ) {
			extract( $args, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
		}

		ob_start();
		include $path;
		return (string) ob_get_clean();
	}
}
