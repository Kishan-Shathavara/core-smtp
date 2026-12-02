<?php
/**
 * Brevo v3 API Mailer.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\Brevo;

use CoreSMTP\Connections\ConnectionInterface;
use CoreSMTP\Helpers\Helpers;
use CoreSMTP\MailCatcherInterface;
use CoreSMTP\Providers\MailerAbstract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Mailer extends MailerAbstract {

	public function __construct( MailCatcherInterface $phpmailer, ConnectionInterface $connection ) {
		parent::__construct( $phpmailer, $connection );
		$this->set_http_header( 'api-key', (string) $this->options->get( 'brevo', 'api_key', '' ) );
		$this->set_http_header( 'Content-Type', 'application/json' );
		$this->set_http_header( 'Accept', 'application/json' );
	}

	protected function get_endpoint(): string {
		return 'https://api.brevo.com/v3/smtp/email';
	}

	public function is_mailer_complete(): bool {
		return ( new Options() )->is_mailer_complete( $this->connection );
	}

	protected function set_from( string $email, string $name = '' ): void {
		$this->body['sender'] = array_filter( [ 'email' => $email, 'name' => $name ], static fn( $v ) => '' !== $v );
	}

	protected function set_recipients( array $recipients ): void {
		foreach ( [ 'to', 'cc', 'bcc' ] as $type ) {
			if ( empty( $recipients[ $type ] ) ) {
				continue;
			}
			foreach ( $recipients[ $type ] as $addr ) {
				$this->body[ $type ][] = array_filter(
					[ 'email' => $addr[0] ?? '', 'name' => $addr[1] ?? '' ],
					static fn( $v ) => '' !== $v
				);
			}
		}
	}

	protected function set_reply_to( array $reply_to ): void {
		if ( ! empty( $reply_to ) ) {
			$first = reset( $reply_to );
			$this->body['replyTo'] = array_filter(
				[ 'email' => $first[0] ?? '', 'name' => $first[1] ?? '' ],
				static fn( $v ) => '' !== $v
			);
		}
	}

	protected function set_return_path( string $email ): void {}

	protected function set_subject( string $subject ): void {
		$this->body['subject'] = $subject;
	}

	protected function set_content( $content ): void {
		if ( is_array( $content ) ) {
			if ( ! empty( $content['text'] ) ) {
				$this->body['textContent'] = (string) $content['text'];
			}
			$this->body['htmlContent'] = (string) ( $content['html'] ?? '' );
		} else {
			$this->body['textContent'] = (string) $content;
		}
	}

	protected function set_custom_headers( array $headers ): void {
		if ( ! empty( $headers ) ) {
			$this->body['headers'] = $headers;
		}
	}

	protected function set_attachments( array $attachments ): void {
		$out = [];
		foreach ( $attachments as $att ) {
			$read = $this->read_attachment( $att );
			if ( $read ) {
				$out[] = [
					'name'    => $read['filename'],
					'content' => base64_encode( $read['content'] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				];
			}
		}
		if ( ! empty( $out ) ) {
			$this->body['attachment'] = $out;
		}
	}

	protected function process_response( array $response ): bool {
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = Helpers::json_decode_safe( wp_remote_retrieve_body( $response ) ) ?? [];

		if ( in_array( $code, [ 201, 202 ], true ) && ! empty( $data['messageId'] ) ) {
			$this->record_message_id( (string) $data['messageId'] );
			return true;
		}

		$this->last_error = ! empty( $data['message'] )
			? (string) $data['message'] . ( ! empty( $data['code'] ) ? ' [' . $data['code'] . ']' : '' )
			: sprintf( __( 'Brevo HTTP %d error.', 'core-smtp' ), $code );

		return false;
	}
}
