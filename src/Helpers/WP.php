<?php
/**
 * WordPress environment and utility helpers for Core SMTP.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Helpers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Helper methods wrapping WordPress globals, formatting, notices, and multisite checks.
 */
class WP {

	/**
	 * Notice types.
	 */
	const ADMIN_NOTICE_SUCCESS = 'notice-success';
	const ADMIN_NOTICE_ERROR   = 'notice-error';
	const ADMIN_NOTICE_WARNING = 'notice-warning';
	const ADMIN_NOTICE_INFO    = 'notice-info';

	/**
	 * Queued admin notices for the current request.
	 *
	 * @var array<int, array{message: string, class: string, dismissible: bool}>
	 */
	private static array $admin_notices = [];

	/**
	 * Whether global network-wide plugin settings are active in Multisite.
	 *
	 * @return bool
	 */
	public static function use_global_plugin_settings(): bool {
		if ( ! is_multisite() ) {
			return false;
		}

		static $cached = null;
		if ( null !== $cached ) {
			return $cached;
		}

		$main_options = get_blog_option( get_main_site_id(), 'core_smtp', [] );
		$cached       = ! empty( $main_options['general']['network_wide'] );

		return (bool) apply_filters( 'core_smtp_options_use_global_plugin_options', $cached );
	}

	/**
	 * Whether we are on a standard wp-admin request (excluding AJAX/REST/cron).
	 *
	 * @return bool
	 */
	public static function in_wp_admin(): bool {
		return is_admin() && ! wp_doing_ajax() && ! wp_doing_cron();
	}

	/**
	 * Whether we are viewing any Core SMTP admin page.
	 *
	 * @return bool
	 */
	public static function is_admin_page(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		return 0 === strpos( $page, 'core-smtp' );
	}

	/**
	 * Return WordPress default From email address.
	 *
	 * @return string
	 */
	public static function get_default_email(): string {
		$sitename = wp_parse_url( network_home_url(), PHP_URL_HOST );
		if ( is_string( $sitename ) && 0 === strpos( $sitename, 'www.' ) ) {
			$sitename = substr( $sitename, 4 );
		}
		if ( empty( $sitename ) ) {
			$sitename = 'localhost';
		}

		return 'wordpress@' . $sitename;
	}

	/**
	 * Return WordPress default From name.
	 *
	 * @return string
	 */
	public static function get_default_name(): string {
		return 'WordPress';
	}

	/**
	 * Site domain extracted from home_url().
	 *
	 * @return string
	 */
	public static function get_site_domain(): string {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		return is_string( $host ) && '' !== $host ? $host : 'localhost';
	}

	/**
	 * Current site timezone object.
	 *
	 * @return \DateTimeZone
	 */
	public static function wp_timezone(): \DateTimeZone {
		if ( function_exists( 'wp_timezone' ) ) {
			return \wp_timezone();
		}
		$tz_string = get_option( 'timezone_string' );
		if ( ! empty( $tz_string ) ) {
			return new \DateTimeZone( $tz_string );
		}
		$offset  = (float) get_option( 'gmt_offset', 0 );
		$hours   = (int) $offset;
		$minutes = abs( (int) ( ( $offset - $hours ) * 60 ) );
		$sign    = $offset >= 0 ? '+' : '-';
		return new \DateTimeZone( sprintf( '%s%02d:%02d', $sign, abs( $hours ), $minutes ) );
	}

	/**
	 * Format a UTC MySQL datetime/timestamp into local WP date+time string.
	 *
	 * @param string $utc_datetime UTC datetime string.
	 *
	 * @return string
	 */
	public static function datetime_format( string $utc_datetime ): string {
		if ( empty( $utc_datetime ) || '0000-00-00 00:00:00' === $utc_datetime ) {
			return '';
		}
		try {
			$dt = new \DateTimeImmutable( $utc_datetime, new \DateTimeZone( 'UTC' ) );
			$dt = $dt->setTimezone( self::wp_timezone() );
			return $dt->format( get_option( 'date_format', 'Y-m-d' ) . ' ' . get_option( 'time_format', 'H:i:s' ) );
		} catch ( \Exception $e ) {
			return $utc_datetime;
		}
	}

	/**
	 * Queue an admin notice for display.
	 *
	 * @param string $message     HTML-safe message.
	 * @param string $class       Notice CSS class.
	 * @param bool   $dismissible Whether notice is dismissible.
	 */
	public static function add_admin_notice( string $message, string $class = self::ADMIN_NOTICE_INFO, bool $dismissible = true ): void {
		self::$admin_notices[] = [
			'message'     => $message,
			'class'       => $class,
			'dismissible' => $dismissible,
		];
	}

	/**
	 * Render queued admin notices.
	 */
	public static function display_admin_notices(): void {
		foreach ( self::$admin_notices as $notice ) {
			$classes = 'notice ' . esc_attr( $notice['class'] ) . ( $notice['dismissible'] ? ' is-dismissible' : '' );
			printf( '<div class="%1$s"><p>%2$s</p></div>', esc_attr( $classes ), wp_kses_post( $notice['message'] ) );
		}
		self::$admin_notices = [];
	}

	/**
	 * Sanitize a header or email string value safely.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @return string
	 */
	public static function sanitize_value( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = str_replace( [ "\r", "\n", "\0" ], '', (string) $value );
		return trim( sanitize_text_field( $value ) );
	}

	/**
	 * Determine plugin/theme/core initiator metadata from a file path.
	 *
	 * @param string $file Absolute path to source file.
	 *
	 * @return array{name: string, type: string, slug: string}
	 */
	public static function get_initiator( string $file ): array {
		$normalized = wp_normalize_path( $file );

		if ( defined( 'WP_PLUGIN_DIR' ) ) {
			$plugin_dir = trailingslashit( wp_normalize_path( WP_PLUGIN_DIR ) );
			if ( 0 === strpos( $normalized, $plugin_dir ) ) {
				$rel  = substr( $normalized, strlen( $plugin_dir ) );
				$slug = explode( '/', $rel )[0];
				$name = self::resolve_plugin_name( $slug );
				return [
					'name' => $name,
					'type' => 'plugin',
					'slug' => $slug,
				];
			}
		}

		if ( defined( 'WPMU_PLUGIN_DIR' ) ) {
			$mu_dir = trailingslashit( wp_normalize_path( WPMU_PLUGIN_DIR ) );
			if ( 0 === strpos( $normalized, $mu_dir ) ) {
				$rel  = substr( $normalized, strlen( $mu_dir ) );
				$slug = explode( '/', $rel )[0];
				return [
					'name' => $slug,
					'type' => 'mu-plugin',
					'slug' => $slug,
				];
			}
		}

		if ( function_exists( 'get_theme_root' ) ) {
			$theme_root = trailingslashit( wp_normalize_path( get_theme_root() ) );
			if ( 0 === strpos( $normalized, $theme_root ) ) {
				$rel   = substr( $normalized, strlen( $theme_root ) );
				$slug  = explode( '/', $rel )[0];
				$theme = function_exists( 'wp_get_theme' ) ? wp_get_theme( $slug ) : null;
				$name  = ( $theme && $theme->exists() ) ? $theme->get( 'Name' ) : $slug;
				return [
					'name' => $name,
					'type' => 'theme',
					'slug' => $slug,
				];
			}
		}

		if ( defined( 'ABSPATH' ) ) {
			$abs = trailingslashit( wp_normalize_path( ABSPATH ) );
			if ( 0 === strpos( $normalized, $abs . 'wp-includes/' ) || 0 === strpos( $normalized, $abs . 'wp-admin/' ) ) {
				return [
					'name' => 'WordPress Core',
					'type' => 'wp-core',
					'slug' => 'wp-core',
				];
			}
		}

		return [
			'name' => __( 'Unknown', 'core-smtp' ),
			'type' => 'unknown',
			'slug' => 'unknown',
		];
	}

	/**
	 * Resolve human-readable plugin name from directory slug.
	 *
	 * @param string $slug Plugin folder or file slug.
	 *
	 * @return string
	 */
	private static function resolve_plugin_name( string $slug ): string {
		if ( ! function_exists( 'get_plugins' ) && defined( 'ABSPATH' ) && is_readable( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( function_exists( 'get_plugins' ) ) {
			foreach ( get_plugins() as $plugin_file => $data ) {
				if ( 0 === strpos( $plugin_file, $slug . '/' ) || $plugin_file === $slug ) {
					return ! empty( $data['Name'] ) ? (string) $data['Name'] : $slug;
				}
			}
		}

		return ucwords( str_replace( [ '-', '_' ], ' ', $slug ) );
	}

	/**
	 * Check whether a plugin is active (handles single-site & network-activated plugins).
	 *
	 * @param string $plugin_basename Plugin basename (folder/file.php).
	 *
	 * @return bool
	 */
	public static function is_plugin_activated( string $plugin_basename ): bool {
		if ( ! function_exists( 'is_plugin_active' ) && defined( 'ABSPATH' ) && is_readable( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return function_exists( 'is_plugin_active' ) && is_plugin_active( $plugin_basename );
	}

	/**
	 * Return admin URL respecting network-wide multisite mode.
	 *
	 * @param string $path Relative admin path.
	 *
	 * @return string
	 */
	public static function admin_url( string $path = '' ): string {
		return self::use_global_plugin_settings() ? network_admin_url( $path ) : admin_url( $path );
	}
}
