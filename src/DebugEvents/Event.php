<?php
/**
 * Debug Event entity.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\DebugEvents;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Value object representing a stored Debug Event (Error or Debug log entry).
 */
class Event {

	/**
	 * Event types.
	 */
	const TYPE_ERROR = 0;
	const TYPE_DEBUG = 1;

	/**
	 * Row ID.
	 */
	public int $id = 0;

	/**
	 * Event text content.
	 */
	public string $content = '';

	/**
	 * JSON-encoded initiator metadata.
	 *
	 * @var array<string, mixed>
	 */
	public array $initiator = [];

	/**
	 * Event type constant.
	 */
	public int $event_type = self::TYPE_ERROR;

	/**
	 * UTC creation timestamp.
	 */
	public string $created_at = '';

	/**
	 * Hydrate from DB row object/array.
	 *
	 * @param array|object $row Database row.
	 *
	 * @return self
	 */
	public static function from_row( $row ): self {
		$row              = (array) $row;
		$event            = new self();
		$event->id        = (int) ( $row['id'] ?? 0 );
		$event->content   = (string) ( $row['content'] ?? '' );
		$event->event_type = (int) ( $row['event_type'] ?? self::TYPE_ERROR );
		$event->created_at = (string) ( $row['created_at'] ?? '' );
		$decoded          = json_decode( (string) ( $row['initiator'] ?? '' ), true );
		$event->initiator = is_array( $decoded ) ? $decoded : [];
		return $event;
	}

	/**
	 * Human-readable event type label.
	 *
	 * @return string
	 */
	public function get_type_label(): string {
		return self::TYPE_DEBUG === $this->event_type
			? __( 'Debug', 'core-smtp' )
			: __( 'Error', 'core-smtp' );
	}
}
