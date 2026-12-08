<?php
/**
 * Competing SMTP / mail plugin conflict detector.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP;

use CoreSMTP\Helpers\WP;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Detects other active SMTP or mail-override plugins that may conflict with Core SMTP.
 */
class Conflicts {

	/**
	 * Registry of known competing plugins.
	 *
	 * @var array<int, array{name: string, slug?: string, class?: string, function?: string}>
	 */
	const PLUGINS = [
		[ 'name' => 'WP Mail SMTP', 'slug' => 'wp-mail-smtp/wp_mail_smtp.php', 'function' => 'wp_mail_smtp' ],
		[ 'name' => 'WP Mail SMTP Pro', 'slug' => 'wp-mail-smtp-pro/wp_mail_smtp.php', 'function' => 'wp_mail_smtp' ],
		[ 'name' => 'Easy WP SMTP', 'slug' => 'easy-wp-smtp/easy-wp-smtp.php', 'class' => 'EasyWPSMTP' ],
		[ 'name' => 'Postman SMTP', 'slug' => 'postman-smtp/postman-smtp.php', 'function' => 'postman_start' ],
		[ 'name' => 'Post SMTP', 'slug' => 'post-smtp/postman-smtp.php', 'function' => 'post_smtp_start' ],
		[ 'name' => 'Mail Bank', 'slug' => 'wp-mail-bank/wp-mail-bank.php', 'function' => 'mail_bank' ],
		[ 'name' => 'SMTP Mailer', 'slug' => 'smtp-mailer/main.php', 'class' => 'SMTP_MAILER' ],
		[ 'name' => 'Gmail SMTP', 'slug' => 'gmail-smtp/main.php', 'class' => 'GMAIL_SMTP' ],
		[ 'name' => 'WP Email SMTP', 'class' => 'WP_Email_Smtp' ],
		[ 'name' => 'SMTP Mail', 'slug' => 'smtp-mail/index.php', 'function' => 'smtpmail_include' ],
		[ 'name' => 'SMTP by BestWebSoft', 'slug' => 'bws-smtp/bws-smtp.php', 'function' => 'bwssmtp_init' ],
		[ 'name' => 'WP SendGrid SMTP', 'slug' => 'wp-sendgrid-smtp/wp-sendgrid-smtp.php', 'class' => 'WPSendGrid_SMTP' ],
		[ 'name' => 'SAR Friendly SMTP', 'slug' => 'sar-friendly-smtp/sar-friendly-smtp.php', 'function' => 'sar_friendly_smtp' ],
		[ 'name' => 'WP Gmail SMTP', 'slug' => 'wp-gmail-smtp/wp-gmail-smtp.php', 'class' => 'WPGmail_SMTP' ],
		[ 'name' => 'Cimy Swift SMTP', 'slug' => 'cimy-swift-smtp/cimy_swift_smtp.php', 'function' => 'st_smtp_check_config' ],
		[ 'name' => 'WP Easy SMTP', 'slug' => 'wp-easy-smtp/wp-easy-smtp.php', 'class' => 'WP_Easy_SMTP' ],
		[ 'name' => 'WP Mailgun SMTP', 'slug' => 'wp-mailgun-smtp/wp-mailgun-smtp.php', 'class' => 'WPMailgun_SMTP' ],
		[ 'name' => 'MY SMTP WP', 'slug' => 'my-smtp-wp/my-smtp-wp.php', 'function' => 'my_smtp_wp' ],
		[ 'name' => 'WP Mail Booster', 'slug' => 'wp-mail-booster/wp-mail-booster.php', 'function' => 'mail_booster' ],
		[ 'name' => 'SendGrid', 'slug' => 'sendgrid-email-delivery-simplified/wpsendgrid.php', 'class' => 'Sendgrid_Settings' ],
		[ 'name' => 'WP Mail Smtp Mailer', 'slug' => 'wp-mail-smtp-mailer/wp-mail-smtp-mailer.php', 'function' => 'WPMS_php_mailer' ],
		[ 'name' => 'WP Amazon SES SMTP', 'slug' => 'wp-amazon-ses-smtp/wp-amazon-ses.php', 'class' => 'WPAmazonSES_SMTP' ],
		[ 'name' => 'Postmark (Official)', 'slug' => 'postmark-approved-wordpress-plugin/postmark.php', 'class' => 'Postmark_Mail' ],
		[ 'name' => 'Mailgun', 'slug' => 'mailgun/mailgun.php', 'class' => 'Mailgun' ],
		[ 'name' => 'SparkPost', 'slug' => 'sparkpost/wordpress-sparkpost.php', 'class' => 'WPSparkPost\\SparkPost' ],
		[ 'name' => 'WP Yahoo SMTP', 'slug' => 'wp-yahoo-smtp/wp-yahoo-smtp.php', 'class' => 'WPYahoo_SMTP' ],
		[ 'name' => 'WP Offload SES Lite', 'slug' => 'wp-ses/wp-ses.php', 'function' => 'wp_offload_ses_lite_init' ],
		[ 'name' => 'WP Offload SES', 'slug' => 'wp-offload-ses/wp-offload-ses.php' ],
		[ 'name' => 'turboSMTP', 'slug' => 'turbosmtp/turbo-smtp-plugin.php', 'function' => 'TSPHPMailer' ],
		[ 'name' => 'Solid Mail', 'slug' => 'wp-smtp/wp-smtp.php', 'class' => 'WP_SMTP' ],
		[ 'name' => 'Disable Emails', 'slug' => 'disable-emails/disable-emails.php', 'class' => '\\webaware\\disable_emails\\Plugin' ],
		[ 'name' => 'FluentSMTP', 'slug' => 'fluent-smtp/fluent-smtp.php', 'function' => 'fluentSmtpInit' ],
		[ 'name' => 'Zoho Mail for WordPress', 'slug' => 'zoho-mail/zohoMail.php', 'function' => 'zmail_send_mail_callback' ],
		[ 'name' => 'Site Mailer', 'slug' => 'site-mailer/site-mailer.php', 'class' => 'SiteMailer' ],
		[ 'name' => 'SureMail', 'slug' => 'suremails/suremails.php', 'class' => 'MailHandler' ],
		[ 'name' => 'Gravity SMTP', 'slug' => 'gravitysmtp/gravitysmtp.php', 'class' => 'Gravity_SMTP' ],
	];

	/**
	 * Detected conflicts list.
	 *
	 * @var array<int, array<string, string>>
	 */
	private array $conflicts = [];

	/**
	 * Scan for active conflicting plugins.
	 *
	 * @return array<int, array<string, string>>
	 */
	public function detect(): array {
		$this->conflicts = [];

		foreach ( self::PLUGINS as $plugin ) {
			$matched = false;
			if ( ! empty( $plugin['slug'] ) && WP::is_plugin_activated( $plugin['slug'] ) ) {
				$matched = true;
			} elseif ( ! empty( $plugin['class'] ) && class_exists( $plugin['class'], false ) ) {
				$matched = true;
			} elseif ( ! empty( $plugin['function'] ) && function_exists( $plugin['function'] ) ) {
				$matched = true;
			}

			if ( $matched ) {
				$this->conflicts[] = $plugin;
			}
		}

		return $this->conflicts;
	}

	/**
	 * Whether any conflict was detected.
	 *
	 * @return bool
	 */
	public function is_detected(): bool {
		return ! empty( $this->conflicts );
	}

	/**
	 * Get detected conflicts.
	 *
	 * @return array<int, array<string, string>>
	 */
	public function get_all(): array {
		return $this->conflicts;
	}

	/**
	 * Get comma-separated conflicting plugin names.
	 *
	 * @return string
	 */
	public function get_all_names(): string {
		return implode( ', ', wp_list_pluck( $this->conflicts, 'name' ) );
	}

	/**
	 * Display admin warning notice if conflicts exist.
	 */
	public function notify(): void {
		if ( empty( $this->conflicts ) || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		WP::add_admin_notice(
			sprintf(
				/* translators: %s: List of conflicting plugins. */
				__( '<strong>Core SMTP Conflict Detected:</strong> The following mail/SMTP plugins are active and may conflict with Core SMTP: %s. Please deactivate them for reliable email delivery.', 'core-smtp' ),
				esc_html( $this->get_all_names() )
			),
			WP::ADMIN_NOTICE_WARNING
		);
	}
}
