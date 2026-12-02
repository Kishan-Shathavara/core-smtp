<?php
/**
 * Test Email sender with connection selection and preflight feedback.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Admin;

use CoreSMTP\Connections\ConnectionInterface;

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
	 * Send test email to `$recipient`.
	 *
	 * @param string $recipient Valid email address.
	 *
	 * @return bool
	 */
	public function send( string $recipient ): bool {
		$this->last_error = '';
		if ( ! is_email( $recipient ) ) {
			$this->last_error = __( 'Invalid recipient email address.', 'core-smtp' );
			return false;
		}

		$cm   = core_smtp()->get_connections_manager();
		$conn = $this->connection ?? $cm->get_primary_connection();
		$cm->set_mail_connection( $conn );

		$site_title = get_bloginfo( 'name' );
		$mailer     = $conn->get_mailer_slug();
		$subject    = $this->is_html
			? sprintf( __( 'Core SMTP: HTML Test Email to %s', 'core-smtp' ), $recipient )
			: sprintf( __( 'Core SMTP: Test Email to %s', 'core-smtp' ), $recipient );

		if ( $this->is_html ) {
			$body = '<div style="font-family:sans-serif;max-width:560px;margin:20px auto;padding:24px;border:1px solid #e5e7eb;border-radius:8px;">'
				. '<h2 style="margin-top:0;color:#1d4ed8;">' . esc_html__( 'Core SMTP Test Email', 'core-smtp' ) . '</h2>'
				. '<p>' . esc_html__( 'Congrats! Test email was sent successfully.', 'core-smtp' ) . '</p>'
				. '<p style="color:#4b5563;font-size:13px;">'
				. esc_html( sprintf( 'Site: %s | Connection: %s | Mailer: %s | Time (UTC): %s', $site_title, $conn->get_name(), $mailer, gmdate( 'Y-m-d H:i:s' ) ) )
				. '</p></div>';
		} else {
			$body = sprintf(
				"Core SMTP Test Email\n\nCongrats! Test email was sent successfully.\nSite: %s\nConnection: %s\nMailer: %s\nTime (UTC): %s",
				$site_title,
				$conn->get_name(),
				$mailer,
				gmdate( 'Y-m-d H:i:s' )
			);
		}

		$headers = [
			'X-Mailer-Type: ' . $this->context,
			'Content-Type: ' . ( $this->is_html ? 'text/html' : 'text/plain' ) . '; charset=UTF-8',
		];

		$error_capture = function ( $wp_error ): void {
			if ( is_wp_error( $wp_error ) ) {
				$this->last_error = $wp_error->get_error_message();
			}
		};
		add_action( 'wp_mail_failed', $error_capture );

		try {
			$sent = wp_mail( $recipient, $subject, $body, $headers );
		} catch ( \Exception $e ) {
			$this->last_error = $e->getMessage();
			$sent             = false;
		}

		remove_action( 'wp_mail_failed', $error_capture );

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
}
