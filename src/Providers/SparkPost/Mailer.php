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
	private string $api_key = '';
	private bool $is_bird_mode = false;

	/**
	 * Check whether the configured API key is a Bird Open Platform key (bk_* / bm_*).
	 *
	 * @param string $api_key Stored SparkPost / Bird API key.
	 */
	public static function is_bird_key( string $api_key ): bool {
		return 1 === preg_match( '/^b[km]_([a-z0-9]+)_/i', trim( $api_key ) );
	}

	/**
	 * Resolve the Bird Open Platform Email API base URL from a bk_* / bm_* key.
	 *
	 * @param string $api_key         Bird API key.
	 * @param string $fallback_region Legacy SparkPost region setting ('US' or 'EU').
	 */
	public static function get_bird_base_url( string $api_key, string $fallback_region = 'US' ): string {
		if ( 1 === preg_match( '/^b[km]_([a-z0-9]+)_/i', trim( $api_key ), $matches ) ) {
			$region_slug = strtolower( $matches[1] );
		} else {
			$region_slug = 'EU' === strtoupper( $fallback_region ) ? 'eu1' : 'us1';
		}

		return 'https://' . $region_slug . '.platform.bird.com/v1';
	}

	public function __construct( MailCatcherInterface $phpmailer, ConnectionInterface $connection ) {
		$options            = $connection->get_options();
		$this->api_key      = trim( (string) $options->get( 'sparkpost', 'api_key', '' ) );
		$this->is_bird_mode = self::is_bird_key( $this->api_key );

		if ( ! $this->is_bird_mode ) {
			$this->body['options'] = [
				'open_tracking'  => false,
				'click_tracking' => false,
				'transactional'  => true,
			];
		}

		parent::__construct( $phpmailer, $connection );

		// Bird Open Platform keys (bk_*/bm_*) require Bearer auth; legacy SparkPost keys send raw key.
		$this->set_http_header( 'Authorization', $this->is_bird_mode ? 'Bearer ' . $this->api_key : $this->api_key );
		$this->set_http_header( 'Content-Type', 'application/json' );
	}

	protected function get_endpoint(): string {
		$region = strtoupper( (string) $this->options->get( 'sparkpost', 'region', 'US' ) );
		if ( $this->is_bird_mode ) {
			return self::get_bird_base_url( $this->api_key, $region ) . '/email/messages';
		}
		$base = 'EU' === $region ? 'https://api.eu.sparkpost.com/api/v1' : 'https://api.sparkpost.com/api/v1';
		return $base . '/transmissions';
	}

	public function is_mailer_complete(): bool {
		return ( new Options() )->is_mailer_complete( $this->connection );
	}

	protected function set_from( string $email, string $name = '' ): void {
		$from = array_filter( [ 'email' => $email, 'name' => $name ], static fn( $v ) => '' !== $v );
		if ( $this->is_bird_mode ) {
			$this->body['from'] = $from;
			return;
		}
		$this->body['content']['from'] = $from;
	}

	protected function set_recipients( array $recipients ): void {
		if ( $this->is_bird_mode ) {
			foreach ( [ 'to', 'cc', 'bcc' ] as $type ) {
				$group = [];
				foreach ( $recipients[ $type ] ?? [] as $addr ) {
					$email = (string) ( $addr[0] ?? '' );
					if ( '' === $email ) {
						continue;
					}
					$group[] = array_filter(
						[ 'email' => $email, 'name' => (string) ( $addr[1] ?? '' ) ],
						static fn( $v ) => '' !== $v
					);
				}
				if ( ! empty( $group ) ) {
					$this->body[ $type ] = $group;
				}
			}
			return;
		}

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
		if ( empty( $reply_to ) ) {
			return;
		}
		if ( $this->is_bird_mode ) {
			$list = [];
			foreach ( $reply_to as $addr ) {
				$email = (string) ( $addr[0] ?? '' );
				if ( '' === $email ) {
					continue;
				}
				$list[] = array_filter(
					[ 'email' => $email, 'name' => (string) ( $addr[1] ?? '' ) ],
					static fn( $v ) => '' !== $v
				);
			}
			if ( ! empty( $list ) ) {
				$this->body['reply_to'] = $list;
			}
			return;
		}
		$first                            = reset( $reply_to );
		$this->body['content']['reply_to'] = Helpers::format_email_address( (string) ( $first[0] ?? '' ), (string) ( $first[1] ?? '' ) );
	}

	protected function set_return_path( string $email ): void {}

	protected function set_subject( string $subject ): void {
		if ( $this->is_bird_mode ) {
			$this->body['subject'] = $subject;
			return;
		}
		$this->body['content']['subject'] = $subject;
	}

	protected function set_content( $content ): void {
		if ( $this->is_bird_mode ) {
			if ( is_array( $content ) ) {
				if ( ! empty( $content['text'] ) ) {
					$this->body['text'] = (string) $content['text'];
				}
				if ( '' !== (string) ( $content['html'] ?? '' ) ) {
					$this->body['html'] = (string) $content['html'];
				}
				if ( ! isset( $this->body['text'] ) && ! isset( $this->body['html'] ) ) {
					$this->body['text'] = '';
				}
			} else {
				$this->body['text'] = (string) $content;
			}
			return;
		}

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
		if ( empty( $headers ) ) {
			return;
		}
		if ( $this->is_bird_mode ) {
			$existing              = $this->body['headers'] ?? [];
			$this->body['headers'] = array_merge( $existing, $headers );
			return;
		}
		$existing                         = $this->body['content']['headers'] ?? [];
		$this->body['content']['headers'] = array_merge( $existing, $headers );
	}

	protected function set_attachments( array $attachments ): void {
		$out = [];
		foreach ( $attachments as $att ) {
			$read = $this->read_attachment( $att );
			if ( ! $read ) {
				continue;
			}
			if ( $this->is_bird_mode ) {
				$out[] = [
					'filename'     => $read['filename'],
					'content_type' => $read['type'],
					'content'      => base64_encode( $read['content'] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				];
			} else {
				$out[] = [
					'name' => $read['filename'],
					'type' => $read['type'],
					'data' => base64_encode( $read['content'] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				];
			}
		}
		if ( ! empty( $out ) ) {
			if ( $this->is_bird_mode ) {
				$this->body['attachments'] = $out;
			} else {
				$this->body['content']['attachments'] = $out;
			}
		}
	}

	protected function process_response( array $response ): bool {
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = Helpers::json_decode_safe( wp_remote_retrieve_body( $response ) ) ?? [];

		if ( $this->is_bird_mode ) {
			if ( in_array( $code, [ 200, 201, 202 ], true ) && ! empty( $data['id'] ) ) {
				$this->record_message_id( (string) $data['id'] );
				return true;
			}

			$msg = (string) ( $data['error']['message'] ?? '' );
			if ( ! empty( $data['error']['details'] ) && is_array( $data['error']['details'] ) ) {
				$detail = (string) ( $data['error']['details'][0]['message'] ?? '' );
				if ( '' !== $detail && $detail !== $msg ) {
					$msg = '' !== $msg ? $msg . ' (' . $detail . ')' : $detail;
				}
			}
			/* translators: %d: HTTP response code. */
			$this->last_error = '' !== $msg ? $msg : sprintf( __( 'Bird Email HTTP %d error.', 'core-smtp' ), $code );
			return false;
		}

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
