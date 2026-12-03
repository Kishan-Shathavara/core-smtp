<?php
/**
 * ZeptoMail Transactional API Mailer.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\ZeptoMail;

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
		$token = trim( (string) $this->options->get( 'zeptomail', 'api_key', '' ) );
		if ( 0 !== stripos( $token, 'Zoho-enczapikey ' ) && '' !== $token ) {
			$token = 'Zoho-enczapikey ' . $token;
		}
		$this->set_http_header( 'Authorization', $token );
		$this->set_http_header( 'Content-Type', 'application/json' );
		$this->set_http_header( 'Accept', 'application/json' );
	}

	protected function get_endpoint(): string {
		$region = (string) $this->options->get( 'zeptomail', 'region', 'com' );
		$allowed = [ 'com', 'eu', 'in', 'com.au', 'jp', 'ca', 'com.cn' ];
		if ( ! in_array( $region, $allowed, true ) ) {
			$region = 'com';
		}
		return "https://api.zeptomail.{$region}/v1.1/email";
	}

	public function is_mailer_complete(): bool {
		return ( new Options() )->is_mailer_complete( $this->connection );
	}

	protected function set_from( string $email, string $name = '' ): void {
		$from = [ 'address' => $email ];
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
				$entry = [ 'address' => (string) ( $addr[0] ?? '' ) ];
				if ( ! empty( $addr[1] ) ) {
					$entry['name'] = (string) $addr[1];
				}
				$this->body[ $type ][] = [ 'email_address' => $entry ];
			}
		}
	}

	protected function set_reply_to( array $reply_to ): void {
		if ( empty( $reply_to ) ) {
			return;
		}
		foreach ( $reply_to as $addr ) {
			$entry = [ 'address' => (string) ( $addr[0] ?? '' ) ];
			if ( ! empty( $addr[1] ) ) {
				$entry['name'] = (string) $addr[1];
			}
			$this->body['reply_to'][] = $entry;
		}
	}

	protected function set_return_path( string $email ): void {}

	protected function set_subject( string $subject ): void {
		$this->body['subject'] = $subject;
	}

	protected function set_content( $content ): void {
		if ( is_array( $content ) ) {
			if ( ! empty( $content['text'] ) ) {
				$this->body['textbody'] = (string) $content['text'];
			}
			$this->body['htmlbody'] = (string) ( $content['html'] ?? '' );
		} else {
			$this->body['textbody'] = (string) $content;
		}
	}

	protected function set_custom_headers( array $headers ): void {
		if ( ! empty( $headers ) ) {
			$this->body['mime_headers'] = $headers;
		}
	}

	protected function set_attachments( array $attachments ): void {
		$out = [];
		foreach ( $attachments as $att ) {
			$read = $this->read_attachment( $att );
			if ( $read ) {
				$out[] = [
					'name'      => $read['filename'],
					'mime_type' => $read['type'],
					'content'   => base64_encode( $read['content'] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				];
			}
		}
		if ( ! empty( $out ) ) {
			$this->body['attachments'] = $out;
		}
	}

	protected function process_response( array $response ): bool {
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = Helpers::json_decode_safe( wp_remote_retrieve_body( $response ) ) ?? [];

		if ( $code >= 200 && $code < 300 ) {
			$msg_id = (string) ( $data['data'][0]['message_id'] ?? $data['request_id'] ?? '' );
			if ( '' !== $msg_id ) {
				$this->record_message_id( $msg_id );
			}
			return true;
		}

		$this->last_error = (string) ( $data['error']['message'] ?? $data['message'] ?? sprintf( __( 'ZeptoMail HTTP %d error.', 'core-smtp' ), $code ) );
		return false;
	}
}
