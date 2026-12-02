<?php
/**
 * Elastic Email v4 API Mailer.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\ElasticEmail;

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
		$this->set_http_header( 'X-ElasticEmail-ApiKey', (string) $this->options->get( 'elasticemail', 'api_key', '' ) );
		$this->set_http_header( 'Content-Type', 'application/json' );
		$this->set_http_header( 'Accept', 'application/json' );
	}

	protected function get_endpoint(): string {
		return 'https://api.elasticemail.com/v4/emails/transactional';
	}

	public function is_mailer_complete(): bool {
		return ( new Options() )->is_mailer_complete( $this->connection );
	}

	protected function set_from( string $email, string $name = '' ): void {
		$this->body['Content']['From'] = Helpers::format_email_address( $email, $name );
	}

	protected function set_recipients( array $recipients ): void {
		foreach ( [ 'to' => 'To', 'cc' => 'CC', 'bcc' => 'BCC' ] as $type => $key ) {
			if ( empty( $recipients[ $type ] ) ) {
				continue;
			}
			foreach ( $recipients[ $type ] as $addr ) {
				$this->body['Recipients'][ $key ][] = Helpers::format_email_address( (string) ( $addr[0] ?? '' ), (string) ( $addr[1] ?? '' ) );
			}
		}
	}

	protected function set_reply_to( array $reply_to ): void {
		if ( ! empty( $reply_to ) ) {
			$first = reset( $reply_to );
			$this->body['Content']['ReplyTo'] = Helpers::format_email_address( (string) ( $first[0] ?? '' ), (string) ( $first[1] ?? '' ) );
		}
	}

	protected function set_return_path( string $email ): void {}

	protected function set_subject( string $subject ): void {
		$this->body['Content']['Subject'] = $subject;
	}

	protected function set_content( $content ): void {
		$parts = [];
		if ( is_array( $content ) ) {
			if ( ! empty( $content['text'] ) ) {
				$parts[] = [ 'ContentType' => 'PlainText', 'Content' => (string) $content['text'] ];
			}
			$parts[] = [ 'ContentType' => 'HTML', 'Content' => (string) ( $content['html'] ?? '' ) ];
		} else {
			$parts[] = [ 'ContentType' => 'PlainText', 'Content' => (string) $content ];
		}
		$this->body['Content']['Body'] = $parts;
	}

	protected function set_custom_headers( array $headers ): void {
		if ( ! empty( $headers ) ) {
			$this->body['Content']['Headers'] = $headers;
		}
	}

	protected function set_attachments( array $attachments ): void {
		$out = [];
		foreach ( $attachments as $att ) {
			$read = $this->read_attachment( $att );
			if ( $read ) {
				$out[] = [
					'Name'          => $read['filename'],
					'BinaryContent' => base64_encode( $read['content'] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
					'ContentType'   => $read['type'],
				];
			}
		}
		if ( ! empty( $out ) ) {
			$this->body['Content']['Attachments'] = $out;
		}
	}

	protected function process_response( array $response ): bool {
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = Helpers::json_decode_safe( wp_remote_retrieve_body( $response ) ) ?? [];

		if ( 200 === $code && ! empty( $data['TransactionID'] ) ) {
			$this->record_message_id( (string) $data['TransactionID'] );
			return true;
		}

		$this->last_error = (string) ( $data['Error'] ?? sprintf( __( 'Elastic Email HTTP %d error.', 'core-smtp' ), $code ) );
		return false;
	}
}
