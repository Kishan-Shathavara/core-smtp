<?php
/**
 * Local DNS Domain Checker (MX, SPF, DKIM, DMARC) using PHP dns_get_record().
 *
 * Replaces external third-party domain-check APIs with direct DNS inspection.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Inspects MX, SPF, DKIM, and DMARC DNS records locally for a sending email or domain.
 */
class DomainChecker {

	/**
	 * Common DKIM selectors to probe if none is specified.
	 */
	const COMMON_DKIM_SELECTORS = [ 'default', 'selector1', 'google', 'k1', 's1', 'mail', 'resend', 'smtp' ];

	/**
	 * Run DNS checks for an email address or domain.
	 *
	 * @param string $email_or_domain From email address or domain name.
	 * @param string $dkim_selector   Optional explicit DKIM selector.
	 *
	 * @return array{domain: string, success: bool, checks: array<string, array{state: string, title: string, message: string, records: string[]}>}
	 */
	public function check( string $email_or_domain, string $dkim_selector = '' ): array {
		$domain = $this->extract_domain( $email_or_domain );
		if ( '' === $domain ) {
			return [
				'domain'        => '',
				'success'       => false,
				'status'        => 'issue',
				'passed_count'  => 0,
				'issue_count'   => 1,
				'error_count'   => 1,
				'warning_count' => 0,
				'error'         => __( 'Please enter a valid domain name (e.g. example.com) or email address (e.g. user@example.com).', 'core-smtp' ),
				'checks'        => [],
			];
		}

		$checks = [
			'mx'    => $this->check_mx( $domain ),
			'spf'   => $this->check_spf( $domain ),
			'dkim'  => $this->check_dkim( $domain, $dkim_selector ),
			'dmarc' => $this->check_dmarc( $domain ),
		];

		$passed_count  = 0;
		$warning_count = 0;
		$error_count   = 0;
		foreach ( $checks as $c ) {
			if ( 'ok' === $c['state'] ) {
				++$passed_count;
			} elseif ( 'error' === $c['state'] ) {
				++$error_count;
			} else {
				++$warning_count;
			}
		}
		$issue_count = $error_count + $warning_count;

		return [
			'domain'        => $domain,
			'success'       => 0 === $error_count,
			'status'        => 0 === $issue_count ? 'pass' : 'issue',
			'passed_count'  => $passed_count,
			'issue_count'   => $issue_count,
			'error_count'   => $error_count,
			'warning_count' => $warning_count,
			'checks'        => $checks,
		];
	}

	/**
	 * Strictly validate raw user input from the Local DNS Domain Checker UI / REST API.
	 *
	 * Rejects full URLs (http://, https://, paths), malformed emails, and invalid domains,
	 * while returning a suggested clean domain if a valid hostname can be extracted from a URL.
	 *
	 * @param string $input         Raw domain or email entered by user.
	 * @param string $dkim_selector Optional explicit DKIM selector.
	 *
	 * @return array{valid: bool, domain: string, suggested_domain: string, error: string}
	 */
	public function validate_input( string $input, string $dkim_selector = '' ): array {
		$raw = trim( $input );
		if ( '' === $raw ) {
			return [
				'valid'            => false,
				'domain'           => '',
				'suggested_domain' => '',
				'error'            => __( 'Please enter a domain name (e.g. example.com) or email address (e.g. user@example.com).', 'core-smtp' ),
			];
		}

		if ( preg_match( '/\s/', $raw ) ) {
			return [
				'valid'            => false,
				'domain'           => '',
				'suggested_domain' => '',
				'error'            => __( 'Spaces are not allowed. Enter a domain name (e.g. example.com) or email address.', 'core-smtp' ),
			];
		}

		// Reject URLs, schemes, ports, paths, or query/fragment tokens explicitly so users know what format to enter.
		if ( preg_match( '#^[a-z][a-z0-9+\-.]*://|[/\?\#:]#i', $raw ) ) {
			$suggested = $this->extract_domain( $raw );
			return [
				'valid'            => false,
				'domain'           => '',
				'suggested_domain' => $suggested,
				'error'            => '' !== $suggested
					? sprintf(
						/* translators: %s: Suggested plain domain name (e.g. example.com). */
						__( 'Do not enter full URLs (http://, https://, or trailing paths). Enter only the domain name, e.g. %s.', 'core-smtp' ),
						$suggested
					)
					: __( 'URLs and paths are not accepted. Enter only a domain name (e.g. example.com) or email address (e.g. user@example.com).', 'core-smtp' ),
			];
		}

		if ( false !== strpos( $raw, '@' ) ) {
			if ( ! is_email( $raw ) ) {
				return [
					'valid'            => false,
					'domain'           => '',
					'suggested_domain' => '',
					'error'            => __( 'Please enter a valid email address (e.g. user@example.com) or plain domain name (e.g. example.com).', 'core-smtp' ),
				];
			}
			$parts  = explode( '@', strtolower( $raw ) );
			$domain = trim( (string) end( $parts ), '.' );
		} else {
			$domain = trim( strtolower( $raw ), '.' );
		}

		if ( ! $this->is_valid_domain( $domain ) ) {
			return [
				'valid'            => false,
				'domain'           => '',
				'suggested_domain' => '',
				'error'            => __( 'Please enter a valid domain name with a TLD (e.g. example.com) or email address (e.g. user@example.com).', 'core-smtp' ),
			];
		}

		$selector = trim( $dkim_selector );
		if ( '' !== $selector && ! preg_match( '/^[a-zA-Z0-9._-]+$/', $selector ) ) {
			return [
				'valid'            => false,
				'domain'           => '',
				'suggested_domain' => '',
				'error'            => __( 'DKIM selector may only contain letters, numbers, dots, hyphens, and underscores.', 'core-smtp' ),
			];
		}

		return [
			'valid'            => true,
			'domain'           => $domain,
			'suggested_domain' => '',
			'error'            => '',
		];
	}

	/**
	 * Check whether a normalized hostname is a valid public-format domain with a TLD.
	 *
	 * @param string $domain Normalized lowercase hostname.
	 *
	 * @return bool
	 */
	public function is_valid_domain( string $domain ): bool {
		if ( '' === $domain || strlen( $domain ) > 253 || false === strpos( $domain, '.' ) ) {
			return false;
		}
		if ( false === filter_var( $domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME ) ) {
			return false;
		}
		$labels = explode( '.', $domain );
		$tld    = (string) end( $labels );
		return (bool) preg_match( '/^(?:[a-z]{2,63}|xn--[a-z0-9]{2,59})$/i', $tld );
	}

	/**
	 * Extract normalized domain name from an email address, URL, or domain string.
	 *
	 * @param string $input Email, URL, or domain.
	 *
	 * @return string Valid lowercase domain name or empty string if invalid.
	 */
	public function extract_domain( string $input ): string {
		$input = trim( strtolower( $input ) );
		if ( '' === $input ) {
			return '';
		}

		if ( false !== strpos( $input, '@' ) && ! preg_match( '#^[a-z][a-z0-9+\-.]*://#i', $input ) ) {
			$parts = explode( '@', $input );
			$input = (string) end( $parts );
		} elseif ( preg_match( '#^[a-z][a-z0-9+\-.]*://#i', $input ) || false !== strpos( $input, '/' ) || false !== strpos( $input, ':' ) ) {
			$to_parse = preg_match( '#^[a-z][a-z0-9+\-.]*://#i', $input ) ? $input : 'https://' . ltrim( $input, '/' );
			$host     = wp_parse_url( $to_parse, PHP_URL_HOST );
			$input    = is_string( $host ) ? $host : '';
		}

		$input = trim( (string) preg_replace( '/[^a-z0-9.-]/', '', $input ), '.' );
		return $this->is_valid_domain( $input ) ? $input : '';
	}

	protected function query_dns( string $host, int $type ): array {
		if ( ! function_exists( 'dns_get_record' ) ) {
			return [];
		}
		$records = @dns_get_record( $host, $type );
		return is_array( $records ) ? $records : [];
	}

	private function check_mx( string $domain ): array {
		$records = $this->query_dns( $domain, DNS_MX );
		$targets = [];
		foreach ( $records as $r ) {
			if ( ! empty( $r['target'] ) ) {
				$targets[] = (string) $r['target'] . ' (pri ' . (int) ( $r['pri'] ?? 0 ) . ')';
			}
		}
		if ( empty( $targets ) ) {
			return [
				'state'   => 'warning',
				'title'   => 'MX',
				'message' => __( 'No MX records found for this domain.', 'core-smtp' ),
				'records' => [],
			];
		}
		return [
			'state'   => 'ok',
			'title'   => 'MX',
			'message' => __( 'MX records found.', 'core-smtp' ),
			'records' => $targets,
		];
	}

	private function check_spf( string $domain ): array {
		$records = $this->query_dns( $domain, DNS_TXT );
		$spf     = [];
		foreach ( $records as $r ) {
			$txt = (string) ( $r['txt'] ?? '' );
			if ( 0 === stripos( trim( $txt ), 'v=spf1' ) ) {
				$spf[] = $txt;
			}
		}
		if ( empty( $spf ) ) {
			return [
				'state'   => 'error',
				'title'   => 'SPF',
				'message' => __( 'No SPF (v=spf1) TXT record found. Add an SPF record to authorize your mailer.', 'core-smtp' ),
				'records' => [],
			];
		}
		if ( count( $spf ) > 1 ) {
			return [
				'state'   => 'warning',
				'title'   => 'SPF',
				'message' => __( 'Multiple SPF records detected; RFC 7208 allows only one SPF TXT record per domain.', 'core-smtp' ),
				'records' => $spf,
			];
		}
		return [
			'state'   => 'ok',
			'title'   => 'SPF',
			'message' => __( 'Valid SPF record detected.', 'core-smtp' ),
			'records' => $spf,
		];
	}

	private function check_dkim( string $domain, string $explicit_selector = '' ): array {
		$selectors = '' !== trim( $explicit_selector ) ? [ trim( $explicit_selector ) ] : self::COMMON_DKIM_SELECTORS;
		$found     = [];

		foreach ( $selectors as $sel ) {
			$host    = $sel . '._domainkey.' . $domain;
			$records = $this->query_dns( $host, DNS_TXT );
			foreach ( $records as $r ) {
				$txt = (string) ( $r['txt'] ?? '' );
				if ( '' !== $txt ) {
					$found[] = "{$sel}._domainkey: " . substr( $txt, 0, 80 ) . ( strlen( $txt ) > 80 ? '...' : '' );
				}
			}
		}

		if ( empty( $found ) ) {
			return [
				'state'   => 'warning',
				'title'   => 'DKIM',
				'message' => __( 'No DKIM TXT record detected for common selectors. Configure your mailer DKIM CNAME/TXT records.', 'core-smtp' ),
				'records' => [],
			];
		}

		return [
			'state'   => 'ok',
			'title'   => 'DKIM',
			'message' => __( 'DKIM key record found.', 'core-smtp' ),
			'records' => $found,
		];
	}

	private function check_dmarc( string $domain ): array {
		$records = $this->query_dns( '_dmarc.' . $domain, DNS_TXT );
		$dmarc   = [];
		foreach ( $records as $r ) {
			$txt = (string) ( $r['txt'] ?? '' );
			if ( 0 === stripos( trim( $txt ), 'v=dmarc1' ) ) {
				$dmarc[] = $txt;
			}
		}
		if ( empty( $dmarc ) ) {
			return [
				'state'   => 'warning',
				'title'   => 'DMARC',
				'message' => __( 'No DMARC (_dmarc) TXT record found. Consider adding p=none or p=quarantine.', 'core-smtp' ),
				'records' => [],
			];
		}
		return [
			'state'   => 'ok',
			'title'   => 'DMARC',
			'message' => __( 'DMARC policy record found.', 'core-smtp' ),
			'records' => $dmarc,
		];
	}
}
