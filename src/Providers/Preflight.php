<?php
/**
 * Unified connection & credential preflight checker.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers;

use CoreSMTP\Connections\ConnectionInterface;
use CoreSMTP\Helpers\Helpers;
use CoreSMTP\Providers\AmazonSES\Auth as SESAuth;
use CoreSMTP\Providers\SMTP\Preflight as SMTPPreflight;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validates SMTP sockets, AWS SigV4 credentials, OAuth tokens, and API keys before sending.
 */
class Preflight {

	/**
	 * Run preflight diagnostics for a given connection.
	 *
	 * @param ConnectionInterface $connection Connection instance.
	 *
	 * @return array{ok: bool, code: string, message: string, warnings: string[]}
	 */
	public function check( ConnectionInterface $connection ): array {
		$slug = $connection->get_mailer_slug();
		$opts = $connection->get_options();

		if ( 'smtp' === $slug ) {
			return ( new SMTPPreflight() )->run( $connection );
		}

		if ( 'amazonses' === $slug ) {
			$res = ( new SESAuth( $connection ) )->list_identities();
			return [
				'ok'       => $res['ok'],
				'code'     => $res['ok'] ? 'ok' : 'auth_failed',
				'message'  => $res['ok']
					? __( 'Amazon SES SigV4 credentials and region verified.', 'core-smtp' )
					: (string) ( $res['error'] ?? __( 'Amazon SES credential verification failed.', 'core-smtp' ) ),
				'warnings' => [],
			];
		}

		if ( in_array( $slug, [ 'gmail', 'outlook', 'zoho' ], true ) ) {
			$auth = Loader::get_auth( $slug, $connection );
			$ok   = $auth && $auth->is_connected();
			return [
				'ok'       => $ok,
				'code'     => $ok ? 'ok' : 'oauth_not_connected',
				'message'  => $ok
					? __( 'OAuth 2.0 connection is authorized.', 'core-smtp' )
					: __( 'OAuth 2.0 authorization has not been completed yet.', 'core-smtp' ),
				'warnings' => [],
			];
		}

		if ( 'mail' === $slug ) {
			return [
				'ok'       => true,
				'code'     => 'ok',
				'message'  => __( 'Default PHP mail() requires no external credentials.', 'core-smtp' ),
				'warnings' => [ __( 'PHP mail() lacks SMTP authentication and may have lower deliverability.', 'core-smtp' ) ],
			];
		}

		return $this->check_api_provider( $slug, $opts );
	}

	/**
	 * Probe API credentials using provider health/account/domain endpoints.
	 *
	 * @param string               $slug Mailer slug.
	 * @param \CoreSMTP\Options    $opts Connection options.
	 *
	 * @return array{ok: bool, code: string, message: string, warnings: string[]}
	 */
	private function check_api_provider( string $slug, \CoreSMTP\Options $opts ): array {
		$method  = 'GET';
		$headers = [ 'Accept' => 'application/json' ];
		$body    = null;
		$url     = '';

		switch ( $slug ) {
			case 'sendlayer':
				$url     = 'https://console.sendlayer.com/api/v1/webhooks';
				$headers['Authorization'] = 'Bearer ' . $opts->get( 'sendlayer', 'api_key', '' );
				break;
			case 'smtpcom':
				$channel = (string) $opts->get( 'smtpcom', 'channel', '' );
				$url     = 'https://api.smtp.com/v4/channels/' . rawurlencode( $channel );
				$headers['Authorization'] = 'Bearer ' . $opts->get( 'smtpcom', 'api_key', '' );
				break;
			case 'brevo':
				$url     = 'https://api.brevo.com/v3/account';
				$headers['api-key'] = (string) $opts->get( 'brevo', 'api_key', '' );
				break;
			case 'mailgun':
				$region = strtoupper( (string) $opts->get( 'mailgun', 'region', 'US' ) );
				$domain = (string) $opts->get( 'mailgun', 'domain', '' );
				$base   = 'EU' === $region ? 'https://api.eu.mailgun.net/v3/' : 'https://api.mailgun.net/v3/';
				$url    = $base . 'domains/' . rawurlencode( $domain );
				$headers['Authorization'] = 'Basic ' . base64_encode( 'api:' . $opts->get( 'mailgun', 'api_key', '' ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				break;
			case 'sendgrid':
				$url     = 'https://api.sendgrid.com/v3/scopes';
				$headers['Authorization'] = 'Bearer ' . $opts->get( 'sendgrid', 'api_key', '' );
				break;
			case 'postmark':
				$stream  = (string) $opts->get( 'postmark', 'message_stream', 'outbound' ) ?: 'outbound';
				$url     = 'https://api.postmarkapp.com/message-streams/' . rawurlencode( $stream );
				$headers['X-Postmark-Server-Token'] = (string) $opts->get( 'postmark', 'server_api_token', '' );
				break;
			case 'sparkpost':
				$sp_key = trim( (string) $opts->get( 'sparkpost', 'api_key', '' ) );
				$region = strtoupper( (string) $opts->get( 'sparkpost', 'region', 'US' ) );
				if ( SparkPost\Mailer::is_bird_key( $sp_key ) ) {
					$url                      = SparkPost\Mailer::get_bird_base_url( $sp_key, $region ) . '/email/messages';
					$headers['Authorization'] = 'Bearer ' . $sp_key;
				} else {
					$base                     = 'EU' === $region ? 'https://api.eu.sparkpost.com/api/v1' : 'https://api.sparkpost.com/api/v1';
					$url                      = $base . '/account';
					$headers['Authorization'] = $sp_key;
				}
				break;
			case 'mailersend':
				$url     = 'https://api.mailersend.com/v1/api-quota';
				$headers['Authorization'] = 'Bearer ' . $opts->get( 'mailersend', 'api_key', '' );
				break;
			case 'mailjet':
				$url     = 'https://api.mailjet.com/v3/REST/sender?CountOnly=1';
				$headers['Authorization'] = 'Basic ' . base64_encode( $opts->get( 'mailjet', 'api_key', '' ) . ':' . $opts->get( 'mailjet', 'secret_key', '' ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				break;
			case 'mandrill':
				$method  = 'POST';
				$url     = 'https://mandrillapp.com/api/1.0/users/ping2';
				$headers['Content-Type'] = 'application/json';
				$body    = wp_json_encode( [ 'key' => (string) $opts->get( 'mandrill', 'api_key', '' ) ] );
				break;
			case 'resend':
				$url     = 'https://api.resend.com/domains';
				$headers['Authorization'] = 'Bearer ' . $opts->get( 'resend', 'api_key', '' );
				break;
			case 'elasticemail':
				$url     = 'https://api.elasticemail.com/v4/statistics/channels';
				$headers['X-ElasticEmail-ApiKey'] = (string) $opts->get( 'elasticemail', 'api_key', '' );
				break;
			case 'smtp2go':
				$method  = 'POST';
				$url     = 'https://api.smtp2go.com/v3/api_keys/permissions';
				$headers['Content-Type']      = 'application/json';
				$headers['X-Smtp2go-Api-Key'] = (string) $opts->get( 'smtp2go', 'api_key', '' );
				$body    = '{}';
				break;
			default:
				return [ 'ok' => true, 'code' => 'skipped', 'message' => __( 'No preflight probe needed.', 'core-smtp' ), 'warnings' => [] ];
		}

		$resp = wp_safe_remote_request(
			$url,
			[
				'method'     => $method,
				'timeout'    => 15,
				'headers'    => $headers,
				'body'       => $body,
				'user-agent' => Helpers::get_default_user_agent(),
			]
		);

		if ( is_wp_error( $resp ) ) {
			return [ 'ok' => false, 'code' => 'request_failed', 'message' => $resp->get_error_message(), 'warnings' => [] ];
		}

		$code = (int) wp_remote_retrieve_response_code( $resp );
		if ( $code >= 200 && $code < 300 ) {
			return [ 'ok' => true, 'code' => 'ok', 'message' => __( 'API credentials verified successfully.', 'core-smtp' ), 'warnings' => [] ];
		}

		if ( 'mailgun' === $slug && 404 === $code ) {
			return [ 'ok' => false, 'code' => 'domain_or_region_mismatch', 'message' => __( 'Mailgun domain not found in selected region (US/EU).', 'core-smtp' ), 'warnings' => [] ];
		}

		$data = Helpers::json_decode_safe( wp_remote_retrieve_body( $resp ) ) ?? [];
		$msg  = (string) ( $data['message'] ?? $data['Message'] ?? $data['Error'] ?? $data['error']['message'] ?? $data['errors'][0]['message'] ?? sprintf( __( 'Credential check failed (HTTP %d).', 'core-smtp' ), $code ) );

		return [ 'ok' => false, 'code' => 'auth_failed', 'message' => $msg, 'warnings' => [] ];
	}
}
