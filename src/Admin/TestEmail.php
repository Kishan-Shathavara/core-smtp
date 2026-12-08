<?php
/**
 * Test Email sender with connection selection and preflight feedback.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Admin;

use CoreSMTP\Connections\ConnectionInterface;
use CoreSMTP\Helpers\WP;
use CoreSMTP\Providers\Loader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sends HTML or plain-text test emails through a selected Core SMTP connection.
 */
class TestEmail {

	private ?ConnectionInterface $connection = null;
	private bool $is_html = true;
	private string $context = 'CoreSMTP/Admin/Test';
	private string $last_error = '';

	/**
	 * Captured runtime diagnostics for the most recent test send.
	 *
	 * @var array<string, mixed>
	 */
	private array $diagnostics = [];

	public function with_connection( ConnectionInterface $connection ): self {
		$this->connection = $connection;
		return $this;
	}

	public function as_html( bool $is_html ): self {
		$this->is_html = $is_html;
		return $this;
	}

	public function with_context( string $context ): self {
		$this->context = $context;
		return $this;
	}

	public function get_last_error(): string {
		return $this->last_error;
	}

	/**
	 * Retrieve runtime delivery diagnostics for the last `send()` call.
	 *
	 * @return array<string, mixed>
	 */
	public function get_diagnostics(): array {
		return $this->diagnostics;
	}

	/**
	 * Send test email to `$recipient`.
	 *
	 * @param string $recipient Valid email address.
	 *
	 * @return bool
	 */
	public function send( string $recipient ): bool {
		$this->last_error  = '';
		$this->diagnostics = [];
		if ( ! is_email( $recipient ) ) {
			$this->last_error = __( 'Invalid recipient email address.', 'core-smtp' );
			return false;
		}

		$cm   = core_smtp()->get_connections_manager();
		$conn = $this->connection ?? $cm->get_primary_connection();
		$cm->set_mail_connection( $conn );

		$site_title   = get_bloginfo( 'name' ) ?: __( 'WordPress Site', 'core-smtp' );
		$site_domain  = WP::get_site_domain();
		$mailer       = $conn->get_mailer_slug();
		$mailer_title = Loader::get_mailer_title( $mailer );
		$from_email   = (string) $conn->get_options()->get( 'mail', 'from_email', '' );
		$from_name    = (string) $conn->get_options()->get( 'mail', 'from_name', '' );
		$from_display = '' !== $from_name && '' !== $from_email ? "{$from_name} <{$from_email}>" : ( '' !== $from_email ? $from_email : $from_name );
		$sent_at_utc  = gmdate( 'Y-m-d H:i:s' ) . ' UTC';
		$context_map  = [
			'CoreSMTP/Admin/SetupWizard/Test' => __( 'Setup Wizard', 'core-smtp' ),
			'CoreSMTP/Admin/Test'             => __( 'Tools → Test Email', 'core-smtp' ),
		];
		$context_lbl  = $context_map[ $this->context ] ?? $this->context;
		$subject      = $this->is_html
			? sprintf( __( 'Core SMTP: HTML Test Email to %s', 'core-smtp' ), $recipient )
			: sprintf( __( 'Core SMTP: Test Email to %s', 'core-smtp' ), $recipient );

		$logo_path    = CORE_SMTP_PLUGIN_DIR . 'assets/images/core-smtp-logo.png';
		$supports_cid = ! in_array( $mailer, [ 'amazonses', 'gmail' ], true ) && is_readable( $logo_path );
		$logo_src     = $supports_cid ? 'cid:core-smtp-logo' : ( CORE_SMTP_PLUGIN_URL . 'assets/images/core-smtp-logo.png' );

		$plain_body = sprintf(
			"Core SMTP Test Email (v%s)\n\nCongrats! Your test email was sent successfully.\n\nWebsite: %s (%s)\nConnection: %s\nMailer: %s (%s)\nFrom: %s\nRecipient: %s\nTriggered From: %s\nSent At: %s",
			CORE_SMTP_VERSION,
			$site_title,
			$site_domain,
			$conn->get_name(),
			$mailer_title,
			$mailer,
			'' !== $from_display ? $from_display : 'WordPress Default',
			$recipient,
			$context_lbl,
			$sent_at_utc
		);

		if ( $this->is_html ) {
			$body = $this->render_html_body(
				[
					'logo_src'        => $logo_src,
					'version'         => CORE_SMTP_VERSION,
					'site_title'      => $site_title,
					'site_domain'     => $site_domain,
					'site_url'        => home_url( '/' ),
					'logs_url'        => admin_url( 'admin.php?page=core-smtp-logs' ),
					'tools_url'       => admin_url( 'admin.php?page=core-smtp-tools' ),
					'connection_name' => $conn->get_name(),
					'is_primary'      => $conn->is_primary(),
					'mailer_title'    => $mailer_title,
					'mailer_slug'     => $mailer,
					'from_display'    => $from_display,
					'recipient'       => $recipient,
					'context_label'   => $context_lbl,
					'sent_at_utc'     => $sent_at_utc,
				]
			);
		} else {
			$body = $plain_body;
		}

		$headers = [
			'X-Mailer-Type: ' . $this->context,
			'Content-Type: ' . ( $this->is_html ? 'text/html' : 'text/plain' ) . '; charset=UTF-8',
		];

		$smtp_transcript   = [];
		$mask_next_client  = false;
		$in_data_body      = false;
		$orig_debug_state  = [];
		$this->diagnostics = [
			'configured_mailer' => $mailer,
			'mailer_title'      => $mailer_title,
			'actual_mailer'     => $mailer,
			'phpmailer_class'   => '',
			'phpmailer_init_ran' => false,
			'smtp_send_called'  => false,
			'enqueued'          => false,
			'from_email'        => $from_email,
			'return_path'       => '',
			'recipient'         => $recipient,
			'smtp_host'         => 'smtp' === $mailer ? (string) $conn->get_options()->get( 'smtp', 'host', '' ) : '',
			'smtp_port'         => 'smtp' === $mailer ? (int) $conn->get_options()->get( 'smtp', 'port', 587 ) : 0,
			'smtp_encryption'   => 'smtp' === $mailer ? (string) $conn->get_options()->get( 'smtp', 'encryption', 'tls' ) : '',
			'smtp_user'         => 'smtp' === $mailer ? (string) $conn->get_options()->get( 'smtp', 'user', '' ) : '',
			'smtp_transcript'   => [],
		];

		$embed_logo = static function ( $phpmailer ) use ( $logo_path ): void {
			if ( is_object( $phpmailer ) && method_exists( $phpmailer, 'addEmbeddedImage' ) && is_readable( $logo_path ) ) {
				$phpmailer->addEmbeddedImage( $logo_path, 'core-smtp-logo', 'core-smtp-logo.png', 'base64', 'image/png' );
			}
		};

		$is_html          = $this->is_html;
		$diag_ref         = &$this->diagnostics;
		$on_smtp_before   = static function () use ( &$diag_ref ): void {
			$diag_ref['smtp_send_called'] = true;
		};
		$on_enqueued      = static function () use ( &$diag_ref ): void {
			$diag_ref['enqueued'] = true;
		};
		$attach_diag_hook = static function ( $phpmailer ) use ( $is_html, $plain_body, &$diag_ref, &$smtp_transcript, &$mask_next_client, &$in_data_body, &$orig_debug_state ): void {
			if ( ! is_object( $phpmailer ) ) {
				return;
			}
			// Always include plain-text AltBody on HTML test emails for deliverability across strict MTAs.
			if ( $is_html && property_exists( $phpmailer, 'AltBody' ) && '' === (string) $phpmailer->AltBody ) {
				$phpmailer->AltBody = $plain_body;
			}
			$diag_ref['phpmailer_init_ran'] = true;
			$diag_ref['phpmailer_class']    = get_class( $phpmailer );
			$diag_ref['actual_mailer']      = (string) ( $phpmailer->Mailer ?? $diag_ref['configured_mailer'] );
			$diag_ref['from_email']         = (string) ( $phpmailer->From ?? $diag_ref['from_email'] );
			$diag_ref['return_path']        = (string) ( $phpmailer->Sender ?? '' );
			$diag_ref['smtp_host']          = (string) ( $phpmailer->Host ?? $diag_ref['smtp_host'] );
			$diag_ref['smtp_port']          = (int) ( $phpmailer->Port ?? $diag_ref['smtp_port'] );
			$diag_ref['smtp_encryption']    = (string) ( $phpmailer->SMTPSecure ?? $diag_ref['smtp_encryption'] );
			$diag_ref['smtp_user']          = (string) ( $phpmailer->Username ?? $diag_ref['smtp_user'] );

			if ( 'smtp' === $diag_ref['actual_mailer'] && property_exists( $phpmailer, 'SMTPDebug' ) ) {
				$orig_debug_state = [
					'inst'        => $phpmailer,
					'SMTPDebug'   => $phpmailer->SMTPDebug,
					'Debugoutput' => $phpmailer->Debugoutput,
				];
				$phpmailer->SMTPDebug   = 2;
				$phpmailer->Debugoutput = static function ( $str ) use ( &$smtp_transcript, &$mask_next_client, &$in_data_body ): void {
					$line = trim( str_replace( [ "\r", "\n" ], ' ', (string) $str ) );
					if ( '' === $line || count( $smtp_transcript ) >= 40 ) {
						return;
					}
					if ( $in_data_body ) {
						if ( 0 === stripos( $line, 'SERVER -> CLIENT:' ) ) {
							$in_data_body = false;
						} else {
							return;
						}
					}
					if ( $mask_next_client && false !== stripos( $line, 'CLIENT -> SERVER:' ) ) {
						$line             = 'CLIENT -> SERVER: [REDACTED]';
						$mask_next_client = false;
					} elseif ( preg_match( '/SERVER -> CLIENT:\s*334\s+/i', $line ) ) {
						$mask_next_client = true;
					} elseif ( preg_match( '/CLIENT -> SERVER:\s*AUTH\s+PLAIN\s+\S+/i', $line ) ) {
						$line = 'CLIENT -> SERVER: AUTH PLAIN [REDACTED]';
					} elseif ( preg_match( '/SERVER -> CLIENT:\s*354\b/i', $line ) ) {
						$smtp_transcript[] = $line;
						$smtp_transcript[] = 'CLIENT -> SERVER: [MIME message body omitted]';
						$in_data_body      = true;
						return;
					}
					$smtp_transcript[] = $line;
				};
			}
		};

		$error_capture = function ( $wp_error ): void {
			if ( is_wp_error( $wp_error ) ) {
				$this->last_error = $wp_error->get_error_message();
			}
		};
		add_action( 'wp_mail_failed', $error_capture );
		add_action( 'core_smtp_mailcatcher_smtp_send_before', $on_smtp_before );
		add_action( 'core_smtp_mailcatcher_send_enqueued', $on_enqueued );
		if ( $this->is_html && $supports_cid ) {
			add_action( 'phpmailer_init', $embed_logo, 10 );
		}
		add_action( 'phpmailer_init', $attach_diag_hook, PHP_INT_MAX );

		try {
			$sent = wp_mail( $recipient, $subject, $body, $headers );
		} catch ( \Exception $e ) {
			$this->last_error = $e->getMessage();
			$sent             = false;
		} finally {
			remove_action( 'wp_mail_failed', $error_capture );
			remove_action( 'core_smtp_mailcatcher_smtp_send_before', $on_smtp_before );
			remove_action( 'core_smtp_mailcatcher_send_enqueued', $on_enqueued );
			remove_action( 'phpmailer_init', $attach_diag_hook, PHP_INT_MAX );
			if ( $this->is_html && $supports_cid ) {
				remove_action( 'phpmailer_init', $embed_logo, 10 );
			}
			if ( ! empty( $orig_debug_state['inst'] ) ) {
				$orig_debug_state['inst']->SMTPDebug   = $orig_debug_state['SMTPDebug'];
				$orig_debug_state['inst']->Debugoutput = $orig_debug_state['Debugoutput'];
			}
		}

		$this->diagnostics['smtp_transcript'] = $smtp_transcript;

		update_option(
			'core_smtp_test_email',
			[
				'to'      => $recipient,
				'is_html' => $this->is_html,
			],
			false
		);

		if ( ! $sent && '' === $this->last_error ) {
			global $phpmailer;
			if ( isset( $phpmailer->ErrorInfo ) && '' !== (string) $phpmailer->ErrorInfo ) {
				$this->last_error = (string) $phpmailer->ErrorInfo;
			}
		}

		return (bool) $sent;
	}

	/**
	 * Render HTML test email template.
	 *
	 * @param array<string, mixed> $args Template context values.
	 *
	 * @return string
	 */
	private function render_html_body( array $args ): string {
		$template = CORE_SMTP_PLUGIN_DIR . 'templates/emails/test-email.php';
		if ( is_readable( $template ) ) {
			ob_start();
			include $template;
			return (string) ob_get_clean();
		}

		return '<div style="font-family:sans-serif;max-width:560px;margin:20px auto;padding:24px;border:1px solid #e4e4e7;border-radius:12px;">'
			. '<h2 style="margin-top:0;color:#7c3aed;">' . esc_html__( 'Core SMTP Test Email', 'core-smtp' ) . '</h2>'
			. '<p>' . esc_html__( 'Congrats! Your test email was sent successfully.', 'core-smtp' ) . '</p>'
			. '</div>';
	}
}
