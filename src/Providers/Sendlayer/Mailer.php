<?php
/**
 * SendLayer API Mailer.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\Sendlayer;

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
		$this->set_http_header( 'Authorization', 'Bearer ' . $this->options->get( 'sendlayer', 'api_key', '' ) );
		$this->set_http_header( 'Accept', 'application/json' );
		$this->set_http_header( 'Content-Type', 'application/json' );
	}

	protected function get_endpoint(): string {
		return 'https://console.sendlayer.com/api/v1/email';
	}

	public function is_mailer_complete(): bool {
		return ( new Options() )->is_mailer_complete( $this->connection );
	}

	protected function set_from( string $email, string $name = '' ): void {
		$this->body['From'] = array_filter( [ 'Email' => $email, 'Name' => $name ], static fn( $v ) => '' !== $v );
	}

	protected function set_recipients( array $recipients ): void {
		foreach ( [ 'to' => 'To', 'cc' => 'Cc', 'bcc' => 'Bcc' ] as $type => $key ) {
			if ( empty( $recipients[ $type ] ) ) {
				continue;
			}
			$list = [];
			foreach ( $recipients[ $type ] as $addr ) {
				$list[] = array_filter( [ 'Email' => $addr[0] ?? '', 'Name' => $addr[1] ?? '' ], static fn( $v ) => '' !== $v );
			}
			$this->body[ $key ] = $list;
		}
	}

	protected function set_reply_to( array $reply_to ): void {
		if ( empty( $reply_to ) ) {
			return;
		}
		$list = [];
		foreach ( $reply_to as $addr ) {
			$list[] = array_filter( [ 'Email' => $addr[0] ?? '', 'Name' => $addr[1] ?? '' ], static fn( $v ) => '' !== $v );
		}
		$this->body['ReplyTo'] = $list;
	}

	protected function set_return_path( string $email ): void {}

	protected function set_subject( string $subject ): void {
		$this->body['Subject'] = $subject;
	}

	protected function set_content( $content ): void {
		if ( is_array( $content ) ) {
			$this->body['ContentType']  = 'HTML';
			$this->body['HTMLContent']  = (string) ( $content['html'] ?? '' );
			if ( ! empty( $content['text'] ) ) {
				$this->body['PlainContent'] = (string) $content['text'];
			}
		} else {
			$this->body['ContentType']  = 'Text';
			$this->body['PlainContent'] = (string) $content;
		}
	}

	protected function set_custom_headers( array $headers ): void {
		if ( ! empty( $headers ) ) {
			$this->body['Headers'] = $headers;
		}
	}

	protected function set_attachments( array $attachments ): void {
		$out = [];
		foreach ( $attachments as $att ) {
			$read = $this->read_attachment( $att );
			if ( $read ) {
				$item = [
					'Filename'    => $read['filename'],
					'Content'     => base64_encode( $read['content'] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
					'Type'        => $read['type'],
					'Disposition' => $read['disposition'],
				];
				if ( '' !== $read['cid'] ) {
					$item['ContentId'] = $read['cid'];
				}
				$out[] = $item;
			}
		}
		if ( ! empty( $out ) ) {
			$this->body['Attachments'] = $out;
		}
	}

	protected function process_response( array $response ): bool {
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = Helpers::json_decode_safe( wp_remote_retrieve_body( $response ) ) ?? [];

		if ( 200 === $code && ! empty( $data['MessageID'] ) ) {
			$this->record_message_id( (string) $data['MessageID'] );
			return true;
		}

		if ( ! empty( $data['Errors'] ) && is_array( $data['Errors'] ) ) {
			$msgs = [];
			foreach ( $data['Errors'] as $err ) {
				$msgs[] = trim( ( $err['Message'] ?? '' ) . ( isset( $err['Code'] ) ? ' (Code: ' . $err['Code'] . ')' : '' ) );
			}
			$this->last_error = implode( '; ', array_filter( $msgs ) );
		} else {
			$this->last_error = sprintf( __( 'SendLayer HTTP %d error.', 'core-smtp' ), $code );
		}

		return false;
	}
}
