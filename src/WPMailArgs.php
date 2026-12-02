<?php
/**
 * Parsed wp_mail() argument container.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Normalizes wp_mail() arguments (to, subject, message, headers, attachments).
 */
class WPMailArgs {

	/**
	 * Raw wp_mail() args array.
	 *
	 * @var array<string, mixed>
	 */
	private array $args;

	/**
	 * Parsed headers cache.
	 *
	 * @var array<string, string>|null
	 */
	private ?array $parsed_headers = null;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $args wp_mail() arguments.
	 */
	public function __construct( array $args ) {
		$this->args = $args;
	}

	/**
	 * Get raw arguments array.
	 *
	 * @return array<string, mixed>
	 */
	public function get_raw(): array {
		return $this->args;
	}

	/**
	 * Get To recipients as normalized array of strings.
	 *
	 * @return string[]
	 */
	public function get_to(): array {
		$to = $this->args['to'] ?? [];
		if ( is_string( $to ) ) {
			$to = array_filter( array_map( 'trim', explode( ',', $to ) ) );
		}
		return is_array( $to ) ? array_values( array_map( 'strval', $to ) ) : [];
	}

	/**
	 * Get To recipients formatted as comma-separated string.
	 *
	 * @return string
	 */
	public function get_to_string(): string {
		return implode( ', ', $this->get_to() );
	}

	/**
	 * Get email subject.
	 *
	 * @return string
	 */
	public function get_subject(): string {
		return isset( $this->args['subject'] ) ? (string) $this->args['subject'] : '';
	}

	/**
	 * Get email body message.
	 *
	 * @return string
	 */
	public function get_message(): string {
		return isset( $this->args['message'] ) ? (string) $this->args['message'] : '';
	}

	/**
	 * Get attachments array.
	 *
	 * @return string[]
	 */
	public function get_attachments(): array {
		$attachments = $this->args['attachments'] ?? [];
		if ( is_string( $attachments ) ) {
			$attachments = array_filter( explode( "\n", str_replace( "\r\n", "\n", $attachments ) ) );
		}
		return is_array( $attachments ) ? array_values( $attachments ) : [];
	}

	/**
	 * Parse headers into lowercase-keyed associative array.
	 * Concatenates duplicate cc, bcc, and reply-to headers.
	 *
	 * @return array<string, string>
	 */
	public function get_headers(): array {
		if ( null !== $this->parsed_headers ) {
			return $this->parsed_headers;
		}

		$raw = $this->args['headers'] ?? [];
		if ( empty( $raw ) ) {
			$this->parsed_headers = [];
			return [];
		}

		if ( ! is_array( $raw ) ) {
			$lines = explode( "\n", str_replace( "\r\n", "\n", (string) $raw ) );
		} else {
			$lines = $raw;
		}

		$headers = [];
		foreach ( $lines as $key => $line ) {
			if ( is_string( $key ) && ! is_numeric( $key ) ) {
				$name    = strtolower( trim( $key ) );
				$content = trim( (string) $line );
			} else {
				$line = trim( (string) $line );
				if ( false === strpos( $line, ':' ) ) {
					continue;
				}
				[ $name, $content ] = explode( ':', $line, 2 );
				$name               = strtolower( trim( $name ) );
				$content            = trim( $content );
			}

			if ( '' === $name ) {
				continue;
			}

			if ( in_array( $name, [ 'cc', 'bcc', 'reply-to' ], true ) && isset( $headers[ $name ] ) && '' !== $headers[ $name ] ) {
				$headers[ $name ] .= ', ' . $content;
			} else {
				$headers[ $name ] = $content;
			}
		}

		$this->parsed_headers = $headers;
		return $headers;
	}

	/**
	 * Get a specific header value (case-insensitive).
	 *
	 * @param string $name Header name.
	 *
	 * @return string
	 */
	public function get_header( string $name ): string {
		$headers = $this->get_headers();
		return $headers[ strtolower( $name ) ] ?? '';
	}

	/**
	 * Parse From header into email + name.
	 *
	 * @return array{email: string, name: string}
	 */
	public function get_from(): array {
		$from = $this->get_header( 'from' );
		if ( '' === $from ) {
			return [ 'email' => '', 'name' => '' ];
		}

		if ( preg_match( '/(.*)<(.+)>/', $from, $matches ) ) {
			return [
				'name'  => trim( $matches[1], " \t\n\r\0\x0B\"'" ),
				'email' => trim( $matches[2] ),
			];
		}

		return [
			'email' => trim( $from ),
			'name'  => '',
		];
	}
}
