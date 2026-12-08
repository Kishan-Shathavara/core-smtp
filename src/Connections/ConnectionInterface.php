<?php
/**
 * Connection contract for Core SMTP.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Connections;

use CoreSMTP\Options;
use CoreSMTP\Providers\MailerInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Interface representing a configured sending connection (Primary or Additional).
 */
interface ConnectionInterface {

	/**
	 * Connection unique ID (`primary` or uniqid string).
	 *
	 * @return string
	 */
	public function get_id(): string;

	/**
	 * Human-readable connection nickname.
	 *
	 * @return string
	 */
	public function get_name(): string;

	/**
	 * Combined display title: `Name (Mailer Title)`.
	 *
	 * @return string
	 */
	public function get_title(): string;

	/**
	 * Active mailer slug for this connection.
	 *
	 * @return string
	 */
	public function get_mailer_slug(): string;

	/**
	 * Instantiate the mailer transport for this connection.
	 *
	 * @param \CoreSMTP\MailCatcherInterface $phpmailer MailCatcher instance.
	 *
	 * @return MailerInterface|null
	 */
	public function get_mailer( \CoreSMTP\MailCatcherInterface $phpmailer ): ?MailerInterface;

	/**
	 * Options store scoped to this connection.
	 *
	 * @return Options
	 */
	public function get_options(): Options;

	/**
	 * Whether this is the primary connection.
	 *
	 * @return bool
	 */
	public function is_primary(): bool;
}
