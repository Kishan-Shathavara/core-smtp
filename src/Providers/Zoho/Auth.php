<?php
/**
 * Direct Zoho Mail OAuth2 handler across 7 data center regions.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\Zoho;

use CoreSMTP\Helpers\Helpers;
use CoreSMTP\Providers\AuthAbstract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure PHP Zoho OAuth2 client.
 */
class Auth extends AuthAbstract {

	protected string $provider_slug = 'zoho';

	const DOMAINS = [
		'com'    => 'US (.com)',
		'eu'     => 'Europe (.eu)',
		'in'     => 'India (.in)',
		'com.cn' => 'China (.com.cn)',
		'com.au' => 'Australia (.com.au)',
		'jp'     => 'Japan (.jp)',
		'ca'     => 'Canada (.ca / zohocloud.ca)',
	];

	const SCOPES = 'ZohoMail.messages.CREATE,ZohoMail.accounts.READ';

	/**
	 * Build base host prefix (`zohocloud.ca` for Canada, `zoho.<domain>` otherwise).
	 */
	public function get_base_domain(): string {
		$domain = (string) $this->options->get( 'zoho', 'domain', 'com' );
		if ( ! isset( self::DOMAINS[ $domain ] ) ) {
			$domain = 'com';
		}
		return 'ca' === $domain ? 'zohocloud.ca' : 'zoho.' . $domain;
	}

	public function get_auth_url(): string {
		$client_id = (string) $this->options->get( 'zoho', 'client_id', '' );
		if ( '' === $client_id ) {
			return '';
		}
		return add_query_arg(
			[
				'client_id'     => $client_id,
				'response_type' => 'code',
				'redirect_uri'  => $this->get_redirect_uri(),
				'scope'         => self::SCOPES,
				'access_type'   => 'offline',
				'prompt'        => 'consent',
				'state'         => $this->create_oauth_state(),
			],
			'https://accounts.' . $this->get_base_domain() . '/oauth/v2/auth'
		);
	}

	public function handle_callback( string $code ): array {
		$resp = wp_safe_remote_post(
			'https://accounts.' . $this->get_base_domain() . '/oauth/v2/token',
			[
				'timeout' => 20,
				'body'    => [
					'code'          => $code,
					'client_id'     => (string) $this->options->get( 'zoho', 'client_id', '' ),
					'client_secret' => (string) $this->options->get( 'zoho', 'client_secret', '' ),
					'redirect_uri'  => $this->get_redirect_uri(),
					'grant_type'    => 'authorization_code',
				],
			]
		);

		if ( is_wp_error( $resp ) ) {
			return [ 'ok' => false, 'error' => $resp->get_error_message() ];
		}

		$data = Helpers::json_decode_safe( wp_remote_retrieve_body( $resp ) ) ?? [];
		if ( ! empty( $data['access_token'] ) ) {
			$this->save_token_data( $data );
			$this->fetch_and_save_account_details( (string) $data['access_token'] );
			return [ 'ok' => true ];
		}

		return [ 'ok' => false, 'error' => (string) ( $data['error'] ?? __( 'Zoho OAuth failed.', 'core-smtp' ) ) ];
	}

	public function refresh_access_token( string $refresh_token ): array {
		$resp = wp_safe_remote_post(
			'https://accounts.' . $this->get_base_domain() . '/oauth/v2/token',
			[
				'timeout' => 20,
				'body'    => [
					'refresh_token' => $refresh_token,
					'client_id'     => (string) $this->options->get( 'zoho', 'client_id', '' ),
					'client_secret' => (string) $this->options->get( 'zoho', 'client_secret', '' ),
					'grant_type'    => 'refresh_token',
				],
			]
		);

		if ( is_wp_error( $resp ) ) {
			return [];
		}

		$data = Helpers::json_decode_safe( wp_remote_retrieve_body( $resp ) ) ?? [];
		if ( ! empty( $data['access_token'] ) ) {
			return $this->save_token_data( $data );
		}

		return [];
	}

	/**
	 * Fetch primary Zoho accountId and email address.
	 *
	 * @param string $token OAuth access token.
	 */
	private function fetch_and_save_account_details( string $token ): void {
		$resp = wp_safe_remote_get(
			'https://mail.' . $this->get_base_domain() . '/api/accounts',
			[
				'timeout' => 15,
				'headers' => [ 'Authorization' => 'Zoho-oauthtoken ' . $token ],
			]
		);
		if ( ! is_wp_error( $resp ) && 200 === (int) wp_remote_retrieve_response_code( $resp ) ) {
			$data    = Helpers::json_decode_safe( wp_remote_retrieve_body( $resp ) ) ?? [];
			$account = $data['data'][0] ?? [];
			if ( ! empty( $account['accountId'] ) ) {
				$this->options->set(
					[
						'zoho' => [
							'user_details' => [
								'account_id' => (string) $account['accountId'],
								'email'      => (string) ( $account['primaryEmailAddress'] ?? '' ),
								'name'       => (string) ( $account['displayName'] ?? '' ),
							],
						],
					]
				);
			}
		}
	}
}
