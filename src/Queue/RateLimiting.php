<?php
/**
 * Sliding-window Email Rate Limiting.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Queue;

use CoreSMTP\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enforces per-minute, hourly, daily, weekly, and monthly sending caps via the Queue.
 */
class RateLimiting {

	/**
	 * Sliding window durations in seconds, ordered largest to smallest.
	 */
	const WINDOWS = [
		'month'  => 2592000, // 30 days.
		'week'   => WEEK_IN_SECONDS,
		'day'    => DAY_IN_SECONDS,
		'hour'   => HOUR_IN_SECONDS,
		'minute' => MINUTE_IN_SECONDS,
	];

	/**
	 * Queue reference.
	 */
	private Queue $queue;

	/**
	 * Constructor.
	 *
	 * @param Queue $queue Queue instance.
	 */
	public function __construct( Queue $queue ) {
		$this->queue = $queue;
	}

	/**
	 * Register hooks if rate limiting is enabled and at least one cap is > 0.
	 */
	public function hooks(): void {
		if ( ! $this->is_enabled() ) {
			return;
		}

		add_filter( 'core_smtp_queue_is_enabled', '__return_true' );
		add_filter( 'core_smtp_mailcatcher_send_enqueue_email', '__return_true', PHP_INT_MAX );
		add_filter( 'core_smtp_queue_process_count', [ $this, 'count_processable_emails' ], PHP_INT_MAX );
		add_filter(
			'core_smtp_queue_cleanup_before_datetime',
			static fn() => gmdate( 'Y-m-d H:i:s', time() - self::WINDOWS['month'] )
		);
	}

	/**
	 * Whether rate limiting is enabled with at least one positive limit.
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		$opts = Options::init();
		if ( ! $opts->get( 'rate_limit', 'enabled', false ) ) {
			return false;
		}
		foreach ( array_keys( self::WINDOWS ) as $period ) {
			if ( (int) $opts->get( 'rate_limit', $period, 0 ) > 0 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Calculate the maximum number of emails allowed to send right now across all configured windows.
	 *
	 * @param int $default_limit Default batch limit.
	 *
	 * @return int
	 */
	public function count_processable_emails( int $default_limit = 50 ): int {
		$opts      = Options::init();
		$available = $default_limit;
		$now       = time();

		foreach ( self::WINDOWS as $period => $seconds ) {
			$cap = (int) $opts->get( 'rate_limit', $period, 0 );
			if ( $cap <= 0 ) {
				continue;
			}

			$since     = gmdate( 'Y-m-d H:i:s', $now - $seconds );
			$sent      = $this->queue->count_processed_emails( $since );
			$remaining = $cap - $sent;

			if ( $remaining <= 0 ) {
				return 0;
			}

			$available = min( $available, $remaining );
		}

		return max( 0, $available );
	}
}
