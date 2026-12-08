<?php
/**
 * Google / Gmail REST API Mailer.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\Gmail;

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
		return 'https://gmail.googleapis.com/gmail/v1/users/me/messages/send';
	}

	public function send(): bool {
		$auth  = new Auth( $this->connection );
		$token = $auth->get_valid_access_token();
		if ( '' === $token ) {
			$this->last_error = __( 'Gmail is not authorized. Please connect your Google account.', 'core-smtp' );
			return false;
		}
		if ( ! ( $this->phpmailer instanceof \PHPMailer\PHPMailer\PHPMailer ) ) {
			return false;
		}

		$this->set_http_header( 'Authorization', 'Bearer ' . $token );
		$this->set_http_header( 'Content-Type', 'application/json' );
		$this->body = [
			'raw' => Helpers::base64url_encode( $this->phpmailer->getSentMIMEMessage() ),
		];

		return parent::send();
	}

	protected function process_response( array $response ): bool {
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = Helpers::json_decode_safe( wp_remote_retrieve_body( $response ) ) ?? [];

		if ( 200 === $code && ! empty( $data['id'] ) ) {
			$this->record_message_id( (string) $data['id'] );
			return true;
		}

		$this->last_error = (string) ( $data['error']['message'] ?? sprintf( __( 'Gmail HTTP %d error.', 'core-smtp' ), $code ) );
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
