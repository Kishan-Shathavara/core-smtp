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
use CoreSMTP\Logs\Tracking\Tracking;
use CoreSMTP\Options;
use CoreSMTP\Providers\SparkPost\Mailer as SparkPostMailer;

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

	const DELAY_SECONDS   = 15;
	const MAX_TRIES       = 3;
	const MAX_AGE_SECONDS = 900;

	/**
	 * Mailers supporting delivery verification polling.
	 */
	const SUPPORTED_MAILERS = [
		'sendlayer',
		'smtpcom',
		'brevo',
		'mailgun',
		'sendgrid',
		'postmark',
		'sparkpost',
		'mailersend',
		'mailjet',
		'mandrill',
		'resend',
		'elasticemail',
		'smtp2go',
		'scaleway',
	];

	/**
	 * Check whether a mailer slug supports active delivery status verification.
	 *
	 * @param string $mailer Mailer slug.
	 */
	public static function supports_mailer( string $mailer ): bool {
		return in_array( sanitize_key( $mailer ), self::SUPPORTED_MAILERS, true );
	}

	/**
	 * Progressive delay before verification poll attempt `$try` (`15s`, `60s`, `180s`).
	 *
	 * @param int $try 1-based attempt number.
	 */
	public static function get_retry_delay( int $try ): int {
		$delays = [
			1 => 15,
			2 => 60,
			3 => 180,
		];
		return $delays[ $try ] ?? ( self::DELAY_SECONDS * max( 1, $try ) );
	}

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
		wp_schedule_single_event( time() + self::get_retry_delay( $try ), self::CRON_HOOK, [ $email_log_id, $try ] );
	}

	/**
	 * Execute a delivery status verification attempt.
	 *
	 * @param int  $email_log_id   Email log row ID.
	 * @param int  $try            Attempt number.
	 * @param bool $schedule_retry Whether to schedule follow-up cron attempts if still pending.
	 */
	public function process( int $email_log_id, int $try = 1, bool $schedule_retry = true ): void {
		$email = Logs::get_email( $email_log_id );
		if ( ! $email || ! in_array( $email->status, [ Email::STATUS_WAITING, Email::STATUS_SENT, Email::STATUS_DELIVERED ], true ) ) {
			return;
		}

		if ( '' === $email->message_id || ! self::supports_mailer( $email->mailer ) ) {
			if ( Email::STATUS_WAITING === $email->status ) {
				$email->status = Email::STATUS_SENT;
				$email->save();
			}
			return;
		}

		$connection = core_smtp()->get_connections_manager()->get_connection( $email->get_connection_id(), true );
		$result     = $this->query_provider_status( $email, $connection );

		$opens  = max( 0, (int) ( $result['opens'] ?? 0 ) );
		$clicks = max( 0, (int) ( $result['clicks'] ?? 0 ) );
		if ( $opens > 0 || $clicks > 0 ) {
			( new Tracking() )->sync_provider_counts( $email->id, $opens, $clicks );
			$fresh = Logs::get_email( $email->id );
			if ( $fresh ) {
				$email->status = $fresh->status;
			}
		}

		if ( Email::STATUS_DELIVERED === $result['status'] || $opens > 0 || $clicks > 0 ) {
			if ( Email::STATUS_DELIVERED !== $email->status ) {
				$email->status     = Email::STATUS_DELIVERED;
				$email->error_text = '';
				$email->save();
			}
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

		if ( Email::STATUS_WAITING !== $email->status ) {
			return;
		}

		if ( ! empty( $result['unavailable'] ) || Email::STATUS_SENT === $result['status'] ) {
			$email->status = Email::STATUS_SENT;
			$email->save();
			return;
		}

		if ( ! $schedule_retry ) {
			return;
		}

		if ( $try < self::MAX_TRIES ) {
			self::schedule( $email_log_id, $try + 1 );
		} else {
			// Polling window ended without bounce; settle cleanly as Sent without raising a false error banner.
			$email->status = Email::STATUS_SENT;
			$email->save();
		}
	}

	/**
	 * Immediately re-verify a log row (bypassing transient cooldown) without enqueueing duplicate retries.
	 *
	 * @param int $email_log_id Email log ID.
	 */
	public function recheck_now( int $email_log_id ): void {
		if ( $email_log_id <= 0 ) {
			return;
		}
		delete_transient( 'core_smtp_dv_cool_' . $email_log_id );
		delete_transient( 'core_smtp_dv_eng_cool_' . $email_log_id );
		$this->process( $email_log_id, 1, false );
	}

	/**
	 * Proactively verify pending delivery statuses and sync provider open/click telemetry for displayed logs.
	 *
	 * Ensures provider delivery, read/open, and click statuses update automatically in Email Logs even when
	 * recipient mail clients (e.g. Thunderbird) block local tracking pixels or WP-Cron is delayed.
	 *
	 * @param Email[] $emails        Email log entities.
	 * @param int     $max_checks    Maximum live API requests per invocation.
	 * @param bool    $force_refresh Bypass short cooldown transients (for explicit Refresh actions).
	 *
	 * @return bool True if at least one log changed status.
	 */
	public function verify_pending_for_emails( array $emails, int $max_checks = 3, bool $force_refresh = false ): bool {
		$checked = 0;
		$changed = false;
		$now     = time();

		// Pass 1: Prioritize Awaiting Confirmation rows.
		foreach ( $emails as $email ) {
			if ( ! ( $email instanceof Email ) || Email::STATUS_WAITING !== $email->status ) {
				continue;
			}

			if ( '' === $email->message_id || ! self::supports_mailer( $email->mailer ) ) {
				$email->status = Email::STATUS_SENT;
				$email->save();
				$changed = true;
				continue;
			}

			$sent_ts = '' !== $email->date_sent ? (int) strtotime( $email->date_sent . ' UTC' ) : 0;
			if ( $sent_ts > 0 && ( $now - $sent_ts ) < 8 ) {
				continue;
			}

			$cool_key = 'core_smtp_dv_cool_' . $email->id;
			if ( ! $force_refresh && false !== get_transient( $cool_key ) ) {
				continue;
			}

			if ( $checked >= $max_checks ) {
				break;
			}

			$checked++;
			$this->process( $email->id, 1, false );

			$fresh = Logs::get_email( $email->id );
			if ( $fresh ) {
				$email->status     = $fresh->status;
				$email->error_text = $fresh->error_text;
			}

			if ( Email::STATUS_WAITING !== $email->status ) {
				$changed = true;
				set_transient( 'core_smtp_dv_eng_cool_' . $email->id, 1, 45 );
				continue;
			}

			if ( $sent_ts > 0 && ( $now - $sent_ts ) >= self::MAX_AGE_SECONDS ) {
				$email->status = Email::STATUS_SENT;
				$email->save();
				$changed = true;
			} else {
				set_transient( $cool_key, 1, 12 );
			}
		}

		// Pass 2: Sync read/open & click engagement for recent Sent/Delivered API logs.
		foreach ( $emails as $email ) {
			if ( $checked >= $max_checks ) {
				break;
			}
			if ( ! ( $email instanceof Email ) || ! in_array( $email->status, [ Email::STATUS_DELIVERED, Email::STATUS_SENT ], true ) ) {
				continue;
			}
			if ( '' === $email->message_id || ! self::supports_mailer( $email->mailer ) ) {
				continue;
			}

			$sent_ts = '' !== $email->date_sent ? (int) strtotime( $email->date_sent . ' UTC' ) : 0;
			if ( $sent_ts > 0 && ( ( $now - $sent_ts ) < 8 || ( $now - $sent_ts ) > ( 2 * DAY_IN_SECONDS ) ) ) {
				continue;
			}

			$eng_cool_key = 'core_smtp_dv_eng_cool_' . $email->id;
			if ( ! $force_refresh && false !== get_transient( $eng_cool_key ) ) {
				continue;
			}

			$checked++;
			$prev_status = $email->status;
			$this->process( $email->id, 1, false );
			set_transient( $eng_cool_key, 1, 45 );

			$fresh = Logs::get_email( $email->id );
			if ( $fresh && $fresh->status !== $prev_status ) {
				$email->status     = $fresh->status;
				$email->error_text = $fresh->error_text;
				$changed           = true;
			}
		}

		return $changed;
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
				$url                      = $base . rawurlencode( $domain ) . '/events?ascending=yes&limit=50&message-id=' . rawurlencode( $msg_id );
				$headers['Authorization'] = 'Basic ' . base64_encode( 'api:' . $opts->get( 'mailgun', 'api_key', '' ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				break;
			case 'sendgrid':
				$url                      = 'https://api.sendgrid.com/v3/messages/' . rawurlencode( $msg_id );
				$headers['Authorization'] = 'Bearer ' . $opts->get( 'sendgrid', 'api_key', '' );
				break;
			case 'postmark':
				$url                                = 'https://api.postmarkapp.com/messages/outbound/' . rawurlencode( $msg_id ) . '/details';
				$headers['X-Postmark-Server-Token'] = (string) $opts->get( 'postmark', 'server_api_token', '' );
				break;
			case 'sparkpost':
				$sp_key = trim( (string) $opts->get( 'sparkpost', 'api_key', '' ) );
				$region = strtoupper( (string) $opts->get( 'sparkpost', 'region', 'US' ) );
				if ( SparkPostMailer::is_bird_key( $sp_key ) ) {
					$url                      = SparkPostMailer::get_bird_base_url( $sp_key, $region ) . '/email/messages/' . rawurlencode( $msg_id );
					$headers['Authorization'] = 'Bearer ' . $sp_key;
				} else {
					$base                     = 'EU' === $region ? 'https://api.eu.sparkpost.com/api/v1' : 'https://api.sparkpost.com/api/v1';
					$url                      = $base . '/events/message?events=delivery,bounce,out_of_band,policy_rejection,open,initial_open,click&transmissions=' . rawurlencode( $msg_id );
					$headers['Authorization'] = $sp_key;
				}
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
			case 'scaleway':
				$region = (string) $opts->get( 'scaleway', 'region', 'fr-par' );
				if ( ! in_array( $region, [ 'fr-par', 'nl-ams', 'pl-waw' ], true ) ) {
					$region = 'fr-par';
				}
				$url                     = "https://api.scaleway.com/transactional-email/v1alpha1/regions/{$region}/emails/" . rawurlencode( $msg_id );
				$headers['X-Auth-Token'] = (string) $opts->get( 'scaleway', 'secret_key', '' );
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

		if ( is_wp_error( $resp ) ) {
			return [ 'status' => Email::STATUS_WAITING, 'error' => '' ];
		}

		$http_code = (int) wp_remote_retrieve_response_code( $resp );
		if ( 'sendgrid' === $mailer && in_array( $http_code, [ 401, 403, 404 ], true ) ) {
			// SendGrid Email Activity API requires an add-on; settle cleanly to Sent instead of blocking in Awaiting.
			return [ 'status' => Email::STATUS_SENT, 'error' => '', 'unavailable' => true ];
		}

		if ( $http_code >= 300 ) {
			return [ 'status' => Email::STATUS_WAITING, 'error' => '' ];
		}

		$data = Helpers::json_decode_safe( wp_remote_retrieve_body( $resp ) ) ?? [];
		return $this->interpret_status_payload( $mailer, $data );
	}

	/**
	 * Map provider status payload to Email::STATUS_* plus provider-reported open/click engagement counts.
	 *
	 * @param string               $mailer Mailer slug.
	 * @param array<string, mixed> $data   Decoded JSON response.
	 *
	 * @return array{status: int, error: string, opens: int, clicks: int}
	 */
	public function interpret_status_payload( string $mailer, array $data ): array {
		$status = Email::STATUS_WAITING;
		$error  = '';
		$opens  = 0;
		$clicks = 0;

		switch ( $mailer ) {
			case 'sendlayer':
				foreach ( $data['Events'] ?? [] as $ev ) {
					$type = strtolower( (string) ( $ev['Event'] ?? '' ) );
					if ( 'delivered' === $type ) {
						$status = Email::STATUS_DELIVERED;
					} elseif ( in_array( $type, [ 'opened', 'open' ], true ) ) {
						$opens++;
					} elseif ( in_array( $type, [ 'clicked', 'click' ], true ) ) {
						$clicks++;
					} elseif ( in_array( $type, [ 'failed', 'rejected-by-system', 'rejected-by-mta' ], true ) ) {
						$status = Email::STATUS_UNSENT;
						$error  = (string) ( $ev['Reason'] ?? $type );
					}
				}
				break;

			case 'smtpcom':
				foreach ( $data['data'] ?? [] as $item ) {
					$item_status = strtolower( (string) ( $item['status'] ?? '' ) );
					$opens      += (int) ( $item['opens'] ?? 0 );
					$clicks     += (int) ( $item['clicks'] ?? 0 );
					if ( 'delivered' === $item_status ) {
						$status = Email::STATUS_DELIVERED;
					} elseif ( in_array( $item_status, [ 'opened', 'open' ], true ) ) {
						$opens  = max( $opens, 1 );
						$status = Email::STATUS_DELIVERED;
					} elseif ( in_array( $item_status, [ 'clicked', 'click' ], true ) ) {
						$clicks = max( $clicks, 1 );
						$status = Email::STATUS_DELIVERED;
					} elseif ( in_array( $item_status, [ 'failed', 'bounced' ], true ) ) {
						$status = Email::STATUS_UNSENT;
						$error  = (string) ( $item['details'] ?? $item_status );
					}
				}
				break;

			case 'brevo':
				foreach ( $data['events'] ?? [] as $ev ) {
					$type = strtolower( (string) ( $ev['event'] ?? '' ) );
					if ( 'delivered' === $type ) {
						$status = Email::STATUS_DELIVERED;
					} elseif ( in_array( $type, [ 'opened', 'uniqueopened', 'firstopening', 'proxyopen' ], true ) ) {
						$opens++;
					} elseif ( in_array( $type, [ 'clicks', 'click', 'uniqueclicks' ], true ) ) {
						$clicks++;
					} elseif ( in_array( $type, [ 'hardbounces', 'softbounces', 'blocked', 'invalid' ], true ) ) {
						$status = Email::STATUS_UNSENT;
						$error  = (string) ( $ev['reason'] ?? ( $ev['event'] ?? $type ) );
					}
				}
				break;

			case 'mailgun':
				foreach ( $data['items'] ?? [] as $ev ) {
					$type = strtolower( (string) ( $ev['event'] ?? '' ) );
					if ( 'delivered' === $type ) {
						$status = Email::STATUS_DELIVERED;
					} elseif ( 'opened' === $type ) {
						$opens++;
					} elseif ( 'clicked' === $type ) {
						$clicks++;
					} elseif ( 'failed' === $type && ( $ev['severity'] ?? '' ) === 'permanent' ) {
						$status = Email::STATUS_UNSENT;
						$error  = (string) ( $ev['delivery-status']['message'] ?? 'Permanent failure' );
					}
				}
				break;

			case 'sendgrid':
				$sg_status = strtolower( (string) ( $data['status'] ?? '' ) );
				$opens     = max( $opens, (int) ( $data['opens_count'] ?? 0 ) );
				$clicks    = max( $clicks, (int) ( $data['clicks_count'] ?? 0 ) );
				foreach ( $data['events'] ?? [] as $ev ) {
					$ev_name = strtolower( (string) ( $ev['event_name'] ?? $ev['event'] ?? '' ) );
					if ( in_array( $ev_name, [ 'open', 'opened' ], true ) ) {
						$opens++;
					} elseif ( in_array( $ev_name, [ 'click', 'clicked' ], true ) ) {
						$clicks++;
					}
				}
				if ( 'delivered' === $sg_status ) {
					$status = Email::STATUS_DELIVERED;
				} elseif ( in_array( $sg_status, [ 'not_delivered', 'bounced', 'dropped', 'blocked' ], true ) ) {
					$status = Email::STATUS_UNSENT;
					$error  = (string) ( $data['reason'] ?? $sg_status );
				}
				break;

			case 'postmark':
				foreach ( $data['MessageEvents'] ?? [] as $ev ) {
					$type = strtolower( (string) ( $ev['Type'] ?? '' ) );
					if ( 'delivered' === $type ) {
						$status = Email::STATUS_DELIVERED;
					} elseif ( in_array( $type, [ 'opened', 'open' ], true ) ) {
						$opens++;
					} elseif ( in_array( $type, [ 'clicked', 'click' ], true ) ) {
						$clicks++;
					} elseif ( 'bounced' === $type ) {
						$status = Email::STATUS_UNSENT;
						$error  = (string) ( $ev['Details']['Summary'] ?? 'Hard bounce' );
					}
				}
				break;

			case 'sparkpost':
				if ( isset( $data['status'] ) || isset( $data['data']['status'] ) || isset( $data['delivered_count'] ) ) {
					$bird_status = strtolower( (string) ( $data['status'] ?? $data['data']['status'] ?? '' ) );
					$opens       = max( $opens, (int) ( $data['open_count'] ?? $data['data']['open_count'] ?? 0 ) );
					$clicks      = max( $clicks, (int) ( $data['click_count'] ?? $data['data']['click_count'] ?? 0 ) );
					if ( 'delivered' === $bird_status || (int) ( $data['delivered_count'] ?? 0 ) > 0 ) {
						$status = Email::STATUS_DELIVERED;
					}
					if (
						in_array( $bird_status, [ 'bounced', 'failed', 'rejected', 'delivery_failed', 'undeliverable' ], true )
						|| (int) ( $data['bounced_count'] ?? 0 ) > 0
						|| (int) ( $data['rejected_count'] ?? 0 ) > 0
					) {
						$status = Email::STATUS_UNSENT;
						$error  = (string) ( $data['error']['message'] ?? $data['status_reason'] ?? ( '' !== $bird_status ? $bird_status : 'Delivery failed' ) );
					}
				}
				foreach ( $data['results'] ?? [] as $ev ) {
					$type = strtolower( (string) ( $ev['type'] ?? '' ) );
					if ( 'delivery' === $type ) {
						$status = Email::STATUS_DELIVERED;
					} elseif ( in_array( $type, [ 'open', 'initial_open' ], true ) ) {
						$opens++;
					} elseif ( 'click' === $type ) {
						$clicks++;
					} elseif ( in_array( $type, [ 'bounce', 'out_of_band', 'policy_rejection', 'generation_failure', 'generation_rejection' ], true ) ) {
						$status = Email::STATUS_UNSENT;
						$error  = (string) ( $ev['raw_reason'] ?? $type );
					}
				}
				break;

			case 'mailersend':
				$ms_email  = $data['data']['emails'][0] ?? [];
				$ms_status = strtolower( (string) ( $ms_email['status'] ?? '' ) );
				$opens     = max( $opens, (int) ( $ms_email['opens_count'] ?? $data['data']['opens_count'] ?? 0 ) );
				$clicks    = max( $clicks, (int) ( $ms_email['clicks_count'] ?? $data['data']['clicks_count'] ?? 0 ) );
				if ( in_array( $ms_status, [ 'delivered', 'opened', 'clicked' ], true ) ) {
					$status = Email::STATUS_DELIVERED;
					if ( 'opened' === $ms_status ) {
						$opens = max( $opens, 1 );
					} elseif ( 'clicked' === $ms_status ) {
						$clicks = max( $clicks, 1 );
					}
				} elseif ( 'rejected' === $ms_status ) {
					$status = Email::STATUS_UNSENT;
					$error  = 'Rejected by MailerSend';
				}
				break;

			case 'mailjet':
				$mj_status = strtolower( (string) ( $data['Data'][0]['Status'] ?? '' ) );
				if ( in_array( $mj_status, [ 'sent', 'opened', 'open', 'clicked', 'click' ], true ) ) {
					$status = Email::STATUS_DELIVERED;
					if ( in_array( $mj_status, [ 'opened', 'open' ], true ) ) {
						$opens = max( $opens, 1 );
					} elseif ( in_array( $mj_status, [ 'clicked', 'click' ], true ) ) {
						$clicks = max( $clicks, 1 );
					}
				} elseif ( in_array( $mj_status, [ 'bounce', 'blocked', 'hardbounced', 'softbounced' ], true ) ) {
					$status = Email::STATUS_UNSENT;
					$error  = $mj_status;
				}
				break;

			case 'mandrill':
				$state  = strtolower( (string) ( $data['state'] ?? '' ) );
				$opens  = max( $opens, (int) ( $data['opens'] ?? 0 ) );
				$clicks = max( $clicks, (int) ( $data['clicks'] ?? 0 ) );
				if ( 'sent' === $state ) {
					$status = Email::STATUS_DELIVERED;
				} elseif ( in_array( $state, [ 'rejected', 'bounced' ], true ) ) {
					$status = Email::STATUS_UNSENT;
					$error  = (string) ( $data['reject_reason'] ?? $state );
				}
				break;

			case 'resend':
				$last = strtolower( (string) ( $data['last_event'] ?? '' ) );
				if ( in_array( $last, [ 'delivered', 'opened', 'clicked' ], true ) ) {
					$status = Email::STATUS_DELIVERED;
					if ( 'opened' === $last ) {
						$opens = max( $opens, 1 );
					} elseif ( 'clicked' === $last ) {
						$clicks = max( $clicks, 1 );
					}
				} elseif ( in_array( $last, [ 'bounced', 'failed', 'complained' ], true ) ) {
					$status = Email::STATUS_UNSENT;
					$error  = $last;
				}
				break;

			case 'elasticemail':
				if ( ! empty( $data['Opened'] ) ) {
					$opens = max( $opens, is_numeric( $data['Opened'] ) ? (int) $data['Opened'] : 1 );
				}
				if ( ! empty( $data['Clicked'] ) ) {
					$clicks = max( $clicks, is_numeric( $data['Clicked'] ) ? (int) $data['Clicked'] : 1 );
				}
				if ( ! empty( $data['Delivered'] ) ) {
					$status = Email::STATUS_DELIVERED;
				}
				if ( ! empty( $data['Failed'] ) ) {
					$status = Email::STATUS_UNSENT;
					$error  = 'Failed / Bounced';
				}
				break;

			case 'smtp2go':
				$s2_item   = $data['data']['emails'][0] ?? [];
				$s2_status = strtolower( (string) ( $s2_item['status'] ?? '' ) );
				$opens     = max( $opens, (int) ( $s2_item['opens'] ?? 0 ) );
				$clicks    = max( $clicks, (int) ( $s2_item['clicks'] ?? 0 ) );
				if ( in_array( $s2_status, [ 'delivered', 'ok', 'sent', 'opened', 'clicked' ], true ) ) {
					$status = Email::STATUS_DELIVERED;
					if ( 'opened' === $s2_status ) {
						$opens = max( $opens, 1 );
					} elseif ( 'clicked' === $s2_status ) {
						$clicks = max( $clicks, 1 );
					}
				} elseif ( in_array( $s2_status, [ 'failed', 'hardbounce', 'refused', 'softbounce', 'returned', 'rejected' ], true ) ) {
					$status = Email::STATUS_UNSENT;
					$error  = $s2_status;
				}
				break;

			case 'scaleway':
				$scw_status = strtolower( (string) ( $data['status'] ?? '' ) );
				if ( in_array( $scw_status, [ 'delivered', 'sent' ], true ) ) {
					$status = Email::STATUS_DELIVERED;
				} elseif ( in_array( $scw_status, [ 'failed', 'bounced', 'canceled' ], true ) ) {
					$status = Email::STATUS_UNSENT;
					$error  = (string) ( $data['status_details'] ?? $scw_status );
				}
				break;
		}

		if ( Email::STATUS_UNSENT !== $status && ( $opens > 0 || $clicks > 0 ) ) {
			$status = Email::STATUS_DELIVERED;
		}

		return [
			'status' => $status,
			'error'  => $error,
			'opens'  => $opens,
			'clicks' => $clicks,
		];
	}
}
