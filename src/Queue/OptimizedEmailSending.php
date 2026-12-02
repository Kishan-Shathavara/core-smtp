<?php
/**
 * Optimized (non-blocking) email sending controller.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Queue;

use CoreSMTP\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Routes interactive web-request wp_mail() calls through the async Queue to speed up page loads.
 */
class OptimizedEmailSending {

	/**
	 * Register hooks if enabled.
	 */
	public function hooks(): void {
		if ( ! $this->is_enabled() ) {
			return;
		}

		add_filter( 'core_smtp_queue_is_enabled', '__return_true' );
		add_filter( 'core_smtp_mailcatcher_send_enqueue_email', [ $this, 'should_enqueue' ] );
	}

	/**
	 * Whether Optimized Email Sending is active.
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return (bool) Options::init()->get( 'general', 'optimize_email_sending_enabled', false );
	}

	/**
	 * Enqueue interactive requests; send immediately in CLI or cron contexts.
	 *
	 * @param bool $enqueue Current flag.
	 *
	 * @return bool
	 */
	public function should_enqueue( bool $enqueue ): bool {
		if ( $enqueue ) {
			return true;
		}
		if ( ( defined( 'WP_CLI' ) && WP_CLI ) || wp_doing_cron() ) {
			return false;
		}
		return true;
	}
}
