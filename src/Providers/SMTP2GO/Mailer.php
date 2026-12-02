<?php
/**
 * SMTP2GO v3 API Mailer.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\SMTP2GO;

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
		$this->set_http_header( 'X-Smtp2go-Api-Key', (string) $this->options->get( 'smtp2go', 'api_key', '' ) );
		$this->set_http_header( 'Content-Type', 'application/json' );
		$this->set_http_header( 'Accept', 'application/json' );
	}

	protected function get_endpoint(): string {
		return 'https://api.smtp2go.com/v3/email/send';
	}

	public function is_mailer_complete(): bool {
		return ( new Options() )->is_mailer_complete( $this->connection );
	}

	protected function set_from( string $email, string $name = '' ): void {
		$this->body['sender'] = Helpers::format_email_address( $email, $name );
	}

	protected function set_recipients( array $recipients ): void {
		foreach ( [ 'to', 'cc', 'bcc' ] as $type ) {
			if ( empty( $recipients[ $type ] ) ) {
				continue;
			}
			foreach ( $recipients[ $type ] as $addr ) {
				$this->body[ $type ][] = Helpers::format_email_address( (string) ( $addr[0] ?? '' ), (string) ( $addr[1] ?? '' ) );
			}
		}
	}

	protected function set_reply_to( array $reply_to ): void {
		if ( ! empty( $reply_to ) ) {
			$first = reset( $reply_to );
			$this->body['custom_headers'][] = [
				'header' => 'Reply-To',
				'value'  => Helpers::format_email_address( (string) ( $first[0] ?? '' ), (string) ( $first[1] ?? '' ) ),
			];
		}
	}

	protected function set_return_path( string $email ): void {}

	protected function set_subject( string $subject ): void {
		$this->body['subject'] = $subject;
	}

	protected function set_content( $content ): void {
		if ( is_array( $content ) ) {
			if ( ! empty( $content['text'] ) ) {
				$this->body['text_body'] = (string) $content['text'];
			}
			$this->body['html_body'] = (string) ( $content['html'] ?? '' );
		} else {
			$this->body['text_body'] = (string) $content;
		}
	}

	protected function set_custom_headers( array $headers ): void {
		foreach ( $headers as $name => $val ) {
			$this->body['custom_headers'][] = [ 'header' => $name, 'value' => $val ];
		}
	}

	protected function set_attachments( array $attachments ): void {
		$regular = [];
		$inlines = [];
		foreach ( $attachments as $att ) {
			$read = $this->read_attachment( $att );
			if ( ! $read ) {
				continue;
			}
			$item = [
				'filename' => $read['filename'],
				'fileblob' => base64_encode( $read['content'] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				'mimetype' => $read['type'],
			];
			if ( 'inline' === $read['disposition'] ) {
				$inlines[] = $item;
			} else {
				$regular[] = $item;
			}
		}
		if ( ! empty( $regular ) ) {
			$this->body['attachments'] = $regular;
		}
		if ( ! empty( $inlines ) ) {
			$this->body['inlines'] = $inlines;
		}
	}

	protected function process_response( array $response ): bool {
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = Helpers::json_decode_safe( wp_remote_retrieve_body( $response ) ) ?? [];

		if ( 200 === $code && ! empty( $data['data']['email_id'] ) ) {
			$this->record_message_id( (string) $data['data']['email_id'] );
			return true;
		}

		$this->last_error = (string) ( $data['data']['error'] ?? sprintf( __( 'SMTP2GO HTTP %d error.', 'core-smtp' ), $code ) );
		return false;
	}
}
