<?php
/**
 * MailCatcher contract.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Defines methods exposed by Core SMTP's PHPMailer subclass to mailers and loggers.
 */
interface MailCatcherInterface {

	/**
	 * Send the prepared email.
	 *
	 * @return bool
	 */
	public function send();

	/**
	 * Whether the email is an admin or setup wizard test email.
	 *
	 * @return bool
	 */
	public function is_test_email(): bool;

	/**
	 * Whether email sending is blocked by Do Not Send mode.
	 *
	 * @return bool
	 */
	public function is_emailing_blocked(): bool;

	/**
	 * Return PHPMailer serialized state properties for queue storage.
	 *
	 * @return array<string, mixed>
	 */
	public function get_state_properties(): array;
}
