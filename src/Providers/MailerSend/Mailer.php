<?php
/**
 * MailerSend v1 API Mailer.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\MailerSend;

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
		$this->set_http_header( 'Authorization', 'Bearer ' . $this->options->get( 'mailersend', 'api_key', '' ) );
		$this->set_http_header( 'Content-Type', 'application/json' );
		$this->set_http_header( 'Accept', 'application/json' );
	}

	protected function get_endpoint(): string {
		return 'https://api.mailersend.com/v1/email';
	}

	public function is_mailer_complete(): bool {
		return ( new Options() )->is_mailer_complete( $this->connection );
	}

	protected function set_from( string $email, string $name = '' ): void {
		$this->body['from'] = array_filter( [ 'email' => $email, 'name' => $name ], static fn( $v ) => '' !== $v );
	}

	protected function set_recipients( array $recipients ): void {
		foreach ( [ 'to', 'cc', 'bcc' ] as $type ) {
			if ( empty( $recipients[ $type ] ) ) {
				continue;
			}
			foreach ( $recipients[ $type ] as $addr ) {
				$this->body[ $type ][] = array_filter( [ 'email' => $addr[0] ?? '', 'name' => $addr[1] ?? '' ], static fn( $v ) => '' !== $v );
			}
		}
	}

	protected function set_reply_to( array $reply_to ): void {
		if ( ! empty( $reply_to ) ) {
			$first = reset( $reply_to );
			$this->body['reply_to'] = array_filter( [ 'email' => $first[0] ?? '', 'name' => $first[1] ?? '' ], static fn( $v ) => '' !== $v );
		}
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
		if ( ! $this->options->get( 'mailersend', 'has_pro_plan', false ) ) {
			return;
		}
		$out = [];
		foreach ( $headers as $name => $val ) {
			$out[] = [ 'name' => $name, 'value' => $val ];
		}
		if ( ! empty( $out ) ) {
			$this->body['headers'] = $out;
		}
	}

	protected function set_attachments( array $attachments ): void {
		$out = [];
		foreach ( $attachments as $att ) {
			$read = $this->read_attachment( $att );
			if ( $read ) {
				$item = [
					'filename'    => $read['filename'],
					'content'     => base64_encode( $read['content'] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
					'disposition' => $read['disposition'],
				];
				if ( '' !== $read['cid'] ) {
					$item['id'] = $read['cid'];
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
		if ( 202 === $code ) {
			$msg_id = (string) wp_remote_retrieve_header( $response, 'x-message-id' );
			if ( '' !== $msg_id ) {
				$this->record_message_id( $msg_id );
			}
			return true;
		}

		$data             = Helpers::json_decode_safe( wp_remote_retrieve_body( $response ) ) ?? [];
		$this->last_error = (string) ( $data['message'] ?? sprintf( __( 'MailerSend HTTP %d error.', 'core-smtp' ), $code ) );
		return false;
	}
}
