<?php
/**
 * SMTP socket preflight probe (TCP, EHLO, STARTTLS, AUTH).
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\SMTP;

use CoreSMTP\Connections\ConnectionInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Probes an SMTP server directly to diagnose port, TLS, and auth issues before sending.
 */
class Preflight {

	/**
	 * Run SMTP socket preflight checks.
	 *
	 * @param ConnectionInterface $connection Connection to test.
	 *
	 * @return array{ok: bool, code: string, message: string, warnings: string[]}
	 */
	public function run( ConnectionInterface $connection ): array {
		if ( ! class_exists( '\PHPMailer\PHPMailer\SMTP', false ) && defined( 'ABSPATH' ) && defined( 'WPINC' ) ) {
			$smtp_file = ABSPATH . WPINC . '/PHPMailer/SMTP.php';
			if ( is_readable( $smtp_file ) ) {
				require_once $smtp_file;
			}
		}

		$opts       = $connection->get_options();
		$host       = (string) $opts->get( 'smtp', 'host', '' );
		$port       = (int) $opts->get( 'smtp', 'port', 587 );
		$encryption = (string) $opts->get( 'smtp', 'encryption', 'tls' );
		$autotls    = (bool) $opts->get( 'smtp', 'autotls', true );
		$auth       = (bool) $opts->get( 'smtp', 'auth', true );
		$user       = (string) $opts->get( 'smtp', 'user', '' );
		$pass       = (string) $opts->get( 'smtp', 'pass', '' );
		$warnings   = [];

		if ( '' === $host || $port <= 0 ) {
			return [ 'ok' => false, 'code' => 'missing_config', 'message' => __( 'SMTP host and port are required.', 'core-smtp' ), 'warnings' => [] ];
		}

		$smtp          = new \PHPMailer\PHPMailer\SMTP();
		$smtp->Timeout = 10;
		$connect_host  = ( 'ssl' === $encryption ? 'ssl://' : '' ) . $host;

		if ( ! $smtp->connect( $connect_host, $port, 10 ) ) {
			$err_detail = $smtp->getError()['error'] ?? '';
			$alt_open   = $this->probe_alternative_ports( $host, $port );
			$msg        = sprintf(
				/* translators: 1: Host, 2: Port, 3: Detail. */
				__( 'Could not connect to %1$s:%2$d (%3$s).', 'core-smtp' ),
				$host,
				$port,
				$err_detail ?: __( 'connection failed', 'core-smtp' )
			);
			if ( ! empty( $alt_open ) ) {
				$msg .= ' ' . sprintf(
					/* translators: %s: Reachable ports. */
					__( 'Alternative SMTP ports reachable: %s.', 'core-smtp' ),
					implode( ', ', $alt_open )
				);
			}
			return [ 'ok' => false, 'code' => 'unreached', 'message' => $msg, 'warnings' => [] ];
		}

		$domain = wp_parse_url( home_url(), PHP_URL_HOST ) ?: 'localhost';
		if ( ! $smtp->hello( $domain ) ) {
			$smtp->quit();
			return [ 'ok' => false, 'code' => 'ehlo_failed', 'message' => __( 'SMTP EHLO handshake failed.', 'core-smtp' ), 'warnings' => [] ];
		}

		$caps = $smtp->getServerExtList();
		if ( ( 'tls' === $encryption || ( 'none' === $encryption && $autotls ) ) && is_array( $caps ) && isset( $caps['STARTTLS'] ) ) {
			if ( ! $smtp->startTLS() || ! $smtp->hello( $domain ) ) {
				$err = $smtp->getError()['error'] ?? '';
				$smtp->quit();
				return [
					'ok'       => false,
					'code'     => 'starttls_failed',
					'message'  => sprintf( __( 'STARTTLS negotiation failed: %s', 'core-smtp' ), $err ),
					'warnings' => [],
				];
			}
			$caps = $smtp->getServerExtList();
		} elseif ( 'tls' === $encryption && ( ! is_array( $caps ) || ! isset( $caps['STARTTLS'] ) ) ) {
			$warnings[] = __( 'Server did not advertise STARTTLS even though TLS encryption is selected.', 'core-smtp' );
		}

		if ( $auth ) {
			if ( ! $smtp->authenticate( $user, $pass ) ) {
				$err = $smtp->getError()['smtp_msg'] ?? ( $smtp->getError()['error'] ?? __( 'Authentication failed.', 'core-smtp' ) );
				$smtp->quit();
				return [ 'ok' => false, 'code' => 'auth_failed', 'message' => trim( (string) $err ), 'warnings' => $warnings ];
			}
		} elseif ( is_array( $caps ) && isset( $caps['AUTH'] ) ) {
			$warnings[] = __( 'SMTP server advertises AUTH, but Authentication is disabled.', 'core-smtp' );
		}

		$smtp->quit();
		return [
			'ok'       => true,
			'code'     => 'ok',
			'message'  => __( 'SMTP connection, TLS, and authentication checks passed.', 'core-smtp' ),
			'warnings' => $warnings,
		];
	}

	/**
	 * Probe common alternative SMTP ports when the configured port is unreachable.
	 *
	 * @param string $host         Target host.
	 * @param int    $current_port Configured port.
	 *
	 * @return int[]
	 */
	private function probe_alternative_ports( string $host, int $current_port ): array {
		$open = [];
		foreach ( [ 587, 465, 2525 ] as $port ) {
			if ( $port === $current_port ) {
				continue;
			}
			$fp = @fsockopen( $host, $port, $errno, $errstr, 5 );
			if ( is_resource( $fp ) ) {
				$open[] = $port;
				fclose( $fp );
			}
		}
		return $open;
	}
}
