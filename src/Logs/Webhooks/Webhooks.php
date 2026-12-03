<?php
/**
 * Inbound delivery & bounce REST Webhooks for 11 API mailers.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Logs\Webhooks;

use CoreSMTP\Helpers\Crypto;
use CoreSMTP\Helpers\Helpers;
use CoreSMTP\Logs\Email;
use CoreSMTP\Logs\Logs;
use CoreSMTP\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers `/wp-json/core-smtp/v1/webhooks/{mailer}` and processes delivery/bounce events.
 */
class Webhooks {

	const REST_NAMESPACE = 'core-smtp/v1';

	/**
	 * Mailers with webhook receivers.
	 */
	const SUPPORTED_MAILERS = [
		'sendlayer',
		'mailgun',
		'smtpcom',
		'brevo',
		'postmark',
		'sparkpost',
		'smtp2go',
		'mailjet',
		'mailersend',
		'mandrill',
		'resend',
	];

	/**
	 * Register REST API route.
	 */
	public function hooks(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/**
	 * Register REST webhook endpoint.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			'/webhooks/(?P<mailer>[a-z0-9]+)',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'handle_request' ],
				'permission_callback' => '__return_true',
			]
		);
	}

	/**
	 * Handle incoming webhook payload.
	 *
	 * @param \WP_REST_Request $request REST request.
	 *
	 * @return \WP_REST_Response
	 */
	public function handle_request( \WP_REST_Request $request ): \WP_REST_Response {
		$mailer = sanitize_key( (string) $request->get_param( 'mailer' ) );
		if ( ! in_array( $mailer, self::SUPPORTED_MAILERS, true ) ) {
			return new \WP_REST_Response( [ 'error' => 'Unsupported webhook provider.' ], 404 );
		}

		$payload = $request->get_json_params();
		if ( empty( $payload ) ) {
			$payload = $request->get_body_params();
		}
		if ( ! is_array( $payload ) ) {
			$payload = [];
		}

		if ( ! $this->validate_signature( $mailer, $payload, $request ) ) {
			return new \WP_REST_Response( [ 'error' => 'Invalid webhook signature or token.' ], 403 );
		}

		$events = $this->extract_events( $mailer, $payload );
		foreach ( $events as $ev ) {
			$this->apply_event( $ev['message_id'], $ev['status'], $ev['error'], $mailer );
		}

		return new \WP_REST_Response( [ 'ok' => true, 'processed' => count( $events ) ], 200 );
	}

	/**
	 * Derive a deterministic site-unique webhook verification token for a mailer.
	 *
	 * @param string $mailer Mailer slug.
	 *
	 * @return string 32-character hex token.
	 */
	public static function get_webhook_token( string $mailer ): string {
		return substr(
			hash_hmac( 'sha256', 'core-smtp-webhook:' . sanitize_key( $mailer ), Crypto::get_secret_key() ),
			0,
			32
		);
	}

	/**
	 * Validate webhook signature or shared token across all supported providers.
	 *
	 * Fails closed unless Mailgun's HMAC-SHA256 signature matches, the request carries a valid
	 * Core SMTP webhook token (`?token=...` or `X-Core-SMTP-Webhook-Token`), or a filter overrides it.
	 *
	 * @param string                $mailer  Mailer slug.
	 * @param array<string, mixed>  $payload Request body.
	 * @param ?\WP_REST_Request     $request Optional REST request object for token/header lookup.
	 *
	 * @return bool
	 */
	public function validate_signature( string $mailer, array $payload, ?\WP_REST_Request $request = null ): bool {
		$valid = false;

		if ( 'mailgun' === $mailer ) {
			$signing_key = (string) Options::init()->get( 'mailgun', 'webhook_signing_key', '' );
			if ( '' !== $signing_key ) {
				$sig = $payload['signature'] ?? [];
				if ( ! empty( $sig['timestamp'] ) && ! empty( $sig['token'] ) && ! empty( $sig['signature'] ) ) {
					$expected = hash_hmac( 'sha256', $sig['timestamp'] . $sig['token'], $signing_key );
					$valid    = hash_equals( $expected, (string) $sig['signature'] );
				}
				return (bool) apply_filters( 'core_smtp_webhooks_validate_signature', $valid, $mailer, $payload, $request );
			}
		}

		if ( null !== $request ) {
			$provided = trim( (string) ( $request->get_param( 'token' ) ?? '' ) );
			if ( '' === $provided && method_exists( $request, 'get_header' ) ) {
				$provided = trim( (string) ( $request->get_header( 'X-Core-SMTP-Webhook-Token' ) ?? '' ) );
			}
			if ( '' !== $provided ) {
				$valid = hash_equals( self::get_webhook_token( $mailer ), $provided );
			}
		}

		return (bool) apply_filters( 'core_smtp_webhooks_validate_signature', $valid, $mailer, $payload, $request );
	}

	/**
	 * Normalize provider-specific webhook events into `[{message_id, status, error}]`.
	 *
	 * @param string               $mailer  Mailer slug.
	 * @param array<string, mixed> $payload Request payload.
	 *
	 * @return array<int, array{message_id: string, status: int, error: string}>
	 */
	public function extract_events( string $mailer, array $payload ): array {
		$events = [];

		switch ( $mailer ) {
			case 'sendlayer':
				$ev     = $payload['EventData'] ?? $payload;
				$type   = strtolower( (string) ( $ev['Event'] ?? '' ) );
				$msg_id = (string) ( $ev['MessageID'] ?? '' );
				if ( '' !== $msg_id ) {
					if ( 'delivered' === $type ) {
						$events[] = [ 'message_id' => $msg_id, 'status' => Email::STATUS_DELIVERED, 'error' => '' ];
					} elseif ( 'bounced' === $type ) {
						$events[] = [ 'message_id' => $msg_id, 'status' => Email::STATUS_UNSENT, 'error' => (string) ( $ev['Reason'] ?? 'Bounced' ) ];
					}
				}
				break;

			case 'mailgun':
				$ev     = $payload['event-data'] ?? [];
				$type   = strtolower( (string) ( $ev['event'] ?? '' ) );
				$msg_id = trim( (string) ( $ev['message']['headers']['message-id'] ?? '' ), '<>' );
				if ( '' !== $msg_id ) {
					if ( 'delivered' === $type ) {
						$events[] = [ 'message_id' => $msg_id, 'status' => Email::STATUS_DELIVERED, 'error' => '' ];
					} elseif ( 'failed' === $type && ( $ev['severity'] ?? '' ) === 'permanent' ) {
						$events[] = [ 'message_id' => $msg_id, 'status' => Email::STATUS_UNSENT, 'error' => (string) ( $ev['delivery-status']['message'] ?? 'Permanent failure' ) ];
					}
				}
				break;

			case 'smtpcom':
				$label  = strtolower( (string) ( $payload['event_label'] ?? '' ) );
				$msg_id = (string) ( $payload['msg_id'] ?? '' );
				if ( '' !== $msg_id ) {
					if ( 'delivered' === $label ) {
						$events[] = [ 'message_id' => $msg_id, 'status' => Email::STATUS_DELIVERED, 'error' => '' ];
					} elseif ( 'bounce' === $label ) {
						$events[] = [ 'message_id' => $msg_id, 'status' => Email::STATUS_UNSENT, 'error' => (string) ( $payload['reason'] ?? 'Bounced' ) ];
					}
				}
				break;

			case 'brevo':
				$type   = (string) ( $payload['event'] ?? '' );
				$msg_id = (string) ( $payload['message-id'] ?? '' );
				if ( '' !== $msg_id ) {
					if ( 'delivered' === $type ) {
						$events[] = [ 'message_id' => $msg_id, 'status' => Email::STATUS_DELIVERED, 'error' => '' ];
					} elseif ( in_array( $type, [ 'hard_bounce', 'soft_bounce', 'blocked', 'invalid_email' ], true ) ) {
						$events[] = [ 'message_id' => $msg_id, 'status' => Email::STATUS_UNSENT, 'error' => (string) ( $payload['reason'] ?? $type ) ];
					}
				}
				break;

			case 'postmark':
				$type   = (string) ( $payload['RecordType'] ?? '' );
				$msg_id = (string) ( $payload['MessageID'] ?? '' );
				if ( '' !== $msg_id ) {
					if ( 'Delivery' === $type ) {
						$events[] = [ 'message_id' => $msg_id, 'status' => Email::STATUS_DELIVERED, 'error' => '' ];
					} elseif ( 'Bounce' === $type && ( $payload['Type'] ?? '' ) === 'HardBounce' ) {
						$events[] = [ 'message_id' => $msg_id, 'status' => Email::STATUS_UNSENT, 'error' => (string) ( $payload['Description'] ?? 'Hard bounce' ) ];
					}
				}
				break;

			case 'sparkpost':
				$list = wp_is_numeric_array( $payload ) ? $payload : [ $payload ];
				foreach ( $list as $item ) {
					$ev     = $item['msys']['message_event'] ?? [];
					$type   = (string) ( $ev['type'] ?? '' );
					$msg_id = (string) ( $ev['transmission_id'] ?? '' );
					if ( '' === $msg_id ) {
						continue;
					}
					if ( 'delivery' === $type ) {
						$events[] = [ 'message_id' => $msg_id, 'status' => Email::STATUS_DELIVERED, 'error' => '' ];
					} elseif ( in_array( $type, [ 'bounce', 'out_of_band', 'policy_rejection', 'generation_failure', 'generation_rejection' ], true ) ) {
						$events[] = [ 'message_id' => $msg_id, 'status' => Email::STATUS_UNSENT, 'error' => (string) ( $ev['raw_reason'] ?? $type ) ];
					}
				}
				break;

			case 'smtp2go':
				$type   = strtolower( (string) ( $payload['event'] ?? '' ) );
				$msg_id = (string) ( $payload['email_id'] ?? '' );
				if ( '' !== $msg_id ) {
					if ( 'delivered' === $type ) {
						$events[] = [ 'message_id' => $msg_id, 'status' => Email::STATUS_DELIVERED, 'error' => '' ];
					} elseif ( in_array( $type, [ 'bounce', 'reject' ], true ) ) {
						$events[] = [ 'message_id' => $msg_id, 'status' => Email::STATUS_UNSENT, 'error' => (string) ( $payload['message'] ?? $type ) ];
					}
				}
				break;

			case 'mailjet':
				$list = wp_is_numeric_array( $payload ) ? $payload : [ $payload ];
				foreach ( $list as $ev ) {
					$type   = strtolower( (string) ( $ev['event'] ?? '' ) );
					$msg_id = (string) ( $ev['MessageID'] ?? '' );
					if ( '' === $msg_id ) {
						continue;
					}
					if ( 'sent' === $type ) {
						$events[] = [ 'message_id' => $msg_id, 'status' => Email::STATUS_DELIVERED, 'error' => '' ];
					} elseif ( in_array( $type, [ 'bounce', 'blocked' ], true ) ) {
						$events[] = [ 'message_id' => $msg_id, 'status' => Email::STATUS_UNSENT, 'error' => (string) ( $ev['error'] ?? $ev['comment'] ?? $type ) ];
					}
				}
				break;

			case 'mailersend':
				$type   = (string) ( $payload['type'] ?? '' );
				$msg_id = (string) ( $payload['data']['email']['message']['id'] ?? '' );
				if ( '' !== $msg_id ) {
					if ( 'activity.delivered' === $type ) {
						$events[] = [ 'message_id' => $msg_id, 'status' => Email::STATUS_DELIVERED, 'error' => '' ];
					} elseif ( 'activity.hard_bounced' === $type ) {
						$events[] = [ 'message_id' => $msg_id, 'status' => Email::STATUS_UNSENT, 'error' => (string) ( $payload['data']['morph']['reason'] ?? 'Hard bounced' ) ];
					}
				}
				break;

			case 'mandrill':
				$raw = $payload['mandrill_events'] ?? [];
				if ( is_string( $raw ) ) {
					$raw = Helpers::json_decode_safe( $raw ) ?? [];
				}
				foreach ( (array) $raw as $ev ) {
					$type   = (string) ( $ev['event'] ?? '' );
					$msg_id = (string) ( $ev['_id'] ?? '' );
					if ( '' === $msg_id ) {
						continue;
					}
					if ( 'delivered' === $type ) {
						$events[] = [ 'message_id' => $msg_id, 'status' => Email::STATUS_DELIVERED, 'error' => '' ];
					} elseif ( in_array( $type, [ 'hard_bounce', 'reject' ], true ) ) {
						$events[] = [ 'message_id' => $msg_id, 'status' => Email::STATUS_UNSENT, 'error' => (string) ( $ev['msg']['diag'] ?? $type ) ];
					}
				}
				break;

			case 'resend':
				$type   = (string) ( $payload['type'] ?? '' );
				$msg_id = (string) ( $payload['data']['email_id'] ?? '' );
				if ( '' !== $msg_id ) {
					if ( 'email.delivered' === $type ) {
						$events[] = [ 'message_id' => $msg_id, 'status' => Email::STATUS_DELIVERED, 'error' => '' ];
					} elseif ( in_array( $type, [ 'email.failed', 'email.bounced' ], true ) ) {
						$events[] = [ 'message_id' => $msg_id, 'status' => Email::STATUS_UNSENT, 'error' => (string) ( $payload['data']['bounce']['message'] ?? $type ) ];
					}
				}
				break;
		}

		return $events;
	}

	/**
	 * Update matching email log entry and trigger hard-bounce alert on failure.
	 *
	 * @param string $message_id Provider message ID.
	 * @param int    $status     Target Email::STATUS_* value.
	 * @param string $error      Optional error text.
	 * @param string $mailer     Mailer slug.
	 */
	private function apply_event( string $message_id, int $status, string $error, string $mailer ): void {
		$email = Logs::get_email_by_message_id( $message_id );
		if ( ! $email ) {
			return;
		}

		$email->status = $status;
		if ( Email::STATUS_UNSENT === $status && '' !== $error ) {
			$email->error_text = $error;
		}
		$email->save();

		if ( Email::STATUS_UNSENT === $status ) {
			do_action( 'core_smtp_email_delivery_failed', $email );
			do_action(
				'core_smtp_trigger_hard_bounce_alert',
				[
					'subject'       => $email->subject,
					'to'            => $email->people['to'] ?? [],
					'error_message' => $email->error_text,
					'mailer'        => $mailer,
					'log_id'        => $email->id,
				]
			);
		}
	}

	/**
	 * Return public REST webhook callback URL for a mailer.
	 *
	 * @param string $mailer Mailer slug.
	 *
	 * @return string
	 */
	public static function get_webhook_url( string $mailer ): string {
		$slug = sanitize_key( $mailer );
		return add_query_arg(
			[ 'token' => self::get_webhook_token( $slug ) ],
			rest_url( self::REST_NAMESPACE . '/webhooks/' . $slug )
		);
	}
}
