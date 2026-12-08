<?php
/**
 * Primary sending connection.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Connections;

use CoreSMTP\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Represents the default Primary connection backed by Options::init().
 */
class PrimaryConnection extends AbstractConnection {

	/**
	 * Connection ID.
	 */
	const ID = 'primary';

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return self::ID;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return __( 'Primary', 'core-smtp' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_options(): Options {
		return Options::init();
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_primary(): bool {
		return true;
	}
}
