<?php
/**
 * Multi-channel Alerts Notifier (Direct Email, Slack, Discord, Teams, Custom Webhook, Twilio, WhatsApp).
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Alerts;

use CoreSMTP\Helpers\Helpers;
use CoreSMTP\Helpers\WP;
use CoreSMTP\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dispatches throttled async failure and bounce alerts across 7 direct channels without third-party proxies.
 */
class Alerts {

	const THROTTLE_TRANSIENT = 'core_smtp_alert_throttle_lock';
	const CRON_HOOK          = 'core_smtp_async_alert_notify';

	const FAILED_EMAIL         = 'failed_email';
	const FAILED_PRIMARY_EMAIL = 'failed_primary_email';
	const FAILED_BACKUP_EMAIL  = 'failed_backup_email';
	const HARD_BOUNCED_EMAIL   = 'hard_bounced_email';

	/**
	 * Supported alert channel descriptors.
	 */
	const CHANNELS = [
		'email'           => 'Email',
		'slack_webhook'   => 'Slack Webhook',
		'discord_webhook' => 'Discord Webhook',
		'teams_webhook'   => 'Microsoft Teams Webhook',
		'custom_webhook'  => 'Custom Webhook',
		'twilio_sms'      => 'Twilio SMS',
		'whatsapp'        => 'WhatsApp Cloud API',
	];

	public function hooks(): void {
		add_action( 'core_smtp_trigger_failed_email_alert', [ $this, 'handle_failed_email' ], 10, 2 );
		add_action( 'core_smtp_trigger_hard_bounce_alert', [ $this, 'handle_hard_bounced_email' ], 10, 1 );
		add_action( self::CRON_HOOK, [ $this, 'dispatch_now' ], 10, 2 );
		add_action( 'wp_ajax_core_smtp_test_alerts', [ $this, 'ajax_test_alerts' ] );
	}

	/**
	 * Handle send failure trigger with 5-minute throttle lock.
	 *
	 * @param string               $type Failure type.
	 * @param array<string, mixed> $data Alert context.
	 */
	public function handle_failed_email( string $type, array $data ): void {
		if ( ! $this->has_any_enabled_channel() || ! $this->try_throttle_lock() ) {
			return;
		}
		wp_schedule_single_event( time(), self::CRON_HOOK, [ $type, $data ] );
	}

	/**
	 * Handle hard-bounce trigger when `alert_events.email_hard_bounced` is enabled.
	 *
	 * @param array<string, mixed> $data Alert context.
	 */
	public function handle_hard_bounced_email( array $data ): void {
		if ( ! Options::init()->get( 'alert_events', 'email_hard_bounced', true ) ) {
			return;
		}
		if ( ! $this->has_any_enabled_channel() || ! $this->try_throttle_lock() ) {
			return;
		}
		wp_schedule_single_event( time(), self::CRON_HOOK, [ self::HARD_BOUNCED_EMAIL, $data ] );
	}

	/**
	 * Acquire 5-minute alert throttle lock.
	 *
	 * @return bool True if lock acquired.
	 */
	public function try_throttle_lock(): bool {
		$ttl = (int) apply_filters( 'core_smtp_alerts_throttle_ttl', 300 );
		if ( $ttl <= 0 ) {
			return true;
		}
		if ( get_transient( self::THROTTLE_TRANSIENT ) ) {
			return false;
		}
		set_transient( self::THROTTLE_TRANSIENT, 1, $ttl );
		return true;
	}

	/**
	 * Check if at least one alert channel is enabled.
	 *
	 * @return bool
	 */
	public function has_any_enabled_channel(): bool {
		$opts = Options::init();
		foreach ( array_keys( self::CHANNELS ) as $slug ) {
			if ( $opts->get( 'alert_' . $slug, 'enabled', false ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Dispatch alert immediately across all enabled channels.
	 *
	 * @param string               $type Alert type constant.
	 * @param array<string, mixed> $data Context data.
	 *
	 * @return array<string, array{ok: bool, error?: string}> Per-channel results.
	 */
	public function dispatch_now( string $type, array $data ): array {
		$opts    = Options::init();
		$results = [];
		$message = $this->format_alert_message( $type, $data );
		$is_test = ! empty( $data['is_test'] );

		if ( $opts->get( 'alert_email', 'enabled', false ) ) {
			$results['email'] = $this->send_email_alert( $message, $is_test );
		}
		if ( $opts->get( 'alert_slack_webhook', 'enabled', false ) ) {
			$results['slack_webhook'] = $this->send_slack( $message );
		}
		if ( $opts->get( 'alert_discord_webhook', 'enabled', false ) ) {
			$results['discord_webhook'] = $this->send_discord( $message );
		}
		if ( $opts->get( 'alert_teams_webhook', 'enabled', false ) ) {
			$results['teams_webhook'] = $this->send_teams( $message );
		}
		if ( $opts->get( 'alert_custom_webhook', 'enabled', false ) ) {
			$results['custom_webhook'] = $this->send_custom_webhook( $type, $message, $data );
		}
		if ( $opts->get( 'alert_twilio_sms', 'enabled', false ) ) {
			$results['twilio_sms'] = $this->send_twilio( $message );
		}
		if ( $opts->get( 'alert_whatsapp', 'enabled', false ) ) {
			$results['whatsapp'] = $this->send_whatsapp( $message );
		}

		return $results;
	}

	/**
	 * Build human-readable summary string for an alert event.
	 *
	 * @param string               $type Alert type.
	 * @param array<string, mixed> $data Context payload.
	 *
	 * @return array{title: string, body: string, site: string, url: string}
	 */
	private function format_alert_message( string $type, array $data ): array {
		$site = get_bloginfo( 'name' );
		$url  = home_url();
		switch ( $type ) {
			case self::FAILED_PRIMARY_EMAIL:
				$title = sprintf( '[%s] Primary Email Failed (Backup Succeeded)', $site );
				break;
			case self::FAILED_BACKUP_EMAIL:
				$title = sprintf( '[%s] Primary & Backup Email Delivery Failed', $site );
				break;
			case self::HARD_BOUNCED_EMAIL:
				$title = sprintf( '[%s] Email Hard Bounced', $site );
				break;
			default:
				$title = sprintf( '[%s] Email Delivery Failed', $site );
				break;
		}

		$to      = is_array( $data['to'] ?? null ) ? implode( ', ', $data['to'] ) : (string) ( $data['to'] ?? '' );
		$subject = (string) ( $data['subject'] ?? '' );
		$error   = (string) ( $data['error_message'] ?? '' );
		$body    = "Site: {$site} ({$url})\nSubject: {$subject}\nTo: {$to}\nError: {$error}";

		return [
			'title' => $title,
			'body'  => $body,
			'site'  => $site,
			'url'   => $url,
		];
	}

	/**
	 * Direct Email Alert (uses configured PHP mail() or alternate connection—zero external proxy).
	 *
	 * @param array{title: string, body: string} $msg Message parts.
	 *
	 * @return array{ok: bool, error?: string}
	 */
	private function send_email_alert( array $msg, bool $is_test = false ): array {
		$to = (string) Options::init()->get( 'alert_email', 'send_to', '' );
		if ( '' === $to ) {
			$to = (string) get_option( 'admin_email', '' );
		}
		$raw_emails = array_filter( array_map( 'trim', explode( ',', $to ) ) );
		$recipients = array_slice( array_values( array_filter( $raw_emails, 'is_email' ) ), 0, 3 );
		if ( empty( $recipients ) ) {
			return [ 'ok' => false, 'error' => __( 'No valid alert recipient email addresses.', 'core-smtp' ) ];
		}

		static $is_sending = false;
		if ( $is_sending ) {
			return [ 'ok' => false, 'error' => __( 'Skipped recursive alert email dispatch.', 'core-smtp' ) ];
		}

		$conn_id = (string) Options::init()->get( 'alert_email', 'connection_id', '' );
		$from    = (string) get_option( 'admin_email', WP::get_default_email() );
		$cm      = core_smtp()->get_connections_manager();

		$send_via_wp_mail = function ( $conn ) use ( $cm, $recipients, $msg, &$is_sending ): array {
			$wp_mail_err = '';
			$capture_err = static function ( $wp_error ) use ( &$wp_mail_err ) {
				if ( $wp_error instanceof \WP_Error && '' === $wp_mail_err ) {
					$wp_mail_err = $wp_error->get_error_message();
				}
			};

			$is_sending = true;
			remove_action( 'core_smtp_trigger_failed_email_alert', [ $this, 'handle_failed_email' ], 10 );
			add_action( 'wp_mail_failed', $capture_err );

			try {
				if ( $conn ) {
					$cm->set_mail_connection( $conn );
				}
				$sent = wp_mail( $recipients, $msg['title'], $msg['body'], [ 'X-Mailer-Type: CoreSMTP/Alert' ] );
			} catch ( \Throwable $e ) {
				$sent        = false;
				$wp_mail_err = $e->getMessage();
			} finally {
				remove_action( 'wp_mail_failed', $capture_err );
				add_action( 'core_smtp_trigger_failed_email_alert', [ $this, 'handle_failed_email' ], 10, 2 );
				if ( $conn ) {
					$cm->reset_mail_connection();
				}
				$is_sending = false;
			}

			if ( $sent ) {
				return [ 'ok' => true ];
			}

			if ( '' === $wp_mail_err && $conn ) {
				$debug       = \CoreSMTP\EmailSendingDebug::get_all();
				$wp_mail_err = (string) ( $debug[ $conn->get_id() ]['message'] ?? '' );
			}

			return [
				'ok'    => false,
				'error' => '' !== $wp_mail_err ? $wp_mail_err : __( 'WordPress wp_mail() failed to send the alert email.', 'core-smtp' ),
			];
		};

		if ( '' !== $conn_id ) {
			$conn = $cm->get_connection( $conn_id, false );
			if ( ! $conn ) {
				return [ 'ok' => false, 'error' => __( 'Selected alert email connection was not found.', 'core-smtp' ) ];
			}
			return $send_via_wp_mail( $conn );
		}

		// When testing alerts in Auto mode and a non-PHP-mail transport is configured, use WordPress/Primary fallback if PHP mail() is unavailable.
		$sent = @mail( implode( ', ', $recipients ), $msg['title'], $msg['body'], "From: {$from}\r\nContent-Type: text/plain; charset=UTF-8" );
		if ( $sent ) {
			return [ 'ok' => true ];
		}

		if ( $is_test ) {
			$primary = $cm->get_primary_connection();
			if ( $primary && 'mail' !== $primary->get_mailer_slug() ) {
				return $send_via_wp_mail( $primary );
			}
		}

		return [
			'ok'    => false,
			'error' => __( 'PHP mail() is unavailable on this server. Select a configured Connection for Direct Email Alert or configure an SMTP/API mailer.', 'core-smtp' ),
		];
	}

	private function send_slack( array $msg ): array {
		$url = (string) Options::init()->get( 'alert_slack_webhook', 'webhook_url', '' );
		return $this->post_webhook(
			$url,
			[
				'text'   => $msg['title'],
				'blocks' => [
					[ 'type' => 'header', 'text' => [ 'type' => 'plain_text', 'text' => substr( $msg['title'], 0, 150 ) ] ],
					[ 'type' => 'section', 'text' => [ 'type' => 'mrkdwn', 'text' => "```\n" . $msg['body'] . "\n```" ] ],
				],
			]
		);
	}

	private function send_discord( array $msg ): array {
		$url = (string) Options::init()->get( 'alert_discord_webhook', 'webhook_url', '' );
		return $this->post_webhook(
			$url,
			[
				'embeds' => [
					[
						'title'       => $msg['title'],
						'description' => $msg['body'],
						'color'       => 14038584,
					],
				],
			]
		);
	}

	private function send_teams( array $msg ): array {
		$url = (string) Options::init()->get( 'alert_teams_webhook', 'webhook_url', '' );
		return $this->post_webhook(
			$url,
			[
				'type'        => 'message',
				'attachments' => [
					[
						'contentType' => 'application/vnd.microsoft.card.adaptive',
						'content'     => [
							'type'    => 'AdaptiveCard',
							'version' => '1.2',
							'body'    => [
								[ 'type' => 'TextBlock', 'text' => $msg['title'], 'weight' => 'Bolder', 'size' => 'Medium' ],
								[ 'type' => 'TextBlock', 'text' => $msg['body'], 'wrap' => true ],
							],
						],
					],
				],
			]
		);
	}

	private function send_custom_webhook( string $type, array $msg, array $data ): array {
		$url = (string) Options::init()->get( 'alert_custom_webhook', 'webhook_url', '' );
		return $this->post_webhook(
			$url,
			[
				'event'           => $type,
				'site_title'      => $msg['site'],
				'site_url'        => $msg['url'],
				'general_message' => $msg['title'],
				'email_data'      => $data,
			],
			true
		);
	}

	/**
	 * SSRF-validated JSON webhook request.
	 *
	 * @param string               $url               Webhook endpoint.
	 * @param array<string, mixed> $payload           JSON body.
	 * @param bool                 $allow_custom_port Allow non-80/443 ports for custom webhooks.
	 *
	 * @return array{ok: bool, error?: string}
	 */
	public function post_webhook( string $url, array $payload, bool $allow_custom_port = false ): array {
		if ( '' === $url ) {
			return [ 'ok' => false, 'error' => __( 'Webhook URL is empty.', 'core-smtp' ) ];
		}
		$check = Helpers::validate_external_url( $url, $allow_custom_port );
		if ( ! $check['valid'] ) {
			return [ 'ok' => false, 'error' => (string) ( $check['error'] ?? __( 'Blocked webhook URL.', 'core-smtp' ) ) ];
		}

		$resp = wp_safe_remote_post(
			$url,
			[
				'timeout'    => 15,
				'headers'    => [ 'Content-Type' => 'application/json' ],
				'body'       => wp_json_encode( $payload ),
				'user-agent' => Helpers::get_default_user_agent(),
			]
		);

		if ( is_wp_error( $resp ) ) {
			return [ 'ok' => false, 'error' => $resp->get_error_message() ];
		}
		$code = (int) wp_remote_retrieve_response_code( $resp );
		return $code >= 200 && $code < 300
			? [ 'ok' => true ]
			: [ 'ok' => false, 'error' => sprintf( __( 'Webhook HTTP %d error.', 'core-smtp' ), $code ) ];
	}

	private function send_twilio( array $msg ): array {
		$opts = Options::init();
		$sid  = (string) $opts->get( 'alert_twilio_sms', 'account_sid', '' );
		$tok  = (string) $opts->get( 'alert_twilio_sms', 'auth_token', '' );
		$from = (string) $opts->get( 'alert_twilio_sms', 'from_phone_number', '' );
		$to   = (string) $opts->get( 'alert_twilio_sms', 'to_phone_number', '' );

		if ( '' === $sid || '' === $tok || '' === $from || '' === $to ) {
			return [ 'ok' => false, 'error' => __( 'Twilio SMS configuration incomplete.', 'core-smtp' ) ];
		}

		$resp = wp_safe_remote_post(
			'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode( $sid ) . '/Messages.json',
			[
				'timeout' => 15,
				'headers' => [
					'Authorization' => 'Basic ' . base64_encode( $sid . ':' . $tok ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				],
				'body'    => [
					'From' => $from,
					'To'   => $to,
					'Body' => substr( $msg['title'] . ' — ' . str_replace( "\n", ' ', $msg['body'] ), 0, 160 ),
				],
			]
		);

		if ( is_wp_error( $resp ) ) {
			return [ 'ok' => false, 'error' => $resp->get_error_message() ];
		}
		$code = (int) wp_remote_retrieve_response_code( $resp );
		return $code >= 200 && $code < 300 ? [ 'ok' => true ] : [ 'ok' => false, 'error' => "Twilio HTTP {$code}" ];
	}

	private function send_whatsapp( array $msg ): array {
		$opts     = Options::init();
		$token    = (string) $opts->get( 'alert_whatsapp', 'access_token', '' );
		$phone_id = (string) $opts->get( 'alert_whatsapp', 'phone_number_id', '' );
		$to       = (string) $opts->get( 'alert_whatsapp', 'to_phone_number', '' );
		$lang     = (string) $opts->get( 'alert_whatsapp', 'template_language', 'en_US' );

		if ( '' === $token || '' === $phone_id || '' === $to ) {
			return [ 'ok' => false, 'error' => __( 'WhatsApp Cloud API configuration incomplete.', 'core-smtp' ) ];
		}

		$resp = wp_safe_remote_post(
			'https://graph.facebook.com/v22.0/' . rawurlencode( $phone_id ) . '/messages',
			[
				'timeout' => 15,
				'headers' => [
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				],
				'body'    => wp_json_encode(
					[
						'messaging_product' => 'whatsapp',
						'to'                => $to,
						'type'              => 'template',
						'template'          => [
							'name'       => 'core_smtp_alert',
							'language'   => [ 'code' => $lang ],
							'components' => [
								[
									'type'       => 'body',
									'parameters' => [
										[ 'type' => 'text', 'text' => substr( $msg['title'] . ': ' . $msg['body'], 0, 1000 ) ],
									],
								],
							],
						],
					]
				),
			]
		);

		if ( is_wp_error( $resp ) ) {
			return [ 'ok' => false, 'error' => $resp->get_error_message() ];
		}
		$code = (int) wp_remote_retrieve_response_code( $resp );
		return $code >= 200 && $code < 300 ? [ 'ok' => true ] : [ 'ok' => false, 'error' => "WhatsApp HTTP {$code}" ];
	}

	public function ajax_test_alerts(): void {
		check_ajax_referer( 'core_smtp_admin', 'nonce' );
		if ( ! current_user_can( core_smtp()->get_capability_manage_options() ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'core-smtp' ) ], 403 );
		}

		$results = $this->dispatch_now(
			self::FAILED_EMAIL,
			[
				'subject'       => __( 'Core SMTP Test Alert', 'core-smtp' ),
				'to'            => [ get_option( 'admin_email', 'admin@example.com' ) ],
				'error_message' => __( 'This is a simulated test alert from Core SMTP.', 'core-smtp' ),
			]
		);

		wp_send_json_success( [ 'results' => $results ] );
	}
}
