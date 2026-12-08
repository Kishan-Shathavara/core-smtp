<?php
/**
 * Mailtrap REST API Mailer.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\Mailtrap;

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
		$this->set_http_header( 'Authorization', 'Bearer ' . $this->options->get( 'mailtrap', 'api_key', '' ) );
		$this->set_http_header( 'Content-Type', 'application/json' );
		$this->set_http_header( 'Accept', 'application/json' );
	}

	protected function get_endpoint(): string {
		$inbox = trim( (string) $this->options->get( 'mailtrap', 'sandbox_inbox_id', '' ) );
		if ( '' !== $inbox ) {
			return 'https://sandbox.api.mailtrap.io/api/send/' . rawurlencode( $inbox );
		}
		return 'https://send.api.mailtrap.io/api/send';
	}

	public function is_mailer_complete(): bool {
		return ( new Options() )->is_mailer_complete( $this->connection );
	}

	protected function set_from( string $email, string $name = '' ): void {
		$from = [ 'email' => $email ];
		if ( '' !== $name ) {
			$from['name'] = $name;
		}
		$this->body['from'] = $from;
	}

	protected function set_recipients( array $recipients ): void {
		foreach ( [ 'to', 'cc', 'bcc' ] as $type ) {
			if ( empty( $recipients[ $type ] ) ) {
				continue;
			}
			foreach ( $recipients[ $type ] as $addr ) {
				$item = [ 'email' => (string) ( $addr[0] ?? '' ) ];
				if ( ! empty( $addr[1] ) ) {
					$item['name'] = (string) $addr[1];
				}
				$this->body[ $type ][] = $item;
			}
		}
	}

	protected function set_reply_to( array $reply_to ): void {
		if ( empty( $reply_to ) ) {
			return;
		}
		$first = $reply_to[0];
		$this->body['headers']['Reply-To'] = Helpers::format_email_address( (string) ( $first[0] ?? '' ), (string) ( $first[1] ?? '' ) );
	}

	protected function set_return_path( string $email ): void {}

	protected function set_subject( string $subject ): void {
		$this->body['subject'] = $subject;
	}

	protected function set_content( $content ): void {
		if ( is_array( $content ) ) {
			if ( ! empty( $content['text'] ) ) {
				$this->body['text'] = (string) $content['text'];
			}
			$this->body['html'] = (string) ( $content['html'] ?? '' );
		} else {
			$this->body['text'] = (string) $content;
		}
	}

	protected function set_custom_headers( array $headers ): void {
		foreach ( $headers as $k => $v ) {
			$this->body['headers'][ $k ] = $v;
		}
	}

	protected function set_attachments( array $attachments ): void {
		$out = [];
		foreach ( $attachments as $att ) {
			$read = $this->read_attachment( $att );
			if ( $read ) {
				$item = [
					'filename' => $read['filename'],
					'type'     => $read['type'],
					'content'  => base64_encode( $read['content'] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				];
				if ( '' !== $read['cid'] ) {
					$item['content_id']  = $read['cid'];
					$item['disposition'] = 'inline';
				}
				$out[] = $item;
			}
		}
		if ( ! empty( $out ) ) {
			$this->body['attachments'] = $out;
		}
	}

	protected function process_response( array $response ): bool {
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = Helpers::json_decode_safe( wp_remote_retrieve_body( $response ) ) ?? [];

		if ( $code >= 200 && $code < 300 && ! empty( $data['success'] ) ) {
			if ( ! empty( $data['message_ids'][0] ) ) {
				$this->record_message_id( (string) $data['message_ids'][0] );
			}
			return true;
		}

		$err = ! empty( $data['errors'] ) && is_array( $data['errors'] ) ? implode( '; ', $data['errors'] ) : '';
		$this->last_error = '' !== $err ? $err : sprintf( __( 'Mailtrap HTTP %d error.', 'core-smtp' ), $code );
		return false;
	}
}
