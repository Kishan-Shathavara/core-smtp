<?php
/**
 * Mailjet v3.1 API Mailer.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\Mailjet;

use CoreSMTP\Connections\ConnectionInterface;
use CoreSMTP\Helpers\Helpers;
use CoreSMTP\MailCatcherInterface;
use CoreSMTP\Providers\MailerAbstract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Mailer extends MailerAbstract {

	/**
	 * Lowercase header names rejected by Mailjet Send API v3.1 inside `Messages[].Headers`.
	 */
	const DISALLOWED_HEADERS = [
		'from',
		'sender',
		'subject',
		'to',
		'cc',
		'bcc',
		'reply-to',
		'return-path',
		'delivered-to',
		'content-type',
		'mime-version',
		'content-transfer-encoding',
		'dkim-signature',
		'domainkey-status',
		'received-spf',
		'authentication-results',
		'received',
		'user-agent',
		'date',
		'message-id',
		'list-id',
		'x-csa-complaints',
		'x-mailer',
		'x-mailjet-prio',
		'x-mailjet-debug',
		'x-mailjet-trackopen',
		'x-mailjet-trackclick',
		'x-mailjet-segmentation',
		'x-mailjet-campaign',
		'x-mj-customid',
		'x-mj-eventpayload',
		'x-mj-vars',
		'x-mj-templateerrordeliver',
		'x-mj-templateerrorreporting',
		'x-mj-templatelanguage',
		'x-mj-templateid',
		'x-mj-workflowid',
		'x-mj-mid',
		'x-mj-errormessage',
		'x-mj-statisticscontactslistid',
		'x-feedback-id',
	];

	private array $message = [];

	public function __construct( MailCatcherInterface $phpmailer, ConnectionInterface $connection ) {
		parent::__construct( $phpmailer, $connection );
		$api_key    = (string) $this->options->get( 'mailjet', 'api_key', '' );
		$secret_key = (string) $this->options->get( 'mailjet', 'secret_key', '' );
		$this->set_http_header( 'Authorization', 'Basic ' . base64_encode( $api_key . ':' . $secret_key ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$this->set_http_header( 'Content-Type', 'application/json' );
	}

	protected function get_request_body() {
		return wp_json_encode( [ 'Messages' => [ $this->message ] ] );
	}

	protected function get_endpoint(): string {
		return 'https://api.mailjet.com/v3.1/send';
	}

	public function is_mailer_complete(): bool {
		return ( new Options() )->is_mailer_complete( $this->connection );
	}

	protected function set_from( string $email, string $name = '' ): void {
		$this->message['From'] = array_filter( [ 'Email' => $email, 'Name' => $name ], static fn( $v ) => '' !== $v );
	}

	protected function set_recipients( array $recipients ): void {
		foreach ( [ 'to' => 'To', 'cc' => 'Cc', 'bcc' => 'Bcc' ] as $type => $key ) {
			if ( empty( $recipients[ $type ] ) ) {
				continue;
			}
			foreach ( $recipients[ $type ] as $addr ) {
				$this->message[ $key ][] = array_filter( [ 'Email' => $addr[0] ?? '', 'Name' => $addr[1] ?? '' ], static fn( $v ) => '' !== $v );
			}
		}
	}

	protected function set_reply_to( array $reply_to ): void {
		if ( ! empty( $reply_to ) ) {
			$first = reset( $reply_to );
			$this->message['ReplyTo'] = array_filter( [ 'Email' => $first[0] ?? '', 'Name' => $first[1] ?? '' ], static fn( $v ) => '' !== $v );
		}
	}

	protected function set_return_path( string $email ): void {}

	protected function set_subject( string $subject ): void {
		$this->message['Subject'] = $subject;
	}

	protected function set_content( $content ): void {
		if ( is_array( $content ) ) {
			if ( ! empty( $content['text'] ) ) {
				$this->message['TextPart'] = (string) $content['text'];
			}
			if ( ! empty( $content['html'] ) ) {
				$this->message['HTMLPart'] = (string) $content['html'];
			}
		} else {
			$this->message['TextPart'] = (string) $content;
		}
	}

	protected function set_custom_headers( array $headers ): void {
		$filtered = [];
		foreach ( $headers as $name => $val ) {
			$lower = strtolower( trim( (string) $name ) );
			if ( '' === $lower || in_array( $lower, self::DISALLOWED_HEADERS, true ) ) {
				continue;
			}
			$filtered[ $name ] = $val;
		}
		if ( ! empty( $filtered ) ) {
			$this->message['Headers'] = $filtered;
		}
	}

	protected function set_attachments( array $attachments ): void {
		$regular = [];
		$inlined = [];
		foreach ( $attachments as $att ) {
			$read = $this->read_attachment( $att );
			if ( ! $read ) {
				continue;
			}
			$item = [
				'Filename'      => $read['filename'],
				'ContentType'   => $read['type'],
				'Base64Content' => base64_encode( $read['content'] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			];
			if ( 'inline' === $read['disposition'] && '' !== $read['cid'] ) {
				$item['ContentID'] = $read['cid'];
				$inlined[]         = $item;
			} else {
				$regular[] = $item;
			}
		}
		if ( ! empty( $regular ) ) {
			$this->message['Attachments'] = $regular;
		}
		if ( ! empty( $inlined ) ) {
			$this->message['InlinedAttachments'] = $inlined;
		}
	}

	protected function process_response( array $response ): bool {
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = Helpers::json_decode_safe( wp_remote_retrieve_body( $response ) ) ?? [];
		$msg0 = $data['Messages'][0] ?? [];

		if ( 200 === $code && ( $msg0['Status'] ?? '' ) === 'success' ) {
			$to_id = $msg0['To'][0]['MessageID'] ?? '';
			if ( ! empty( $to_id ) ) {
				$this->record_message_id( (string) $to_id );
			}
			return true;
		}

		$err = $msg0['Errors'][0]['ErrorMessage'] ?? $data['ErrorMessage'] ?? sprintf( __( 'Mailjet HTTP %d error.', 'core-smtp' ), $code );
		$this->last_error = (string) $err;
		return false;
	}
}
