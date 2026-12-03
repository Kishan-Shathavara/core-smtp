<?php
/**
 * Core PHPMailer replacement intercepting wp_mail() sends.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP;

use CoreSMTP\Connections\ConnectionInterface;
use CoreSMTP\DebugEvents\DebugEvents;
use CoreSMTP\Logs\Suppression\Suppression;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( '\PHPMailer\PHPMailer\PHPMailer', false ) && defined( 'ABSPATH' ) && defined( 'WPINC' ) ) {
	$phpmailer_base = ABSPATH . WPINC . '/PHPMailer/';
	if ( is_readable( $phpmailer_base . 'PHPMailer.php' ) ) {
		require_once $phpmailer_base . 'PHPMailer.php';
		require_once $phpmailer_base . 'SMTP.php';
		require_once $phpmailer_base . 'Exception.php';
	}
}

/**
 * Subclasses PHPMailer to route emails through Core SMTP's SMTP or REST API transports,
 * handle queue enqueueing, backup connection fallback, logging hooks, and alerts.
 */
class MailCatcher extends \PHPMailer\PHPMailer\PHPMailer implements MailCatcherInterface {

	/**
	 * Tracks whether current execution is inside a backup fallback send.
	 */
	private static bool $is_backup_connection = false;

	/**
	 * Failed recipients reported by PHPMailer callback.
	 *
	 * @var string[]
	 */
	private array $failed_recipients = [];

	/**
	 * Check if currently executing a backup connection attempt.
	 *
	 * @return bool
	 */
	public static function is_backup_attempt(): bool {
		return self::$is_backup_connection;
	}

	/**
	 * {@inheritDoc}
	 */
	public function setFrom( $address, $name = '', $auto = true ) {
		// Prevent PHPMailer from auto-overwriting $Sender unless Return-Path is explicitly enabled.
		return parent::setFrom( $address, $name, false );
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_test_email(): bool {
		foreach ( $this->getCustomHeaders() as $header ) {
			if (
				isset( $header[0], $header[1] )
				&& 'x-mailer-type' === strtolower( (string) $header[0] )
				&& in_array( trim( (string) $header[1] ), [ 'CoreSMTP/Admin/Test', 'CoreSMTP/Admin/SetupWizard/Test' ], true )
			) {
				return true;
			}
		}
		return false;
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_emailing_blocked(): bool {
		if ( $this->is_test_email() ) {
			return false;
		}
		return (bool) Options::init()->get( 'general', 'do_not_send', false );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_state_properties(): array {
		return [
			'From'          => $this->From,
			'FromName'      => $this->FromName,
			'Sender'        => $this->Sender,
			'Subject'       => $this->Subject,
			'Body'          => $this->Body,
			'AltBody'       => $this->AltBody,
			'ContentType'   => $this->ContentType,
			'CharSet'       => $this->CharSet,
			'Encoding'      => $this->Encoding,
			'WordWrap'      => $this->WordWrap,
			'MessageID'     => $this->MessageID,
			'CustomHeader'  => $this->getCustomHeaders(),
		];
	}

	/**
	 * Apply saved mailer state properties during queue replay.
	 *
	 * @param array<string, mixed> $state Saved state.
	 */
	public function apply_state_properties( array $state ): void {
		$scalar_props = [ 'From', 'FromName', 'Sender', 'Subject', 'Body', 'AltBody', 'ContentType', 'CharSet', 'Encoding', 'WordWrap' ];
		foreach ( $scalar_props as $prop ) {
			if ( isset( $state[ $prop ] ) ) {
				$this->{$prop} = $state[ $prop ];
			}
		}
	}

	/**
	 * Intercept PHPMailer::send() to handle blocking, queuing, SMTP/API dispatch, and backup fallback.
	 *
	 * @return bool
	 * @throws \PHPMailer\PHPMailer\Exception When sending fails and no backup succeeds.
	 */
	public function send() {
		$core               = core_smtp();
		$connections        = $core->get_connections_manager();
		$connection         = $connections->get_mail_connection();
		$is_test            = $this->is_test_email();
		$is_blocked         = $this->is_emailing_blocked();
		$exception          = null;
		$is_sent            = false;
		$is_backup_sent     = false;
		$primary_error      = '';

		// Attach connection tracking headers.
		if ( ! $connection->is_primary() ) {
			$this->addCustomHeader( 'X-Core-SMTP-Connection', $connection->get_id() );
		}
		if ( self::$is_backup_connection ) {
			$this->addCustomHeader( 'X-Core-SMTP-Connection-Type', 'backup' );
		}

		if ( $is_blocked ) {
			do_action( 'core_smtp_mailcatcher_send_blocked', $this, $connection );
			$connections->reset_mail_connection();
			return false;
		}

		if ( ! $is_test && Options::init()->get( 'general', 'auto_suppression', true ) ) {
			$raw_to     = $this->getToAddresses();
			$to_emails  = array_column( $raw_to, 0 );
			$suppressed = Suppression::find_suppressed( $to_emails );
			if ( ! empty( $suppressed ) ) {
				if ( count( $suppressed ) >= count( $to_emails ) ) {
					$this->ErrorInfo = sprintf(
						/* translators: %s: Suppressed recipient email(s). */
						__( 'Recipient suppressed due to previous bounce or blocklist: %s', 'core-smtp' ),
						implode( ', ', $suppressed )
					);
					do_action( 'core_smtp_mailcatcher_send_blocked', $this, $connection );
					$connections->reset_mail_connection();
					return false;
				}
				// Strip suppressed recipients while continuing delivery to valid addresses.
				$suppressed_lower = array_map( 'strtolower', $suppressed );
				$this->clearAddresses();
				foreach ( $raw_to as $pair ) {
					if ( ! in_array( strtolower( (string) ( $pair[0] ?? '' ) ), $suppressed_lower, true ) ) {
						$this->addAddress( (string) $pair[0], (string) ( $pair[1] ?? '' ) );
					}
				}
			}
		}

		// Enqueue non-test emails when queue is enabled for this call.
		if ( ! $is_test && apply_filters( 'core_smtp_mailcatcher_send_enqueue_email', false, $this, $connection ) ) {
			$queue = $core->get_queue();
			if ( $queue && $queue->enqueue_email( $this, $connection ) ) {
				do_action( 'core_smtp_mailcatcher_send_enqueued', $this, $connection );
				$connections->reset_mail_connection();
				return true;
			}
		}

		$mailer_slug  = $connection->get_mailer_slug();
		$this->XMailer = 'CoreSMTP/Mailer/' . $mailer_slug . ' ' . CORE_SMTP_VERSION;
		EmailSendingDebug::clear( $connection->get_id() );

		try {
			if ( in_array( $mailer_slug, [ 'mail', 'smtp' ], true ) ) {
				$is_sent = $this->smtp_send( $connection );
			} else {
				$is_sent = $this->api_send( $connection );
			}
		} catch ( \Exception $e ) {
			$exception     = $e;
			$primary_error = $e->getMessage();
			$is_sent       = false;
		}

		if ( ! $is_sent ) {
			if ( '' === $primary_error ) {
				$primary_error = $this->ErrorInfo ?: __( 'Unknown email sending error.', 'core-smtp' );
			}

			EmailSendingDebug::set( $connection->get_id(), 'failed', $primary_error, $is_test ? 'test' : 'regular' );
			DebugEvents::add_error(
				sprintf(
					/* translators: 1: Mailer slug, 2: Error message. */
					__( 'Mailer "%1$s" failed to send email: %2$s', 'core-smtp' ),
					$mailer_slug,
					$primary_error
				)
			);

			$primary_log_id = (int) apply_filters( 'core_smtp_mailcatcher_last_log_id', 0 );
			do_action( 'core_smtp_mailcatcher_send_failed', $primary_error, $this, $connection );

			// Backup Connection automatic fallback.
			$backup_manager = $core->get_backup_connections();
			$alert_type     = 'failed_email';
			$alert_error    = $primary_error;

			if (
				! self::$is_backup_connection
				&& ! $is_test
				&& $backup_manager
				&& $backup_manager->is_ready()
			) {
				$backup_conn                = $connections->get_mail_backup_connection();
				self::$is_backup_connection = true;
				$is_backup_sent             = $backup_manager->send_email( $primary_log_id );
				self::$is_backup_connection = false;

				if ( $is_backup_sent ) {
					$alert_type = 'failed_primary_email';
					EmailSendingDebug::clear( $connection->get_id() );
				} else {
					$alert_type   = 'failed_backup_email';
					$backup_err   = $backup_conn ? ( EmailSendingDebug::get_all()[ $backup_conn->get_id() ]['message'] ?? '' ) : '';
					$alert_error  = sprintf( "Primary: %s\nBackup: %s", $primary_error, $backup_err );
				}
			}

			if ( ! $is_test ) {
				do_action(
					'core_smtp_trigger_failed_email_alert',
					$alert_type,
					[
						'subject'       => $this->Subject,
						'to'            => array_column( $this->getToAddresses(), 0 ),
						'error_message' => $alert_error,
						'mailer'        => $mailer_slug,
						'connection'    => $connection->get_title(),
						'log_id'        => $primary_log_id,
					]
				);
			}
		}

		$connections->reset_mail_connection();

		if ( $exception && ! $is_backup_sent ) {
			throw $exception;
		}

		return $is_sent || $is_backup_sent;
	}

	/**
	 * Send via standard PHPMailer SMTP or PHP mail() transport.
	 *
	 * @param ConnectionInterface $connection Active connection.
	 *
	 * @return bool
	 * @throws \PHPMailer\PHPMailer\Exception On transport failure.
	 */
	private function smtp_send( ConnectionInterface $connection ): bool {
		$this->failed_recipients = [];
		$this->action_function   = [ $this, 'track_phpmailer_callback' ];

		do_action( 'core_smtp_mailcatcher_smtp_pre_send_before', $this, $connection );

		if ( ! $this->preSend() ) {
			return false;
		}

		do_action( 'core_smtp_mailcatcher_smtp_send_before', $this, $connection );

		$sent = $this->postSend();

		if ( ! empty( $this->failed_recipients ) ) {
			$sent = false;
			$this->setError(
				sprintf(
					/* translators: %s: Failed recipients list. */
					__( 'Failed to send to recipient(s): %s', 'core-smtp' ),
					implode( ', ', $this->failed_recipients )
				)
			);
		}

		if ( $sent ) {
			do_action( 'core_smtp_mailcatcher_smtp_send_after', $this, $connection );
		}

		return $sent;
	}

	/**
	 * Send via REST/HTTP API mailer implementation.
	 *
	 * @param ConnectionInterface $connection Active connection.
	 *
	 * @return bool
	 * @throws \PHPMailer\PHPMailer\Exception On mailer failure.
	 */
	private function api_send( ConnectionInterface $connection ): bool {
		$this->Mailer = 'mail';

		do_action( 'core_smtp_mailcatcher_pre_send_before', $this, $connection );

		if ( ! $this->preSend() ) {
			return false;
		}

		$mailer = $connection->get_mailer( $this );
		if ( ! $mailer ) {
			$this->setError( __( 'Selected mailer implementation could not be loaded.', 'core-smtp' ) );
			return false;
		}

		do_action( 'core_smtp_mailcatcher_send_before', $mailer, $this, $connection );

		$sent = $mailer->send();

		if ( $sent ) {
			do_action( 'core_smtp_mailcatcher_send_after', $mailer, $this, $connection );
		} else {
			$err = $mailer->get_last_error();
			if ( '' !== $err ) {
				$this->setError( $err );
			}
		}

		return $sent;
	}

	/**
	 * PHPMailer action_function callback tracking recipient-level SMTP errors.
	 *
	 * @param bool   $is_sent Whether delivery succeeded for recipient.
	 * @param array  $to      To address.
	 * @param array  $cc      CC address.
	 * @param array  $bcc     BCC address.
	 * @param string $subject Subject.
	 * @param string $body    Body.
	 * @param string $from    From.
	 */
	public function track_phpmailer_callback( $is_sent, $to, $cc, $bcc, $subject, $body, $from ): void {
		if ( ! $is_sent && is_array( $to ) ) {
			foreach ( $to as $recipient ) {
				if ( is_string( $recipient ) && '' !== $recipient ) {
					$this->failed_recipients[] = $recipient;
				}
			}
		}
	}
}
