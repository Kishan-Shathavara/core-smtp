<?php
/**
 * HMAC-SHA256 signed open-pixel and click-link tracking service.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Logs\Tracking;

use CoreSMTP\Helpers\Crypto;
use CoreSMTP\Helpers\Helpers;
use CoreSMTP\Logs\Email;
use CoreSMTP\Logs\Logs;
use CoreSMTP\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Injects open pixels & wrapped links into HTML emails and handles REST tracking hits.
 */
class Tracking {

	const EVENT_OPEN       = 'open-email';
	const EVENT_CLICK      = 'click-link';
	const REST_NAMESPACE   = 'core-smtp/v1';

	/**
	 * 1x1 transparent GIF binary payload.
	 */
	const TRANSPARENT_GIF = "\x47\x49\x46\x38\x39\x61\x01\x00\x01\x00\x80\x00\x00\xff\xff\xff\x00\x00\x00\x21\xf9\x04\x01\x00\x00\x00\x00\x2c\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02\x44\x01\x00\x3b";

	public static function get_events_table_name(): string {
		global $wpdb;
		return ( isset( $wpdb ) ? $wpdb->prefix : 'wp_' ) . 'core_smtp_tracking_events';
	}

	public static function get_links_table_name(): string {
		global $wpdb;
		return ( isset( $wpdb ) ? $wpdb->prefix : 'wp_' ) . 'core_smtp_tracking_links';
	}

	/**
	 * Register REST route and HTML body injection hooks.
	 */
	public function hooks(): void {
		add_action( 'rest_api_init', [ $this, 'register_rest_routes' ] );
		add_action( 'core_smtp_mailcatcher_pre_send_before', [ $this, 'inject_tracking_code' ], 20 );
		add_action( 'core_smtp_mailcatcher_smtp_pre_send_before', [ $this, 'inject_tracking_code' ], 20 );
	}

	/**
	 * Register `/wp-json/core-smtp/v1/e/(?P<token>.+)` even if tracking is later disabled so existing links keep redirecting.
	 */
	public function register_rest_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			'/e/(?P<token>.+)',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'handle_tracking_request' ],
				'permission_callback' => '__return_true',
			]
		);
	}

	/**
	 * Inject open-tracking pixel and click-tracking URLs into HTML email bodies.
	 *
	 * @param \PHPMailer\PHPMailer\PHPMailer $mailcatcher MailCatcher instance.
	 */
	public function inject_tracking_code( $mailcatcher ): void {
		$ctype = strtolower( trim( strtok( (string) $mailcatcher->ContentType, ';' ) ?: '' ) );
		$is_html_mime = in_array( $ctype, [ 'text/html', 'multipart/alternative', 'multipart/related' ], true );
		if ( ! Logs::is_enabled() || ! $is_html_mime || '' === trim( (string) $mailcatcher->Body ) ) {
			return;
		}

		$email_log_id = (int) apply_filters( 'core_smtp_mailcatcher_last_log_id', 0 );
		if ( $email_log_id <= 0 ) {
			return;
		}

		$opts        = Options::init();
		$track_open  = (bool) $opts->get( 'logs', 'open_email_tracking', false );
		$track_click = (bool) $opts->get( 'logs', 'click_link_tracking', false );

		if ( ! $track_open && ! $track_click ) {
			return;
		}

		if ( ! apply_filters( 'core_smtp_tracking_inject_tracking_code', true, $email_log_id, $mailcatcher ) ) {
			return;
		}

		$body = (string) $mailcatcher->Body;

		if ( $track_click ) {
			$body = $this->rewrite_links( $body, $email_log_id );
		}

		if ( $track_open ) {
			$pixel_url = $this->build_tracking_url(
				[
					'email_log_id' => $email_log_id,
					'event_type'   => self::EVENT_OPEN,
				]
			);
			$pixel_tag = '<img src="' . esc_url( $pixel_url ) . '" alt="" width="1" height="1" border="0" style="width:1px;height:1px;border:0;margin:0;padding:0;opacity:0;overflow:hidden;" />';
			if ( false !== stripos( $body, '</body>' ) ) {
				$body = str_ireplace( '</body>', $pixel_tag . '</body>', $body );
			} else {
				$body .= $pixel_tag;
			}
		}

		$mailcatcher->Body = $body;
	}

	/**
	 * Rewrite HTTP/HTTPS anchor links inside HTML email body.
	 *
	 * @param string $html         HTML body.
	 * @param int    $email_log_id Email log ID.
	 *
	 * @return string
	 */
	public function rewrite_links( string $html, int $email_log_id ): string {
		if ( function_exists( 'make_clickable' ) ) {
			$html = make_clickable( $html );
		}

		return (string) preg_replace_callback(
			'/<a\s([^>]*?)href=(["\'])(https?:\/\/[^"\']+)\2/i',
			function ( array $m ) use ( $email_log_id ): string {
				$original_url = html_entity_decode( $m[3], ENT_QUOTES, 'UTF-8' );
				if ( ! apply_filters( 'core_smtp_tracking_inject_link', true, $original_url, $email_log_id ) ) {
					return $m[0];
				}
				$link_id = $this->store_link( $email_log_id, $original_url );
				if ( $link_id <= 0 ) {
					return $m[0];
				}
				$tracked = $this->build_tracking_url(
					[
						'email_log_id' => $email_log_id,
						'event_type'   => self::EVENT_CLICK,
						'object_id'    => $link_id,
						'url'          => rawurlencode( $original_url ),
					]
				);
				return '<a ' . $m[1] . 'href=' . $m[2] . esc_url( $tracked ) . $m[2];
			},
			$html
		);
	}

	/**
	 * Build HMAC-SHA256 signed tracking REST URL.
	 *
	 * @param array<string, mixed> $data Tracking payload.
	 *
	 * @return string
	 */
	public function build_tracking_url( array $data ): string {
		$hash    = $this->compute_signature( $data );
		$payload = Helpers::base64url_encode(
			http_build_query(
				[
					'data' => $data,
					'hash' => $hash,
				]
			)
		);
		return rest_url( self::REST_NAMESPACE . '/e/' . $payload );
	}

	/**
	 * Verify and decode a tracking token.
	 *
	 * @param string $token Base64url token from REST path.
	 *
	 * @return array<string, mixed>|null Verified `data` payload or null if invalid.
	 */
	public function verify_token( string $token ): ?array {
		$raw = Helpers::base64url_decode( $token );
		if ( '' === $raw ) {
			return null;
		}

		$parsed = [];
		parse_str( $raw, $parsed );

		if ( empty( $parsed['data'] ) || ! is_array( $parsed['data'] ) || empty( $parsed['hash'] ) ) {
			return null;
		}

		$expected = $this->compute_signature( $parsed['data'] );
		if ( ! hash_equals( $expected, (string) $parsed['hash'] ) ) {
			return null;
		}

		return $parsed['data'];
	}

	/**
	 * Handle REST tracking request (`open-email` or `click-link`).
	 *
	 * @param \WP_REST_Request $request REST request.
	 *
	 * @return \WP_REST_Response
	 */
	public function handle_tracking_request( \WP_REST_Request $request ) {
		$data = $this->verify_token( (string) $request->get_param( 'token' ) );
		if ( null === $data ) {
			return new \WP_REST_Response( [ 'error' => 'Invalid tracking token.' ], 403 );
		}

		$email_log_id = (int) ( $data['email_log_id'] ?? 0 );
		$event_type   = (string) ( $data['event_type'] ?? '' );
		$object_id    = (int) ( $data['object_id'] ?? 0 );
		$opts         = Options::init();

		if ( $email_log_id > 0 ) {
			if ( self::EVENT_OPEN === $event_type && $opts->get( 'logs', 'open_email_tracking', false ) ) {
				$this->record_event( $email_log_id, self::EVENT_OPEN, 0 );
			} elseif ( self::EVENT_CLICK === $event_type && $opts->get( 'logs', 'click_link_tracking', false ) ) {
				// Record an implicit open if images were blocked in the recipient's client.
				if ( ! $this->has_event( $email_log_id, self::EVENT_OPEN ) ) {
					$this->record_event( $email_log_id, self::EVENT_OPEN, 0 );
				}
				$this->record_event( $email_log_id, self::EVENT_CLICK, $object_id );
			}
		}

		if ( self::EVENT_CLICK === $event_type ) {
			$target = $this->resolve_redirect_url( $object_id, (string) ( $data['url'] ?? '' ) );
			if ( '' === $target ) {
				return new \WP_REST_Response( [ 'error' => 'Redirect target not found.' ], 404 );
			}
			return new \WP_REST_Response(
				null,
				301,
				[
					'Location'      => $target,
					'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
				]
			);
		}

		if ( defined( 'CORE_SMTP_TESTING' ) && CORE_SMTP_TESTING ) {
			return new \WP_REST_Response( base64_encode( self::TRANSPARENT_GIF ), 200, [ 'Content-Type' => 'image/gif' ] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		}

		nocache_headers();
		header( 'Content-Type: image/gif' );
		header( 'Content-Length: ' . strlen( self::TRANSPARENT_GIF ) );
		echo self::TRANSPARENT_GIF; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Compute HMAC-SHA256 signature over event payload using Crypto key.
	 *
	 * @param array<string, mixed> $data Event data.
	 *
	 * @return string
	 */
	private function compute_signature( array $data ): string {
		$key = Crypto::get_secret_key( true );
		return hash_hmac( 'sha256', implode( '-', array_map( 'strval', $data ) ), $key );
	}

	private function store_link( int $email_log_id, string $url ): int {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return 0;
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB
			self::get_links_table_name(),
			[ 'email_log_id' => $email_log_id, 'url' => $url ],
			[ '%d', '%s' ]
		);
		return (int) $wpdb->insert_id;
	}

	private function resolve_redirect_url( int $link_id, string $fallback_encoded ): string {
		global $wpdb;
		if ( isset( $wpdb ) && $link_id > 0 ) {
			$links = self::get_links_table_name();
			$url   = $wpdb->get_var( $wpdb->prepare( "SELECT url FROM {$links} WHERE id = %d", $link_id ) ); // phpcs:ignore WordPress.DB
			if ( is_string( $url ) && '' !== $url ) {
				return $url;
			}
		}
		$decoded = rawurldecode( $fallback_encoded );
		return preg_match( '/^https?:\/\//i', $decoded ) ? $decoded : '';
	}

	private function has_event( int $email_log_id, string $event_type ): bool {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return false;
		}
		$table = self::get_events_table_name();
		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE email_log_id = %d AND event_type = %s", $email_log_id, $event_type ) // phpcs:ignore WordPress.DB
		) > 0;
	}

	public function record_event( int $email_log_id, string $event_type, int $object_id = 0 ): int {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return 0;
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB
			self::get_events_table_name(),
			[
				'email_log_id' => $email_log_id,
				'event_type'   => $event_type,
				'date_created' => gmdate( 'Y-m-d H:i:s' ),
				'object_id'    => $object_id,
			],
			[ '%d', '%s', '%s', '%d' ]
		);
		$inserted_id = (int) $wpdb->insert_id;

		// Opening or clicking a tracked email proves delivery; promote Sent/Awaiting logs to Delivered.
		if ( $inserted_id > 0 && in_array( $event_type, [ self::EVENT_OPEN, self::EVENT_CLICK ], true ) ) {
			$email = Logs::get_email( $email_log_id );
			if ( $email && in_array( $email->status, [ Email::STATUS_SENT, Email::STATUS_WAITING ], true ) ) {
				$email->status = Email::STATUS_DELIVERED;
				$email->save();
			}
		}

		return $inserted_id;
	}

	/**
	 * Synchronize cumulative provider-reported open/click counts without double-counting.
	 *
	 * @param int $email_log_id    Email log ID.
	 * @param int $provider_opens  Cumulative opens reported by the mailer API.
	 * @param int $provider_clicks Cumulative clicks reported by the mailer API.
	 *
	 * @return bool True if at least one new open/click event was recorded.
	 */
	public function sync_provider_counts( int $email_log_id, int $provider_opens, int $provider_clicks ): bool {
		if ( $email_log_id <= 0 || ( $provider_opens <= 0 && $provider_clicks <= 0 ) ) {
			return false;
		}

		$current = self::get_counts_for_email( $email_log_id );
		$changed = false;

		$open_diff = max( 0, min( 50, $provider_opens - $current['opens'] ) );
		for ( $i = 0; $i < $open_diff; $i++ ) {
			if ( $this->record_event( $email_log_id, self::EVENT_OPEN, 0 ) > 0 ) {
				$changed = true;
			}
		}

		$click_diff = max( 0, min( 50, $provider_clicks - $current['clicks'] ) );
		for ( $i = 0; $i < $click_diff; $i++ ) {
			if ( $this->record_event( $email_log_id, self::EVENT_CLICK, 0 ) > 0 ) {
				$changed = true;
			}
		}

		return $changed;
	}

	/**
	 * Fetch open & click counts for a given email log ID.
	 *
	 * @param int $email_log_id Email log ID.
	 *
	 * @return array{opens: int, clicks: int}
	 */
	public static function get_counts_for_email( int $email_log_id ): array {
		global $wpdb;
		if ( ! isset( $wpdb ) || $email_log_id <= 0 ) {
			return [ 'opens' => 0, 'clicks' => 0 ];
		}
		$table = self::get_events_table_name();
		$rows  = $wpdb->get_results(
			$wpdb->prepare( "SELECT event_type, COUNT(*) AS cnt FROM {$table} WHERE email_log_id = %d GROUP BY event_type", $email_log_id ), // phpcs:ignore WordPress.DB
			ARRAY_A
		);
		$counts = [ 'opens' => 0, 'clicks' => 0 ];
		foreach ( is_array( $rows ) ? $rows : [] as $row ) {
			if ( self::EVENT_OPEN === $row['event_type'] ) {
				$counts['opens'] = (int) $row['cnt'];
			} elseif ( self::EVENT_CLICK === $row['event_type'] ) {
				$counts['clicks'] = (int) $row['cnt'];
			}
		}
		return $counts;
	}

	public static function delete_for_emails( array $email_ids ): void {
		global $wpdb;
		$email_ids = array_values( array_filter( array_map( 'intval', $email_ids ) ) );
		if ( ! isset( $wpdb ) || empty( $email_ids ) ) {
			return;
		}
		$placeholders = implode( ',', array_fill( 0, count( $email_ids ), '%d' ) );
		$events       = self::get_events_table_name();
		$links        = self::get_links_table_name();
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$events} WHERE email_log_id IN ({$placeholders})", ...$email_ids ) ); // phpcs:ignore WordPress.DB
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$links} WHERE email_log_id IN ({$placeholders})", ...$email_ids ) ); // phpcs:ignore WordPress.DB
	}

	public static function delete_all(): void {
		global $wpdb;
		if ( isset( $wpdb ) ) {
			$wpdb->query( 'TRUNCATE TABLE ' . self::get_events_table_name() ); // phpcs:ignore WordPress.DB
			$wpdb->query( 'TRUNCATE TABLE ' . self::get_links_table_name() ); // phpcs:ignore WordPress.DB
		}
	}

	public static function cleanup_orphans(): void {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return;
		}
		$logs   = Logs::get_table_name();
		$events = self::get_events_table_name();
		$links  = self::get_links_table_name();
		$wpdb->query( "DELETE e FROM {$events} e LEFT JOIN {$logs} l ON l.id = e.email_log_id WHERE l.id IS NULL" ); // phpcs:ignore WordPress.DB
		$wpdb->query( "DELETE k FROM {$links} k LEFT JOIN {$logs} l ON l.id = k.email_log_id WHERE l.id IS NULL" ); // phpcs:ignore WordPress.DB
	}
}
