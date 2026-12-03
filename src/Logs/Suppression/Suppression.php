<?php
/**
 * Bounce & manual email Suppression List manager.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Logs\Suppression;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages suppressed recipient email addresses in `{prefix}core_smtp_suppressions`.
 */
class Suppression {

	/**
	 * In-memory per-request lookup cache to avoid repeated DB queries inside mail loops.
	 *
	 * @var array<string, bool>
	 */
	private static array $cache = [];

	/**
	 * Return full table name.
	 *
	 * @return string
	 */
	public static function get_table_name(): string {
		global $wpdb;
		return ( isset( $wpdb ) ? $wpdb->prefix : 'wp_' ) . 'core_smtp_suppressions';
	}

	/**
	 * Normalize an email address consistently.
	 *
	 * @param string $email Raw email address.
	 *
	 * @return string Lowercased sanitized email or empty string.
	 */
	private static function normalize( string $email ): string {
		$clean = sanitize_email( strtolower( trim( $email ) ) );
		return is_email( $clean ) ? $clean : '';
	}

	/**
	 * Reset in-memory lookup cache (helpful in tests).
	 */
	public static function flush_cache(): void {
		self::$cache = [];
	}

	/**
	 * Add or update a suppressed recipient email address.
	 *
	 * @param string $email  Recipient email address.
	 * @param string $reason Bounce or suppression reason.
	 * @param string $source Origin (`bounce`, `manual`, `webhook`, `verifier`).
	 * @param string $mailer Mailer slug if known.
	 * @param int    $log_id Associated email log ID.
	 *
	 * @return bool
	 */
	public static function add(
		string $email,
		string $reason = '',
		string $source = 'bounce',
		string $mailer = '',
		int $log_id = 0
	): bool {
		global $wpdb;
		$norm = self::normalize( $email );
		if ( '' === $norm || ! isset( $wpdb ) ) {
			return false;
		}

		self::$cache[ $norm ] = true;
		$table                = self::get_table_name();

		$existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE email = %s", $norm ) ); // phpcs:ignore WordPress.DB
		$fields   = [
			'email'      => $norm,
			'reason'     => substr( sanitize_text_field( $reason ), 0, 255 ),
			'source'     => sanitize_key( $source ?: 'bounce' ),
			'mailer'     => sanitize_key( $mailer ),
			'log_id'     => max( 0, $log_id ),
			'created_at' => gmdate( 'Y-m-d H:i:s' ),
		];

		if ( $existing ) {
			$wpdb->update( $table, $fields, [ 'id' => (int) $existing ], [ '%s', '%s', '%s', '%s', '%d', '%s' ], [ '%d' ] ); // phpcs:ignore WordPress.DB
			return true;
		}

		$inserted = $wpdb->insert( $table, $fields, [ '%s', '%s', '%s', '%s', '%d', '%s' ] ); // phpcs:ignore WordPress.DB
		return (bool) $inserted;
	}

	/**
	 * Suppress all valid recipient emails from a bounced delivery event.
	 *
	 * @param array  $recipients List of email addresses.
	 * @param string $reason     Failure/bounce reason.
	 * @param string $source     Source identifier (`webhook` or `verifier`).
	 * @param string $mailer     Mailer slug.
	 * @param int    $log_id     Email log ID.
	 */
	public static function add_from_bounce(
		array $recipients,
		string $reason,
		string $source = 'webhook',
		string $mailer = '',
		int $log_id = 0
	): void {
		foreach ( $recipients as $addr ) {
			self::add( (string) $addr, $reason, $source, $mailer, $log_id );
		}
	}

	/**
	 * Check whether an email address is on the suppression list.
	 *
	 * @param string $email Email address.
	 *
	 * @return bool
	 */
	public static function is_suppressed( string $email ): bool {
		global $wpdb;
		$norm = self::normalize( $email );
		if ( '' === $norm ) {
			return false;
		}
		if ( isset( self::$cache[ $norm ] ) ) {
			return self::$cache[ $norm ];
		}
		if ( ! isset( $wpdb ) ) {
			return false;
		}

		$table = self::get_table_name();
		$found = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE email = %s LIMIT 1", $norm ) ); // phpcs:ignore WordPress.DB

		self::$cache[ $norm ] = ! empty( $found );
		return self::$cache[ $norm ];
	}

	/**
	 * Filter an array of recipient addresses and return only suppressed ones.
	 *
	 * @param string[] $emails Candidate addresses.
	 *
	 * @return string[]
	 */
	public static function find_suppressed( array $emails ): array {
		$out = [];
		foreach ( $emails as $addr ) {
			if ( self::is_suppressed( (string) $addr ) ) {
				$out[] = (string) $addr;
			}
		}
		return $out;
	}

	/**
	 * Remove a suppressed record by row ID.
	 *
	 * @param int $id Row ID.
	 *
	 * @return bool
	 */
	public static function remove( int $id ): bool {
		global $wpdb;
		if ( ! isset( $wpdb ) || $id <= 0 ) {
			return false;
		}
		$table = self::get_table_name();
		$email = (string) $wpdb->get_var( $wpdb->prepare( "SELECT email FROM {$table} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB
		if ( '' !== $email ) {
			unset( self::$cache[ strtolower( $email ) ] );
		}
		return (bool) $wpdb->delete( $table, [ 'id' => $id ], [ '%d' ] ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Remove a suppressed record by email address.
	 *
	 * @param string $email Email address.
	 *
	 * @return bool
	 */
	public static function remove_by_email( string $email ): bool {
		global $wpdb;
		$norm = self::normalize( $email );
		if ( '' === $norm || ! isset( $wpdb ) ) {
			return false;
		}
		unset( self::$cache[ $norm ] );
		return (bool) $wpdb->delete( self::get_table_name(), [ 'email' => $norm ], [ '%s' ] ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Query suppressed addresses with search & pagination.
	 *
	 * @param array<string, mixed> $args Optional `search`, `limit`, `offset`.
	 *
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public static function query( array $args = [] ): array {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return [ 'items' => [], 'total' => 0 ];
		}

		$table  = self::get_table_name();
		$where  = [ '1=1' ];
		$params = [];

		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
			$where[]  = '(email LIKE %s OR reason LIKE %s)';
			$params[] = $like;
			$params[] = $like;
		}

		$where_sql = implode( ' AND ', $where );
		$limit     = max( 1, min( 200, (int) ( $args['limit'] ?? 50 ) ) );
		$offset    = max( 0, (int) ( $args['offset'] ?? 0 ) );

		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
		if ( ! empty( $params ) ) {
			$count_sql = $wpdb->prepare( $count_sql, ...$params ); // phpcs:ignore WordPress.DB
		}
		$total = (int) $wpdb->get_var( $count_sql ); // phpcs:ignore WordPress.DB

		$query_sql = "SELECT id, email, reason, source, mailer, log_id, created_at FROM {$table} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d";
		$q_params  = array_merge( $params, [ $limit, $offset ] );
		$items     = $wpdb->get_results( $wpdb->prepare( $query_sql, ...$q_params ), ARRAY_A ) ?: []; // phpcs:ignore WordPress.DB

		return [
			'items' => array_map(
				static fn( $r ) => [
					'id'         => (int) ( $r['id'] ?? 0 ),
					'email'      => (string) ( $r['email'] ?? '' ),
					'reason'     => (string) ( $r['reason'] ?? '' ),
					'source'     => (string) ( $r['source'] ?? '' ),
					'mailer'     => (string) ( $r['mailer'] ?? '' ),
					'log_id'     => (int) ( $r['log_id'] ?? 0 ),
					'created_at' => (string) ( $r['created_at'] ?? '' ),
				],
				$items
			),
			'total' => $total,
		];
	}
}
