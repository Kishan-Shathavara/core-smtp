<?php
/**
 * Per-connection options store for Additional Connections.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Connections;

use CoreSMTP\Helpers\WP;
use CoreSMTP\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores all additional connection configurations in `core_smtp_additional_connections` option.
 */
class ConnectionOptions extends Options {

	/**
	 * Option name holding additional connections map.
	 */
	const META_KEY = 'core_smtp_additional_connections';

	/**
	 * Target connection ID.
	 */
	private string $connection_id;

	/**
	 * Allowed option groups per additional connection.
	 *
	 * @return string[]
	 */
	public static function get_allowed_groups(): array {
		return array_merge( [ 'connection', 'mail' ], self::MAILERS );
	}

	/**
	 * Constructor.
	 *
	 * @param string $connection_id Additional connection ID.
	 */
	public function __construct( string $connection_id ) {
		$this->connection_id = $connection_id;
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_main_options(): bool {
		return false;
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_const_enabled(): bool {
		return false;
	}

	/**
	 * Retrieve all stored additional connection option maps.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_all_connections_data(): array {
		$data = WP::use_global_plugin_settings()
			? get_blog_option( get_main_site_id(), self::META_KEY, [] )
			: get_option( self::META_KEY, [] );

		return is_array( $data ) ? $data : [];
	}

	/**
	 * Persist the entire additional connections map.
	 *
	 * @param array<string, array<string, mixed>> $all Connections map.
	 *
	 * @return bool
	 */
	public static function save_all_connections_data( array $all ): bool {
		if ( WP::use_global_plugin_settings() ) {
			return (bool) update_blog_option( get_main_site_id(), self::META_KEY, $all );
		}
		return (bool) update_option( self::META_KEY, $all, false );
	}

	/**
	 * Load options for this specific connection ID.
	 *
	 * @param bool $reload Force reload from DB.
	 *
	 * @return array<string, mixed>
	 */
	public function get_all_raw( bool $reload = false ): array {
		if ( null !== $this->options && ! $reload ) {
			return $this->options;
		}

		$all = self::get_all_connections_data();
		$raw = isset( $all[ $this->connection_id ] ) && is_array( $all[ $this->connection_id ] )
			? $all[ $this->connection_id ]
			: [];

		$defaults      = array_intersect_key( Options::get_defaults(), array_flip( self::get_allowed_groups() ) );
		$this->options = $this->merge_defaults( $defaults, $raw );
		return $this->options;
	}

	/**
	 * Save options for this specific connection ID.
	 *
	 * @param array<string, mixed> $options       Updated option groups.
	 * @param bool                 $first_is_full Replace connection groups when true.
	 *
	 * @return bool
	 */
	public function set( array $options, bool $first_is_full = false ): bool {
		$allowed  = array_flip( self::get_allowed_groups() );
		$filtered = array_intersect_key( $options, $allowed );
		$existing = $this->get_all_raw( true );
		$defaults = array_intersect_key( Options::get_defaults(), $allowed );
		$merged   = $first_is_full
			? $this->merge_defaults( $defaults, $filtered )
			: $this->merge_recursive( $existing, $filtered );

		$merged        = $this->encrypt_sensitive_fields( $merged, $existing );
		$this->options = $merged;

		$all                         = self::get_all_connections_data();
		$all[ $this->connection_id ] = $merged;

		return self::save_all_connections_data( $all );
	}

	/**
	 * Delete this connection from storage.
	 *
	 * @return bool
	 */
	public function delete(): bool {
		$all = self::get_all_connections_data();
		if ( ! isset( $all[ $this->connection_id ] ) ) {
			return false;
		}
		unset( $all[ $this->connection_id ] );
		$this->options = null;
		return self::save_all_connections_data( $all );
	}
}
