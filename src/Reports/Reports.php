<?php
/**
 * Email Reports & Weekly Summary Email service.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Reports;

use CoreSMTP\Helpers\Templates;
use CoreSMTP\Helpers\WP;
use CoreSMTP\Logs\Email;
use CoreSMTP\Logs\Logs;
use CoreSMTP\Logs\Tracking\Tracking;
use CoreSMTP\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Computes delivery/open/click metrics by day, subject, and initiator, and sends weekly summary emails.
 */
class Reports {

	const CRON_HOOK            = 'core_smtp_summary_report_email';
	const LAST_SENT_WEEK_OPT   = 'core_smtp_summary_report_last_sent_week';

	public function hooks(): void {
		add_action( self::CRON_HOOK, [ $this, 'send_weekly_summary' ] );

		$disabled = (bool) Options::init()->get( 'general', 'summary_report_email_disabled', false );
		if ( ! $disabled && Logs::is_enabled() ) {
			if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
				$next = strtotime( 'next monday 14:00', time() ) ?: ( time() + WEEK_IN_SECONDS );
				wp_schedule_event( $next, 'weekly', self::CRON_HOOK );
			}
		} elseif ( wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
		}
	}

	/**
	 * Query aggregate totals for a UTC date range (`Y-m-d` to `Y-m-d`).
	 *
	 * @param string $date_from Start date `Y-m-d`.
	 * @param string $date_to   End date `Y-m-d`.
	 *
	 * @return array{total: int, delivered: int, sent: int, unsent: int, blocked: int, opened: int, clicked: int}
	 */
	public function get_totals( string $date_from, string $date_to ): array {
		global $wpdb;
		$defaults = [ 'total' => 0, 'delivered' => 0, 'sent' => 0, 'unsent' => 0, 'blocked' => 0, 'opened' => 0, 'clicked' => 0 ];
		if ( ! isset( $wpdb ) ) {
			return $defaults;
		}

		$logs   = Logs::get_table_name();
		$events = Tracking::get_events_table_name();
		$start  = $date_from . ' 00:00:00';
		$end    = $date_to . ' 23:59:59';

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					COUNT(*) AS total,
					SUM(CASE WHEN status = %d THEN 1 ELSE 0 END) AS delivered,
					SUM(CASE WHEN status = %d THEN 1 ELSE 0 END) AS sent,
					SUM(CASE WHEN status = %d THEN 1 ELSE 0 END) AS unsent,
					SUM(CASE WHEN status = %d THEN 1 ELSE 0 END) AS blocked
				 FROM {$logs}
				 WHERE date_sent >= %s AND date_sent <= %s", // phpcs:ignore WordPress.DB
				Email::STATUS_DELIVERED,
				Email::STATUS_SENT,
				Email::STATUS_UNSENT,
				Email::STATUS_BLOCKED,
				$start,
				$end
			),
			ARRAY_A
		);

		$track = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					COUNT(DISTINCT CASE WHEN e.event_type = %s THEN e.email_log_id END) AS opened,
					COUNT(DISTINCT CASE WHEN e.event_type = %s THEN e.email_log_id END) AS clicked
				 FROM {$events} e
				 INNER JOIN {$logs} l ON l.id = e.email_log_id
				 WHERE l.date_sent >= %s AND l.date_sent <= %s", // phpcs:ignore WordPress.DB
				Tracking::EVENT_OPEN,
				Tracking::EVENT_CLICK,
				$start,
				$end
			),
			ARRAY_A
		);

		return [
			'total'     => (int) ( $row['total'] ?? 0 ),
			'delivered' => (int) ( $row['delivered'] ?? 0 ),
			'sent'      => (int) ( $row['sent'] ?? 0 ),
			'unsent'    => (int) ( $row['unsent'] ?? 0 ),
			'blocked'   => (int) ( $row['blocked'] ?? 0 ),
			'opened'    => (int) ( $track['opened'] ?? 0 ),
			'clicked'   => (int) ( $track['clicked'] ?? 0 ),
		];
	}

	/**
	 * Query daily series for chart rendering.
	 *
	 * @param string $date_from Start `Y-m-d`.
	 * @param string $date_to   End `Y-m-d`.
	 *
	 * @return array<string, array{delivered: int, sent: int, unsent: int, opened: int}>
	 */
	public function get_daily_series( string $date_from, string $date_to ): array {
		global $wpdb;
		$series = [];
		try {
			$cursor = new \DateTimeImmutable( $date_from, new \DateTimeZone( 'UTC' ) );
			$end    = new \DateTimeImmutable( $date_to, new \DateTimeZone( 'UTC' ) );
			while ( $cursor <= $end ) {
				$series[ $cursor->format( 'Y-m-d' ) ] = [ 'delivered' => 0, 'sent' => 0, 'unsent' => 0, 'opened' => 0 ];
				$cursor = $cursor->modify( '+1 day' );
			}
		} catch ( \Exception $e ) {
			return [];
		}

		if ( ! isset( $wpdb ) ) {
			return $series;
		}

		$logs = Logs::get_table_name();
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DATE(date_sent) AS day,
					SUM(CASE WHEN status = %d THEN 1 ELSE 0 END) AS delivered,
					SUM(CASE WHEN status = %d THEN 1 ELSE 0 END) AS sent,
					SUM(CASE WHEN status = %d THEN 1 ELSE 0 END) AS unsent
				 FROM {$logs}
				 WHERE date_sent >= %s AND date_sent <= %s
				 GROUP BY DATE(date_sent)
				 ORDER BY day ASC", // phpcs:ignore WordPress.DB
				Email::STATUS_DELIVERED,
				Email::STATUS_SENT,
				Email::STATUS_UNSENT,
				$date_from . ' 00:00:00',
				$date_to . ' 23:59:59'
			),
			ARRAY_A
		);

		foreach ( is_array( $rows ) ? $rows : [] as $row ) {
			$day = (string) $row['day'];
			if ( isset( $series[ $day ] ) ) {
				$series[ $day ]['delivered'] = (int) $row['delivered'];
				$series[ $day ]['sent']      = (int) $row['sent'];
				$series[ $day ]['unsent']    = (int) $row['unsent'];
			}
		}

		return $series;
	}

	/**
	 * Query stats grouped by email subject.
	 *
	 * @param string $date_from Start `Y-m-d`.
	 * @param string $date_to   End `Y-m-d`.
	 * @param string $search    Optional subject filter.
	 * @param int    $limit     Limit rows.
	 *
	 * @return array<int, array{subject: string, total: int, delivered: int, sent: int, unsent: int, opened: int, clicked: int}>
	 */
	public function get_by_subject( string $date_from, string $date_to, string $search = '', int $limit = 20 ): array {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return [];
		}
		$logs   = Logs::get_table_name();
		$events = Tracking::get_events_table_name();
		$where  = [ 'l.date_sent >= %s', 'l.date_sent <= %s' ];
		$params = [ Email::STATUS_DELIVERED, Email::STATUS_SENT, Email::STATUS_UNSENT, Tracking::EVENT_OPEN, Tracking::EVENT_CLICK, $date_from . ' 00:00:00', $date_to . ' 23:59:59' ];

		if ( '' !== $search ) {
			$where[]  = 'l.subject LIKE %s';
			$params[] = '%' . $wpdb->esc_like( $search ) . '%';
		}
		$params[]  = $limit;
		$where_sql = implode( ' AND ', $where );

		$sql = "SELECT l.subject,
				COUNT(DISTINCT l.id) AS total,
				COUNT(DISTINCT CASE WHEN l.status = %d THEN l.id END) AS delivered,
				COUNT(DISTINCT CASE WHEN l.status = %d THEN l.id END) AS sent,
				COUNT(DISTINCT CASE WHEN l.status = %d THEN l.id END) AS unsent,
				COUNT(DISTINCT CASE WHEN e.event_type = %s THEN e.email_log_id END) AS opened,
				COUNT(DISTINCT CASE WHEN e.event_type = %s THEN e.email_log_id END) AS clicked
			FROM {$logs} l
			LEFT JOIN {$events} e ON e.email_log_id = l.id
			WHERE {$where_sql}
			GROUP BY l.subject
			ORDER BY total DESC
			LIMIT %d";

		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$params ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $rows ) ? $rows : [];
	}

	/**
	 * Query breakdown by email initiator source.
	 *
	 * @param string $date_from Start `Y-m-d`.
	 * @param string $date_to   End `Y-m-d`.
	 * @param int    $limit     Max rows.
	 *
	 * @return array<int, array{initiator_name: string, total: int}>
	 */
	public function get_by_initiator( string $date_from, string $date_to, int $limit = 5 ): array {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return [];
		}
		$logs = Logs::get_table_name();
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT COALESCE(NULLIF(initiator_name, ''), 'Unknown') AS initiator_name, COUNT(*) AS total
				 FROM {$logs}
				 WHERE date_sent >= %s AND date_sent <= %s
				 GROUP BY initiator_name
				 ORDER BY total DESC
				 LIMIT %d", // phpcs:ignore WordPress.DB
				$date_from . ' 00:00:00',
				$date_to . ' 23:59:59',
				$limit
			),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : [];
	}

	/**
	 * Render summary email HTML for the last 7 days vs prior 7 days.
	 *
	 * @return string
	 */
	public function render_summary_html(): string {
		$end_cur   = gmdate( 'Y-m-d', strtotime( '-1 day' ) );
		$start_cur = gmdate( 'Y-m-d', strtotime( '-7 days' ) );
		$end_prv   = gmdate( 'Y-m-d', strtotime( '-8 days' ) );
		$start_prv = gmdate( 'Y-m-d', strtotime( '-14 days' ) );

		$current  = $this->get_totals( $start_cur, $end_cur );
		$previous = $this->get_totals( $start_prv, $end_prv );
		$top      = $this->get_by_subject( $start_cur, $end_cur, '', 5 );

		return Templates::get_html(
			'emails/summary-report',
			[
				'site_domain' => WP::get_site_domain(),
				'date_range'  => "{$start_cur} to {$end_cur}",
				'current'     => $current,
				'previous'    => $previous,
				'top'         => $top,
			]
		);
	}

	/**
	 * Send weekly summary report email once per ISO week.
	 */
	public function send_weekly_summary(): bool {
		if ( Options::init()->get( 'general', 'summary_report_email_disabled', false ) || ! Logs::is_enabled() ) {
			return false;
		}

		$iso_week = gmdate( 'o-W' );
		if ( get_option( self::LAST_SENT_WEEK_OPT, '' ) === $iso_week ) {
			return false;
		}

		$to      = (string) apply_filters( 'core_smtp_reports_summary_send_to', get_option( 'admin_email', '' ) );
		$subject = (string) apply_filters(
			'core_smtp_reports_summary_send_subject',
			sprintf(
				/* translators: %s: Site domain. */
				__( 'Your Weekly Core SMTP Summary for %s', 'core-smtp' ),
				WP::get_site_domain()
			)
		);
		$html    = $this->render_summary_html();
		$sent    = wp_mail( $to, $subject, $html, [ 'Content-Type: text/html; charset=UTF-8' ] );

		if ( $sent ) {
			update_option( self::LAST_SENT_WEEK_OPT, $iso_week, false );
		}

		return (bool) $sent;
	}
}
