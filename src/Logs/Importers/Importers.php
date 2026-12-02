<?php
/**
 * Third-party SMTP settings importer and WP Mail Logging database importer.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Logs\Importers;

use CoreSMTP\Helpers\DB;
use CoreSMTP\Logs\Email;
use CoreSMTP\Logs\Logs;
use CoreSMTP\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Imports settings from Easy WP SMTP, Post SMTP, SMTP Mailer, Solid Mail, FluentSMTP, and WP Mail SMTP,
 * plus historical email logs from WP Mail Logging.
 */
class Importers {

	/**
	 * Register AJAX import handlers.
	 */
	public function hooks(): void {
		add_action( 'wp_ajax_core_smtp_import_settings', [ $this, 'ajax_import_settings' ] );
		add_action( 'wp_ajax_core_smtp_import_wp_mail_logging', [ $this, 'ajax_import_wp_mail_logging' ] );
	}

	/**
	 * Detect available third-party SMTP plugin settings in `wp_options`.
	 *
	 * @return array<string, array{name: string, option: string}>
	 */
	public static function get_available_settings_sources(): array {
		$candidates = [
			'wp-mail-smtp'     => [ 'name' => 'WP Mail SMTP', 'option' => 'wp_mail_smtp' ],
			'easy-wp-smtp'     => [ 'name' => 'Easy WP SMTP', 'option' => 'swpsmtp_options' ],
			'post-smtp-mailer' => [ 'name' => 'Post SMTP', 'option' => 'postman_options' ],
			'smtp-mailer'      => [ 'name' => 'SMTP Mailer', 'option' => 'smtp_mailer_options' ],
			'wp-smtp'          => [ 'name' => 'Solid Mail (WP SMTP)', 'option' => 'wp_smtp_options' ],
			'fluent-smtp'      => [ 'name' => 'FluentSMTP', 'option' => 'fluentmail-settings' ],
		];

		$available = [];
		foreach ( $candidates as $slug => $meta ) {
			$val = get_option( $meta['option'], null );
			if ( is_array( $val ) && ! empty( $val ) ) {
				$available[ $slug ] = $meta;
			}
		}
		return $available;
	}

	/**
	 * Import settings from a detected third-party SMTP plugin into Core SMTP Options.
	 *
	 * @param string $slug Source slug.
	 *
	 * @return bool
	 */
	public static function import_settings_from( string $slug ): bool {
		$imported = [];

		switch ( $slug ) {
			case 'wp-mail-smtp':
				$src = get_option( 'wp_mail_smtp', [] );
				if ( empty( $src['mail'] ) ) {
					return false;
				}
				$mailer = (string) ( $src['mail']['mailer'] ?? 'mail' );
				if ( 'sendinblue' === $mailer ) {
					$mailer = 'brevo';
				}
				$imported['mail'] = [
					'from_email'       => sanitize_email( (string) ( $src['mail']['from_email'] ?? '' ) ),
					'from_name'        => sanitize_text_field( (string) ( $src['mail']['from_name'] ?? '' ) ),
					'from_email_force' => ! empty( $src['mail']['from_email_force'] ),
					'from_name_force'  => ! empty( $src['mail']['from_name_force'] ),
					'return_path'      => ! empty( $src['mail']['return_path'] ),
					'mailer'           => in_array( $mailer, Options::MAILERS, true ) ? $mailer : 'mail',
				];
				if ( ! empty( $src['smtp'] ) && is_array( $src['smtp'] ) ) {
					$imported['smtp'] = [
						'host'       => sanitize_text_field( (string) ( $src['smtp']['host'] ?? '' ) ),
						'port'       => (int) ( $src['smtp']['port'] ?? 587 ),
						'encryption' => (string) ( $src['smtp']['encryption'] ?? 'tls' ),
						'autotls'    => ! empty( $src['smtp']['autotls'] ),
						'auth'       => ! empty( $src['smtp']['auth'] ),
						'user'       => sanitize_text_field( (string) ( $src['smtp']['user'] ?? '' ) ),
					];
				}
				break;

			case 'easy-wp-smtp':
				$src = get_option( 'swpsmtp_options', [] );
				$imported['mail'] = [
					'from_email'       => sanitize_email( (string) ( $src['from_email_field'] ?? '' ) ),
					'from_name'        => sanitize_text_field( (string) ( $src['from_name_field'] ?? '' ) ),
					'from_email_force' => ! empty( $src['force_from_email_replace'] ),
					'mailer'           => 'smtp',
				];
				$smtp = $src['smtp_settings'] ?? [];
				$imported['smtp'] = [
					'host'       => sanitize_text_field( (string) ( $smtp['host'] ?? '' ) ),
					'port'       => (int) ( $smtp['port'] ?? 587 ),
					'encryption' => (string) ( $smtp['type_encryption'] ?? 'tls' ),
					'auth'       => ( $smtp['autentication'] ?? 'yes' ) === 'yes',
					'user'       => sanitize_text_field( (string) ( $smtp['username'] ?? '' ) ),
					'pass'       => (string) ( $smtp['password'] ?? '' ),
				];
				break;

			case 'post-smtp-mailer':
				$src = get_option( 'postman_options', [] );
				$imported['mail'] = [
					'from_email' => sanitize_email( (string) ( $src['sender_email'] ?? '' ) ),
					'from_name'  => sanitize_text_field( (string) ( $src['sender_name'] ?? '' ) ),
					'mailer'     => 'smtp',
				];
				$imported['smtp'] = [
					'host'       => sanitize_text_field( (string) ( $src['hostname'] ?? '' ) ),
					'port'       => (int) ( $src['port'] ?? 587 ),
					'encryption' => strtolower( (string) ( $src['enc_type'] ?? 'tls' ) ),
					'auth'       => ( $src['auth_type'] ?? 'none' ) !== 'none',
					'user'       => sanitize_text_field( (string) ( $src['basic_auth_username'] ?? '' ) ),
					'pass'       => base64_decode( (string) ( $src['basic_auth_password'] ?? '' ), true ) ?: '', // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
				];
				break;

			case 'smtp-mailer':
				$src = get_option( 'smtp_mailer_options', [] );
				$imported['mail'] = [
					'from_email' => sanitize_email( (string) ( $src['from_email'] ?? '' ) ),
					'from_name'  => sanitize_text_field( (string) ( $src['from_name'] ?? '' ) ),
					'mailer'     => 'smtp',
				];
				$imported['smtp'] = [
					'host'       => sanitize_text_field( (string) ( $src['smtp_host'] ?? '' ) ),
					'port'       => (int) ( $src['smtp_port'] ?? 587 ),
					'encryption' => strtolower( (string) ( $src['type_of_encryption'] ?? 'tls' ) ),
					'auth'       => ( $src['smtp_auth'] ?? 'true' ) === 'true',
					'user'       => sanitize_text_field( (string) ( $src['smtp_username'] ?? '' ) ),
					'pass'       => base64_decode( (string) ( $src['smtp_password'] ?? '' ), true ) ?: '', // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
				];
				break;

			case 'wp-smtp':
				$src = get_option( 'wp_smtp_options', [] );
				$imported['mail'] = [
					'from_email' => sanitize_email( (string) ( $src['from'] ?? '' ) ),
					'from_name'  => sanitize_text_field( (string) ( $src['fromname'] ?? '' ) ),
					'mailer'     => 'smtp',
				];
				$imported['smtp'] = [
					'host'       => sanitize_text_field( (string) ( $src['host'] ?? '' ) ),
					'port'       => (int) ( $src['port'] ?? 587 ),
					'encryption' => strtolower( (string) ( $src['smtpsecure'] ?? 'tls' ) ) ?: 'none',
					'auth'       => ( $src['smtpauth'] ?? 'yes' ) === 'yes',
					'user'       => sanitize_text_field( (string) ( $src['username'] ?? '' ) ),
					'pass'       => (string) ( $src['password'] ?? '' ),
				];
				break;

			case 'fluent-smtp':
				$src         = get_option( 'fluentmail-settings', [] );
				$connections = $src['connections'] ?? [];
				$first       = reset( $connections );
				$settings    = is_array( $first ) ? ( $first['provider_settings'] ?? [] ) : [];
				$imported['mail'] = [
					'from_email' => sanitize_email( (string) ( $settings['sender_email'] ?? '' ) ),
					'from_name'  => sanitize_text_field( (string) ( $settings['sender_name'] ?? '' ) ),
					'mailer'     => 'smtp',
				];
				if ( ! empty( $settings['host'] ) ) {
					$imported['smtp'] = [
						'host'       => sanitize_text_field( (string) $settings['host'] ),
						'port'       => (int) ( $settings['port'] ?? 587 ),
						'encryption' => strtolower( (string) ( $settings['encryption'] ?? 'tls' ) ),
						'auth'       => ( $settings['auth'] ?? 'yes' ) === 'yes',
						'user'       => sanitize_text_field( (string) ( $settings['username'] ?? '' ) ),
						'pass'       => (string) ( $settings['password'] ?? '' ),
					];
				}
				break;

			default:
				return false;
		}

		if ( empty( $imported ) ) {
			return false;
		}

		return Options::init()->set( $imported );
	}

	/**
	 * Count rows available in WP Mail Logging table `{prefix}wpml_mails`.
	 *
	 * @return int
	 */
	public static function get_wp_mail_logging_count(): int {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return 0;
		}
		$table = $wpdb->prefix . 'wpml_mails';
		if ( ! DB::table_exists( $table ) ) {
			return 0;
		}
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Import a batch of logs from WP Mail Logging `{prefix}wpml_mails`.
	 *
	 * @param int $last_id Last imported `mail_id`.
	 * @param int $limit   Batch size.
	 *
	 * @return array{imported: int, last_id: int, done: bool}
	 */
	public static function import_wp_mail_logging_batch( int $last_id = 0, int $limit = 100 ): array {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return [ 'imported' => 0, 'last_id' => $last_id, 'done' => true ];
		}

		$src_table = $wpdb->prefix . 'wpml_mails';
		if ( ! DB::table_exists( $src_table ) ) {
			return [ 'imported' => 0, 'last_id' => $last_id, 'done' => true ];
		}

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$src_table} WHERE mail_id > %d ORDER BY mail_id ASC LIMIT %d", // phpcs:ignore WordPress.DB
				$last_id,
				$limit
			),
			ARRAY_A
		);

		if ( empty( $rows ) ) {
			return [ 'imported' => 0, 'last_id' => $last_id, 'done' => true ];
		}

		$count = 0;
		foreach ( $rows as $row ) {
			$email                 = new Email();
			$email->subject        = (string) ( $row['subject'] ?? '' );
			$email->people         = [
				'to'   => array_values( array_filter( array_map( 'trim', explode( ',', (string) ( $row['receiver'] ?? '' ) ) ) ) ),
				'from' => '',
			];
			$email->headers        = array_filter( explode( "\n", str_replace( "\r\n", "\n", (string) ( $row['headers'] ?? '' ) ) ) );
			$email->error_text     = (string) ( $row['error'] ?? '' );
			$email->status         = '' !== $email->error_text ? Email::STATUS_UNSENT : Email::STATUS_SENT;
			$email->date_sent      = (string) ( $row['timestamp'] ?? gmdate( 'Y-m-d H:i:s' ) );
			$email->mailer         = 'mail';
			$email->initiator_name = 'WP Mail Logging';
			$msg                   = (string) ( $row['message'] ?? '' );
			if ( false !== strpos( $msg, '<' ) && false !== strpos( $msg, '>' ) ) {
				$email->content_html = $msg;
			} else {
				$email->content_plain = $msg;
			}
			if ( $email->save() > 0 ) {
				$count++;
			}
			$last_id = (int) $row['mail_id'];
		}

		return [
			'imported' => $count,
			'last_id'  => $last_id,
			'done'     => count( $rows ) < $limit,
		];
	}

	public function ajax_import_settings(): void {
		check_ajax_referer( 'core_smtp_admin', 'nonce' );
		if ( ! current_user_can( core_smtp()->get_capability_manage_options() ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'core-smtp' ) ], 403 );
		}
		$source = sanitize_key( (string) ( $_POST['source'] ?? '' ) );
		if ( self::import_settings_from( $source ) ) {
			wp_send_json_success( [ 'message' => __( 'Settings imported successfully.', 'core-smtp' ) ] );
		}
		wp_send_json_error( [ 'message' => __( 'Could not import settings from selected plugin.', 'core-smtp' ) ] );
	}

	public function ajax_import_wp_mail_logging(): void {
		check_ajax_referer( 'core_smtp_admin', 'nonce' );
		if ( ! current_user_can( core_smtp()->get_capability_manage_options() ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'core-smtp' ) ], 403 );
		}
		$last_id = absint( $_POST['last_id'] ?? 0 );
		wp_send_json_success( self::import_wp_mail_logging_batch( $last_id, 100 ) );
	}
}
