<?php
/**
 * Mandrill v1.0 API Mailer.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\Mandrill;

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
		$this->body['key'] = (string) $this->options->get( 'mandrill', 'api_key', '' );
		$this->set_http_header( 'Content-Type', 'application/json' );
	}

	protected function get_endpoint(): string {
		return 'https://mandrillapp.com/api/1.0/messages/send';
	}

	public function is_mailer_complete(): bool {
		return ( new Options() )->is_mailer_complete( $this->connection );
	}

	protected function set_from( string $email, string $name = '' ): void {
		$this->body['message']['from_email'] = $email;
		if ( '' !== $name ) {
			$this->body['message']['from_name'] = $name;
		}
	}

	protected function set_recipients( array $recipients ): void {
		$to = [];
		foreach ( [ 'to', 'cc', 'bcc' ] as $type ) {
			foreach ( $recipients[ $type ] ?? [] as $addr ) {
				$to[] = array_filter(
					[
						'email' => $addr[0] ?? '',
						'name'  => $addr[1] ?? '',
						'type'  => $type,
					],
					static fn( $v ) => '' !== $v
				);
			}
		}
		$this->body['message']['to'] = $to;
	}

	protected function set_reply_to( array $reply_to ): void {
		if ( ! empty( $reply_to ) ) {
			$first = reset( $reply_to );
			$this->body['message']['headers']['Reply-To'] = Helpers::format_email_address( (string) ( $first[0] ?? '' ), (string) ( $first[1] ?? '' ) );
		}
	}

	protected function set_return_path( string $email ): void {}

	protected function set_subject( string $subject ): void {
		$this->body['message']['subject'] = $subject;
	}

	protected function set_content( $content ): void {
		if ( is_array( $content ) ) {
			if ( ! empty( $content['text'] ) ) {
				$this->body['message']['text'] = (string) $content['text'];
			}
			$this->body['message']['html'] = (string) ( $content['html'] ?? '' );
		} else {
			$this->body['message']['text'] = (string) $content;
		}
	}

	protected function set_custom_headers( array $headers ): void {
		if ( ! empty( $headers ) ) {
			$existing = $this->body['message']['headers'] ?? [];
			$this->body['message']['headers'] = array_merge( $existing, $headers );
		}
	}

	protected function set_attachments( array $attachments ): void {
		$out = [];
		foreach ( $attachments as $att ) {
			$read = $this->read_attachment( $att );
			if ( $read ) {
				$out[] = [
					'type'    => $read['type'],
					'name'    => $read['filename'],
					'content' => base64_encode( $read['content'] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				];
			}
		}
		if ( ! empty( $out ) ) {
			$this->body['message']['attachments'] = $out;
		}
	}

	protected function process_response( array $response ): bool {
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = Helpers::json_decode_safe( wp_remote_retrieve_body( $response ) ) ?? [];

		if ( 200 === $code && isset( $data[0]['status'] ) && in_array( $data[0]['status'], [ 'sent', 'queued' ], true ) ) {
			if ( ! empty( $data[0]['_id'] ) ) {
				$this->record_message_id( (string) $data[0]['_id'] );
			}
			return true;
		}

		$this->last_error = (string) ( $data[0]['reject_reason'] ?? $data['message'] ?? sprintf( __( 'Mandrill HTTP %d error.', 'core-smtp' ), $code ) );
		return false;
	}
}
