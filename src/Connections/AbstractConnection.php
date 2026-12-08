<?php
/**
 * Base connection implementation.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Connections;

use CoreSMTP\MailCatcherInterface;
use CoreSMTP\Providers\Loader;
use CoreSMTP\Providers\MailerInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared connection behavior across Primary and Additional connections.
 */
abstract class AbstractConnection implements ConnectionInterface {

	/**
	 * Get combined title (`Name (Mailer)`).
	 *
	 * @return string
	 */
	public function get_title(): string {
		$slug  = $this->get_mailer_slug();
		$title = Loader::get_mailer_title( $slug );
		return sprintf( '%s (%s)', $this->get_name(), $title );
	}

	/**
	 * Active mailer slug.
	 *
	 * @return string
	 */
	public function get_mailer_slug(): string {
		return (string) $this->get_options()->get( 'mail', 'mailer', 'mail' );
	}

	/**
	 * Instantiate mailer transport for this connection.
	 *
	 * @param MailCatcherInterface $phpmailer MailCatcher instance.
	 *
	 * @return MailerInterface|null
	 */
	public function get_mailer( MailCatcherInterface $phpmailer ): ?MailerInterface {
		return Loader::get_mailer( $this->get_mailer_slug(), $phpmailer, $this );
	}

	/**
	 * Whether this is the primary connection.
	 *
	 * @return bool
	 */
	public function is_primary(): bool {
		return false;
	}
}
