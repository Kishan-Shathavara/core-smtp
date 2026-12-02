<?php
/**
 * WP-CLI command suite (`wp core-smtp`).
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\WPCLI;

use CoreSMTP\Admin\TestEmail;
use CoreSMTP\Logs\Logs;
use CoreSMTP\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers `wp core-smtp` subcommands (`setup`, `option`, `test`, `logs`, `queue`).
 */
class Bootstrap {

	public function register(): void {
		if ( ! class_exists( '\\WP_CLI' ) ) {
			return;
		}

		\WP_CLI::add_command( 'core-smtp', self::class );
	}

	/**
	 * Send a test email.
	 *
	 * ## OPTIONS
	 *
	 * <recipient>
	 * : Target email address.
	 *
	 * [--plain]
	 * : Send plain text instead of HTML.
	 *
	 * [--connection=<id>]
	 * : Connection ID (defaults to primary).
	 */
	public function test( array $args, array $assoc_args ): void {
		$recipient = $args[0] ?? '';
		$is_plain  = isset( $assoc_args['plain'] );
		$conn_id   = (string) ( $assoc_args['connection'] ?? 'primary' );
		$conn      = core_smtp()->get_connections_manager()->get_connection( $conn_id, true );

		$tester = ( new TestEmail() )->with_connection( $conn )->as_html( ! $is_plain );
		if ( $tester->send( $recipient ) ) {
			\WP_CLI::success( sprintf( 'Test email sent to %s via %s.', $recipient, $conn->get_title() ) );
		} else {
			\WP_CLI::error( 'Failed to send test email: ' . $tester->get_last_error() );
		}
	}

	/**
	 * Manage Core SMTP options (`get`, `set`, `list`).
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : Action (`get`, `set`, `list`).
	 *
	 * [<flag>]
	 * : Dotted option key (`group.key`).
	 *
	 * [<value>]
	 * : Value when using `set`.
	 *
	 * [--show-sensitive]
	 * : Reveal masked passwords/keys.
	 */
	public function option( array $args, array $assoc_args ): void {
		$action         = $args[0] ?? 'list';
		$flag           = $args[1] ?? '';
		$value          = $args[2] ?? null;
		$show_sensitive = isset( $assoc_args['show-sensitive'] );
		$opts           = Options::init();

		if ( 'list' === $action ) {
			$rows = [];
			foreach ( $opts->get_all_raw() as $group => $items ) {
				if ( ! is_array( $items ) ) {
					continue;
				}
				foreach ( $items as $k => $v ) {
					$is_sens = in_array( $k, Options::ENCRYPTED_FIELDS[ $group ] ?? [], true );
					$display = ( $is_sens && ! $show_sensitive && '' !== (string) $v ) ? '********' : ( is_scalar( $v ) ? (string) $v : wp_json_encode( $v ) );
					$rows[]  = [ 'option' => "{$group}.{$k}", 'value' => $display ];
				}
			}
			\WP_CLI\Utils\format_items( 'table', $rows, [ 'option', 'value' ] );
			return;
		}

		if ( false === strpos( $flag, '.' ) ) {
			\WP_CLI::error( 'Option key must use group.key notation (e.g., smtp.host).' );
		}
		[ $group, $key ] = explode( '.', $flag, 2 );

		if ( 'get' === $action ) {
			$val     = $opts->get( $group, $key );
			$is_sens = in_array( $key, Options::ENCRYPTED_FIELDS[ $group ] ?? [], true );
			if ( $is_sens && ! $show_sensitive && '' !== (string) $val ) {
				$val = '********';
			}
			\WP_CLI::line( is_scalar( $val ) ? (string) $val : wp_json_encode( $val ) );
			return;
		}

		if ( 'set' === $action ) {
			if ( $opts->is_const_defined( $group, $key ) ) {
				\WP_CLI::error( "Option {$flag} is locked by a wp-config.php constant." );
			}
			if ( null === $value ) {
				\WP_CLI::error( 'Missing value argument for set.' );
			}
			$opts->set( [ $group => [ $key => $value ] ] );
			\WP_CLI::success( "Updated {$flag}." );
		}
	}

	/**
	 * Process pending queued emails immediately.
	 */
	public function queue(): void {
		$count = core_smtp()->get_queue()->process();
		\WP_CLI::success( sprintf( 'Processed %d queued email(s).', $count ) );
	}

	/**
	 * List recent email logs.
	 *
	 * ## OPTIONS
	 *
	 * [--limit=<n>]
	 * : Number of rows (default 10).
	 */
	public function logs( array $args, array $assoc_args ): void {
		$limit = (int) ( $assoc_args['limit'] ?? 10 );
		$res   = Logs::query( [ 'limit' => $limit ] );
		$rows  = [];
		foreach ( $res['items'] as $email ) {
			$rows[] = [
				'id'      => $email->id,
				'status'  => $email->get_status_label(),
				'subject' => $email->subject,
				'to'      => implode( ', ', $email->people['to'] ?? [] ),
				'mailer'  => $email->mailer,
				'date'    => $email->date_sent,
			];
		}
		\WP_CLI\Utils\format_items( 'table', $rows, [ 'id', 'status', 'subject', 'to', 'mailer', 'date' ] );
	}
}
