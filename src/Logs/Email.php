<?php
/**
 * Email Log entity.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Logs;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Represents a single logged email entry in `{prefix}core_smtp_logs`.
 */
class Email {

	const STATUS_UNSENT    = 0;
	const STATUS_SENT      = 1;
	const STATUS_WAITING   = 2;
	const STATUS_DELIVERED = 3;
	const STATUS_BLOCKED   = 4;

	public int $id = 0;
	public string $message_id = '';
	public string $subject = '';

	/**
	 * Recipients & sender (`to`, `cc`, `bcc`, `from`).
	 *
	 * @var array<string, mixed>
	 */
	public array $people = [];

	/**
	 * Header strings list.
	 *
	 * @var string[]
	 */
	public array $headers = [];

	public string $error_text = '';
	public string $content_plain = '';
	public string $content_html = '';
	public int $status = self::STATUS_UNSENT;
	public string $date_sent = '';
	public string $mailer = '';
	public string $connection_id = 'primary';
	public int $attachments = 0;
	public string $initiator_name = '';
	public string $initiator_file = '';
	public int $parent_id = 0;

	/**
	 * Hydrate Email entity from DB row.
	 *
	 * @param array|object $row Database row.
	 *
	 * @return self
	 */
	public static function from_row( $row ): self {
		$row                 = (array) $row;
		$email               = new self();
		$email->id           = (int) ( $row['id'] ?? 0 );
		$email->message_id   = (string) ( $row['message_id'] ?? '' );
		$email->subject      = (string) ( $row['subject'] ?? '' );
		$email->error_text   = (string) ( $row['error_text'] ?? '' );
		$email->content_plain = (string) ( $row['content_plain'] ?? '' );
		$email->content_html = (string) ( $row['content_html'] ?? '' );
		$email->status       = (int) ( $row['status'] ?? self::STATUS_UNSENT );
		$email->date_sent    = (string) ( $row['date_sent'] ?? '' );
		$email->mailer       = (string) ( $row['mailer'] ?? '' );
		$email->connection_id = (string) ( $row['connection_id'] ?? 'primary' );
		$email->attachments  = (int) ( $row['attachments'] ?? 0 );
		$email->initiator_name = (string) ( $row['initiator_name'] ?? '' );
		$email->initiator_file = (string) ( $row['initiator_file'] ?? '' );
		$email->parent_id    = (int) ( $row['parent_id'] ?? 0 );

		$people         = json_decode( (string) ( $row['people'] ?? '{}' ), true );
		$email->people  = is_array( $people ) ? $people : [];
		$headers        = json_decode( (string) ( $row['headers'] ?? '[]' ), true );
		$email->headers = is_array( $headers ) ? $headers : [];

		return $email;
	}

	/**
	 * Persist email log record to database.
	 *
	 * @return int Inserted or updated ID.
	 */
	public function save(): int {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return 0;
		}

		$subject = function_exists( 'mb_substr' )
			? mb_substr( wp_strip_all_tags( $this->subject ), 0, 191 )
			: substr( wp_strip_all_tags( $this->subject ), 0, 191 );

		$fields = [
			'message_id'     => '' !== $this->message_id ? $this->message_id : null,
			'subject'        => $subject,
			'people'         => wp_json_encode( $this->people ),
			'headers'        => wp_json_encode( $this->headers ),
			'error_text'     => '' !== $this->error_text ? $this->error_text : null,
			'content_plain'  => $this->content_plain,
			'content_html'   => $this->content_html,
			'status'         => $this->status,
			'date_sent'      => '' !== $this->date_sent ? $this->date_sent : gmdate( 'Y-m-d H:i:s' ),
			'mailer'         => $this->mailer,
			'connection_id'  => '' !== $this->connection_id ? $this->connection_id : 'primary',
			'attachments'    => $this->attachments,
			'initiator_name' => '' !== $this->initiator_name ? $this->initiator_name : null,
			'initiator_file' => '' !== $this->initiator_file ? $this->initiator_file : null,
			'parent_id'      => $this->parent_id,
		];
		$formats = [ '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%d' ];

		$table = Logs::get_table_name();
		if ( $this->id > 0 ) {
			$wpdb->update( $table, $fields, [ 'id' => $this->id ], $formats, [ '%d' ] ); // phpcs:ignore WordPress.DB
			return $this->id;
		}

		$wpdb->insert( $table, $fields, $formats ); // phpcs:ignore WordPress.DB
		$this->id = (int) $wpdb->insert_id;
		return $this->id;
	}

	/**
	 * Return connection ID used to send this email.
	 *
	 * @return string
	 */
	public function get_connection_id(): string {
		return '' !== $this->connection_id ? $this->connection_id : 'primary';
	}

	/**
	 * Human-readable status label.
	 *
	 * @return string
	 */
	public function get_status_label(): string {
		switch ( $this->status ) {
			case self::STATUS_DELIVERED:
				return __( 'Delivered', 'core-smtp' );
			case self::STATUS_SENT:
				return __( 'Sent', 'core-smtp' );
			case self::STATUS_WAITING:
				return __( 'Awaiting Confirmation', 'core-smtp' );
			case self::STATUS_BLOCKED:
				return __( 'Blocked', 'core-smtp' );
			default:
				return __( 'Failed', 'core-smtp' );
		}
	}
}
