<?php
/**
 * Protected uploads directory helper for Core SMTP.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Helpers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages wp-content/uploads/core-smtp/ and protective .htaccess/index files.
 */
class Uploads {

	/**
	 * Base uploads subdirectory name.
	 */
	const DIR_NAME = 'core-smtp';

	/**
	 * Return full path (without trailing slash) to the Core SMTP uploads directory or a subfolder.
	 *
	 * @param string $subdir Optional subdirectory name.
	 * @param bool   $create Create and protect directory if missing.
	 *
	 * @return string
	 */
	public static function get_upload_dir( string $subdir = '', bool $create = true ): string {
		$upload = wp_upload_dir();
		$base   = rtrim( wp_normalize_path( $upload['basedir'] ), '/' ) . '/' . self::DIR_NAME;

		if ( '' !== $subdir ) {
			$base .= '/' . trim( str_replace( [ '..', '\\' ], [ '', '/' ], $subdir ), '/' );
		}

		if ( $create && ! is_dir( $base ) ) {
			wp_mkdir_p( $base );
			self::protect_dir( rtrim( wp_normalize_path( $upload['basedir'] ), '/' ) . '/' . self::DIR_NAME );
			self::protect_dir( $base );
		}

		return $base;
	}

	/**
	 * Place .htaccess, index.php, and index.html inside a directory to block direct HTTP browsing.
	 *
	 * @param string $dir Directory path.
	 */
	public static function protect_dir( string $dir ): void {
		if ( ! is_dir( $dir ) ) {
			return;
		}

		$htaccess = $dir . '/.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			@file_put_contents(
				$htaccess,
				"<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\n"
			);
		}

		$index_php = $dir . '/index.php';
		if ( ! file_exists( $index_php ) ) {
			@file_put_contents( $index_php, "<?php\n// Silence is golden.\n" );
		}

		$index_html = $dir . '/index.html';
		if ( ! file_exists( $index_html ) ) {
			@file_put_contents( $index_html, '' );
		}
	}

	/**
	 * Recursively delete the Core SMTP uploads directory (used on uninstall).
	 */
	public static function delete_upload_dir(): void {
		$dir = self::get_upload_dir( '', false );
		if ( is_dir( $dir ) ) {
			self::rrmdir( $dir );
		}
	}

	/**
	 * Recursively remove a directory tree.
	 *
	 * @param string $dir Directory path.
	 */
	public static function rrmdir( string $dir ): void {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$items = @scandir( $dir );
		if ( ! is_array( $items ) ) {
			return;
		}
		foreach ( $items as $item ) {
			if ( '.' === $item || '..' === $item ) {
				continue;
			}
			$target = $dir . '/' . $item;
			if ( is_dir( $target ) ) {
				self::rrmdir( $target );
			} else {
				@unlink( $target );
			}
		}
		@rmdir( $dir );
	}
}
