<?php
/**
 * Email Logging service (capture, query, resend, cleanup, and CSP-sandboxed preview).
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Logs;

use CoreSMTP\Connections\ConnectionInterface;
use CoreSMTP\Logs\Attachments\Attachments;
use CoreSMTP\Logs\DeliveryVerification\DeliveryVerification;
use CoreSMTP\Logs\Tracking\Tracking;
use CoreSMTP\Options;
use CoreSMTP\Providers\MailerInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Captures outgoing emails, links backup attempts, supports resend, and enforces retention cleanup.
 */
class Logs {

	const CLEANUP_HOOK = 'core_smtp_email_log_cleanup';

	/**
	 * Currently in-flight email log ID.
	 */
	private int $current_email_id = 0;

	/**
	 * Primary email log ID for backup retry linking.
	 */
	private int $current_parent_id = 0;

	/**
	 * Tracks whether the current `wp_mail()` call was already handled by MailCatcher.
	 */
	private bool $handled_by_mailcatcher = false;

	/**
	 * Fallback log ID already written for the current external `wp_mail()` call (prevents duplicates).
	 */
	private int $fallback_logged_id = 0;

	/**
	 * Latest `wp_mail()` arguments captured as context for fallback external logging.
	 *
	 * @var array<string, mixed>
	 */
	private array $last_wp_mail_args = [];

	public static function get_table_name(): string {
		global $wpdb;
		return ( isset( $wpdb ) ? $wpdb->prefix : 'wp_' ) . 'core_smtp_logs';
	}

	public static function is_enabled(): bool {
		return (bool) Options::init()->get( 'logs', 'enabled', true );
	}

	/**
	 * Register capture, cleanup, and query hooks.
	 */
	public function hooks(): void {
		add_action( self::CLEANUP_HOOK, [ self::class, 'cleanup' ] );

		$retention = (int) Options::init()->get( 'logs', 'log_retention_period', 0 );
		if ( $retention > 0 && ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			wp_schedule_event( strtotime( 'tomorrow midnight' ), 'daily', self::CLEANUP_HOOK );
		} elseif ( $retention <= 0 && wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			wp_clear_scheduled_hook( self::CLEANUP_HOOK );
		}

		if ( ! self::is_enabled() ) {
			return;
		}

		// SMTP / PHP mail path.
		add_action( 'core_smtp_mailcatcher_smtp_pre_send_before', [ $this, 'on_pre_send_before' ], 10, 2 );
		add_action( 'core_smtp_mailcatcher_smtp_send_before', [ $this, 'on_smtp_send_before' ], 10, 2 );
		add_action( 'core_smtp_mailcatcher_smtp_send_after', [ $this, 'on_smtp_send_after' ], 10, 2 );

		// API mailer path.
		add_action( 'core_smtp_mailcatcher_pre_send_before', [ $this, 'on_pre_send_before' ], 10, 2 );
		add_action( 'core_smtp_mailcatcher_send_after', [ $this, 'on_api_send_after' ], 10, 3 );

		// Failure & blocked paths.
		add_action( 'core_smtp_mailcatcher_send_failed', [ $this, 'on_send_failed' ], 10, 3 );
		add_action( 'core_smtp_mailcatcher_send_blocked', [ $this, 'on_send_blocked' ], 10, 2 );

		// Backup parent_id linking.
		add_action( 'core_smtp_backup_connections_send_email_before', [ $this, 'on_backup_before' ], 10, 1 );
		add_action( 'core_smtp_backup_connections_send_email_after', [ $this, 'on_backup_after' ] );

		// Queued sends are logged when Queue replays them; avoid premature fallback logs during enqueue.
		add_action( 'core_smtp_mailcatcher_send_enqueued', [ $this, 'on_send_enqueued' ], 10, 2 );

		// Fallback WordPress hooks: capture wp_mail() sends even if another plugin overrides $phpmailer or short-circuits pre_wp_mail.
		add_filter( 'wp_mail', [ $this, 'on_wp_mail_reset' ], -PHP_INT_MAX );
		add_filter( 'pre_wp_mail', [ $this, 'on_pre_wp_mail' ], PHP_INT_MAX, 2 );
		add_action( 'wp_mail_succeeded', [ $this, 'on_wp_mail_succeeded' ], PHP_INT_MAX );
		add_action( 'wp_mail_failed', [ $this, 'on_wp_mail_failed' ], PHP_INT_MAX );

		// Expose last log ID to MailCatcher.
		add_filter( 'core_smtp_mailcatcher_last_log_id', fn() => $this->current_email_id );
	}

	/**
	 * Create initial email log record before `preSend()` so tracking injection has an ID.
	 *
	 * @param \PHPMailer\PHPMailer\PHPMailer $mailcatcher MailCatcher.
	 * @param ConnectionInterface            $connection  Active connection.
	 */
	public function on_pre_send_before( $mailcatcher, ConnectionInterface $connection ): void {
		$this->handled_by_mailcatcher = true;
		$this->current_email_id       = $this->persist_from_phpmailer( $mailcatcher, $connection, Email::STATUS_UNSENT );
	}

	/**
	 * Refresh log headers/body and store attachments right before SMTP `postSend()`.
	 *
	 * @param \PHPMailer\PHPMailer\PHPMailer $mailcatcher MailCatcher.
	 * @param ConnectionInterface            $connection  Active connection.
	 */
	public function on_smtp_send_before( $mailcatcher, ConnectionInterface $connection ): void {
		$this->handled_by_mailcatcher = true;
		$this->current_email_id       = $this->persist_from_phpmailer( $mailcatcher, $connection, Email::STATUS_UNSENT, $this->current_email_id );
		if ( $this->current_email_id > 0 && Options::init()->get( 'logs', 'save_attachments', true ) ) {
			( new Attachments() )->save_for_email( $this->current_email_id, $mailcatcher->getAttachments() );
		}
	}

	/**
	 * Mark SMTP email as Sent.
	 *
	 * @param \PHPMailer\PHPMailer\PHPMailer $mailcatcher MailCatcher.
	 * @param ConnectionInterface            $connection  Active connection.
	 */
	public function on_smtp_send_after( $mailcatcher, ConnectionInterface $connection ): void {
		$this->handled_by_mailcatcher = true;
		$email                        = $this->current_email_id > 0 ? self::get_email( $this->current_email_id ) : null;
		if ( $email ) {
			$email->status     = Email::STATUS_SENT;
			$email->message_id = trim( (string) $mailcatcher->getLastMessageID(), '<>' );
			$email->save();
		}
		$this->current_email_id = 0;
	}

	/**
	 * Mark API mailer email as Sent or Awaiting Confirmation and store attachments.
	 *
	 * @param MailerInterface                $mailer      Mailer instance.
	 * @param \PHPMailer\PHPMailer\PHPMailer $mailcatcher MailCatcher.
	 * @param ConnectionInterface            $connection  Active connection.
	 */
	public function on_api_send_after( MailerInterface $mailer, $mailcatcher, ConnectionInterface $connection ): void {
		$this->handled_by_mailcatcher = true;
		$this->current_email_id       = $this->persist_from_phpmailer( $mailcatcher, $connection, Email::STATUS_SENT, $this->current_email_id );
		$email                        = $this->current_email_id > 0 ? self::get_email( $this->current_email_id ) : null;

		if ( $email ) {
			$msg_id = $mailer->get_message_id();
			if ( '' !== $msg_id ) {
				$email->message_id = $msg_id;
			}
			if ( $mailer->should_verify_sent_status() && DeliveryVerification::supports_mailer( $email->mailer ) ) {
				$email->status = Email::STATUS_WAITING;
				DeliveryVerification::schedule( $email->id, 1 );
			} else {
				$email->status = Email::STATUS_SENT;
			}
			$email->save();

			if ( Options::init()->get( 'logs', 'save_attachments', true ) ) {
				( new Attachments() )->save_for_email( $email->id, $mailcatcher->getAttachments() );
			}
		}
		$this->current_email_id = 0;
	}

	/**
	 * Record send failure on current log entry.
	 *
	 * @param string                         $error       Error message.
	 * @param \PHPMailer\PHPMailer\PHPMailer $mailcatcher MailCatcher.
	 * @param ConnectionInterface            $connection  Connection.
	 */
	public function on_send_failed( string $error, $mailcatcher, ConnectionInterface $connection ): void {
		$this->handled_by_mailcatcher = true;
		$email                        = $this->current_email_id > 0 ? self::get_email( $this->current_email_id ) : null;
		if ( ! $email ) {
			$this->current_email_id = $this->persist_from_phpmailer( $mailcatcher, $connection, Email::STATUS_UNSENT );
			$email                  = $this->current_email_id > 0 ? self::get_email( $this->current_email_id ) : null;
		}
		if ( $email ) {
			$email->status     = Email::STATUS_UNSENT;
			$email->error_text = $error;
			$email->save();
		}
		$this->current_email_id = 0;
	}

	/**
	 * Record blocked email when `log_blocked_emails` is enabled.
	 *
	 * @param \PHPMailer\PHPMailer\PHPMailer $mailcatcher MailCatcher.
	 * @param ConnectionInterface            $connection  Connection.
	 */
	public function on_send_blocked( $mailcatcher, ConnectionInterface $connection ): void {
		$this->handled_by_mailcatcher = true;
		$this->current_email_id       = 0;
		if ( ! Options::init()->get( 'logs', 'log_blocked_emails', true ) ) {
			return;
		}
		$log_id = $this->persist_from_phpmailer( $mailcatcher, $connection, Email::STATUS_BLOCKED );
		$reason = trim( (string) ( $mailcatcher->ErrorInfo ?? '' ) );
		if ( $log_id > 0 && '' !== $reason ) {
			$email = self::get_email( $log_id );
			if ( $email ) {
				$email->error_text = $reason;
				$email->save();
			}
		}
	}

	/**
	 * Mark enqueued send as handled by Core SMTP so `wp_mail_succeeded` does not log prematurely.
	 *
	 * @param mixed               $mailcatcher MailCatcher instance.
	 * @param ConnectionInterface $connection  Connection.
	 */
	public function on_send_enqueued( $mailcatcher, ConnectionInterface $connection ): void {
		$this->handled_by_mailcatcher = true;
	}

	/**
	 * Reset per-call MailCatcher guard and cache raw `wp_mail()` arguments.
	 *
	 * @param array<string, mixed> $args `wp_mail` args.
	 *
	 * @return array<string, mixed>
	 */
	public function on_wp_mail_reset( array $args ): array {
		$this->handled_by_mailcatcher = false;
		$this->fallback_logged_id     = 0;
		$this->last_wp_mail_args      = $args;
		return $args;
	}

	/**
	 * Capture `wp_mail()` calls short-circuited by third-party plugins via `pre_wp_mail`.
	 *
	 * @param mixed                $pre  Pre-filtered return value (`null` to continue, `bool` if short-circuited).
	 * @param array<string, mixed> $atts Normalized `wp_mail()` attributes.
	 *
	 * @return mixed
	 */
	public function on_pre_wp_mail( $pre, array $atts ) {
		if ( null === $pre || $this->handled_by_mailcatcher || $this->fallback_logged_id > 0 ) {
			return $pre;
		}
		if ( false === $pre ) {
			$this->fallback_logged_id = $this->persist_from_wp_mail_data(
				$atts,
				Email::STATUS_UNSENT,
				__( 'Email blocked or failed inside pre_wp_mail filter.', 'core-smtp' )
			);
		} else {
			$this->fallback_logged_id = $this->persist_from_wp_mail_data( $atts, Email::STATUS_SENT );
		}
		return $pre;
	}

	/**
	 * Fallback logger for `wp_mail_succeeded` when an external mailer bypassed `MailCatcher`.
	 *
	 * @param array<string, mixed> $mail_data WordPress mail data array.
	 */
	public function on_wp_mail_succeeded( array $mail_data ): void {
		if ( $this->handled_by_mailcatcher ) {
			$this->handled_by_mailcatcher = false;
			return;
		}
		if ( $this->fallback_logged_id > 0 ) {
			return;
		}
		$this->fallback_logged_id = $this->persist_from_wp_mail_data( $mail_data, Email::STATUS_SENT );
	}

	/**
	 * Fallback logger for `wp_mail_failed` when an external mailer bypassed `MailCatcher`.
	 *
	 * @param \WP_Error $error WordPress mail failure object.
	 */
	public function on_wp_mail_failed( \WP_Error $error ): void {
		if ( $this->handled_by_mailcatcher ) {
			$this->handled_by_mailcatcher = false;
			return;
		}
		if ( $this->fallback_logged_id > 0 ) {
			$existing = self::get_email( $this->fallback_logged_id );
			if ( $existing ) {
				$existing->status     = Email::STATUS_UNSENT;
				$existing->error_text = $error->get_error_message();
				$existing->save();
			}
			return;
		}
		$mail_data                = method_exists( $error, 'get_error_data' ) ? $error->get_error_data() : [];
		$this->fallback_logged_id = $this->persist_from_wp_mail_data(
			is_array( $mail_data ) ? $mail_data : [],
			Email::STATUS_UNSENT,
			$error->get_error_message()
		);
	}

	/**
	 * Save an external `wp_mail()` call that did not flow through `MailCatcher`.
	 *
	 * @param array<string, mixed> $mail_data  Mail data from `wp_mail_succeeded`/`wp_mail_failed`.
	 * @param int                  $status     Log status constant.
	 * @param string               $error_text Optional failure text.
	 *
	 * @return int Log ID.
	 */
	public function persist_from_wp_mail_data( array $mail_data, int $status, string $error_text = '' ): int {
		if ( ! self::is_enabled() ) {
			return 0;
		}
		$merged = array_merge( $this->last_wp_mail_args, $mail_data );
		$parsed = new \CoreSMTP\WPMailArgs( $merged );
		$email  = new Email();

		$initiator             = core_smtp()->get_wp_mail_initiator();
		$email->subject        = $parsed->get_subject();
		$email->status         = $status;
		$email->mailer         = 'wp-mail-external';
		$email->connection_id  = 'external';
		$email->attachments    = count( $parsed->get_attachments() );
		$email->error_text     = $error_text;
		$email->initiator_name = $initiator->get_name();
		$email->initiator_file = '' !== $initiator->get_file() ? $initiator->get_file() . ':' . $initiator->get_line() : '';

		$extract_addrs = static function ( string $header_val ): array {
			if ( '' === trim( $header_val ) ) {
				return [];
			}
			return preg_match_all( '/[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}/i', $header_val, $m )
				? array_values( array_unique( array_map( 'strtolower', $m[0] ) ) )
				: [];
		};

		$from_parts    = $parsed->get_from();
		$to_addrs      = [];
		foreach ( $parsed->get_to() as $raw_to ) {
			$matched  = $extract_addrs( $raw_to );
			$to_addrs = array_merge( $to_addrs, ! empty( $matched ) ? $matched : [ trim( $raw_to ) ] );
		}
		$email->people = [
			'from' => $from_parts['email'] ?: \CoreSMTP\Helpers\WP::get_default_email(),
			'to'   => array_values( array_unique( array_filter( $to_addrs ) ) ),
			'cc'   => $extract_addrs( $parsed->get_header( 'cc' ) ),
			'bcc'  => $extract_addrs( $parsed->get_header( 'bcc' ) ),
		];

		$header_lines = [];
		foreach ( $parsed->get_headers() as $h_name => $h_val ) {
			$header_lines[] = $h_name . ': ' . $h_val;
		}
		$email->headers = $header_lines;

		$message = $parsed->get_message();
		if ( Options::init()->get( 'logs', 'log_email_content', true ) && '' !== $message ) {
			$ctype = strtolower( $parsed->get_header( 'content-type' ) );
			if ( false !== strpos( $ctype, 'text/html' ) || preg_match( '/<[a-z][\s\S]*>/i', $message ) ) {
				$email->content_html  = $message;
				$email->content_plain = trim( wp_strip_all_tags( $message ) );
			} else {
				$email->content_plain = $message;
			}
		}

		$this->last_wp_mail_args = [];
		return $email->save();
	}

	public function on_backup_before( int $primary_log_id ): void {
		$this->current_parent_id = $primary_log_id;
	}

	public function on_backup_after(): void {
		$this->current_parent_id = 0;
	}

	/**
	 * Persist or update an Email log row from PHPMailer properties.
	 *
	 * @param \PHPMailer\PHPMailer\PHPMailer $mailcatcher PHPMailer instance.
	 * @param ConnectionInterface            $connection  Connection.
	 * @param int                            $status      Email status.
	 * @param int                            $existing_id Existing ID to update.
	 *
	 * @return int Log ID.
	 */
	private function persist_from_phpmailer( $mailcatcher, ConnectionInterface $connection, int $status, int $existing_id = 0 ): int {
		$email        = $existing_id > 0 ? ( self::get_email( $existing_id ) ?? new Email() ) : new Email();
		$log_content  = (bool) Options::init()->get( 'logs', 'log_email_content', true );
		$initiator    = core_smtp()->get_wp_mail_initiator();

		$email->subject       = (string) $mailcatcher->Subject;
		$email->status        = $status;
		$email->mailer        = $connection->get_mailer_slug();
		$email->connection_id = $connection->get_id();
		$email->attachments   = count( $mailcatcher->getAttachments() );
		$email->parent_id     = $email->parent_id ?: $this->current_parent_id;
		$email->initiator_name = $initiator->get_name();
		$email->initiator_file = '' !== $initiator->get_file() ? $initiator->get_file() . ':' . $initiator->get_line() : '';

		$email->people = [
			'from' => $mailcatcher->From,
			'to'   => array_values( array_column( $mailcatcher->getToAddresses(), 0 ) ),
			'cc'   => array_values( array_column( $mailcatcher->getCcAddresses(), 0 ) ),
			'bcc'  => array_values( array_column( $mailcatcher->getBccAddresses(), 0 ) ),
		];

		$headers = [];
		foreach ( $mailcatcher->getCustomHeaders() as $h ) {
			$headers[] = ( $h[0] ?? '' ) . ': ' . ( $h[1] ?? '' );
		}
		if ( ! empty( $mailcatcher->ContentType ) ) {
			$headers[] = 'Content-Type: ' . $mailcatcher->ContentType;
		}
		$email->headers = $headers;

		if ( $log_content ) {
			if ( 'text/plain' === $mailcatcher->ContentType ) {
				$email->content_plain = (string) $mailcatcher->Body;
				$email->content_html  = '';
			} else {
				$email->content_html  = (string) $mailcatcher->Body;
				$email->content_plain = (string) $mailcatcher->AltBody;
			}
		}

		return $email->save();
	}

	/**
	 * Fetch single email log by ID.
	 *
	 * @param int $id Log ID.
	 *
	 * @return Email|null
	 */
	public static function get_email( int $id ): ?Email {
		global $wpdb;
		if ( ! isset( $wpdb ) || $id <= 0 ) {
			return null;
		}
		$table = self::get_table_name();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return $row ? Email::from_row( $row ) : null;
	}

	/**
	 * Fetch single email log by provider Message ID.
	 *
	 * @param string $message_id Message ID.
	 *
	 * @return Email|null
	 */
	public static function get_email_by_message_id( string $message_id ): ?Email {
		global $wpdb;
		if ( ! isset( $wpdb ) || '' === $message_id ) {
			return null;
		}
		$table = self::get_table_name();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE message_id = %s ORDER BY id DESC LIMIT 1", $message_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return $row ? Email::from_row( $row ) : null;
	}

	/**
	 * Query email logs with filters and pagination.
	 *
	 * @param array<string, mixed> $args Filters (`status`, `mailer`, `search`, `place`, `date_from`, `date_to`, `limit`, `offset`, `orderby`, `order`, `ids`).
	 *
	 * @return array{items: Email[], total: int}
	 */
	public static function query( array $args = [] ): array {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return [ 'items' => [], 'total' => 0 ];
		}

		$table  = self::get_table_name();
		$where  = [ '1=1' ];
		$params = [];

		if ( ! empty( $args['ids'] ) && is_array( $args['ids'] ) ) {
			$ids = array_values( array_filter( array_map( 'intval', $args['ids'] ) ) );
			if ( empty( $ids ) ) {
				return [ 'items' => [], 'total' => 0 ];
			}
			$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			$rows         = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE id IN ({$placeholders}) ORDER BY id DESC", ...$ids ), ARRAY_A ); // phpcs:ignore WordPress.DB
			$items        = array_map( [ Email::class, 'from_row' ], is_array( $rows ) ? $rows : [] );
			return [ 'items' => $items, 'total' => count( $items ) ];
		}

		if ( isset( $args['status'] ) && '' !== $args['status'] && null !== $args['status'] ) {
			$where[]  = 'status = %d';
			$params[] = (int) $args['status'];
		}
		if ( ! empty( $args['mailer'] ) ) {
			$where[]  = 'mailer = %s';
			$params[] = (string) $args['mailer'];
		}
		if ( ! empty( $args['date_from'] ) ) {
			$where[]  = 'date_sent >= %s';
			$params[] = (string) $args['date_from'] . ' 00:00:00';
		}
		if ( ! empty( $args['date_to'] ) ) {
			$where[]  = 'date_sent <= %s';
			$params[] = (string) $args['date_to'] . ' 23:59:59';
		}
		if ( ! empty( $args['search'] ) ) {
			$like  = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
			$place = (string) ( $args['place'] ?? 'all' );
			if ( 'people' === $place ) {
				$where[]  = 'people LIKE %s';
				$params[] = $like;
			} elseif ( 'headers' === $place ) {
				$where[]  = '(subject LIKE %s OR headers LIKE %s)';
				$params[] = $like;
				$params[] = $like;
			} elseif ( 'content' === $place ) {
				$where[]  = '(content_plain LIKE %s OR content_html LIKE %s)';
				$params[] = $like;
				$params[] = $like;
			} elseif ( 'error_text' === $place ) {
				$where[]  = 'error_text LIKE %s';
				$params[] = $like;
			} elseif ( 'source' === $place ) {
				$where[]  = 'initiator_name LIKE %s';
				$params[] = $like;
			} else {
				$where[]  = '(subject LIKE %s OR people LIKE %s OR content_plain LIKE %s OR content_html LIKE %s OR initiator_name LIKE %s)';
				$params[] = $like;
				$params[] = $like;
				$params[] = $like;
				$params[] = $like;
				$params[] = $like;
			}
		}

		$where_sql = implode( ' AND ', $where );
		$raw_orderby = (string) ( $args['orderby'] ?? 'id' );
		$orderby     = in_array( $raw_orderby, [ 'id', 'subject', 'date_sent', 'status' ], true ) ? $raw_orderby : 'id';
		$order     = strtoupper( (string) ( $args['order'] ?? 'DESC' ) ) === 'ASC' ? 'ASC' : 'DESC';
		$limit     = max( 1, (int) ( $args['limit'] ?? 20 ) );
		$offset    = max( 0, (int) ( $args['offset'] ?? 0 ) );

		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
		$total     = empty( $params )
			? (int) $wpdb->get_var( $count_sql ) // phpcs:ignore WordPress.DB
			: (int) $wpdb->get_var( $wpdb->prepare( $count_sql, ...$params ) ); // phpcs:ignore WordPress.DB

		$sql  = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d";
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...array_merge( $params, [ $limit, $offset ] ) ), ARRAY_A ); // phpcs:ignore WordPress.DB

		$items = [];
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$items[] = Email::from_row( $row );
			}
		}

		return [ 'items' => $items, 'total' => $total ];
	}

	/**
	 * Resend a logged email through the requested connection (without backup retry).
	 *
	 * @param int           $email_id      Email log ID.
	 * @param string        $connection_id Connection ID (`primary` or additional ID).
	 * @param string[]|null $override_to   Optional recipient email list replacing stored `To`.
	 *
	 * @return bool
	 */
	public static function resend( int $email_id, string $connection_id = 'primary', ?array $override_to = null ): bool {
		$email = self::get_email( $email_id );
		if ( ! $email || ( '' === $email->content_html && '' === $email->content_plain ) ) {
			return false;
		}

		if ( null !== $override_to ) {
			$clean_to = array_values(
				array_filter(
					array_map( static fn( $e ) => sanitize_email( (string) $e ), $override_to ),
					'is_email'
				)
			);
			$to       = $clean_to;
		} else {
			$to = $email->people['to'] ?? [];
		}
		if ( empty( $to ) ) {
			return false;
		}

		$strip = [ 'to', 'date', 'message-id', 'x-mailer', 'x-mailer-type', 'x-msg-id', 'subject', 'content-type', 'content-transfer-encoding', 'mime-version', 'x-core-smtp-connection', 'x-core-smtp-connection-type' ];
		$headers = [];
		foreach ( $email->headers as $line ) {
			$name = strtolower( trim( strstr( (string) $line, ':', true ) ?: '' ) );
			if ( '' !== $name && ! in_array( $name, $strip, true ) ) {
				$headers[] = $line;
			}
		}

		$is_html = '' !== $email->content_html;
		$headers[] = 'Content-Type: ' . ( $is_html ? 'text/html' : 'text/plain' ) . '; charset=UTF-8';

		$stored_attachments = ( new Attachments() )->get_for_email( $email->id );
		$attach_hook        = static function ( $phpmailer ) use ( $stored_attachments ): void {
			foreach ( $stored_attachments as $att ) {
				if ( ! empty( $att['path'] ) && is_readable( $att['path'] ) ) {
					try {
						$phpmailer->addAttachment( $att['path'], (string) ( $att['filename'] ?? '' ) );
					} catch ( \Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
					}
				}
			}
		};
		add_action( 'phpmailer_init', $attach_hook, PHP_INT_MAX - 1 );

		$cm   = core_smtp()->get_connections_manager();
		$conn = $cm->get_connection( $connection_id, true );
		if ( $conn ) {
			$cm->set_mail_connection( $conn );
		}
		$cm->reset_mail_backup_connection();

		$sent = wp_mail(
			$to,
			$email->subject,
			$is_html ? $email->content_html : $email->content_plain,
			$headers
		);

		remove_action( 'phpmailer_init', $attach_hook, PHP_INT_MAX - 1 );
		return (bool) $sent;
	}

	/**
	 * Delete specified email logs and cascade to attachments & tracking events.
	 *
	 * @param int[] $ids Email log IDs.
	 */
	public static function delete( array $ids ): void {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( ! isset( $wpdb ) || empty( $ids ) ) {
			return;
		}

		$table        = self::get_table_name();
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id IN ({$placeholders})", ...$ids ) ); // phpcs:ignore WordPress.DB

		( new Attachments() )->delete_for_emails( $ids );
		Tracking::delete_for_emails( $ids );
	}

	/**
	 * Truncate all email logs, attachments, and tracking tables.
	 */
	public static function delete_all(): void {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return;
		}
		$table = self::get_table_name();
		$wpdb->query( "TRUNCATE TABLE {$table}" ); // phpcs:ignore WordPress.DB
		( new Attachments() )->delete_all();
		Tracking::delete_all();
	}

	/**
	 * Purge logs older than configured retention period.
	 */
	public static function cleanup(): void {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return;
		}
		$retention = (int) Options::init()->get( 'logs', 'log_retention_period', 0 );
		if ( $retention <= 0 ) {
			return;
		}
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $retention );
		$table  = self::get_table_name();
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE date_sent < %s", $cutoff ) ); // phpcs:ignore WordPress.DB
		Tracking::cleanup_orphans();
		( new Attachments() )->cleanup_orphans();
	}

	/**
	 * Normalize preview/print HTML by resolving inline plugin logo CIDs and stripping open-tracking pixels.
	 *
	 * @param string $html Raw logged HTML body.
	 *
	 * @return string
	 */
	public static function prepare_preview_html( string $html ): string {
		if ( '' === $html ) {
			return '';
		}
		$html_out = str_replace(
			'src="cid:core-smtp-logo"',
			'src="' . esc_url( CORE_SMTP_PLUGIN_URL . 'assets/images/core-smtp-logo.png' ) . '"',
			$html
		);
		// Prevent WP Admin log previews/prints from triggering open-tracking pixel hits.
		return (string) preg_replace( '/<img\b[^>]*core-smtp\/v1\/e\/[^>]*>/i', '', $html_out );
	}

	/**
	 * Sanitize logged HTML email content for safe inline standalone Print View rendering.
	 *
	 * Strips scripts, embedded frames/objects, inline event handlers, and unsafe URI schemes
	 * while preserving safe email table layout and inline/CSS styles.
	 *
	 * @param string $html Raw logged HTML body.
	 *
	 * @return string
	 */
	public static function sanitize_print_html( string $html ): string {
		$prepared = self::prepare_preview_html( $html );
		if ( '' === trim( $prepared ) ) {
			return '';
		}

		if ( ! class_exists( '\\DOMDocument' ) ) {
			return function_exists( 'wp_kses_post' ) ? wp_kses_post( $prepared ) : $prepared;
		}

		$prev = libxml_use_internal_errors( true );
		$doc  = new \DOMDocument( '1.0', 'UTF-8' );
		$wrapped = false === stripos( ltrim( $prepared ), '<html' )
			? '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>' . $prepared . '</body></html>'
			: preg_replace( '/<head(\b[^>]*)>/i', '<head$1><meta charset="utf-8">', $prepared, 1 );

		$loaded = $doc->loadHTML( '<?xml encoding="utf-8" ?>' . (string) $wrapped, LIBXML_HTML_NODEFDTD | LIBXML_NOERROR | LIBXML_NOWARNING );
		if ( ! $loaded ) {
			libxml_clear_errors();
			libxml_use_internal_errors( $prev );
			return function_exists( 'wp_kses_post' ) ? wp_kses_post( $prepared ) : $prepared;
		}

		// Preserve safe <style> blocks from email <head> before stripping metadata tags.
		$styles = [];
		$head   = $doc->getElementsByTagName( 'head' )->item( 0 );
		if ( $head instanceof \DOMElement ) {
			foreach ( $head->getElementsByTagName( 'style' ) as $style_node ) {
				$css = (string) $style_node->textContent;
				$css = (string) preg_replace( '/@import\b[^;]*;|expression\s*\(|javascript\s*:|behavior\s*:/i', '', $css );
				// Scope global body/html selectors cleanly to the print canvas container.
				$css = (string) preg_replace( '/(?<![a-z0-9_-])(html|body)(?=\s*[,{])/i', '.core-smtp-print-body', $css );
				if ( '' !== trim( $css ) ) {
					$styles[] = '<style>' . $css . '</style>';
				}
			}
		}

		$remove_tags = [ 'script', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'base', 'form', 'meta', 'link', 'noscript' ];
		foreach ( $remove_tags as $tag ) {
			$nodes = $doc->getElementsByTagName( $tag );
			for ( $i = $nodes->length - 1; $i >= 0; $i-- ) {
				$node = $nodes->item( $i );
				if ( $node && $node->parentNode ) {
					$node->parentNode->removeChild( $node );
				}
			}
		}

		$all = $doc->getElementsByTagName( '*' );
		for ( $i = $all->length - 1; $i >= 0; $i-- ) {
			$el = $all->item( $i );
			if ( ! ( $el instanceof \DOMElement ) || ! $el->hasAttributes() ) {
				continue;
			}
			$to_remove = [];
			foreach ( $el->attributes as $attr ) {
				$name = strtolower( $attr->name );
				$val  = trim( (string) $attr->value );
				if ( 0 === strpos( $name, 'on' ) || 'srcdoc' === $name ) {
					$to_remove[] = $attr->name;
					continue;
				}
				if ( in_array( $name, [ 'href', 'src', 'action', 'formaction', 'poster', 'background' ], true ) ) {
					$normalized = preg_replace( '/[\x00-\x20]+/', '', strtolower( $val ) ) ?? '';
					if ( 0 === strpos( $normalized, 'javascript:' ) || 0 === strpos( $normalized, 'vbscript:' ) || 0 === strpos( $normalized, 'data:text/html' ) ) {
						$to_remove[] = $attr->name;
					}
				}
				if ( 'style' === $name && preg_match( '/expression\s*\(|javascript\s*:|@import|behavior\s*:/i', $val ) ) {
					$to_remove[] = $attr->name;
				}
			}
			foreach ( $to_remove as $attr_name ) {
				$el->removeAttribute( $attr_name );
			}
		}

		$body_el = $doc->getElementsByTagName( 'body' )->item( 0 );
		$inner   = '';
		if ( $body_el instanceof \DOMElement ) {
			foreach ( $body_el->childNodes as $child ) {
				$inner .= $doc->saveHTML( $child );
			}
		}

		libxml_clear_errors();
		libxml_use_internal_errors( $prev );

		return implode( "\n", $styles ) . $inner;
	}

	/**
	 * Output CSP-sandboxed email body preview for iframe rendering.
	 *
	 * @param Email $email Email entity.
	 */
	public static function render_preview( Email $email ): void {
		header( "Content-Security-Policy: script-src 'none'; object-src 'none'; base-uri 'none'; frame-ancestors 'self';" );
		header( 'Content-Type: text/html; charset=utf-8' );
		if ( '' !== $email->content_html ) {
			$html_out = self::prepare_preview_html( $email->content_html );
			if ( false === stripos( ltrim( $html_out ), '<!doctype' ) ) {
				echo '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>';
				echo $html_out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo '</body></html>';
			} else {
				echo $html_out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		} else {
			echo '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body style="margin:0;background:#fff;"><pre style="font-family:sans-serif;white-space:pre-wrap;padding:16px;margin:0;">' . esc_html( $email->content_plain ) . '</pre></body></html>';
		}
	}
}
