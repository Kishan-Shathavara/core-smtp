<?php
/**
 * Postmark API Mailer.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\Postmark;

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
		$stream = (string) $this->options->get( 'postmark', 'message_stream', 'outbound' );
		$this->body['MessageStream'] = '' !== $stream ? $stream : 'outbound';
		$this->set_http_header( 'Accept', 'application/json' );
		$this->set_http_header( 'Content-Type', 'application/json' );
		$this->set_http_header( 'X-Postmark-Server-Token', (string) $this->options->get( 'postmark', 'server_api_token', '' ) );
	}

	protected function get_endpoint(): string {
		return 'https://api.postmarkapp.com/email';
	}

	public function is_mailer_complete(): bool {
		return ( new Options() )->is_mailer_complete( $this->connection );
	}

	protected function set_from( string $email, string $name = '' ): void {
		$this->body['From'] = Helpers::format_email_address( $email, $name );
	}

	protected function set_recipients( array $recipients ): void {
		foreach ( [ 'to' => 'To', 'cc' => 'Cc', 'bcc' => 'Bcc' ] as $type => $key ) {
			if ( empty( $recipients[ $type ] ) ) {
				continue;
			}
			$list = [];
			foreach ( $recipients[ $type ] as $addr ) {
				$list[] = Helpers::format_email_address( (string) ( $addr[0] ?? '' ), (string) ( $addr[1] ?? '' ) );
			}
			$this->body[ $key ] = implode( ', ', array_filter( $list ) );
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
		$this->body['ReplyTo'] = implode( ', ', array_filter( $list ) );
	}

	protected function set_return_path( string $email ): void {}

	protected function set_subject( string $subject ): void {
		$this->body['Subject'] = $subject;
	}

	protected function set_content( $content ): void {
		if ( is_array( $content ) ) {
			if ( ! empty( $content['text'] ) ) {
				$this->body['TextBody'] = (string) $content['text'];
			}
			$this->body['HtmlBody'] = (string) ( $content['html'] ?? '' );
		} else {
			$this->body['TextBody'] = (string) $content;
		}
	}

	protected function set_custom_headers( array $headers ): void {
		$out = [];
		foreach ( $headers as $name => $val ) {
			$out[] = [ 'Name' => $name, 'Value' => $val ];
		}
		if ( ! empty( $out ) ) {
			$this->body['Headers'] = $out;
		}
	}

	protected function set_attachments( array $attachments ): void {
		$out = [];
		foreach ( $attachments as $att ) {
			$read = $this->read_attachment( $att );
			if ( $read ) {
				$item = [
					'Name'        => $read['filename'],
					'Content'     => base64_encode( $read['content'] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
					'ContentType' => $read['type'],
				];
				if ( '' !== $read['cid'] ) {
					$item['ContentID'] = 'cid:' . $read['cid'];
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

		$this->last_error = (string) ( $data['Message'] ?? sprintf( __( 'Postmark HTTP %d error.', 'core-smtp' ), $code ) );
		return false;
	}
}
