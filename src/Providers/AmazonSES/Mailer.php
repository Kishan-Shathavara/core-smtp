<?php
/**
 * Amazon SES v2 API Mailer (pure PHP AWS SigV4).
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\AmazonSES;

use CoreSMTP\Helpers\Helpers;
use CoreSMTP\Providers\MailerAbstract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Mailer extends MailerAbstract {

	public function is_mailer_complete(): bool {
		return ( new Options() )->is_mailer_complete( $this->connection );
	}

	protected function get_endpoint(): string {
		$region = (string) $this->options->get( 'amazonses', 'region', 'us-east-1' );
		return "https://email.{$region}.amazonaws.com/v2/email/outbound-emails";
	}

	public function send(): bool {
		if ( ! $this->is_mailer_complete() ) {
			$this->last_error = __( 'Amazon SES credentials are incomplete.', 'core-smtp' );
			return false;
		}
		if ( ! ( $this->phpmailer instanceof \PHPMailer\PHPMailer\PHPMailer ) ) {
			return false;
		}

		$raw_mime = $this->phpmailer->getSentMIMEMessage();
		$payload  = wp_json_encode(
			[
				'Content' => [
					'Raw' => [
						'Data' => base64_encode( $raw_mime ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
					],
				],
			]
		);

		$key    = (string) $this->options->get( 'amazonses', 'client_id', '' );
		$secret = (string) $this->options->get( 'amazonses', 'client_secret', '' );
		$region = (string) $this->options->get( 'amazonses', 'region', 'us-east-1' );

		$response = SigV4::request( 'POST', $region, '/v2/email/outbound-emails', $key, $secret, $payload );
		if ( is_wp_error( $response ) ) {
			$this->last_error = $response->get_error_message();
			return false;
		}

		return $this->process_response( $response );
	}

	protected function process_response( array $response ): bool {
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = Helpers::json_decode_safe( wp_remote_retrieve_body( $response ) ) ?? [];

		if ( 200 === $code && ! empty( $data['MessageId'] ) ) {
			$this->record_message_id( (string) $data['MessageId'] );
			return true;
		}

		$this->last_error = (string) ( $data['message'] ?? $data['Message'] ?? sprintf( __( 'Amazon SES HTTP %d error.', 'core-smtp' ), $code ) );
		return false;
	}

	protected function set_from( string $email, string $name = '' ): void {}
	protected function set_recipients( array $recipients ): void {}
	protected function set_reply_to( array $reply_to ): void {}
	protected function set_return_path( string $email ): void {}
	protected function set_subject( string $subject ): void {}
	protected function set_content( $content ): void {}
	protected function set_custom_headers( array $headers ): void {}
	protected function set_attachments( array $attachments ): void {}
}
