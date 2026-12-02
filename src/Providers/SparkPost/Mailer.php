<?php
/**
 * SparkPost Transmissions API Mailer.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\SparkPost;

use CoreSMTP\Connections\ConnectionInterface;
use CoreSMTP\Helpers\Helpers;
use CoreSMTP\MailCatcherInterface;
use CoreSMTP\Providers\MailerAbstract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Mailer extends MailerAbstract {

	private string $primary_to = '';

	public function __construct( MailCatcherInterface $phpmailer, ConnectionInterface $connection ) {
		parent::__construct( $phpmailer, $connection );
		$this->body['options'] = [
			'open_tracking'  => false,
			'click_tracking' => false,
			'transactional'  => true,
		];
		// SparkPost expects the raw API key in Authorization header without Bearer prefix.
		$this->set_http_header( 'Authorization', (string) $this->options->get( 'sparkpost', 'api_key', '' ) );
		$this->set_http_header( 'Content-Type', 'application/json' );
	}

	protected function get_endpoint(): string {
		$region = strtoupper( (string) $this->options->get( 'sparkpost', 'region', 'US' ) );
		$base   = 'EU' === $region ? 'https://api.eu.sparkpost.com/api/v1' : 'https://api.sparkpost.com/api/v1';
		return $base . '/transmissions';
	}

	public function is_mailer_complete(): bool {
		return ( new Options() )->is_mailer_complete( $this->connection );
	}

	protected function set_from( string $email, string $name = '' ): void {
		$this->body['content']['from'] = array_filter( [ 'email' => $email, 'name' => $name ], static fn( $v ) => '' !== $v );
	}

	protected function set_recipients( array $recipients ): void {
		$list = [];
		foreach ( $recipients['to'] ?? [] as $addr ) {
			if ( '' === $this->primary_to && ! empty( $addr[0] ) ) {
				$this->primary_to = (string) $addr[0];
			}
			$list[] = [
				'address' => array_filter( [ 'email' => $addr[0] ?? '', 'name' => $addr[1] ?? '' ], static fn( $v ) => '' !== $v ),
			];
		}

		$cc_headers = [];
		foreach ( [ 'cc', 'bcc' ] as $type ) {
			foreach ( $recipients[ $type ] ?? [] as $addr ) {
				$email = (string) ( $addr[0] ?? '' );
				if ( '' === $email ) {
					continue;
				}
				if ( 'cc' === $type ) {
					$cc_headers[] = Helpers::format_email_address( $email, (string) ( $addr[1] ?? '' ) );
				}
				$address = [ 'email' => $email ];
				if ( '' !== $this->primary_to ) {
					$address['header_to'] = $this->primary_to;
				}
				$list[] = [ 'address' => $address ];
			}
		}

		if ( ! empty( $cc_headers ) ) {
			$this->body['content']['headers']['CC'] = implode( ', ', $cc_headers );
		}
		$this->body['recipients'] = $list;
	}

	protected function set_reply_to( array $reply_to ): void {
		if ( ! empty( $reply_to ) ) {
			$first = reset( $reply_to );
			$this->body['content']['reply_to'] = Helpers::format_email_address( (string) ( $first[0] ?? '' ), (string) ( $first[1] ?? '' ) );
		}
	}

	protected function set_return_path( string $email ): void {}

	protected function set_subject( string $subject ): void {
		$this->body['content']['subject'] = $subject;
	}

	protected function set_content( $content ): void {
		if ( is_array( $content ) ) {
			if ( ! empty( $content['text'] ) ) {
				$this->body['content']['text'] = (string) $content['text'];
			}
			$this->body['content']['html'] = (string) ( $content['html'] ?? '' );
		} else {
			$this->body['content']['text'] = (string) $content;
		}
	}

	protected function set_custom_headers( array $headers ): void {
		if ( ! empty( $headers ) ) {
			$existing = $this->body['content']['headers'] ?? [];
			$this->body['content']['headers'] = array_merge( $existing, $headers );
		}
	}

	protected function set_attachments( array $attachments ): void {
		$out = [];
		foreach ( $attachments as $att ) {
			$read = $this->read_attachment( $att );
			if ( $read ) {
				$out[] = [
					'name' => $read['filename'],
					'type' => $read['type'],
					'data' => base64_encode( $read['content'] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				];
			}
		}
		if ( ! empty( $out ) ) {
			$this->body['content']['attachments'] = $out;
		}
	}

	protected function process_response( array $response ): bool {
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = Helpers::json_decode_safe( wp_remote_retrieve_body( $response ) ) ?? [];

		if ( 200 === $code && ! empty( $data['results']['id'] ) ) {
			$this->record_message_id( (string) $data['results']['id'] );
			return true;
		}

		if ( ! empty( $data['errors'] ) && is_array( $data['errors'] ) ) {
			$msgs             = array_map( static fn( $e ) => (string) ( $e['message'] ?? $e['description'] ?? '' ), $data['errors'] );
			$this->last_error = implode( '; ', array_filter( $msgs ) );
		} else {
			$this->last_error = sprintf( __( 'SparkPost HTTP %d error.', 'core-smtp' ), $code );
		}
		return false;
	}
}
