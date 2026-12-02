<?php
/**
 * General utility helpers for Core SMTP.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Helpers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Miscellaneous formatting, address, HTTP, and URL helpers.
 */
class Helpers {

	/**
	 * Default User-Agent string sent in outbound HTTP requests.
	 *
	 * @return string
	 */
	public static function get_default_user_agent(): string {
		$ver = defined( 'CORE_SMTP_VERSION' ) ? CORE_SMTP_VERSION : '1.0.0';
		return 'CoreSMTP/' . $ver . '; WordPress/' . get_bloginfo( 'version' ) . '; ' . home_url();
	}

	/**
	 * Format an email + optional name pair as RFC 5322 string.
	 *
	 * @param string $email Email address.
	 * @param string $name  Optional display name.
	 *
	 * @return string
	 */
	public static function format_email_address( string $email, string $name = '' ): string {
		$email = trim( $email );
		$name  = trim( str_replace( [ '"', "\r", "\n" ], '', $name ) );
		if ( '' === $name ) {
			return $email;
		}
		return sprintf( '"%s" <%s>', $name, $email );
	}

	/**
	 * Check if a string is valid JSON and return decoded value or null.
	 *
	 * @param string $json Raw JSON string.
	 * @param bool   $assoc Return associative array when true.
	 *
	 * @return mixed
	 */
	public static function json_decode_safe( string $json, bool $assoc = true ) {
		if ( '' === trim( $json ) ) {
			return null;
		}
		$decoded = json_decode( $json, $assoc );
		return JSON_ERROR_NONE === json_last_error() ? $decoded : null;
	}

	/**
	 * Base64url encode (RFC 4648).
	 *
	 * @param string $data Raw bytes.
	 *
	 * @return string
	 */
	public static function base64url_encode( string $data ): string {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Base64url decode (RFC 4648).
	 *
	 * @param string $data Encoded string.
	 *
	 * @return string
	 */
	public static function base64url_decode( string $data ): string {
		$remainder = strlen( $data ) % 4;
		if ( $remainder ) {
			$data .= str_repeat( '=', 4 - $remainder );
		}
		$decoded = base64_decode( strtr( $data, '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		return false === $decoded ? '' : $decoded;
	}

	/**
	 * Validate a webhook URL and protect against SSRF (blocks link-local, loopback, private IPv4/IPv6 unless explicitly filtered).
	 *
	 * @param string $url               Target URL.
	 * @param bool   $allow_custom_port Whether non-80/443 ports are permitted.
	 *
	 * @return array{valid: bool, error?: string, host?: string, ips?: string[]}
	 */
	public static function validate_external_url( string $url, bool $allow_custom_port = false ): array {
		$parsed = wp_parse_url( $url );
		if ( empty( $parsed['scheme'] ) || empty( $parsed['host'] ) ) {
			return [ 'valid' => false, 'error' => __( 'Invalid webhook URL.', 'core-smtp' ) ];
		}

		$scheme = strtolower( $parsed['scheme'] );
		if ( ! in_array( $scheme, [ 'http', 'https' ], true ) ) {
			return [ 'valid' => false, 'error' => __( 'Only HTTP and HTTPS webhook URLs are supported.', 'core-smtp' ) ];
		}

		if ( ! $allow_custom_port && ! empty( $parsed['port'] ) && ! in_array( (int) $parsed['port'], [ 80, 443 ], true ) ) {
			return [ 'valid' => false, 'error' => __( 'Only ports 80 and 443 are permitted for this webhook.', 'core-smtp' ) ];
		}

		$host = trim( strtolower( $parsed['host'] ), '[]' );
		$ips  = [];

		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			$ips = [ $host ];
		} elseif ( function_exists( 'dns_get_record' ) ) {
			$a    = @dns_get_record( $host, DNS_A ) ?: [];
			$aaaa = @dns_get_record( $host, DNS_AAAA ) ?: [];
			foreach ( $a as $rec ) {
				if ( ! empty( $rec['ip'] ) ) {
					$ips[] = $rec['ip'];
				}
			}
			foreach ( $aaaa as $rec ) {
				if ( ! empty( $rec['ipv6'] ) ) {
					$ips[] = $rec['ipv6'];
				}
			}
		}

		if ( empty( $ips ) && function_exists( 'gethostbynamel' ) ) {
			$resolved = @gethostbynamel( $host );
			if ( is_array( $resolved ) ) {
				$ips = $resolved;
			}
		}

		$allow_private = (bool) apply_filters( 'core_smtp_allow_private_webhook_ips', false, $url, $host );

		foreach ( $ips as $ip ) {
			if ( self::is_link_local_ip( $ip ) ) {
				return [ 'valid' => false, 'error' => __( 'Link-local IP addresses (169.254.0.0/16, fe80::/10) are blocked.', 'core-smtp' ) ];
			}
			if ( ! $allow_private && ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
				return [ 'valid' => false, 'error' => __( 'Private or reserved IP addresses are blocked.', 'core-smtp' ) ];
			}
		}

		return [
			'valid' => true,
			'host'  => $host,
			'ips'   => $ips,
		];
	}

	/**
	 * Check whether an IPv4/IPv6 address falls in link-local range.
	 *
	 * @param string $ip IP address.
	 *
	 * @return bool
	 */
	public static function is_link_local_ip( string $ip ): bool {
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			$long = ip2long( $ip );
			return false !== $long && ( $long & 0xFFFF0000 ) === 0xA9FE0000; // 169.254.0.0/16
		}
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			$bin = inet_pton( $ip );
			if ( false === $bin ) {
				return false;
			}
			// fe80::/10 -> first 10 bits are 1111111010
			return ( ord( $bin[0] ) === 0xFE ) && ( ( ord( $bin[1] ) & 0xC0 ) === 0x80 );
		}
		return false;
	}

	/**
	 * Format byte count into human-readable units.
	 *
	 * @param int $bytes Size in bytes.
	 *
	 * @return string
	 */
	public static function format_bytes( int $bytes ): string {
		if ( $bytes < 1024 ) {
			return $bytes . ' B';
		}
		$units = [ 'KB', 'MB', 'GB' ];
		$value = $bytes / 1024;
		$idx   = 0;
		while ( $value >= 1024 && $idx < count( $units ) - 1 ) {
			$value /= 1024;
			$idx++;
		}
		return round( $value, 1 ) . ' ' . $units[ $idx ];
	}
}
