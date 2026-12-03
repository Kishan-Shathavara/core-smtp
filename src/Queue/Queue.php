<?php
/**
 * Async Email Queue engine.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Queue;

use CoreSMTP\Connections\ConnectionInterface;
use CoreSMTP\MailCatcherInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueues outgoing emails and processes batches asynchronously via WP-Cron.
 */
class Queue {

	/**
	 * Cron hooks.
	 */
	const PROCESS_HOOK = 'core_smtp_queue_process';
	const SEND_HOOK    = 'core_smtp_queue_send_email';
	const CLEANUP_HOOK = 'core_smtp_queue_cleanup';
	const MAX_RETRIES  = 3;

	/**
	 * Exponential backoff delays in seconds for transient delivery errors (`2m`, `10m`, `30m`).
	 *
	 * @var array<int, int>
	 */
	const RETRY_BACKOFF_SECONDS = [
		1 => 120,
		2 => 600,
		3 => 1800,
	];

	/**
	 * Guard flag ensuring `send_email()` only executes inside queue worker context.
	 */
	private bool $is_processing_email = false;

	/**
	 * Full queue table name.
	 *
	 * @return string
	 */
	public static function get_table_name(): string {
		global $wpdb;
		return ( isset( $wpdb ) ? $wpdb->prefix : 'wp_' ) . 'core_smtp_queue';
	}

	/**
	 * Whether queueing is enabled.
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return (bool) apply_filters( 'core_smtp_queue_is_enabled', false );
	}

	/**
	 * Register cron schedules and handlers.
	 */
	public function hooks(): void {
		add_filter( 'cron_schedules', [ $this, 'register_minute_schedule' ] );
		add_action( self::PROCESS_HOOK, [ $this, 'process' ] );
		add_action( self::SEND_HOOK, [ $this, 'send_email' ] );
		add_action( self::CLEANUP_HOOK, [ $this, 'cleanup' ] );

		if ( $this->is_enabled() ) {
			if ( ! wp_next_scheduled( self::PROCESS_HOOK ) ) {
				wp_schedule_event( time() + MINUTE_IN_SECONDS, 'core_smtp_every_minute', self::PROCESS_HOOK );
			}
		} elseif ( wp_next_scheduled( self::PROCESS_HOOK ) ) {
			wp_clear_scheduled_hook( self::PROCESS_HOOK );
		}

		if ( ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', self::CLEANUP_HOOK );
		}
	}

	/**
	 * Add 60-second cron interval.
	 *
	 * @param array<string, array<string, mixed>> $schedules Existing schedules.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function register_minute_schedule( array $schedules ): array {
		if ( ! isset( $schedules['core_smtp_every_minute'] ) ) {
			$schedules['core_smtp_every_minute'] = [
				'interval' => MINUTE_IN_SECONDS,
				'display'  => __( 'Every Minute (Core SMTP)', 'core-smtp' ),
			];
		}
		return $schedules;
	}

	/**
	 * Enqueue an intercepted email into `{prefix}core_smtp_queue`.
	 *
	 * @param MailCatcherInterface $mailcatcher MailCatcher instance.
	 * @param ConnectionInterface  $connection  Selected connection.
	 *
	 * @return bool
	 */
	public function enqueue_email( MailCatcherInterface $mailcatcher, ConnectionInterface $connection ): bool {
		$core      = core_smtp();
		$processor = $core->get_processor();
		$initiator = $core->get_wp_mail_initiator();
		$wp_args   = $processor->get_filtered_wp_mail_args();

		$attachments_helper = new Attachments();
		$stored_attachments = [];
		if ( $mailcatcher instanceof \PHPMailer\PHPMailer\PHPMailer ) {
			foreach ( $mailcatcher->getAttachments() as $att ) {
				$stored = $attachments_helper->store_file( $att );
				if ( $stored ) {
					$stored_attachments[] = $stored;
				}
			}
		}

		$email                = new Email();
		$email->status        = Email::STATUS_QUEUED;
		$email->date_enqueued = gmdate( 'Y-m-d H:i:s' );
		$email->data          = [
			'initiator_state'    => $initiator->get_state(),
			'wp_mail_args'       => $wp_args,
			'stored_attachments' => $stored_attachments,
			'connection_id'      => $connection->get_id(),
			'connection_data'    => [
				'from_email' => $mailcatcher instanceof \PHPMailer\PHPMailer\PHPMailer ? $mailcatcher->From : '',
				'from_name'  => $mailcatcher instanceof \PHPMailer\PHPMailer\PHPMailer ? $mailcatcher->FromName : '',
			],
			'mailer_state'       => $mailcatcher->get_state_properties(),
		];

		$id = $email->save();
		if ( $id > 0 && ! wp_next_scheduled( self::SEND_HOOK, [ $id ] ) ) {
			// Also trigger near-immediate single event so non-rate-limited optimized sends deliver right away.
			wp_schedule_single_event( time(), self::SEND_HOOK, [ $id ] );
		}

		return $id > 0;
	}

	/**
	 * Process queued emails up to the permitted batch size (respecting RateLimiting).
	 *
	 * @return int Number of emails dispatched.
	 */
	public function process(): int {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! $this->is_enabled() ) {
			return 0;
		}

		$limit = apply_filters( 'core_smtp_queue_process_count', 50 );
		if ( null === $limit || (int) $limit <= 0 ) {
			return 0;
		}

		$table   = self::get_table_name();
		$now_utc = gmdate( 'Y-m-d H:i:s' );
		$rows    = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE status = %d AND (next_retry_at IS NULL OR next_retry_at <= %s) ORDER BY date_enqueued ASC LIMIT %d", // phpcs:ignore WordPress.DB
				Email::STATUS_QUEUED,
				$now_utc,
				(int) $limit
			),
			ARRAY_A
		);

		if ( empty( $rows ) ) {
			return 0;
		}

		$dispatched = 0;
		$now_utc    = gmdate( 'Y-m-d H:i:s' );
		foreach ( $rows as $row ) {
			$email_id = (int) $row['id'];
			$wpdb->update( // phpcs:ignore WordPress.DB
				$table,
				[
					'status'         => Email::STATUS_PROCESSING,
					'date_processed' => $now_utc,
				],
				[ 'id' => $email_id ],
				[ '%d', '%s' ],
				[ '%d' ]
			);
			$this->send_email( $email_id );
			$dispatched++;
		}

		return $dispatched;
	}

	/**
	 * Replay and send a specific queued email ID.
	 *
	 * @param int $email_id Queued email row ID.
	 *
	 * @return bool
	 */
	public function send_email( int $email_id ): bool {
		global $wpdb;
		if ( ! isset( $wpdb ) || $email_id <= 0 ) {
			return false;
		}

		$table = self::get_table_name();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $email_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		if ( ! $row ) {
			return false;
		}

		$email = Email::from_row( $row );
		if ( Email::STATUS_PROCESSED === $email->status || empty( $email->data ) ) {
			return false;
		}

		$data                = $email->data;
		$wp_args             = $data['wp_mail_args'] ?? [];
		$stored_attachments  = $data['stored_attachments'] ?? [];
		$connection_id       = (string) ( $data['connection_id'] ?? 'primary' );
		$mailer_state        = $data['mailer_state'] ?? [];
		$initiator_state     = $data['initiator_state'] ?? [];
		$connections_manager = core_smtp()->get_connections_manager();
		$connection          = $connections_manager->get_connection( $connection_id, true );

		$this->is_processing_email = true;

		// Prevent infinite re-enqueue loop during replay.
		$enqueue_blocker = static fn() => false;
		add_filter( 'core_smtp_mailcatcher_send_enqueue_email', $enqueue_blocker, PHP_INT_MAX );

		$initiator_filter = static fn() => $initiator_state;
		if ( ! empty( $initiator_state ) ) {
			add_filter( 'core_smtp_wp_mail_initiator_set_initiator', $initiator_filter, PHP_INT_MAX );
		}

		$phpmailer_replay = static function ( $phpmailer ) use ( $mailer_state, $stored_attachments ): void {
			if ( $phpmailer instanceof \CoreSMTP\MailCatcher && ! empty( $mailer_state ) ) {
				$phpmailer->apply_state_properties( $mailer_state );
			}
			foreach ( $stored_attachments as $att ) {
				if ( ! empty( $att['stored_path'] ) && is_readable( $att['stored_path'] ) ) {
					try {
						$phpmailer->addAttachment(
							$att['stored_path'],
							(string) ( $att['name'] ?? '' ),
							(string) ( $att['encoding'] ?? 'base64' ),
							(string) ( $att['type'] ?? '' ),
							(string) ( $att['disposition'] ?? 'attachment' )
						);
					} catch ( \Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
					}
				}
			}
		};
		add_action( 'phpmailer_init', $phpmailer_replay, PHP_INT_MAX - 1 );

		$last_error  = '';
		$fail_logger = static function ( $wp_error ) use ( &$last_error ): void {
			if ( is_wp_error( $wp_error ) ) {
				$last_error = $wp_error->get_error_message();
			}
		};
		add_action( 'wp_mail_failed', $fail_logger, PHP_INT_MAX );

		if ( $connection ) {
			$connections_manager->set_mail_connection( $connection );
		}

		$sent = wp_mail(
			$wp_args['to'] ?? '',
			$wp_args['subject'] ?? '',
			$wp_args['message'] ?? '',
			$wp_args['headers'] ?? [],
			[] // Re-attached from safe staged copies in phpmailer_replay.
		);

		remove_action( 'wp_mail_failed', $fail_logger, PHP_INT_MAX );
		remove_filter( 'core_smtp_mailcatcher_send_enqueue_email', $enqueue_blocker, PHP_INT_MAX );
		remove_filter( 'core_smtp_wp_mail_initiator_set_initiator', $initiator_filter, PHP_INT_MAX );
		remove_action( 'phpmailer_init', $phpmailer_replay, PHP_INT_MAX - 1 );
		$this->is_processing_email = false;

		if ( ! $sent && self::is_transient_error( $last_error ) && $email->attempts < self::MAX_RETRIES ) {
			$email->attempts++;
			$delay                = (int) ( self::RETRY_BACKOFF_SECONDS[ $email->attempts ] ?? 1800 );
			$email->status        = Email::STATUS_QUEUED;
			$email->last_error    = substr( $last_error, 0, 500 );
			$email->next_retry_at = gmdate( 'Y-m-d H:i:s', time() + $delay );
			$email->save();

			if ( ! wp_next_scheduled( self::SEND_HOOK, [ $email_id ] ) ) {
				wp_schedule_single_event( time() + $delay, self::SEND_HOOK, [ $email_id ] );
			}
			return false;
		}

		$email->status         = Email::STATUS_PROCESSED;
		$email->next_retry_at  = null;
		$email->last_error     = $sent ? null : ( '' !== $last_error ? substr( $last_error, 0, 500 ) : $email->last_error );
		$email->date_processed = $email->date_processed ?: gmdate( 'Y-m-d H:i:s' );
		$email->anonymize();
		$email->save();

		if ( ! empty( $stored_attachments ) ) {
			( new Attachments() )->delete_email_attachments( $stored_attachments );
		}

		return (bool) $sent;
	}

	/**
	 * Determine whether a delivery error looks transient (`4xx`, HTTP `5xx`, timeouts, rate limits)
	 * and warrants exponential backoff retry instead of immediate abandonment.
	 *
	 * @param string $error Error string from PHPMailer or HTTP transport.
	 *
	 * @return bool
	 */
	public static function is_transient_error( string $error ): bool {
		if ( '' === trim( $error ) ) {
			return false;
		}
		return (bool) preg_match( '/\b(421|429|450|451|452|500|502|503|504)\b|timed?\s*out|rate\s*limit|too many|temporar|try again|connection reset|could not connect/i', $error );
	}

	/**
	 * Return pending queued items formatted for the interactive Queue Monitor table.
	 *
	 * @param int $limit Max rows.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_queued_items( int $limit = 50 ): array {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return [];
		}

		$table = self::get_table_name();
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, data, status, attempts, last_error, next_retry_at, date_enqueued FROM {$table} WHERE status = %d ORDER BY date_enqueued ASC LIMIT %d", // phpcs:ignore WordPress.DB
				Email::STATUS_QUEUED,
				max( 1, min( 200, $limit ) )
			),
			ARRAY_A
		) ?: [];

		$out = [];
		foreach ( $rows as $row ) {
			$decoded = json_decode( (string) ( $row['data'] ?? '' ), true ) ?: [];
			$wp_args = $decoded['wp_mail_args'] ?? [];
			$raw_to  = $wp_args['to'] ?? [];
			$to_list = is_array( $raw_to ) ? $raw_to : array_filter( array_map( 'trim', explode( ',', (string) $raw_to ) ) );
			$out[]   = [
				'id'            => (int) ( $row['id'] ?? 0 ),
				'subject'       => (string) ( $wp_args['subject'] ?? __( '(no subject)', 'core-smtp' ) ),
				'recipients'    => array_values( array_map( 'strval', $to_list ) ),
				'initiator'     => (string) ( $decoded['initiator_state']['name'] ?? 'WordPress' ),
				'connection_id' => (string) ( $decoded['connection_id'] ?? 'primary' ),
				'attempts'      => (int) ( $row['attempts'] ?? 0 ),
				'last_error'    => (string) ( $row['last_error'] ?? '' ),
				'next_retry_at' => $row['next_retry_at'] ? (string) $row['next_retry_at'] : null,
				'date_enqueued' => (string) ( $row['date_enqueued'] ?? '' ),
			];
		}

		return $out;
	}

	/**
	 * Cancel and delete a specific queued email row (along with staged attachments and cron hook).
	 *
	 * @param int $email_id Queued email row ID.
	 *
	 * @return bool
	 */
	public function delete_queued_item( int $email_id ): bool {
		global $wpdb;
		if ( ! isset( $wpdb ) || $email_id <= 0 ) {
			return false;
		}

		$table = self::get_table_name();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $email_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		if ( ! $row ) {
			return false;
		}

		$email = Email::from_row( $row );
		if ( ! empty( $email->data['stored_attachments'] ) ) {
			( new Attachments() )->delete_email_attachments( $email->data['stored_attachments'] );
		}
		wp_clear_scheduled_hook( self::SEND_HOOK, [ $email_id ] );

		return (bool) $wpdb->delete( $table, [ 'id' => $email_id ], [ '%d' ] ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Count emails processed (processing or processed) since a given UTC datetime.
	 *
	 * @param string $since_utc Y-m-d H:i:s UTC timestamp.
	 *
	 * @return int
	 */
	public function count_processed_emails( string $since_utc ): int {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return 0;
		}
		$table = self::get_table_name();
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE status IN (%d, %d) AND date_processed >= %s", // phpcs:ignore WordPress.DB
				Email::STATUS_PROCESSING,
				Email::STATUS_PROCESSED,
				$since_utc
			)
		);
	}

	/**
	 * Count emails currently awaiting dispatch (`STATUS_QUEUED`).
	 *
	 * @return int
	 */
	public function count_queued_emails(): int {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return 0;
		}
		$table = self::get_table_name();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status = %d", Email::STATUS_QUEUED ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Cleanup old processed queue rows and orphaned attachments.
	 */
	public function cleanup(): void {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return;
		}

		$before = apply_filters( 'core_smtp_queue_cleanup_before_datetime', gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) );
		$table  = self::get_table_name();

		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE status = %d AND date_processed < %s", // phpcs:ignore WordPress.DB
				Email::STATUS_PROCESSED,
				$before
			)
		);

		( new Attachments() )->delete_attachments( MONTH_IN_SECONDS );
	}
}
