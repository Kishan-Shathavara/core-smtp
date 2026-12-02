<?php
/**
 * Mailer transport contract.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Contract implemented by every Core SMTP mailer transport.
 */
interface MailerInterface {

	/**
	 * Send the email configured in the attached MailCatcher.
	 *
	 * @return bool
	 */
	public function send(): bool;

	/**
	 * Whether required credentials/configuration are present for this mailer.
	 *
	 * @return bool
	 */
	public function is_mailer_complete(): bool;

	/**
	 * Return human-readable error message from the last failed send.
	 *
	 * @return string
	 */
	public function get_last_error(): string;

	/**
	 * Return provider message ID captured from send response, if any.
	 *
	 * @return string
	 */
	public function get_message_id(): string;

	/**
	 * Whether this mailer supports asynchronous delivery status verification.
	 *
	 * @return bool
	 */
	public function should_verify_sent_status(): bool;
}
