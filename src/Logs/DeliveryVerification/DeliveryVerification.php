<?php
/**
 * Asynchronous delivery status verification across 12 API mailers.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Logs\DeliveryVerification;

use CoreSMTP\Connections\ConnectionInterface;
use CoreSMTP\Helpers\Helpers;
use CoreSMTP\Logs\Email;
use CoreSMTP\Logs\Logs;
use CoreSMTP\Logs\Suppression\Suppression;
use CoreSMTP\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Schedules and executes delivery status polling for API mailers returning message IDs.
 */
class DeliveryVerification {

	/**
	 * WP-Cron hook for verification checks.
	 */
	const CRON_HOOK = 'core_smtp_verify_sent_status';

	const DELAY_SECONDS = 180;
	const MAX_TRIES     = 3;

	/**
	 * Mailers supporting delivery verification polling.
	 */
	const SUPPORTED_MAILERS = [
		'sendlayer',
		'smtpcom',
		'brevo',
		'mailgun',
		'postmark',
		'sparkpost',
		'mailersend',
		'mailjet',
		'mandrill',
		'resend',
		'elasticemail',
		'smtp2go',
	];

	/**
	 * Register hooks.
	 */
	public function hooks(): void {
		add_action( self::CRON_HOOK, [ $this, 'process' ], 10, 2 );
	}

	/**
	 * Schedule verification polling for an email log ID.
	 *
	 * @param int $email_log_id Email log row ID.
	 * @param int $try          Attempt counter (1-based).
	 */
	public static function schedule( int $email_log_id, int $try = 1 ): void {
		if ( $email_log_id <= 0 || $try > self::MAX_TRIES ) {
			return;
		}
		wp_schedule_single_event( time() + ( self::DELAY_SECONDS * $try ), self::CRON_HOOK, [ $email_log_id, $try ] );
	}

	/**
	 * Execute a delivery status verification attempt.
	 *
	 * @param int $email_log_id Email log row ID.
	 * @param int $try          Attempt number.
	 */
	public function process( int $email_log_id, int $try = 1 ): void {
		$email = Logs::get_email( $email_log_id );
		if ( ! $email || Email::STATUS_WAITING !== $email->status ) {
			return;
		}

		if ( '' === $email->message_id || ! in_array( $email->mailer, self::SUPPORTED_MAILERS, true ) ) {
			return;
		}

		$connection = core_smtp()->get_connections_manager()->get_connection( $email->get_connection_id(), true );
		$result     = $this->query_provider_status( $email, $connection );

		if ( Email::STATUS_DELIVERED === $result['status'] ) {
			$email->status = Email::STATUS_DELIVERED;
			$email->save();
			return;
		}

		if ( Email::STATUS_UNSENT === $result['status'] ) {
			$email->status     = Email::STATUS_UNSENT;
			$email->error_text = $result['error'] ?: __( 'Delivery failed / hard bounced.', 'core-smtp' );
			$email->save();

			if ( Options::init()->get( 'general', 'auto_suppression', true ) ) {
				Suppression::add_from_bounce(
					$email->people['to'] ?? [],
					$email->error_text,
					'verifier',
					$email->mailer,
					$email->id
				);
			}

			do_action( 'core_smtp_email_delivery_failed', $email );
			do_action(
				'core_smtp_trigger_hard_bounce_alert',
				[
					'subject'       => $email->subject,
					'to'            => $email->people['to'] ?? [],
					'error_message' => $email->error_text,
					'mailer'        => $email->mailer,
					'log_id'        => $email->id,
				]
			);
			return;
		}

		if ( $try < self::MAX_TRIES ) {
			self::schedule( $email_log_id, $try + 1 );
		} else {
			// Verification timed out without bounce; treat as Sent (unconfirmed).
			$email->status     = Email::STATUS_SENT;
			$email->error_text = __( 'Delivery verification timed out.', 'core-smtp' );
			$email->save();
		}
	}

	/**
	 * Query provider status API for a logged message.
	 *
	 * @param Email               $email      Email log entity.
	 * @param ConnectionInterface $connection Connection instance.
	 *
	 * @return array{status: int, error: string}
	 */
	public function query_provider_status( Email $email, ConnectionInterface $connection ): array {
		$opts    = $connection->get_options();
		$mailer  = $email->mailer;
		$msg_id  = $email->message_id;
		$method  = 'GET';
		$headers = [ 'Accept' => 'application/json' ];
		$body    = null;
		$url     = '';

		switch ( $mailer ) {
			case 'sendlayer':
				$url                      = 'https://console.sendlayer.com/api/v1/events?MessageID=' . rawurlencode( $msg_id );
				$headers['Authorization'] = 'Bearer ' . $opts->get( 'sendlayer', 'api_key', '' );
				break;
			case 'smtpcom':
				$channel                  = (string) $opts->get( 'smtpcom', 'channel', '' );
				$start                    = gmdate( 'Y-m-d\TH:i:s', strtotime( $email->date_sent ) ?: ( time() - HOUR_IN_SECONDS ) );
				$url                      = add_query_arg( [ 'channel' => $channel, 'start' => $start, 'limit' => 10, 'msg_id' => $msg_id ], 'https://api.smtp.com/v4/messages' );
				$headers['Authorization'] = 'Bearer ' . $opts->get( 'smtpcom', 'api_key', '' );
				break;
			case 'brevo':
				$url                = 'https://api.brevo.com/v3/smtp/statistics/events?limit=10&messageId=' . rawurlencode( $msg_id );
				$headers['api-key'] = (string) $opts->get( 'brevo', 'api_key', '' );
				break;
			case 'mailgun':
				$region                   = strtoupper( (string) $opts->get( 'mailgun', 'region', 'US' ) );
				$domain                   = (string) $opts->get( 'mailgun', 'domain', '' );
				$base                     = 'EU' === $region ? 'https://api.eu.mailgun.net/v3/' : 'https://api.mailgun.net/v3/';
				$url                      = $base . rawurlencode( $domain ) . '/events?ascending=yes&limit=10&message-id=' . rawurlencode( $msg_id );
				$headers['Authorization'] = 'Basic ' . base64_encode( 'api:' . $opts->get( 'mailgun', 'api_key', '' ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				break;
			case 'postmark':
				$url                                = 'https://api.postmarkapp.com/messages/outbound/' . rawurlencode( $msg_id ) . '/details';
				$headers['X-Postmark-Server-Token'] = (string) $opts->get( 'postmark', 'server_api_token', '' );
				break;
			case 'sparkpost':
				$region                   = strtoupper( (string) $opts->get( 'sparkpost', 'region', 'US' ) );
				$base                     = 'EU' === $region ? 'https://api.eu.sparkpost.com/api/v1' : 'https://api.sparkpost.com/api/v1';
				$url                      = $base . '/events/message?events=delivery,bounce,out_of_band,policy_rejection&transmissions=' . rawurlencode( $msg_id );
				$headers['Authorization'] = (string) $opts->get( 'sparkpost', 'api_key', '' );
				break;
			case 'mailersend':
				$url                      = 'https://api.mailersend.com/v1/messages/' . rawurlencode( $msg_id );
				$headers['Authorization'] = 'Bearer ' . $opts->get( 'mailersend', 'api_key', '' );
				break;
			case 'mailjet':
				$url                      = 'https://api.mailjet.com/v3/REST/message/' . rawurlencode( $msg_id );
				$headers['Authorization'] = 'Basic ' . base64_encode( $opts->get( 'mailjet', 'api_key', '' ) . ':' . $opts->get( 'mailjet', 'secret_key', '' ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				break;
			case 'mandrill':
				$method                  = 'POST';
				$url                     = 'https://mandrillapp.com/api/1.0/messages/info';
				$headers['Content-Type'] = 'application/json';
				$body                    = wp_json_encode( [ 'key' => (string) $opts->get( 'mandrill', 'api_key', '' ), 'id' => $msg_id ] );
				break;
			case 'resend':
				$url                      = 'https://api.resend.com/emails/' . rawurlencode( $msg_id );
				$headers['Authorization'] = 'Bearer ' . $opts->get( 'resend', 'api_key', '' );
				break;
			case 'elasticemail':
				$url                              = 'https://api.elasticemail.com/v4/emails/' . rawurlencode( $msg_id ) . '/status?showDelivered=true&showFailed=true';
				$headers['X-ElasticEmail-ApiKey'] = (string) $opts->get( 'elasticemail', 'api_key', '' );
				break;
			case 'smtp2go':
				$method                       = 'POST';
				$url                          = 'https://api.smtp2go.com/v3/email/search';
				$headers['Content-Type']      = 'application/json';
				$headers['X-Smtp2go-Api-Key'] = (string) $opts->get( 'smtp2go', 'api_key', '' );
				$body                         = wp_json_encode( [ 'email_id' => [ $msg_id ] ] );
				break;
			default:
				return [ 'status' => Email::STATUS_WAITING, 'error' => '' ];
		}

		$resp = wp_safe_remote_request(
			$url,
			[
				'method'     => $method,
				'timeout'    => 15,
				'headers'    => $headers,
				'body'       => $body,
				'user-agent' => Helpers::get_default_user_agent(),
			]
		);

		if ( is_wp_error( $resp ) || (int) wp_remote_retrieve_response_code( $resp ) >= 300 ) {
			return [ 'status' => Email::STATUS_WAITING, 'error' => '' ];
		}

		$data = Helpers::json_decode_safe( wp_remote_retrieve_body( $resp ) ) ?? [];
		return $this->interpret_status_payload( $mailer, $data );
	}

	/**
	 * Map provider status payload to Email::STATUS_*.
	 *
	 * @param string               $mailer Mailer slug.
	 * @param array<string, mixed> $data   Decoded JSON response.
	 *
	 * @return array{status: int, error: string}
	 */
	public function interpret_status_payload( string $mailer, array $data ): array {
		switch ( $mailer ) {
			case 'sendlayer':
				foreach ( $data['Events'] ?? [] as $ev ) {
					$type = strtolower( (string) ( $ev['Event'] ?? '' ) );
					if ( 'delivered' === $type ) {
						return [ 'status' => Email::STATUS_DELIVERED, 'error' => '' ];
					}
					if ( in_array( $type, [ 'failed', 'rejected-by-system', 'rejected-by-mta' ], true ) ) {
						return [ 'status' => Email::STATUS_UNSENT, 'error' => (string) ( $ev['Reason'] ?? $type ) ];
					}
				}
				break;

			case 'smtpcom':
				foreach ( $data['data'] ?? [] as $item ) {
					$status = strtolower( (string) ( $item['status'] ?? '' ) );
					if ( 'delivered' === $status ) {
						return [ 'status' => Email::STATUS_DELIVERED, 'error' => '' ];
					}
					if ( in_array( $status, [ 'failed', 'bounced' ], true ) ) {
						return [ 'status' => Email::STATUS_UNSENT, 'error' => (string) ( $item['details'] ?? $status ) ];
					}
				}
				break;

			case 'brevo':
				foreach ( $data['events'] ?? [] as $ev ) {
					$type = (string) ( $ev['event'] ?? '' );
					if ( 'delivered' === $type ) {
						return [ 'status' => Email::STATUS_DELIVERED, 'error' => '' ];
					}
					if ( in_array( $type, [ 'hardBounces', 'softBounces', 'blocked', 'invalid' ], true ) ) {
						return [ 'status' => Email::STATUS_UNSENT, 'error' => (string) ( $ev['reason'] ?? $type ) ];
					}
				}
				break;

			case 'mailgun':
				foreach ( $data['items'] ?? [] as $ev ) {
					$type = (string) ( $ev['event'] ?? '' );
					if ( 'delivered' === $type ) {
						return [ 'status' => Email::STATUS_DELIVERED, 'error' => '' ];
					}
					if ( 'failed' === $type && ( $ev['severity'] ?? '' ) === 'permanent' ) {
						return [ 'status' => Email::STATUS_UNSENT, 'error' => (string) ( $ev['delivery-status']['message'] ?? 'Permanent failure' ) ];
					}
				}
				break;

			case 'postmark':
				foreach ( $data['MessageEvents'] ?? [] as $ev ) {
					$type = (string) ( $ev['Type'] ?? '' );
					if ( 'Delivered' === $type ) {
						return [ 'status' => Email::STATUS_DELIVERED, 'error' => '' ];
					}
					if ( 'Bounced' === $type ) {
						return [ 'status' => Email::STATUS_UNSENT, 'error' => (string) ( $ev['Details']['Summary'] ?? 'Hard bounce' ) ];
					}
				}
				break;

			case 'sparkpost':
				foreach ( $data['results'] ?? [] as $ev ) {
					$type = (string) ( $ev['type'] ?? '' );
					if ( 'delivery' === $type ) {
						return [ 'status' => Email::STATUS_DELIVERED, 'error' => '' ];
					}
					if ( in_array( $type, [ 'bounce', 'out_of_band', 'policy_rejection', 'generation_failure', 'generation_rejection' ], true ) ) {
						return [ 'status' => Email::STATUS_UNSENT, 'error' => (string) ( $ev['raw_reason'] ?? $type ) ];
					}
				}
				break;

			case 'mailersend':
				$status = strtolower( (string) ( $data['data']['emails'][0]['status'] ?? '' ) );
				if ( 'delivered' === $status ) {
					return [ 'status' => Email::STATUS_DELIVERED, 'error' => '' ];
				}
				if ( 'rejected' === $status ) {
					return [ 'status' => Email::STATUS_UNSENT, 'error' => 'Rejected by MailerSend' ];
				}
				break;

			case 'mailjet':
				$status = strtolower( (string) ( $data['Data'][0]['Status'] ?? '' ) );
				if ( 'sent' === $status ) {
					return [ 'status' => Email::STATUS_DELIVERED, 'error' => '' ];
				}
				if ( in_array( $status, [ 'bounce', 'blocked', 'hardbounced', 'softbounced' ], true ) ) {
					return [ 'status' => Email::STATUS_UNSENT, 'error' => $status ];
				}
				break;

			case 'mandrill':
				$state = strtolower( (string) ( $data['state'] ?? '' ) );
				if ( 'sent' === $state ) {
					return [ 'status' => Email::STATUS_DELIVERED, 'error' => '' ];
				}
				if ( in_array( $state, [ 'rejected', 'bounced' ], true ) ) {
					return [ 'status' => Email::STATUS_UNSENT, 'error' => (string) ( $data['reject_reason'] ?? $state ) ];
				}
				break;

			case 'resend':
				$last = strtolower( (string) ( $data['last_event'] ?? '' ) );
				if ( in_array( $last, [ 'delivered', 'opened' ], true ) ) {
					return [ 'status' => Email::STATUS_DELIVERED, 'error' => '' ];
				}
				if ( in_array( $last, [ 'bounced', 'failed' ], true ) ) {
					return [ 'status' => Email::STATUS_UNSENT, 'error' => $last ];
				}
				break;

			case 'elasticemail':
				if ( ! empty( $data['Delivered'] ) ) {
					return [ 'status' => Email::STATUS_DELIVERED, 'error' => '' ];
				}
				if ( ! empty( $data['Failed'] ) ) {
					return [ 'status' => Email::STATUS_UNSENT, 'error' => 'Failed / Bounced' ];
				}
				break;

			case 'smtp2go':
				$status = strtolower( (string) ( $data['data']['emails'][0]['status'] ?? '' ) );
				if ( in_array( $status, [ 'delivered', 'ok', 'sent' ], true ) ) {
					return [ 'status' => Email::STATUS_DELIVERED, 'error' => '' ];
				}
				if ( in_array( $status, [ 'failed', 'hardbounce', 'refused', 'softbounce', 'returned', 'rejected' ], true ) ) {
					return [ 'status' => Email::STATUS_UNSENT, 'error' => $status ];
				}
				break;
		}

		return [ 'status' => Email::STATUS_WAITING, 'error' => '' ];
	}
}
