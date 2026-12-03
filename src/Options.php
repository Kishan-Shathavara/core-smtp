<?php
/**
 * Plugin options manager with wp-config.php constants & Sodium encryption support.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP;

use CoreSMTP\Helpers\Crypto;
use CoreSMTP\Helpers\WP;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles reading, writing, sanitizing, encrypting, and constant-overriding Core SMTP options.
 */
class Options {

	/**
	 * Primary option key in wp_options.
	 */
	const META_KEY = 'core_smtp';

	/**
	 * Supported mailer slugs.
	 */
	const MAILERS = [
		'mail',
		'smtp',
		'sendlayer',
		'smtpcom',
		'brevo',
		'amazonses',
		'gmail',
		'outlook',
		'zoho',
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
		'zeptomail',
		'mailtrap',
		'scaleway',
	];

	/**
	 * Sensitive fields encrypted at rest via Crypto.
	 *
	 * @var array<string, string[]>
	 */
	const ENCRYPTED_FIELDS = [
		'smtp'         => [ 'pass' ],
		'sendlayer'    => [ 'api_key' ],
		'smtpcom'      => [ 'api_key' ],
		'brevo'        => [ 'api_key' ],
		'amazonses'    => [ 'client_secret' ],
		'gmail'        => [ 'client_secret' ],
		'outlook'      => [ 'client_secret' ],
		'zoho'         => [ 'client_secret' ],
		'mailgun'      => [ 'api_key', 'webhook_signing_key' ],
		'sendgrid'     => [ 'api_key' ],
		'postmark'     => [ 'server_api_token' ],
		'sparkpost'    => [ 'api_key' ],
		'mailersend'   => [ 'api_key' ],
		'mailjet'      => [ 'api_key', 'secret_key' ],
		'mandrill'     => [ 'api_key' ],
		'resend'       => [ 'api_key' ],
		'elasticemail' => [ 'api_key' ],
		'smtp2go'      => [ 'api_key' ],
		'zeptomail'    => [ 'api_key' ],
		'mailtrap'     => [ 'api_key' ],
		'scaleway'     => [ 'secret_key' ],
	];

	/**
	 * Constant mapping: group => [ key => CONSTANT_NAME ].
	 *
	 * @var array<string, array<string, string>>
	 */
	const CONST_MAP = [
		'mail'         => [
			'from_email'       => 'CORE_SMTP_MAIL_FROM',
			'from_name'        => 'CORE_SMTP_MAIL_FROM_NAME',
			'mailer'           => 'CORE_SMTP_MAILER',
			'return_path'      => 'CORE_SMTP_SET_RETURN_PATH',
			'from_email_force' => 'CORE_SMTP_MAIL_FROM_FORCE',
			'from_name_force'  => 'CORE_SMTP_MAIL_FROM_NAME_FORCE',
		],
		'smtp'         => [
			'host'       => 'CORE_SMTP_HOST',
			'port'       => 'CORE_SMTP_PORT',
			'encryption' => 'CORE_SMTP_SSL',
			'auth'       => 'CORE_SMTP_AUTH',
			'autotls'    => 'CORE_SMTP_AUTOTLS',
			'user'       => 'CORE_SMTP_USER',
			'pass'       => 'CORE_SMTP_PASS',
		],
		'sendlayer'    => [ 'api_key' => 'CORE_SMTP_SENDLAYER_API_KEY' ],
		'smtpcom'      => [
			'api_key' => 'CORE_SMTP_SMTPCOM_API_KEY',
			'channel' => 'CORE_SMTP_SMTPCOM_CHANNEL',
		],
		'brevo'        => [
			'api_key' => 'CORE_SMTP_BREVO_API_KEY',
			'domain'  => 'CORE_SMTP_BREVO_DOMAIN',
		],
		'amazonses'    => [
			'client_id'     => 'CORE_SMTP_AMAZONSES_CLIENT_ID',
			'client_secret' => 'CORE_SMTP_AMAZONSES_CLIENT_SECRET',
			'region'        => 'CORE_SMTP_AMAZONSES_REGION',
		],
		'gmail'        => [
			'client_id'     => 'CORE_SMTP_GMAIL_CLIENT_ID',
			'client_secret' => 'CORE_SMTP_GMAIL_CLIENT_SECRET',
		],
		'outlook'      => [
			'client_id'     => 'CORE_SMTP_OUTLOOK_CLIENT_ID',
			'client_secret' => 'CORE_SMTP_OUTLOOK_CLIENT_SECRET',
		],
		'zoho'         => [
			'domain'        => 'CORE_SMTP_ZOHO_DOMAIN',
			'client_id'     => 'CORE_SMTP_ZOHO_CLIENT_ID',
			'client_secret' => 'CORE_SMTP_ZOHO_CLIENT_SECRET',
		],
		'mailgun'      => [
			'api_key'             => 'CORE_SMTP_MAILGUN_API_KEY',
			'domain'              => 'CORE_SMTP_MAILGUN_DOMAIN',
			'region'              => 'CORE_SMTP_MAILGUN_REGION',
			'webhook_signing_key' => 'CORE_SMTP_MAILGUN_WEBHOOK_SIGNING_KEY',
		],
		'sendgrid'     => [
			'api_key' => 'CORE_SMTP_SENDGRID_API_KEY',
			'domain'  => 'CORE_SMTP_SENDGRID_DOMAIN',
		],
		'postmark'     => [
			'server_api_token' => 'CORE_SMTP_POSTMARK_SERVER_API_TOKEN',
			'message_stream'   => 'CORE_SMTP_POSTMARK_MESSAGE_STREAM',
		],
		'sparkpost'    => [
			'api_key' => 'CORE_SMTP_SPARKPOST_API_KEY',
			'region'  => 'CORE_SMTP_SPARKPOST_REGION',
		],
		'mailersend'   => [
			'api_key'      => 'CORE_SMTP_MAILERSEND_API_KEY',
			'has_pro_plan' => 'CORE_SMTP_MAILERSEND_HAS_PRO_PLAN',
		],
		'mailjet'      => [
			'api_key'    => 'CORE_SMTP_MAILJET_API_KEY',
			'secret_key' => 'CORE_SMTP_MAILJET_SECRET_KEY',
		],
		'mandrill'     => [ 'api_key' => 'CORE_SMTP_MANDRILL_API_KEY' ],
		'resend'       => [ 'api_key' => 'CORE_SMTP_RESEND_API_KEY' ],
		'elasticemail' => [ 'api_key' => 'CORE_SMTP_ELASTICEMAIL_API_KEY' ],
		'smtp2go'      => [ 'api_key' => 'CORE_SMTP_SMTP2GO_API_KEY' ],
		'zeptomail'    => [
			'api_key' => 'CORE_SMTP_ZEPTOMAIL_API_KEY',
			'region'  => 'CORE_SMTP_ZEPTOMAIL_REGION',
		],
		'mailtrap'     => [
			'api_key'          => 'CORE_SMTP_MAILTRAP_API_KEY',
			'sandbox_inbox_id' => 'CORE_SMTP_MAILTRAP_SANDBOX_INBOX_ID',
		],
		'scaleway'     => [
			'secret_key' => 'CORE_SMTP_SCALEWAY_SECRET_KEY',
			'project_id' => 'CORE_SMTP_SCALEWAY_PROJECT_ID',
			'region'     => 'CORE_SMTP_SCALEWAY_REGION',
		],
		'general'      => [
			'do_not_send'                    => 'CORE_SMTP_DO_NOT_SEND',
			'summary_report_email_disabled'  => 'CORE_SMTP_SUMMARY_REPORT_EMAIL_DISABLED',
			'optimize_email_sending_enabled' => 'CORE_SMTP_OPTIMIZED_EMAIL_SENDING_ENABLED',
			'auto_suppression'               => 'CORE_SMTP_AUTO_SUPPRESSION',
		],
		'debug_events' => [
			'retention_period' => 'CORE_SMTP_DEBUG_EVENTS_RETENTION_PERIOD',
		],
		'logs'         => [
			'enabled'              => 'CORE_SMTP_LOGS_ENABLED',
			'log_blocked_emails'   => 'CORE_SMTP_LOG_BLOCKED_EMAILS',
			'log_email_content'    => 'CORE_SMTP_LOGS_LOG_EMAIL_CONTENT',
			'log_retention_period' => 'CORE_SMTP_LOGS_LOG_RETENTION_PERIOD',
			'save_attachments'     => 'CORE_SMTP_LOGS_SAVE_ATTACHMENTS',
			'open_email_tracking'  => 'CORE_SMTP_LOGS_OPEN_EMAIL_TRACKING',
			'click_link_tracking'  => 'CORE_SMTP_LOGS_CLICK_LINK_TRACKING',
		],
		'rate_limit'   => [
			'enabled' => 'CORE_SMTP_RATE_LIMIT_ENABLED',
			'minute'  => 'CORE_SMTP_RATE_LIMIT_PER_MINUTE',
			'hour'    => 'CORE_SMTP_RATE_LIMIT_PER_HOUR',
			'day'     => 'CORE_SMTP_RATE_LIMIT_PER_DAY',
			'week'    => 'CORE_SMTP_RATE_LIMIT_PER_WEEK',
			'month'   => 'CORE_SMTP_RATE_LIMIT_PER_MONTH',
		],
		'alert_email'  => [ 'send_to' => 'CORE_SMTP_ALERT_EMAIL_SEND_TO' ],
		'alert_slack_webhook'   => [ 'webhook_url' => 'CORE_SMTP_ALERT_SLACK_WEBHOOK_URL' ],
		'alert_discord_webhook' => [ 'webhook_url' => 'CORE_SMTP_ALERT_DISCORD_WEBHOOK_URL' ],
		'alert_teams_webhook'   => [ 'webhook_url' => 'CORE_SMTP_ALERT_TEAMS_WEBHOOK_URL' ],
		'alert_custom_webhook'  => [ 'webhook_url' => 'CORE_SMTP_ALERT_CUSTOM_WEBHOOK_URL' ],
		'alert_twilio_sms'      => [
			'account_sid'       => 'CORE_SMTP_ALERT_TWILIO_SMS_ACCOUNT_SID',
			'auth_token'        => 'CORE_SMTP_ALERT_TWILIO_SMS_AUTH_TOKEN',
			'from_phone_number' => 'CORE_SMTP_ALERT_TWILIO_SMS_FROM_PHONE_NUMBER',
			'to_phone_number'   => 'CORE_SMTP_ALERT_TWILIO_SMS_TO_PHONE_NUMBER',
		],
		'alert_whatsapp'        => [
			'access_token'    => 'CORE_SMTP_ALERT_WHATSAPP_ACCESS_TOKEN',
			'business_id'     => 'CORE_SMTP_ALERT_WHATSAPP_BUSINESS_ID',
			'phone_number_id' => 'CORE_SMTP_ALERT_WHATSAPP_PHONE_NUMBER_ID',
			'to_phone_number' => 'CORE_SMTP_ALERT_WHATSAPP_TO_PHONE_NUMBER',
		],
	];

	/**
	 * Cached options array.
	 *
	 * @var array<string, mixed>|null
	 */
	protected ?array $options = null;

	/**
	 * Default options structure.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_defaults(): array {
		return [
			'mail'           => [
				'from_email'       => get_option( 'admin_email', '' ),
				'from_name'        => get_option( 'blogname', 'WordPress' ),
				'mailer'           => 'mail',
				'return_path'      => false,
				'from_email_force' => false,
				'from_name_force'  => false,
			],
			'smtp'           => [
				'host'       => '',
				'port'       => 587,
				'encryption' => 'tls',
				'autotls'    => true,
				'auth'       => true,
				'user'       => '',
				'pass'       => '',
			],
			'general'        => [
				'do_not_send'                    => false,
				'email_delivery_errors_hidden'   => false,
				'dashboard_widget_hidden'        => false,
				'summary_report_email_disabled'  => false,
				'optimize_email_sending_enabled' => false,
				'auto_suppression'               => true,
				'theme'                          => 'light',
				'uninstall'                      => false,
				'network_wide'                   => false,
			],
			'logs'           => [
				'enabled'              => true,
				'log_blocked_emails'   => true,
				'log_email_content'    => true,
				'log_retention_period' => 2592000, // 30 days.
				'save_attachments'     => true,
				'open_email_tracking'  => false,
				'click_link_tracking'  => false,
			],
			'debug_events'   => [
				'email_debug'      => false,
				'retention_period' => 2592000,
			],
			'rate_limit'     => [
				'enabled' => false,
				'minute'  => 0,
				'hour'    => 0,
				'day'     => 0,
				'week'    => 0,
				'month'   => 0,
			],
			'control'        => [],
			'backup_connection' => [
				'connection_id' => '',
			],
			'smart_routing'  => [
				'enabled' => false,
				'routes'  => [],
			],
			'alert_events'   => [
				'email_hard_bounced' => true,
			],
		];
	}

	/**
	 * Retrieve singleton primary Options instance.
	 *
	 * @return self
	 */
	public static function init(): self {
		static $instance = null;
		if ( null === $instance ) {
			$instance = new self();
		}
		return $instance;
	}

	/**
	 * Whether this instance manages the primary site/global options.
	 *
	 * @return bool
	 */
	public function is_main_options(): bool {
		return true;
	}

	/**
	 * Whether wp-config.php constants override is active.
	 *
	 * @return bool
	 */
	public function is_const_enabled(): bool {
		return $this->is_main_options() && defined( 'CORE_SMTP_ON' ) && CORE_SMTP_ON === true;
	}

	/**
	 * Whether a specific option is overridden by a constant.
	 *
	 * @param string $group Option group.
	 * @param string $key   Option key.
	 *
	 * @return bool
	 */
	public function is_const_defined( string $group, string $key ): bool {
		if ( ! $this->is_const_enabled() ) {
			return false;
		}
		$const = self::CONST_MAP[ $group ][ $key ] ?? null;
		return null !== $const && defined( $const );
	}

	/**
	 * Retrieve constant value mapped to group/key.
	 *
	 * @param string $group Option group.
	 * @param string $key   Option key.
	 *
	 * @return mixed
	 */
	public function get_const_value( string $group, string $key ) {
		if ( ! $this->is_const_defined( $group, $key ) ) {
			return null;
		}
		$const = self::CONST_MAP[ $group ][ $key ];
		$value = constant( $const );
		if ( 'smtp' === $group && 'encryption' === $key && '' === $value ) {
			return 'none';
		}
		return $value;
	}

	/**
	 * Load options from database into memory.
	 *
	 * @param bool $reload Force reload from DB.
	 *
	 * @return array<string, mixed>
	 */
	public function get_all_raw( bool $reload = false ): array {
		if ( null !== $this->options && ! $reload ) {
			return $this->options;
		}

		$raw = WP::use_global_plugin_settings()
			? get_blog_option( get_main_site_id(), self::META_KEY, [] )
			: get_option( self::META_KEY, [] );

		if ( ! is_array( $raw ) ) {
			$raw = [];
		}

		$this->options = $this->merge_defaults( self::get_defaults(), $raw );
		return $this->options;
	}

	/**
	 * Get an option value (constant-aware, decrypts encrypted fields automatically).
	 *
	 * @param string $group   Option group.
	 * @param string $key     Option key.
	 * @param mixed  $default Fallback default.
	 *
	 * @return mixed
	 */
	public function get( string $group, string $key, $default = null ) {
		if ( $this->is_const_defined( $group, $key ) ) {
			return $this->get_const_value( $group, $key );
		}

		$all = $this->get_all_raw();
		if ( isset( $all[ $group ] ) && is_array( $all[ $group ] ) && array_key_exists( $key, $all[ $group ] ) ) {
			$value = $all[ $group ][ $key ];
			if ( is_string( $value ) && in_array( $key, self::ENCRYPTED_FIELDS[ $group ] ?? [], true ) ) {
				return Crypto::decrypt( $value );
			}
			return $value;
		}

		return $default;
	}

	/**
	 * Get an entire option group with constants and decryption applied.
	 *
	 * @param string $group Option group.
	 *
	 * @return array<string, mixed>
	 */
	public function get_group( string $group ): array {
		$all   = $this->get_all_raw();
		$data  = isset( $all[ $group ] ) && is_array( $all[ $group ] ) ? $all[ $group ] : [];
		$keys  = array_unique( array_merge( array_keys( $data ), array_keys( self::CONST_MAP[ $group ] ?? [] ) ) );
		$out   = [];

		foreach ( $keys as $key ) {
			$out[ $key ] = $this->get( $group, (string) $key );
		}

		return $out;
	}

	/**
	 * Update and persist options, encrypting sensitive fields and firing hooks.
	 *
	 * @param array<string, mixed> $options       Partial or full options payload.
	 * @param bool                 $first_is_full Merge over existing options when false, or replace groups when true.
	 *
	 * @return bool
	 */
	public function set( array $options, bool $first_is_full = false ): bool {
		$existing = $this->get_all_raw( true );
		$merged   = $first_is_full ? $this->merge_defaults( self::get_defaults(), $options ) : $this->merge_recursive( $existing, $options );
		$merged   = $this->encrypt_sensitive_fields( $merged, $existing );
		$merged   = apply_filters( 'core_smtp_options_set', $merged, $this );

		$this->options = $merged;

		if ( WP::use_global_plugin_settings() ) {
			$saved = update_blog_option( get_main_site_id(), self::META_KEY, $merged );
		} else {
			$saved = update_option( self::META_KEY, $merged );
		}

		do_action( 'core_smtp_options_after_set', $merged, $existing, $this );
		return (bool) $saved;
	}

	/**
	 * Delete all configured mailer credentials/OAuth tokens and reset transport to Default (none).
	 *
	 * @return bool
	 */
	public function reset_mailer(): bool {
		$existing = $this->get_all_raw( true );
		foreach ( self::MAILERS as $slug ) {
			if ( 'mail' === $slug ) {
				continue;
			}
			unset( $existing[ $slug ] );
		}

		if ( ! isset( $existing['mail'] ) || ! is_array( $existing['mail'] ) ) {
			$existing['mail'] = [];
		}
		$existing['mail']['mailer'] = 'mail';

		return $this->set( $existing, true );
	}

	/**
	 * Check if a given mailer slug is active for this options instance.
	 *
	 * @param string $slug Mailer slug.
	 *
	 * @return bool
	 */
	public function is_mailer_active( string $slug ): bool {
		return $this->get( 'mail', 'mailer', 'mail' ) === $slug;
	}

	/**
	 * Encrypt sensitive fields, preserving existing encrypted values when masked placeholder is submitted.
	 *
	 * @param array<string, mixed> $new      New options.
	 * @param array<string, mixed> $existing Existing options.
	 *
	 * @return array<string, mixed>
	 */
	protected function encrypt_sensitive_fields( array $new, array $existing ): array {
		foreach ( self::ENCRYPTED_FIELDS as $group => $fields ) {
			if ( empty( $new[ $group ] ) || ! is_array( $new[ $group ] ) ) {
				continue;
			}
			foreach ( $fields as $field ) {
				if ( ! array_key_exists( $field, $new[ $group ] ) ) {
					continue;
				}
				$val = (string) $new[ $group ][ $field ];
				if ( '********' === $val || '****************' === $val ) {
					$new[ $group ][ $field ] = $existing[ $group ][ $field ] ?? '';
					continue;
				}
				if ( '' !== $val ) {
					// Avoid double-encrypting an already decryptable string.
					$decrypted               = Crypto::decrypt( $val );
					$new[ $group ][ $field ] = Crypto::encrypt( $decrypted );
				}
			}
		}
		return $new;
	}

	/**
	 * Merge default structure without losing list-style arrays.
	 *
	 * @param array<string, mixed> $defaults Base defaults.
	 * @param array<string, mixed> $values   Stored values.
	 *
	 * @return array<string, mixed>
	 */
	protected function merge_defaults( array $defaults, array $values ): array {
		foreach ( $values as $k => $v ) {
			if ( isset( $defaults[ $k ] ) && is_array( $defaults[ $k ] ) && is_array( $v ) && ! wp_is_numeric_array( $v ) ) {
				$defaults[ $k ] = $this->merge_defaults( $defaults[ $k ], $v );
			} else {
				$defaults[ $k ] = $v;
			}
		}
		return $defaults;
	}

	/**
	 * Merge updated option groups cleanly (replacing list arrays rather than appending duplicates).
	 *
	 * @param array<string, mixed> $base    Existing options.
	 * @param array<string, mixed> $updates Incoming updates.
	 *
	 * @return array<string, mixed>
	 */
	protected function merge_recursive( array $base, array $updates ): array {
		foreach ( $updates as $k => $v ) {
			if ( isset( $base[ $k ] ) && is_array( $base[ $k ] ) && is_array( $v ) && ! wp_is_numeric_array( $v ) && 'routes' !== $k && 'connections' !== $k ) {
				$base[ $k ] = $this->merge_recursive( $base[ $k ], $v );
			} else {
				$base[ $k ] = $v;
			}
		}
		return $base;
	}
}
