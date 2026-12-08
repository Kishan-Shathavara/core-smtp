<?php
/**
 * SendGrid v3 API Mailer.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\Sendgrid;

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
		$this->set_http_header( 'Authorization', 'Bearer ' . $this->options->get( 'sendgrid', 'api_key', '' ) );
		$this->set_http_header( 'Content-Type', 'application/json' );
	}

	protected function get_endpoint(): string {
		return 'https://api.sendgrid.com/v3/mail/send';
	}

	public function is_mailer_complete(): bool {
		return ( new Options() )->is_mailer_complete( $this->connection );
	}

	protected function set_from( string $email, string $name = '' ): void {
		$this->body['from'] = array_filter( [ 'email' => $email, 'name' => $name ], static fn( $v ) => '' !== $v );
	}

	protected function set_recipients( array $recipients ): void {
		$pers = [];
		foreach ( [ 'to', 'cc', 'bcc' ] as $type ) {
			if ( empty( $recipients[ $type ] ) ) {
				continue;
			}
			foreach ( $recipients[ $type ] as $addr ) {
				$pers[ $type ][] = array_filter( [ 'email' => $addr[0] ?? '', 'name' => $addr[1] ?? '' ], static fn( $v ) => '' !== $v );
			}
		}
		if ( ! empty( $pers ) ) {
			$this->body['personalizations'] = [ $pers ];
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
		$parts = [];
		if ( is_array( $content ) ) {
			if ( ! empty( $content['text'] ) ) {
				$parts[] = [ 'type' => 'text/plain', 'value' => (string) $content['text'] ];
			}
			$parts[] = [ 'type' => 'text/html', 'value' => (string) ( $content['html'] ?? '' ) ];
		} else {
			$parts[] = [ 'type' => 'text/plain', 'value' => (string) $content ];
		}
		$this->body['content'] = $parts;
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
				$item = [
					'content'     => base64_encode( $read['content'] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
					'type'        => $read['type'],
					'filename'    => $read['filename'],
					'disposition' => $read['disposition'],
				];
				if ( '' !== $read['cid'] ) {
					$item['content_id'] = $read['cid'];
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

		$data = Helpers::json_decode_safe( wp_remote_retrieve_body( $response ) ) ?? [];
		if ( ! empty( $data['errors'] ) && is_array( $data['errors'] ) ) {
			$msgs             = array_map( static fn( $e ) => (string) ( $e['message'] ?? '' ), $data['errors'] );
			$this->last_error = implode( '; ', array_filter( $msgs ) );
		} else {
			$this->last_error = sprintf( __( 'SendGrid HTTP %d error.', 'core-smtp' ), $code );
		}

		return false;
	}
}
