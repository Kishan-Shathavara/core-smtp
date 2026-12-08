<?php
/**
 * Central Connections Manager (Primary + Additional + Active + Backup state).
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Connections;

use CoreSMTP\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves, caches, and tracks Primary, Additional, Active, and Backup connections.
 */
class ConnectionsManager {

	/**
	 * Cached connection instances by ID.
	 *
	 * @var array<string, ConnectionInterface>
	 */
	private array $connections = [];

	/**
	 * Active connection override for the current wp_mail() call.
	 */
	private ?ConnectionInterface $mail_connection = null;

	/**
	 * Backup connection queued for the current wp_mail() call.
	 */
	private ?ConnectionInterface $mail_backup_connection = null;

	/**
	 * Retrieve Primary Connection.
	 *
	 * @return ConnectionInterface
	 */
	public function get_primary_connection(): ConnectionInterface {
		return $this->get_connection( PrimaryConnection::ID );
	}

	/**
	 * Retrieve a connection by ID (defaults to Primary if missing when $fallback is true).
	 *
	 * @param string $connection_id Connection ID.
	 * @param bool   $fallback      Return primary connection if ID not found.
	 *
	 * @return ConnectionInterface|null
	 */
	public function get_connection( string $connection_id, bool $fallback = true ): ?ConnectionInterface {
		if ( isset( $this->connections[ $connection_id ] ) ) {
			return $this->connections[ $connection_id ];
		}

		if ( PrimaryConnection::ID === $connection_id || '' === $connection_id ) {
			$this->connections[ PrimaryConnection::ID ] = new PrimaryConnection();
			return $this->connections[ PrimaryConnection::ID ];
		}

		$all = ConnectionOptions::get_all_connections_data();
		if ( isset( $all[ $connection_id ] ) ) {
			$this->connections[ $connection_id ] = new AdditionalConnection( $connection_id );
			return $this->connections[ $connection_id ];
		}

		return $fallback ? $this->get_primary_connection() : null;
	}

	/**
	 * Return all connections (Primary first, followed by Additional connections).
	 *
	 * @param bool $include_primary Whether to include Primary connection.
	 *
	 * @return array<string, ConnectionInterface>
	 */
	public function get_all_connections( bool $include_primary = true ): array {
		$list = [];
		if ( $include_primary ) {
			$list[ PrimaryConnection::ID ] = $this->get_primary_connection();
		}

		foreach ( array_keys( ConnectionOptions::get_all_connections_data() ) as $id ) {
			$conn = $this->get_connection( (string) $id, false );
			if ( $conn ) {
				$list[ (string) $id ] = $conn;
			}
		}

		return $list;
	}

	/**
	 * Create a new Additional Connection and return its ID.
	 *
	 * @param string               $name Connection nickname.
	 * @param array<string, mixed> $data Connection option groups.
	 *
	 * @return string Created connection ID.
	 */
	public function create_additional_connection( string $name, array $data ): string {
		$id                   = uniqid( 'conn_', false );
		$data['connection']   = [ 'name' => sanitize_text_field( $name ) ];
		$opts                 = new ConnectionOptions( $id );
		$opts->set( $data, true );
		unset( $this->connections[ $id ] );
		return $id;
	}

	/**
	 * Swap an Additional Connection with the Primary Connection.
	 *
	 * @param string $connection_id Additional connection ID.
	 *
	 * @return bool
	 */
	public function switch_with_primary( string $connection_id ): bool {
		$additional = $this->get_connection( $connection_id, false );
		if ( ! $additional || $additional->is_primary() ) {
			return false;
		}

		$primary_opts    = Options::init();
		$additional_opts = $additional->get_options();
		$allowed_groups  = array_merge( [ 'mail' ], Options::MAILERS );

		$primary_raw    = $primary_opts->get_all_raw( true );
		$additional_raw = $additional_opts->get_all_raw( true );

		$new_primary_part    = array_intersect_key( $additional_raw, array_flip( $allowed_groups ) );
		$new_additional_part = array_intersect_key( $primary_raw, array_flip( $allowed_groups ) );
		$new_additional_part['connection'] = $additional_raw['connection'] ?? [ 'name' => $additional->get_name() ];

		$primary_opts->set( $new_primary_part );
		$additional_opts->set( $new_additional_part, true );
		$this->connections = [];

		return true;
	}

	/**
	 * Delete an Additional Connection and clean references in Backup Connection & Smart Routing.
	 *
	 * @param string $connection_id Connection ID.
	 *
	 * @return bool
	 */
	public function delete_additional_connection( string $connection_id ): bool {
		if ( PrimaryConnection::ID === $connection_id ) {
			return false;
		}
		$opts    = new ConnectionOptions( $connection_id );
		$deleted = $opts->delete();
		unset( $this->connections[ $connection_id ] );

		if ( $deleted ) {
			$main = Options::init();
			if ( $main->get( 'backup_connection', 'connection_id', '' ) === $connection_id ) {
				$main->set( [ 'backup_connection' => [ 'connection_id' => '' ] ] );
			}
			$routes = $main->get( 'smart_routing', 'routes', [] );
			if ( is_array( $routes ) && ! empty( $routes ) ) {
				$filtered = array_values(
					array_filter(
						$routes,
						static fn( $r ) => ( $r['connection_id'] ?? '' ) !== $connection_id
					)
				);
				$main->set( [ 'smart_routing' => [ 'routes' => $filtered ] ] );
			}
		}

		return $deleted;
	}

	/**
	 * Set active mail connection for the in-flight email.
	 *
	 * @param ConnectionInterface $connection Connection instance.
	 */
	public function set_mail_connection( ConnectionInterface $connection ): void {
		$this->mail_connection = $connection;
	}

	/**
	 * Get active mail connection (falls back to Primary unless $fallback is false).
	 *
	 * @param bool $fallback Return primary connection if no override set.
	 *
	 * @return ConnectionInterface|null
	 */
	public function get_mail_connection( bool $fallback = true ): ?ConnectionInterface {
		if ( null !== $this->mail_connection ) {
			return $this->mail_connection;
		}
		return $fallback ? $this->get_primary_connection() : null;
	}

	/**
	 * Reset active mail connection override.
	 */
	public function reset_mail_connection(): void {
		$this->mail_connection = null;
	}

	/**
	 * Set backup connection for the in-flight email.
	 *
	 * @param ConnectionInterface|null $connection Backup connection.
	 */
	public function set_mail_backup_connection( ?ConnectionInterface $connection ): void {
		$this->mail_backup_connection = $connection;
	}

	/**
	 * Get backup connection for the in-flight email.
	 *
	 * @return ConnectionInterface|null
	 */
	public function get_mail_backup_connection(): ?ConnectionInterface {
		return $this->mail_backup_connection;
	}

	/**
	 * Reset backup connection state.
	 */
	public function reset_mail_backup_connection(): void {
		$this->mail_backup_connection = null;
	}
}
