<?php
/**
 * SMTP.com v4 API Mailer.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\SMTPcom;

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
		$this->body['channel'] = (string) $this->options->get( 'smtpcom', 'channel', '' );
		$this->set_http_header( 'Authorization', 'Bearer ' . $this->options->get( 'smtpcom', 'api_key', '' ) );
		$this->set_http_header( 'Accept', 'application/json' );
		$this->set_http_header( 'Content-Type', 'application/json' );
	}

	protected function get_endpoint(): string {
		return 'https://api.smtp.com/v4/messages';
	}

	public function is_mailer_complete(): bool {
		return ( new Options() )->is_mailer_complete( $this->connection );
	}

	protected function set_from( string $email, string $name = '' ): void {
		$this->body['originator']['from'] = array_filter( [ 'address' => $email, 'name' => $name ], static fn( $v ) => '' !== $v );
	}

	protected function set_recipients( array $recipients ): void {
		foreach ( [ 'to', 'cc', 'bcc' ] as $type ) {
			if ( empty( $recipients[ $type ] ) ) {
				continue;
			}
			foreach ( $recipients[ $type ] as $addr ) {
				$this->body['recipients'][ $type ][] = array_filter(
					[ 'address' => $addr[0] ?? '', 'name' => $addr[1] ?? '' ],
					static fn( $v ) => '' !== $v
				);
			}
		}
	}

	protected function set_reply_to( array $reply_to ): void {
		if ( ! empty( $reply_to ) ) {
			$first = reset( $reply_to );
			$this->body['originator']['reply_to'] = array_filter(
				[ 'address' => $first[0] ?? '', 'name' => $first[1] ?? '' ],
				static fn( $v ) => '' !== $v
			);
		}
	}

	protected function set_return_path( string $email ): void {}

	protected function set_subject( string $subject ): void {
		$this->body['subject'] = $subject;
	}

	protected function set_content( $content ): void {
		$charset = $this->phpmailer instanceof \PHPMailer\PHPMailer\PHPMailer ? $this->phpmailer->CharSet : 'UTF-8';
		$parts   = [];
		if ( is_array( $content ) ) {
			if ( ! empty( $content['text'] ) ) {
				$parts[] = [ 'type' => 'text/plain', 'content' => (string) $content['text'], 'charset' => $charset ];
			}
			$parts[] = [ 'type' => 'text/html', 'content' => (string) ( $content['html'] ?? '' ), 'charset' => $charset ];
		} else {
			$parts[] = [ 'type' => 'text/plain', 'content' => (string) $content, 'charset' => $charset ];
		}
		$this->body['body']['parts'] = $parts;
	}

	protected function set_custom_headers( array $headers ): void {
		if ( ! empty( $headers ) ) {
			$this->body['custom_headers'] = $headers;
		}
	}

	protected function set_attachments( array $attachments ): void {
		$out = [];
		foreach ( $attachments as $att ) {
			$read = $this->read_attachment( $att );
			if ( $read ) {
				$item = [
					'content'     => chunk_split( base64_encode( $read['content'] ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
					'type'        => $read['type'],
					'encoding'    => 'base64',
					'filename'    => $read['filename'],
					'disposition' => $read['disposition'],
				];
				if ( '' !== $read['cid'] ) {
					$item['cid'] = $read['cid'];
				}
				$out[] = $item;
			}
		}
		if ( ! empty( $out ) ) {
			$this->body['body']['attachments'] = $out;
		}
	}

	protected function process_response( array $response ): bool {
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = Helpers::json_decode_safe( wp_remote_retrieve_body( $response ) ) ?? [];

		if ( 200 === $code && ( $data['status'] ?? '' ) !== 'fail' ) {
			$msg = (string) ( $data['data']['message'] ?? '' );
			if ( preg_match( '/msg_id:\s*([^\s,]+)/', $msg, $m ) ) {
				$this->record_message_id( $m[1] );
			}
			return true;
		}

		if ( ! empty( $data['data'] ) && is_array( $data['data'] ) ) {
			$parts = [];
			foreach ( $data['data'] as $k => $v ) {
				$parts[] = is_scalar( $v ) ? "{$k}: {$v}" : wp_json_encode( $v );
			}
			$this->last_error = implode( '; ', $parts );
		} else {
			$this->last_error = sprintf( __( 'SMTP.com HTTP %d error.', 'core-smtp' ), $code );
		}

		return false;
	}
}
