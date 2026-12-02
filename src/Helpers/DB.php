<?php
/**
 * Database helper for Core SMTP.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Helpers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides table existence checks, charset collation, and schema repair utilities.
 */
class DB {

	/**
	 * Check if a database table exists.
	 *
	 * @param string $table Full table name with prefix.
	 *
	 * @return bool
	 */
	public static function table_exists( string $table ): bool {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return false;
		}
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ); // phpcs:ignore WordPress.DB
		return $found === $table;
	}

	/**
	 * Return missing tables from a list of expected custom tables.
	 *
	 * @param string[] $tables Table names.
	 *
	 * @return string[]
	 */
	public static function get_missing_tables( array $tables ): array {
		$missing = [];
		foreach ( $tables as $table ) {
			if ( ! self::table_exists( $table ) ) {
				$missing[] = $table;
			}
		}
		return $missing;
	}

	/**
	 * Retrieve WordPress table charset/collate clause.
	 *
	 * @return string
	 */
	public static function get_charset_collate(): string {
		global $wpdb;
		return isset( $wpdb ) ? $wpdb->get_charset_collate() : 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
	}

	/**
	 * Execute a DDL statement via dbDelta() cleanly.
	 *
	 * @param string $sql CREATE TABLE SQL.
	 */
	public static function db_delta( string $sql ): void {
		if ( ! function_exists( 'dbDelta' ) && defined( 'ABSPATH' ) && is_readable( ABSPATH . 'wp-admin/includes/upgrade.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}
		if ( function_exists( 'dbDelta' ) ) {
			dbDelta( $sql );
		}
	}
}
