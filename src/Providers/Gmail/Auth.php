<?php
/**
 * Direct Google / Gmail OAuth2 handler.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\Gmail;

use CoreSMTP\Helpers\Helpers;
use CoreSMTP\Providers\AuthAbstract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure PHP Google OAuth 2.0 client (authorize, token exchange, refresh, sendAs aliases).
 */
class Auth extends AuthAbstract {

	protected string $provider_slug = 'gmail';

	const AUTH_URL   = 'https://accounts.google.com/o/oauth2/v2/auth';
	const TOKEN_URL  = 'https://oauth2.googleapis.com/token';
	const SCOPE      = 'https://mail.google.com/';

	/**
	 * {@inheritDoc}
	 */
	public function get_auth_url(): string {
		$client_id = (string) $this->options->get( 'gmail', 'client_id', '' );
		if ( '' === $client_id ) {
			return '';
		}

		return $this->build_auth_url(
			self::AUTH_URL,
			[
				'client_id'              => $client_id,
				'redirect_uri'           => $this->get_redirect_uri(),
				'response_type'          => 'code',
				'scope'                  => self::SCOPE,
				'access_type'            => 'offline',
				'prompt'                 => 'consent',
				'include_granted_scopes' => 'true',
				'state'                  => $this->create_oauth_state(),
			]
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function handle_callback( string $code ): array {
		$response = wp_safe_remote_post(
			self::TOKEN_URL,
			[
				'timeout'    => 20,
				'user-agent' => Helpers::get_default_user_agent(),
				'body'       => [
					'code'          => $code,
					'client_id'     => (string) $this->options->get( 'gmail', 'client_id', '' ),
					'client_secret' => (string) $this->options->get( 'gmail', 'client_secret', '' ),
					'redirect_uri'  => $this->get_redirect_uri(),
					'grant_type'    => 'authorization_code',
				],
			]
		);

		if ( is_wp_error( $response ) ) {
			return [ 'ok' => false, 'error' => $response->get_error_message() ];
		}

		$data = Helpers::json_decode_safe( wp_remote_retrieve_body( $response ) ) ?? [];
		if ( ! empty( $data['access_token'] ) ) {
			$this->save_token_data( $data );
			return [ 'ok' => true ];
		}

		return [ 'ok' => false, 'error' => (string) ( $data['error_description'] ?? $data['error'] ?? __( 'OAuth token exchange failed.', 'core-smtp' ) ) ];
	}

	/**
	 * {@inheritDoc}
	 */
	public function refresh_access_token( string $refresh_token ): array {
		$response = wp_safe_remote_post(
			self::TOKEN_URL,
			[
				'timeout'    => 20,
				'user-agent' => Helpers::get_default_user_agent(),
				'body'       => [
					'refresh_token' => $refresh_token,
					'client_id'     => (string) $this->options->get( 'gmail', 'client_id', '' ),
					'client_secret' => (string) $this->options->get( 'gmail', 'client_secret', '' ),
					'grant_type'    => 'refresh_token',
				],
			]
		);

		if ( is_wp_error( $response ) ) {
			return [];
		}

		$data = Helpers::json_decode_safe( wp_remote_retrieve_body( $response ) ) ?? [];
		if ( ! empty( $data['access_token'] ) ) {
			return $this->save_token_data( $data );
		}

		return [];
	}

	/**
	 * Fetch verified Gmail Send-As aliases.
	 *
	 * @return string[]
	 */
	public function get_send_as_aliases(): array {
		$token = $this->get_valid_access_token();
		if ( '' === $token ) {
			return [];
		}

		$resp = wp_safe_remote_get(
			'https://gmail.googleapis.com/gmail/v1/users/me/settings/sendAs',
			[
				'timeout' => 15,
				'headers' => [ 'Authorization' => 'Bearer ' . $token ],
			]
		);

		if ( is_wp_error( $resp ) || 200 !== (int) wp_remote_retrieve_response_code( $resp ) ) {
			return [];
		}

		$data    = Helpers::json_decode_safe( wp_remote_retrieve_body( $resp ) ) ?? [];
		$aliases = [];
		foreach ( $data['sendAs'] ?? [] as $entry ) {
			if ( ! empty( $entry['sendAsEmail'] ) ) {
				$aliases[] = (string) $entry['sendAsEmail'];
			}
		}
		return $aliases;
	}
}
