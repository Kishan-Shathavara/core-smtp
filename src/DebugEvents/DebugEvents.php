<?php
/**
 * Debug Events storage, querying, and retention manager.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\DebugEvents;

use CoreSMTP\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Records email sending errors and optional verbose debug events in `{prefix}core_smtp_debug_events`.
 */
class DebugEvents {

	/**
	 * Cron hook for daily cleanup.
	 */
	const CLEANUP_HOOK = 'core_smtp_debug_events_cleanup';

	/**
	 * Get full table name.
	 *
	 * @return string
	 */
	public static function get_table_name(): string {
		global $wpdb;
		return ( isset( $wpdb ) ? $wpdb->prefix : 'wp_' ) . 'core_smtp_debug_events';
	}

	/**
	 * Register hooks & cleanup schedule.
	 */
	public function hooks(): void {
		add_action( self::CLEANUP_HOOK, [ self::class, 'cleanup' ] );

		$retention = (int) Options::init()->get( 'debug_events', 'retention_period', 0 );
		if ( $retention > 0 && ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			wp_schedule_event( strtotime( 'tomorrow midnight' ), 'daily', self::CLEANUP_HOOK );
		} elseif ( $retention <= 0 && wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			wp_clear_scheduled_hook( self::CLEANUP_HOOK );
		}
	}

	/**
	 * Record an Error event (always recorded).
	 *
	 * @param string $content Error description.
	 *
	 * @return int Inserted ID or 0.
	 */
	public static function add_error( string $content ): int {
		return self::add( $content, Event::TYPE_ERROR );
	}

	/**
	 * Record a Debug event (only persisted when `debug_events.email_debug` is enabled).
	 *
	 * @param string $content Debug description.
	 *
	 * @return int Inserted ID or 0.
	 */
	public static function add_debug( string $content ): int {
		if ( ! Options::init()->get( 'debug_events', 'email_debug', false ) ) {
			return 0;
		}
		return self::add( $content, Event::TYPE_DEBUG );
	}

	/**
	 * Record an event with transient-based throttling.
	 *
	 * @param string $content      Event description.
	 * @param string $throttle_key Unique key suffix.
	 * @param int    $ttl          Cooldown seconds.
	 * @param int    $type         Event type constant.
	 *
	 * @return int
	 */
	public static function add_throttled( string $content, string $throttle_key, int $ttl = 300, int $type = Event::TYPE_ERROR ): int {
		$transient = 'core_smtp_dbg_' . sanitize_key( $throttle_key );
		if ( get_transient( $transient ) ) {
			return 0;
		}
		set_transient( $transient, 1, $ttl );
		return Event::TYPE_DEBUG === $type ? self::add_debug( $content ) : self::add( $content, $type );
	}

	/**
	 * Insert event row into database.
	 *
	 * @param string $content Event content.
	 * @param int    $type    Event type.
	 *
	 * @return int
	 */
	public static function add( string $content, int $type = Event::TYPE_ERROR ): int {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return 0;
		}

		$initiator_obj = function_exists( 'core_smtp' ) ? core_smtp()->get_wp_mail_initiator() : null;
		$initiator     = [
			'file' => $initiator_obj ? $initiator_obj->get_file() : '',
			'line' => $initiator_obj ? $initiator_obj->get_line() : 0,
		];

		if ( Options::init()->get( 'debug_events', 'email_debug', false ) && $initiator_obj ) {
			$initiator['backtrace'] = $initiator_obj->get_backtrace();
		}

		$inserted = $wpdb->insert( // phpcs:ignore WordPress.DB
			self::get_table_name(),
			[
				'content'    => $content,
				'initiator'  => wp_json_encode( $initiator ),
				'event_type' => $type,
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
			],
			[ '%s', '%s', '%d', '%s' ]
		);

		return $inserted ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Query debug events with optional filtering & pagination.
	 *
	 * @param array<string, mixed> $args Query arguments (`limit`, `offset`, `event_type`, `search`, `date_from`, `date_to`).
	 *
	 * @return array{items: Event[], total: int}
	 */
	public static function query( array $args = [] ): array {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return [ 'items' => [], 'total' => 0 ];
		}

		$table  = self::get_table_name();
		$where  = [ '1=1' ];
		$params = [];

		if ( isset( $args['event_type'] ) && '' !== $args['event_type'] && null !== $args['event_type'] ) {
			$where[]  = 'event_type = %d';
			$params[] = (int) $args['event_type'];
		}
		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
			$where[]  = '(content LIKE %s OR initiator LIKE %s)';
			$params[] = $like;
			$params[] = $like;
		}
		if ( ! empty( $args['date_from'] ) ) {
			$where[]  = 'created_at >= %s';
			$params[] = (string) $args['date_from'] . ' 00:00:00';
		}
		if ( ! empty( $args['date_to'] ) ) {
			$where[]  = 'created_at <= %s';
			$params[] = (string) $args['date_to'] . ' 23:59:59';
		}

		$where_sql = implode( ' AND ', $where );
		$limit     = max( 1, min( 100, (int) ( $args['limit'] ?? 20 ) ) );
		$offset    = max( 0, (int) ( $args['offset'] ?? 0 ) );

		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
		$total     = empty( $params )
			? (int) $wpdb->get_var( $count_sql ) // phpcs:ignore WordPress.DB
			: (int) $wpdb->get_var( $wpdb->prepare( $count_sql, ...$params ) ); // phpcs:ignore WordPress.DB

		$select_sql = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d";
		$rows       = $wpdb->get_results( $wpdb->prepare( $select_sql, ...array_merge( $params, [ $limit, $offset ] ) ), ARRAY_A ); // phpcs:ignore WordPress.DB

		$items = [];
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$items[] = Event::from_row( $row );
			}
		}

		return [ 'items' => $items, 'total' => $total ];
	}

	/**
	 * Fetch a single event by ID.
	 *
	 * @param int $id Event ID.
	 *
	 * @return Event|null
	 */
	public static function get( int $id ): ?Event {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return null;
		}
		$table = self::get_table_name();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return $row ? Event::from_row( $row ) : null;
	}

	/**
	 * Truncate all debug events.
	 */
	public static function delete_all(): void {
		global $wpdb;
		if ( isset( $wpdb ) ) {
			$table = self::get_table_name();
			$wpdb->query( "TRUNCATE TABLE {$table}" ); // phpcs:ignore WordPress.DB
		}
	}

	/**
	 * Delete expired debug events based on retention period.
	 */
	public static function cleanup(): void {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return;
		}
		$retention = (int) Options::init()->get( 'debug_events', 'retention_period', 0 );
		if ( $retention <= 0 ) {
			return;
		}
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $retention );
		$table  = self::get_table_name();
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", $cutoff ) ); // phpcs:ignore WordPress.DB
	}
}
