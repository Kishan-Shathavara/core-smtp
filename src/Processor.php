<?php
/**
 * WordPress mail hook processor.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP;

use CoreSMTP\Connections\ConnectionsManager;
use CoreSMTP\Helpers\WP;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hooks wp_mail, wp_mail_from, wp_mail_from_name, and phpmailer_init to configure PHPMailer.
 */
class Processor {

	/**
	 * Connections manager.
	 */
	private ConnectionsManager $connections_manager;

	/**
	 * Unfiltered wp_mail() args.
	 *
	 * @var array<string, mixed>
	 */
	private array $original_wp_mail_args = [];

	/**
	 * Filtered wp_mail() args.
	 *
	 * @var array<string, mixed>
	 */
	private array $filtered_wp_mail_args = [];

	/**
	 * Original From email passed to wp_mail_from before override.
	 */
	private string $wp_mail_from = '';

	/**
	 * Constructor.
	 *
	 * @param ConnectionsManager $connections_manager Manager instance.
	 */
	public function __construct( ConnectionsManager $connections_manager ) {
		$this->connections_manager = $connections_manager;
	}

	/**
	 * Register WordPress mail hooks.
	 */
	public function hooks(): void {
		add_filter( 'wp_mail', [ $this, 'capture_early_wp_mail_filter_call' ], -PHP_INT_MAX );
		add_filter( 'wp_mail', [ $this, 'capture_late_wp_mail_filter_call' ], PHP_INT_MAX );
		add_filter( 'wp_mail_from', [ $this, 'filter_mail_from_email' ], PHP_INT_MAX );
		add_filter( 'wp_mail_from_name', [ $this, 'filter_mail_from_name' ], PHP_INT_MAX );
		add_action( 'phpmailer_init', [ $this, 'phpmailer_init' ], PHP_INT_MAX );
	}

	/**
	 * Unhook mail filters (used during Queue replay before re-hooking cleanly).
	 */
	public function unhook(): void {
		remove_filter( 'wp_mail', [ $this, 'capture_early_wp_mail_filter_call' ], -PHP_INT_MAX );
		remove_filter( 'wp_mail', [ $this, 'capture_late_wp_mail_filter_call' ], PHP_INT_MAX );
		remove_filter( 'wp_mail_from', [ $this, 'filter_mail_from_email' ], PHP_INT_MAX );
		remove_filter( 'wp_mail_from_name', [ $this, 'filter_mail_from_name' ], PHP_INT_MAX );
		remove_action( 'phpmailer_init', [ $this, 'phpmailer_init' ], PHP_INT_MAX );
	}

	/**
	 * Capture original wp_mail arguments before other plugins filter them.
	 *
	 * @param array<string, mixed> $args wp_mail() args.
	 *
	 * @return array<string, mixed>
	 */
	public function capture_early_wp_mail_filter_call( array $args ): array {
		$this->original_wp_mail_args = $args;
		$this->wp_mail_from          = '';
		return $args;
	}

	/**
	 * Capture filtered wp_mail arguments and dispatch routing/initiator hooks.
	 *
	 * @param array<string, mixed> $args wp_mail() args.
	 *
	 * @return array<string, mixed>
	 */
	public function capture_late_wp_mail_filter_call( array $args ): array {
		$this->filtered_wp_mail_args = $args;
		do_action( 'core_smtp_processor_capture_wp_mail_call', $args );
		return $args;
	}

	/**
	 * Get original unfiltered wp_mail() args.
	 *
	 * @return array<string, mixed>
	 */
	public function get_original_wp_mail_args(): array {
		return $this->original_wp_mail_args;
	}

	/**
	 * Get filtered wp_mail() args.
	 *
	 * @return array<string, mixed>
	 */
	public function get_filtered_wp_mail_args(): array {
		return $this->filtered_wp_mail_args;
	}

	/**
	 * Filter From email address according to connection force settings.
	 *
	 * @param string $wp_email Incoming From email.
	 *
	 * @return string
	 */
	public function filter_mail_from_email( string $wp_email ): string {
		$connection = $this->connections_manager->get_mail_connection();
		$options    = $connection->get_options();
		$from_email = (string) $options->get( 'mail', 'from_email', '' );
		$forced     = (bool) $options->get( 'mail', 'from_email_force', false );
		$def_email  = WP::get_default_email();

		if ( '' !== $wp_email && $wp_email !== $def_email ) {
			$this->wp_mail_from = $wp_email;
		}

		if ( $forced && '' !== $from_email ) {
			return $from_email;
		}

		if ( '' !== $wp_email && $wp_email !== $def_email ) {
			return $wp_email;
		}

		return '' !== $from_email ? $from_email : $wp_email;
	}

	/**
	 * Filter From display name according to connection force settings.
	 *
	 * @param string $name Incoming From name.
	 *
	 * @return string
	 */
	public function filter_mail_from_name( string $name ): string {
		$connection = $this->connections_manager->get_mail_connection();
		$options    = $connection->get_options();
		$from_name  = (string) $options->get( 'mail', 'from_name', '' );
		$forced     = (bool) $options->get( 'mail', 'from_name_force', false );

		if ( ! $forced && '' !== $name && $name !== WP::get_default_name() ) {
			return $name;
		}

		return '' !== $from_name ? $from_name : $name;
	}

	/**
	 * Configure PHPMailer instance prior to sending.
	 *
	 * @param \PHPMailer\PHPMailer\PHPMailer $phpmailer PHPMailer instance.
	 */
	public function phpmailer_init( $phpmailer ): void {
		$connection = $this->connections_manager->get_mail_connection();
		$options    = $connection->get_options();
		$mailer     = (string) $options->get( 'mail', 'mailer', 'mail' );

		$phpmailer->Mailer = $mailer;

		// Return-Path / Sender.
		if ( (bool) $options->get( 'mail', 'return_path', false ) ) {
			$phpmailer->Sender = $phpmailer->From;
		}

		// Preserve original From address as Reply-To when forced (or Zoho).
		if (
			empty( $phpmailer->getReplyToAddresses() )
			&& '' !== $this->wp_mail_from
			&& is_email( $this->wp_mail_from )
		) {
			$forced     = (bool) $options->get( 'mail', 'from_email_force', false );
			$from_email = (string) $options->get( 'mail', 'from_email', '' );
			if ( 'zoho' === $mailer || ( $forced && $from_email !== $this->wp_mail_from ) ) {
				try {
					$phpmailer->addReplyTo( $this->wp_mail_from );
				} catch ( \Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				}
			}
		}

		// Default Reply-To filter.
		if ( empty( $phpmailer->getReplyToAddresses() ) ) {
			$default_reply_to = (string) apply_filters( 'core_smtp_processor_set_default_reply_to', '' );
			if ( '' !== $default_reply_to ) {
				foreach ( array_map( 'trim', explode( ',', $default_reply_to ) ) as $addr ) {
					if ( is_email( $addr ) ) {
						try {
							$phpmailer->addReplyTo( $addr );
						} catch ( \Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
						}
					}
				}
			}
		}

		// Configure SMTP transport.
		if ( 'smtp' === $mailer ) {
			$encryption = (string) $options->get( 'smtp', 'encryption', 'tls' );
			$autotls    = (bool) $options->get( 'smtp', 'autotls', true );
			$auth       = (bool) $options->get( 'smtp', 'auth', true );

			$phpmailer->SMTPSecure  = 'none' === $encryption ? '' : $encryption;
			$phpmailer->SMTPAutoTLS = ( 'tls' === $encryption || $autotls );
			$phpmailer->Host        = (string) $options->get( 'smtp', 'host', '' );
			$phpmailer->Port        = (int) $options->get( 'smtp', 'port', 587 );
			$phpmailer->Timeout     = 30;
			$phpmailer->SMTPAuth    = $auth;

			if ( $auth ) {
				$phpmailer->Username = (string) $options->get( 'smtp', 'user', '' );
				$phpmailer->Password = (string) $options->get( 'smtp', 'pass', '' );
			}
		}

		do_action( 'core_smtp_custom_options', $phpmailer, $connection );
	}
}
