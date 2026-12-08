<?php
/**
 * Base API mailer transport.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers;

use CoreSMTP\Connections\ConnectionInterface;
use CoreSMTP\Helpers\Helpers;
use CoreSMTP\Helpers\WP;
use CoreSMTP\MailCatcherInterface;
use CoreSMTP\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared MIME extraction, HTTP dispatch, attachment reading, and error handling for API mailers.
 */
abstract class MailerAbstract implements MailerInterface {

	protected MailCatcherInterface $phpmailer;
	protected ConnectionInterface $connection;
	protected Options $options;

	/**
	 * Request payload built for provider API.
	 *
	 * @var array<string, mixed>
	 */
	protected array $body = [];

	/**
	 * HTTP headers for provider API.
	 *
	 * @var array<string, string>
	 */
	protected array $headers = [];

	protected string $last_error = '';
	protected string $message_id = '';
	protected bool $verify_sent_status = false;

	/**
	 * Constructor extracts PHPMailer state into provider payload.
	 *
	 * @param MailCatcherInterface $phpmailer  MailCatcher instance.
	 * @param ConnectionInterface  $connection Active connection.
	 */
	public function __construct( MailCatcherInterface $phpmailer, ConnectionInterface $connection ) {
		$this->phpmailer  = $phpmailer;
		$this->connection = $connection;
		$this->options    = $connection->get_options();
		$this->process_phpmailer();
	}

	/**
	 * Extract From, Recipients, Reply-To, Subject, Content, Custom Headers, and Attachments.
	 */
	protected function process_phpmailer(): void {
		if ( ! ( $this->phpmailer instanceof \PHPMailer\PHPMailer\PHPMailer ) ) {
			return;
		}

		$this->set_from( $this->phpmailer->From, $this->phpmailer->FromName );
		$this->set_recipients(
			[
				'to'  => $this->phpmailer->getToAddresses(),
				'cc'  => $this->phpmailer->getCcAddresses(),
				'bcc' => $this->phpmailer->getBccAddresses(),
			]
		);
		$this->set_reply_to( $this->phpmailer->getReplyToAddresses() );
		$this->set_return_path( $this->phpmailer->From );
		$this->set_subject( $this->phpmailer->Subject );

		if ( 'text/plain' === $this->phpmailer->ContentType ) {
			$this->set_content( $this->phpmailer->Body );
		} else {
			$this->set_content(
				[
					'text' => $this->phpmailer->AltBody,
					'html' => $this->phpmailer->Body,
				]
			);
		}

		$custom_headers = [];
		foreach ( $this->phpmailer->getCustomHeaders() as $header ) {
			$name = WP::sanitize_value( $header[0] ?? '' );
			$val  = WP::sanitize_value( $header[1] ?? '' );
			if ( '' !== $name ) {
				$custom_headers[ $name ] = $val;
			}
		}
		if ( '' !== $this->phpmailer->XMailer ) {
			$custom_headers['X-Mailer'] = $this->phpmailer->XMailer;
		}
		$this->set_custom_headers( $custom_headers );
		$this->set_attachments( $this->phpmailer->getAttachments() );
	}

	/**
	 * Set HTTP header.
	 *
	 * @param string $name  Header name.
	 * @param string $value Header value.
	 */
	protected function set_http_header( string $name, string $value ): void {
		$this->headers[ $name ] = $value;
	}

	/**
	 * Read attachment raw bytes (supports both file path and string attachments).
	 *
	 * @param array $attachment PHPMailer attachment tuple.
	 *
	 * @return array{filename: string, content: string, type: string, disposition: string, cid: string}|null
	 */
	protected function read_attachment( array $attachment ): ?array {
		$source    = (string) ( $attachment[0] ?? '' );
		$filename  = (string) ( $attachment[2] ?? ( $attachment[1] ?? 'attachment' ) );
		$type      = (string) ( $attachment[4] ?? 'application/octet-stream' );
		$is_string = ! empty( $attachment[5] );
		$disp      = (string) ( $attachment[6] ?? 'attachment' );
		$cid       = (string) ( $attachment[7] ?? '' );

		if ( $is_string ) {
			$bytes = $source;
		} else {
			if ( ! is_file( $source ) || ! is_readable( $source ) ) {
				return null;
			}
			$bytes = @file_get_contents( $source );
			if ( false === $bytes ) {
				return null;
			}
		}

		return [
			'filename'    => $filename,
			'content'     => $bytes,
			'type'        => '' !== $type ? $type : 'application/octet-stream',
			'disposition' => '' !== $disp ? $disp : 'attachment',
			'cid'         => $cid,
		];
	}

	/**
	 * Dispatch HTTP POST request to provider API and process response.
	 *
	 * @return bool
	 */
	public function send(): bool {
		if ( ! $this->is_mailer_complete() ) {
			$this->last_error = __( 'Mailer configuration is incomplete.', 'core-smtp' );
			return false;
		}

		$endpoint = $this->get_endpoint();
		if ( '' === $endpoint ) {
			$this->last_error = __( 'Mailer endpoint is missing.', 'core-smtp' );
			return false;
		}

		// Build body before reading headers so transports like Mailgun can set dynamic multipart boundaries.
		$body = $this->get_request_body();
		$args = [
			'timeout'     => (int) apply_filters( 'core_smtp_api_request_timeout', 30 ),
			'headers'     => $this->headers,
			'body'        => $body,
			'user-agent'  => Helpers::get_default_user_agent(),
			'httpversion' => '1.1',
		];

		$response = wp_safe_remote_post( $endpoint, $args );

		if ( is_wp_error( $response ) ) {
			$this->last_error = $response->get_error_message();
			return false;
		}

		return $this->process_response( $response );
	}

	/**
	 * Serialize request body (JSON by default).
	 *
	 * @return string|array
	 */
	protected function get_request_body() {
		return wp_json_encode( $this->body );
	}

	/**
	 * Record captured message ID onto PHPMailer headers as X-Msg-ID for verification.
	 *
	 * @param string $message_id Provider message ID.
	 */
	protected function record_message_id( string $message_id ): void {
		$this->message_id         = $message_id;
		$this->verify_sent_status = '' !== $message_id;
		if ( '' !== $message_id && $this->phpmailer instanceof \PHPMailer\PHPMailer\PHPMailer ) {
			$this->phpmailer->addCustomHeader( 'X-Msg-ID', $message_id );
		}
	}

	public function get_last_error(): string {
		return $this->last_error;
	}

	public function get_message_id(): string {
		return $this->message_id;
	}

	public function should_verify_sent_status(): bool {
		return $this->verify_sent_status;
	}

	abstract protected function get_endpoint(): string;
	abstract protected function set_from( string $email, string $name = '' ): void;
	abstract protected function set_recipients( array $recipients ): void;
	abstract protected function set_reply_to( array $reply_to ): void;
	abstract protected function set_return_path( string $email ): void;
	abstract protected function set_subject( string $subject ): void;
	abstract protected function set_content( $content ): void;
	abstract protected function set_custom_headers( array $headers ): void;
	abstract protected function set_attachments( array $attachments ): void;
	abstract protected function process_response( array $response ): bool;
}
