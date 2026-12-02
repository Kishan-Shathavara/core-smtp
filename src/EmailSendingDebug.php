<?php
/**
 * Tracks recent live email sending errors per connection for admin notices & Admin Bar badge.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP;

use CoreSMTP\Helpers\WP;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Persists per-connection sending state so administrators see immediate delivery failures.
 */
class EmailSendingDebug {

	/**
	 * Option name for live sending debug records.
	 */
	const OPTION_KEY = 'core_smtp_email_sending_debug';

	/**
	 * Record a sending result for a connection.
	 *
	 * @param string $connection_id Connection ID (`primary` or additional ID).
	 * @param string $status        `sent` or `failed`.
	 * @param string $message       Error message if failed.
	 * @param string $context       `regular` or `test`.
	 */
	public static function set( string $connection_id, string $status, string $message = '', string $context = 'regular' ): void {
		$records = self::get_all();
		if ( 'sent' === $status ) {
			unset( $records[ $connection_id ] );
		} else {
			$records[ $connection_id ] = [
				'status'        => $status,
				'message'       => $message,
				'context'       => $context,
				'connection_id' => $connection_id,
				'timestamp'     => time(),
			];
		}

		self::save_all( $records );
	}

	/**
	 * Clear debug state for a connection.
	 *
	 * @param string $connection_id Connection ID.
	 */
	public static function clear( string $connection_id ): void {
		$records = self::get_all();
		if ( isset( $records[ $connection_id ] ) ) {
			unset( $records[ $connection_id ] );
			self::save_all( $records );
		}
	}

	/**
	 * Clear all debug records.
	 */
	public static function clear_all(): void {
		self::save_all( [] );
	}

	/**
	 * Retrieve all stored connection debug records.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_all(): array {
		$data = WP::use_global_plugin_settings()
			? get_blog_option( get_main_site_id(), self::OPTION_KEY, [] )
			: get_option( self::OPTION_KEY, [] );

		return is_array( $data ) ? $data : [];
	}

	/**
	 * Retrieve failed records (optionally filtered by context).
	 *
	 * @param string|null $context Optional `regular` or `test`.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_failed( ?string $context = null ): array {
		$out = [];
		foreach ( self::get_all() as $id => $rec ) {
			if ( ( $rec['status'] ?? '' ) !== 'failed' ) {
				continue;
			}
			if ( null !== $context && ( $rec['context'] ?? 'regular' ) !== $context ) {
				continue;
			}
			$out[ $id ] = $rec;
		}
		return $out;
	}

	/**
	 * Persist records.
	 *
	 * @param array<string, array<string, mixed>> $records Records map.
	 */
	private static function save_all( array $records ): void {
		if ( WP::use_global_plugin_settings() ) {
			update_blog_option( get_main_site_id(), self::OPTION_KEY, $records );
		} else {
			update_option( self::OPTION_KEY, $records, false );
		}
	}
}
