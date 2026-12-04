<?php
/**
 * Mailgun HTTP API Mailer (supports multipart/form-data attachments and US/EU regions).
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\Mailgun;

use CoreSMTP\Connections\ConnectionInterface;
use CoreSMTP\Helpers\Helpers;
use CoreSMTP\MailCatcherInterface;
use CoreSMTP\Providers\MailerAbstract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Mailer extends MailerAbstract {

	private array $attachments_list = [];

	public function __construct( MailCatcherInterface $phpmailer, ConnectionInterface $connection ) {
		parent::__construct( $phpmailer, $connection );
		$api_key = (string) $this->options->get( 'mailgun', 'api_key', '' );
		$this->set_http_header( 'Authorization', 'Basic ' . base64_encode( 'api:' . $api_key ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	public function is_mailer_complete(): bool {
		return ( new Options() )->is_mailer_complete( $this->connection );
	}

	protected function get_endpoint(): string {
		$region = strtoupper( (string) $this->options->get( 'mailgun', 'region', 'US' ) );
		$domain = (string) $this->options->get( 'mailgun', 'domain', '' );
		$base   = 'EU' === $region ? 'https://api.eu.mailgun.net/v3/' : 'https://api.mailgun.net/v3/';
		return $base . rawurlencode( $domain ) . '/messages';
	}

	protected function set_from( string $email, string $name = '' ): void {
		$this->body['from'] = Helpers::format_email_address( $email, $name );
	}

	protected function set_recipients( array $recipients ): void {
		foreach ( [ 'to', 'cc', 'bcc' ] as $type ) {
			if ( empty( $recipients[ $type ] ) ) {
				continue;
			}
			$list = [];
			foreach ( $recipients[ $type ] as $addr ) {
				$list[] = Helpers::format_email_address( (string) ( $addr[0] ?? '' ), (string) ( $addr[1] ?? '' ) );
			}
			$this->body[ $type ] = implode( ', ', array_filter( $list ) );
		}
	}

	protected function set_reply_to( array $reply_to ): void {
		if ( empty( $reply_to ) ) {
			return;
		}
		$list = [];
		foreach ( $reply_to as $addr ) {
			$list[] = Helpers::format_email_address( (string) ( $addr[0] ?? '' ), (string) ( $addr[1] ?? '' ) );
		}
		$this->body['h:Reply-To'] = implode( ', ', array_filter( $list ) );
	}

	protected function set_return_path( string $email ): void {
		if ( $this->options->get( 'mail', 'return_path', false ) && '' !== $email ) {
			$this->body['sender'] = $email;
		}
	}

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
		foreach ( $headers as $name => $val ) {
			$this->body[ 'h:' . $name ] = $val;
		}
	}

	protected function set_attachments( array $attachments ): void {
		$this->attachments_list = [];
		foreach ( $attachments as $att ) {
			$read = $this->read_attachment( $att );
			if ( $read ) {
				$this->attachments_list[] = $read;
			}
		}
	}

	protected function get_request_body() {
		if ( empty( $this->attachments_list ) ) {
			return $this->body;
		}

		$boundary = wp_generate_password( 24, false, false );
		$this->set_http_header( 'Content-Type', 'multipart/form-data; boundary=' . $boundary );
		$payload = '';

		foreach ( $this->body as $key => $value ) {
			$payload .= "--{$boundary}\r\n";
			$payload .= "Content-Disposition: form-data; name=\"{$key}\"\r\n\r\n";
			$payload .= "{$value}\r\n";
		}

		foreach ( $this->attachments_list as $att ) {
			$field = 'inline' === $att['disposition'] ? 'inline' : 'attachment';
			// Mailgun maps inline cid:<id> references directly from the multipart filename.
			$raw_name = ( 'inline' === $field && '' !== $att['cid'] ) ? $att['cid'] : $att['filename'];
			$name     = str_replace( '"', '', $raw_name );
			$payload .= "--{$boundary}\r\n";
			$payload .= "Content-Disposition: form-data; name=\"{$field}\"; filename=\"{$name}\"\r\n";
			$payload .= "Content-Type: {$att['type']}\r\n\r\n";
			$payload .= $att['content'] . "\r\n";
		}

		$payload .= "--{$boundary}--\r\n";
		return $payload;
	}

	protected function process_response( array $response ): bool {
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = Helpers::json_decode_safe( wp_remote_retrieve_body( $response ) ) ?? [];

		if ( 200 === $code && ! empty( $data['id'] ) ) {
			$this->record_message_id( trim( (string) $data['id'], '<>' ) );
			return true;
		}

		$this->last_error = (string) ( $data['message'] ?? sprintf( __( 'Mailgun HTTP %d error.', 'core-smtp' ), $code ) );
		return false;
	}
}
