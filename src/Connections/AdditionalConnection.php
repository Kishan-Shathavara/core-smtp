<?php
/**
 * Additional sending connection entity.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Connections;

use CoreSMTP\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Represents a user-created Additional Connection used for Smart Routing, Backup, or Alerts.
 */
class AdditionalConnection extends AbstractConnection {

	/**
	 * Unique connection ID.
	 */
	private string $id;

	/**
	 * Scoped connection options.
	 */
	private ConnectionOptions $options;

	/**
	 * Constructor.
	 *
	 * @param string $id Connection ID.
	 */
	public function __construct( string $id ) {
		$this->id      = $id;
		$this->options = new ConnectionOptions( $id );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return $this->id;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		$name = (string) $this->options->get( 'connection', 'name', '' );
		return '' !== $name ? $name : $this->id;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_options(): Options {
		return $this->options;
	}
}
