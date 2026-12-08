<?php
/**
 * Direct Microsoft Graph OAuth2 handler.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\Outlook;

use CoreSMTP\Helpers\Helpers;
use CoreSMTP\Providers\AuthAbstract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure PHP Microsoft Identity v2.0 OAuth2 client.
 */
class Auth extends AuthAbstract {

	protected string $provider_slug = 'outlook';

	const AUTH_URL  = 'https://login.microsoftonline.com/common/oauth2/v2.0/authorize';
	const TOKEN_URL = 'https://login.microsoftonline.com/common/oauth2/v2.0/token';
	const SCOPES    = 'https://graph.microsoft.com/Mail.Send https://graph.microsoft.com/Mail.Send.Shared https://graph.microsoft.com/Mail.ReadWrite https://graph.microsoft.com/User.Read offline_access';

	/**
	 * {@inheritDoc}
	 */
	public function get_auth_url(): string {
		$client_id = (string) $this->options->get( 'outlook', 'client_id', '' );
		if ( '' === $client_id ) {
			return '';
		}

		return $this->build_auth_url(
			self::AUTH_URL,
			[
				'client_id'     => $client_id,
				'response_type' => 'code',
				'redirect_uri'  => $this->get_redirect_uri(),
				'response_mode' => 'query',
				'scope'         => self::SCOPES,
				'state'         => $this->create_oauth_state(),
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
					'client_id'     => (string) $this->options->get( 'outlook', 'client_id', '' ),
					'client_secret' => (string) $this->options->get( 'outlook', 'client_secret', '' ),
					'code'          => $code,
					'redirect_uri'  => $this->get_redirect_uri(),
					'grant_type'    => 'authorization_code',
					'scope'         => self::SCOPES,
				],
			]
		);

		if ( is_wp_error( $response ) ) {
			return [ 'ok' => false, 'error' => $response->get_error_message() ];
		}

		$data = Helpers::json_decode_safe( wp_remote_retrieve_body( $response ) ) ?? [];
		if ( ! empty( $data['access_token'] ) ) {
			$this->save_token_data( $data );
			$this->fetch_and_save_user_details( (string) $data['access_token'] );
			return [ 'ok' => true ];
		}

		return [ 'ok' => false, 'error' => (string) ( $data['error_description'] ?? $data['error'] ?? __( 'Microsoft OAuth failed.', 'core-smtp' ) ) ];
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
					'client_id'     => (string) $this->options->get( 'outlook', 'client_id', '' ),
					'client_secret' => (string) $this->options->get( 'outlook', 'client_secret', '' ),
					'refresh_token' => $refresh_token,
					'grant_type'    => 'refresh_token',
					'scope'         => self::SCOPES,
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
	 * Fetch Microsoft Graph user profile displayName/mail for UI badge.
	 *
	 * @param string $token Access token.
	 */
	private function fetch_and_save_user_details( string $token ): void {
		$resp = wp_safe_remote_get(
			'https://graph.microsoft.com/v1.0/me',
			[
				'timeout' => 15,
				'headers' => [ 'Authorization' => 'Bearer ' . $token ],
			]
		);
		if ( ! is_wp_error( $resp ) && 200 === (int) wp_remote_retrieve_response_code( $resp ) ) {
			$me = Helpers::json_decode_safe( wp_remote_retrieve_body( $resp ) ) ?? [];
			$this->options->set(
				[
					'outlook' => [
						'user_details' => [
							'email' => (string) ( $me['mail'] ?? $me['userPrincipalName'] ?? '' ),
							'name'  => (string) ( $me['displayName'] ?? '' ),
						],
					],
				]
			);
		}
	}
}
