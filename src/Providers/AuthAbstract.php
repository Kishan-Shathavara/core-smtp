<?php
/**
 * OAuth2 / Provider Auth contract and base class.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers;

use CoreSMTP\Connections\ConnectionInterface;
use CoreSMTP\Helpers\WP;
use CoreSMTP\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared OAuth2 token persistence & state validation for Gmail, Outlook, and Zoho.
 */
abstract class AuthAbstract {

	protected ConnectionInterface $connection;
	protected Options $options;
	protected string $provider_slug = '';

	/**
	 * Constructor.
	 *
	 * @param ConnectionInterface $connection Connection instance.
	 */
	public function __construct( ConnectionInterface $connection ) {
		$this->connection = $connection;
		$this->options    = $connection->get_options();
	}

	/**
	 * Build the OAuth redirect URI pointing back to Core SMTP's Auth tab.
	 *
	 * @return string
	 */
	public function get_redirect_uri(): string {
		return add_query_arg(
			[
				'page' => 'core-smtp',
				'tab'  => 'auth',
			],
			WP::admin_url( 'admin.php' )
		);
	}

	/**
	 * Build state parameter embedding CSRF nonce, provider slug, and connection ID.
	 *
	 * @return string
	 */
	public function create_oauth_state(): string {
		$nonce = wp_create_nonce( 'core_smtp_oauth_' . $this->provider_slug );
		return $this->provider_slug . '|' . $nonce . '|' . $this->connection->get_id();
	}

	/**
	 * Check whether valid OAuth tokens are stored.
	 *
	 * @return bool
	 */
	public function is_connected(): bool {
		$token = $this->options->get( $this->provider_slug, 'access_token', [] );
		return is_array( $token ) && ! empty( $token['access_token'] );
	}

	/**
	 * Remove stored OAuth tokens.
	 */
	public function disconnect(): void {
		$this->options->set(
			[
				$this->provider_slug => [
					'access_token' => [],
					'user_details' => [],
				],
			]
		);
	}

	/**
	 * Return stored access token, refreshing automatically if expired.
	 *
	 * @return string
	 */
	public function get_valid_access_token(): string {
		$token = $this->options->get( $this->provider_slug, 'access_token', [] );
		if ( ! is_array( $token ) || empty( $token['access_token'] ) ) {
			return '';
		}

		$expires_at = (int) ( $token['expires_at'] ?? 0 );
		if ( $expires_at > 0 && time() >= ( $expires_at - 120 ) && ! empty( $token['refresh_token'] ) ) {
			$refreshed = $this->refresh_access_token( (string) $token['refresh_token'] );
			if ( ! empty( $refreshed['access_token'] ) ) {
				return (string) $refreshed['access_token'];
			}
		}

		return (string) $token['access_token'];
	}

	/**
	 * Build an RFC 3986 percent-encoded OAuth authorization URL so nested `&` in redirect_uri are preserved.
	 *
	 * @param string               $base_url OAuth authorize endpoint.
	 * @param array<string, mixed> $params   Query parameters.
	 *
	 * @return string
	 */
	protected function build_auth_url( string $base_url, array $params ): string {
		return $base_url . '?' . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
	}

	/**
	 * Persist token payload safely (preserving existing refresh_token if omitted on refresh).
	 *
	 * @param array<string, mixed> $token_data Raw OAuth token response.
	 *
	 * @return array<string, mixed>
	 */
	protected function save_token_data( array $token_data ): array {
		$existing = $this->options->get( $this->provider_slug, 'access_token', [] );
		if ( empty( $token_data['refresh_token'] ) && is_array( $existing ) && ! empty( $existing['refresh_token'] ) ) {
			$token_data['refresh_token'] = $existing['refresh_token'];
		}
		if ( isset( $token_data['expires_in'] ) ) {
			$token_data['expires_at'] = time() + max( 60, (int) $token_data['expires_in'] - 60 );
		}

		$this->options->set(
			[
				$this->provider_slug => [
					'access_token' => $token_data,
				],
			]
		);

		return $token_data;
	}

	abstract public function get_auth_url(): string;
	abstract public function handle_callback( string $code ): array;
	abstract public function refresh_access_token( string $refresh_token ): array;
}
