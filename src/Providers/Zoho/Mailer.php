<?php
/**
 * Zoho Mail REST API Mailer.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\Zoho;

use CoreSMTP\Helpers\Helpers;
use CoreSMTP\Providers\MailerAbstract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Mailer extends MailerAbstract {

	private array $pending_attachments = [];

	public function is_mailer_complete(): bool {
		return ( new Options() )->is_mailer_complete( $this->connection );
	}

	protected function get_endpoint(): string {
		$auth       = new Auth( $this->connection );
		$details    = $this->options->get( 'zoho', 'user_details', [] );
		$account_id = (string) ( $details['account_id'] ?? '' );
		return 'https://mail.' . $auth->get_base_domain() . '/api/accounts/' . rawurlencode( $account_id ) . '/messages';
	}

	protected function set_from( string $email, string $name = '' ): void {
		$this->body['fromAddress'] = Helpers::format_email_address( $email, $name );
	}

	protected function set_recipients( array $recipients ): void {
		foreach ( [ 'to' => 'toAddress', 'cc' => 'ccAddress', 'bcc' => 'bccAddress' ] as $type => $key ) {
			if ( empty( $recipients[ $type ] ) ) {
				continue;
			}
			$list = [];
			foreach ( $recipients[ $type ] as $addr ) {
				$list[] = (string) ( $addr[0] ?? '' );
			}
			$this->body[ $key ] = implode( ', ', array_filter( $list ) );
		}
	}

	protected function set_reply_to( array $reply_to ): void {}
	protected function set_return_path( string $email ): void {}

	protected function set_subject( string $subject ): void {
		$this->body['subject'] = $subject;
	}

	protected function set_content( $content ): void {
		if ( is_array( $content ) ) {
			$this->body['mailFormat'] = 'html';
			$this->body['content']    = (string) ( $content['html'] ?? '' );
		} else {
			$this->body['mailFormat'] = 'plaintext';
			$this->body['content']    = (string) $content;
		}
	}

	protected function set_custom_headers( array $headers ): void {}

	protected function set_attachments( array $attachments ): void {
		$this->pending_attachments = [];
		foreach ( $attachments as $att ) {
			$read = $this->read_attachment( $att );
			if ( $read ) {
				$this->pending_attachments[] = $read;
			}
		}
	}

	public function send(): bool {
		if ( ! $this->is_mailer_complete() ) {
			$this->last_error = __( 'Zoho Mail is not authorized.', 'core-smtp' );
			return false;
		}

		$auth  = new Auth( $this->connection );
		$token = $auth->get_valid_access_token();
		if ( '' === $token ) {
			$this->last_error = __( 'Zoho access token is missing or expired.', 'core-smtp' );
			return false;
		}

		$details    = $this->options->get( 'zoho', 'user_details', [] );
		$account_id = (string) ( $details['account_id'] ?? '' );
		if ( '' === $account_id ) {
			$this->last_error = __( 'Zoho account ID is missing. Please reconnect Zoho Mail.', 'core-smtp' );
			return false;
		}

		if ( ! empty( $this->pending_attachments ) ) {
			$uploaded = [];
			foreach ( $this->pending_attachments as $att ) {
				$up_url  = 'https://mail.' . $auth->get_base_domain() . '/api/accounts/' . rawurlencode( $account_id ) . '/messages/attachments?fileName=' . rawurlencode( $att['filename'] );
				$up_resp = wp_safe_remote_post(
					$up_url,
					[
						'timeout' => 30,
						'headers' => [
							'Authorization' => 'Zoho-oauthtoken ' . $token,
							'Content-Type'  => 'application/octet-stream',
						],
						'body'    => $att['content'],
					]
				);
				if ( ! is_wp_error( $up_resp ) && 200 === (int) wp_remote_retrieve_response_code( $up_resp ) ) {
					$up_data = Helpers::json_decode_safe( wp_remote_retrieve_body( $up_resp ) ) ?? [];
					if ( ! empty( $up_data['data'] ) ) {
						$uploaded[] = $up_data['data'];
					}
				}
			}
			if ( ! empty( $uploaded ) ) {
				$this->body['attachments'] = $uploaded;
			}
		}

		$this->set_http_header( 'Authorization', 'Zoho-oauthtoken ' . $token );
		$this->set_http_header( 'Content-Type', 'application/json' );

		return parent::send();
	}

	protected function process_response( array $response ): bool {
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = Helpers::json_decode_safe( wp_remote_retrieve_body( $response ) ) ?? [];

		if ( 200 === $code && ( (int) ( $data['status']['code'] ?? 0 ) ) === 200 ) {
			if ( ! empty( $data['data']['messageId'] ) ) {
				$this->record_message_id( (string) $data['data']['messageId'] );
			}
			return true;
		}

		$this->last_error = (string) ( $data['data']['moreInfo'] ?? $data['status']['description'] ?? sprintf( __( 'Zoho HTTP %d error.', 'core-smtp' ), $code ) );
		return false;
	}
}
