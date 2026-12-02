<?php
/**
 * Backup connection fallback handler.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Connections;

use CoreSMTP\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Captures unfiltered wp_mail() arguments and retries failed deliveries via configured Backup Connection.
 */
class BackupConnections {

	/**
	 * Unfiltered wp_mail() args from initial call.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $current_wp_mail_args = null;

	/**
	 * Connections manager reference.
	 */
	private ConnectionsManager $connections_manager;

	/**
	 * Processor reference.
	 */
	private \CoreSMTP\Processor $processor;

	/**
	 * Constructor.
	 *
	 * @param ConnectionsManager  $connections_manager Manager instance.
	 * @param \CoreSMTP\Processor $processor           Processor instance.
	 */
	public function __construct( ConnectionsManager $connections_manager, \CoreSMTP\Processor $processor ) {
		$this->connections_manager = $connections_manager;
		$this->processor           = $processor;
	}

	/**
	 * Register hooks.
	 */
	public function hooks(): void {
		add_action( 'core_smtp_processor_capture_wp_mail_call', [ $this, 'capture_wp_mail_call' ], 20 );
	}

	/**
	 * Capture original wp_mail() arguments and resolve configured backup connection.
	 */
	public function capture_wp_mail_call(): void {
		if ( \CoreSMTP\MailCatcher::is_backup_attempt() ) {
			return;
		}

		$this->current_wp_mail_args = $this->processor->get_original_wp_mail_args();
		$backup_id                  = (string) Options::init()->get( 'backup_connection', 'connection_id', '' );

		if ( '' !== $backup_id ) {
			$backup_conn = $this->connections_manager->get_connection( $backup_id, false );
			$this->connections_manager->set_mail_backup_connection( $backup_conn );
		} else {
			$this->connections_manager->set_mail_backup_connection( null );
		}
	}

	/**
	 * Whether a backup retry is ready for the current email.
	 *
	 * @return bool
	 */
	public function is_ready(): bool {
		return ! empty( $this->current_wp_mail_args )
			&& null !== $this->connections_manager->get_mail_backup_connection();
	}

	/**
	 * Retry sending the captured email using the configured backup connection.
	 *
	 * @param int $primary_log_id Primary email log ID for parent_id linking.
	 *
	 * @return bool Whether backup send succeeded.
	 */
	public function send_email( int $primary_log_id = 0 ): bool {
		$backup_connection = $this->connections_manager->get_mail_backup_connection();
		$args              = $this->current_wp_mail_args;

		if ( ! $backup_connection || empty( $args ) ) {
			return false;
		}

		$this->connections_manager->reset_mail_connection();
		$this->connections_manager->set_mail_connection( $backup_connection );

		do_action( 'core_smtp_backup_connections_send_email_before', $primary_log_id, $backup_connection );

		$sent = wp_mail(
			$args['to'] ?? '',
			$args['subject'] ?? '',
			$args['message'] ?? '',
			$args['headers'] ?? [],
			$args['attachments'] ?? []
		);

		do_action( 'core_smtp_backup_connections_send_email_after', $sent, $primary_log_id, $backup_connection );

		$this->connections_manager->reset_mail_connection();
		$this->current_wp_mail_args = null;

		return (bool) $sent;
	}
}
