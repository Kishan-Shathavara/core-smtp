<?php
/**
 * Microsoft 365 / Outlook Graph API Mailer.
 *
 * Supports regular `/me/sendMail` (<= 4MB) and large-attachment draft + chunked upload session (> 4MB).
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\Outlook;

use CoreSMTP\Helpers\Helpers;
use CoreSMTP\Providers\MailerAbstract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Mailer extends MailerAbstract {

	const REGULAR_MAX_BYTES = 4000000; // ~4 MB Graph API /sendMail limit.
	const LARGE_ATT_BYTES   = 2000000; // >= 2 MB uses upload session.
	const CHUNK_SIZE        = 6291456; // 6 MB (multiple of 320 KiB).

	/**
	 * Raw attachment descriptors for optional large-upload flow.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $raw_attachments = [];

	public function is_mailer_complete(): bool {
		return ( new Options() )->is_mailer_complete( $this->connection );
	}

	protected function get_endpoint(): string {
		return 'https://graph.microsoft.com/v1.0/me/sendMail';
	}

	protected function set_from( string $email, string $name = '' ): void {
		$this->body['message']['from']['emailAddress'] = array_filter( [ 'address' => $email, 'name' => $name ], static fn( $v ) => '' !== $v );
	}

	protected function set_recipients( array $recipients ): void {
		$map = [ 'to' => 'toRecipients', 'cc' => 'ccRecipients', 'bcc' => 'bccRecipients' ];
		foreach ( $map as $type => $key ) {
			if ( empty( $recipients[ $type ] ) ) {
				continue;
			}
			foreach ( $recipients[ $type ] as $addr ) {
				$this->body['message'][ $key ][] = [
					'emailAddress' => array_filter( [ 'address' => $addr[0] ?? '', 'name' => $addr[1] ?? '' ], static fn( $v ) => '' !== $v ),
				];
			}
		}
	}

	protected function set_reply_to( array $reply_to ): void {
		if ( empty( $reply_to ) ) {
			return;
		}
		foreach ( $reply_to as $addr ) {
			$this->body['message']['replyTo'][] = [
				'emailAddress' => array_filter( [ 'address' => $addr[0] ?? '', 'name' => $addr[1] ?? '' ], static fn( $v ) => '' !== $v ),
			];
		}
	}

	protected function set_return_path( string $email ): void {}

	protected function set_subject( string $subject ): void {
		$this->body['message']['subject'] = $subject;
	}

	protected function set_content( $content ): void {
		if ( is_array( $content ) ) {
			$this->body['message']['body'] = [
				'contentType' => 'HTML',
				'content'     => (string) ( $content['html'] ?? '' ),
			];
		} else {
			$this->body['message']['body'] = [
				'contentType' => 'Text',
				'content'     => (string) $content,
			];
		}
	}

	protected function set_custom_headers( array $headers ): void {
		$out = [];
		foreach ( $headers as $name => $val ) {
			if ( 0 === stripos( $name, 'x-' ) ) {
				$out[] = [ 'name' => $name, 'value' => $val ];
			}
		}
		if ( ! empty( $out ) ) {
			$this->body['message']['internetMessageHeaders'] = $out;
		}
	}

	protected function set_attachments( array $attachments ): void {
		$this->raw_attachments = [];
		$out                   = [];
		foreach ( $attachments as $att ) {
			$read = $this->read_attachment( $att );
			if ( $read ) {
				$this->raw_attachments[] = $read;
				$item                    = [
					'@odata.type'  => '#microsoft.graph.fileAttachment',
					'name'         => $read['filename'],
					'contentType'  => $read['type'],
					'contentBytes' => base64_encode( $read['content'] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				];
				if ( '' !== $read['cid'] ) {
					$item['isInline']  = true;
					$item['contentId'] = $read['cid'];
				}
				$out[] = $item;
			}
		}
		if ( ! empty( $out ) ) {
			$this->body['message']['attachments'] = $out;
		}
	}

	public function send(): bool {
		if ( ! $this->is_mailer_complete() ) {
			$this->last_error = __( 'Microsoft 365 / Outlook is not connected.', 'core-smtp' );
			return false;
		}

		$token = ( new Auth( $this->connection ) )->get_valid_access_token();
		if ( '' === $token ) {
			$this->last_error = __( 'Microsoft 365 access token is missing or expired.', 'core-smtp' );
			return false;
		}

		$this->set_http_header( 'Authorization', 'Bearer ' . $token );
		$this->set_http_header( 'Content-Type', 'application/json' );
		$this->body['saveToSentItems'] = true;

		$encoded = wp_json_encode( $this->body );
		if ( is_string( $encoded ) && strlen( $encoded ) > self::REGULAR_MAX_BYTES && ! empty( $this->raw_attachments ) ) {
			return $this->send_with_draft_attachments( $token );
		}

		return parent::send();
	}

	/**
	 * Create draft message, upload large attachments (direct or chunked uploadSession), and send.
	 *
	 * @param string $token Bearer access token.
	 *
	 * @return bool
	 */
	private function send_with_draft_attachments( string $token ): bool {
		$draft_message = $this->body['message'];
		unset( $draft_message['attachments'] );

		$draft_resp = wp_safe_remote_post(
			'https://graph.microsoft.com/v1.0/me/messages',
			[
				'timeout' => 30,
				'headers' => [
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				],
				'body'    => wp_json_encode( $draft_message ),
			]
		);

		if ( is_wp_error( $draft_resp ) || 201 !== (int) wp_remote_retrieve_response_code( $draft_resp ) ) {
			$this->last_error = is_wp_error( $draft_resp ) ? $draft_resp->get_error_message() : __( 'Failed to create Graph draft message.', 'core-smtp' );
			return false;
		}

		$draft      = Helpers::json_decode_safe( wp_remote_retrieve_body( $draft_resp ) ) ?? [];
		$message_id = (string) ( $draft['id'] ?? '' );
		if ( '' === $message_id ) {
			$this->last_error = __( 'Missing draft message ID from Microsoft Graph.', 'core-smtp' );
			return false;
		}

		foreach ( $this->raw_attachments as $att ) {
			$size = strlen( $att['content'] );
			if ( $size < self::LARGE_ATT_BYTES ) {
				$up = wp_safe_remote_post(
					"https://graph.microsoft.com/v1.0/me/messages/{$message_id}/attachments",
					[
						'timeout' => 30,
						'headers' => [
							'Authorization' => 'Bearer ' . $token,
							'Content-Type'  => 'application/json',
						],
						'body'    => wp_json_encode(
							[
								'@odata.type'  => '#microsoft.graph.fileAttachment',
								'name'         => $att['filename'],
								'contentType'  => $att['type'],
								'contentBytes' => base64_encode( $att['content'] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
							]
						),
					]
				);
				if ( is_wp_error( $up ) || (int) wp_remote_retrieve_response_code( $up ) >= 300 ) {
					$this->last_error = __( 'Failed to upload attachment to Graph draft.', 'core-smtp' );
					return false;
				}
			} else {
				$sess = wp_safe_remote_post(
					"https://graph.microsoft.com/v1.0/me/messages/{$message_id}/attachments/createUploadSession",
					[
						'timeout' => 30,
						'headers' => [
							'Authorization' => 'Bearer ' . $token,
							'Content-Type'  => 'application/json',
						],
						'body'    => wp_json_encode(
							[
								'AttachmentItem' => [
									'attachmentType' => 'file',
									'name'           => $att['filename'],
									'size'           => $size,
								],
							]
						),
					]
				);
				$sess_data  = ! is_wp_error( $sess ) ? ( Helpers::json_decode_safe( wp_remote_retrieve_body( $sess ) ) ?? [] ) : [];
				$upload_url = (string) ( $sess_data['uploadUrl'] ?? '' );
				if ( '' === $upload_url ) {
					$this->last_error = __( 'Failed to open Graph attachment upload session.', 'core-smtp' );
					return false;
				}

				for ( $offset = 0; $offset < $size; $offset += self::CHUNK_SIZE ) {
					$chunk     = substr( $att['content'], $offset, self::CHUNK_SIZE );
					$chunk_len = strlen( $chunk );
					$end       = $offset + $chunk_len - 1;
					$put       = wp_safe_remote_request(
						$upload_url,
						[
							'method'  => 'PUT',
							'timeout' => 60,
							'headers' => [
								'Content-Length' => (string) $chunk_len,
								'Content-Range'  => "bytes {$offset}-{$end}/{$size}",
							],
							'body'    => $chunk,
						]
					);
					if ( is_wp_error( $put ) || (int) wp_remote_retrieve_response_code( $put ) >= 300 ) {
						$this->last_error = __( 'Failed uploading attachment chunk to Graph.', 'core-smtp' );
						return false;
					}
				}
			}
		}

		$send_resp = wp_safe_remote_post(
			"https://graph.microsoft.com/v1.0/me/messages/{$message_id}/send",
			[
				'timeout' => 30,
				'headers' => [
					'Authorization'  => 'Bearer ' . $token,
					'Content-Length' => '0',
				],
			]
		);

		if ( is_wp_error( $send_resp ) ) {
			$this->last_error = $send_resp->get_error_message();
			return false;
		}

		$code = (int) wp_remote_retrieve_response_code( $send_resp );
		if ( 202 === $code ) {
			return true;
		}

		$this->last_error = sprintf( __( 'Microsoft Graph send HTTP %d error.', 'core-smtp' ), $code );
		return false;
	}

	protected function process_response( array $response ): bool {
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 202 === $code ) {
			return true;
		}

		$data             = Helpers::json_decode_safe( wp_remote_retrieve_body( $response ) ) ?? [];
		$this->last_error = (string) ( $data['error']['message'] ?? sprintf( __( 'Microsoft Graph HTTP %d error.', 'core-smtp' ), $code ) );
		return false;
	}
}
