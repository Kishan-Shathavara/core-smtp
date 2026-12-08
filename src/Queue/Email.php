<?php
/**
 * Queued email entity.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Queue;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Represents a single row in `{prefix}core_smtp_queue`.
 */
class Email {

	const STATUS_QUEUED     = 0;
	const STATUS_PROCESSING = 1;
	const STATUS_PROCESSED  = 2;

	public int $id = 0;

	/**
	 * Serialized payload (null after anonymization).
	 *
	 * @var array<string, mixed>|null
	 */
	public ?array $data = null;

	public int $status = self::STATUS_QUEUED;
	public int $attempts = 0;
	public ?string $last_error = null;
	public ?string $next_retry_at = null;
	public string $date_enqueued = '';
	public ?string $date_processed = null;

	/**
	 * Hydrate from DB row.
	 *
	 * @param array|object $row Database row.
	 *
	 * @return self
	 */
	public static function from_row( $row ): self {
		$row                  = (array) $row;
		$email                = new self();
		$email->id            = (int) ( $row['id'] ?? 0 );
		$email->status        = (int) ( $row['status'] ?? self::STATUS_QUEUED );
		$email->attempts      = (int) ( $row['attempts'] ?? 0 );
		$email->last_error    = isset( $row['last_error'] ) ? (string) $row['last_error'] : null;
		$email->next_retry_at = isset( $row['next_retry_at'] ) ? (string) $row['next_retry_at'] : null;
		$email->date_enqueued = (string) ( $row['date_enqueued'] ?? '' );
		$email->date_processed = isset( $row['date_processed'] ) ? (string) $row['date_processed'] : null;

		if ( ! empty( $row['data'] ) ) {
			$decoded     = json_decode( (string) $row['data'], true );
			$email->data = is_array( $decoded ) ? $decoded : null;
		}

		return $email;
	}

	/**
	 * Strip sensitive email data after processing while keeping timestamp & status for rate limiting.
	 */
	public function anonymize(): void {
		$this->data = null;
	}

	/**
	 * Persist current entity state.
	 *
	 * @return int Row ID.
	 */
	public function save(): int {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return 0;
		}

		$table  = Queue::get_table_name();
		$fields = [
			'data'           => null === $this->data ? null : wp_json_encode( $this->data ),
			'status'         => $this->status,
			'attempts'       => $this->attempts,
			'last_error'     => $this->last_error,
			'next_retry_at'  => $this->next_retry_at,
			'date_enqueued'  => '' !== $this->date_enqueued ? $this->date_enqueued : gmdate( 'Y-m-d H:i:s' ),
			'date_processed' => $this->date_processed,
		];
		$formats = [ '%s', '%d', '%d', '%s', '%s', '%s', '%s' ];

		if ( $this->id > 0 ) {
			$wpdb->update( $table, $fields, [ 'id' => $this->id ], $formats, [ '%d' ] ); // phpcs:ignore WordPress.DB
			return $this->id;
		}

		$wpdb->insert( $table, $fields, $formats ); // phpcs:ignore WordPress.DB
		$this->id = (int) $wpdb->insert_id;
		return $this->id;
	}
}
