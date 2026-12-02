<?php
/**
 * Amazon SES regions & verified identities manager.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\AmazonSES;

use CoreSMTP\Connections\ConnectionInterface;
use CoreSMTP\Helpers\Helpers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages AWS SES regions and verified domain/email identities via SES v2 REST API.
 */
class Auth {

	private ConnectionInterface $connection;

	public function __construct( ConnectionInterface $connection ) {
		$this->connection = $connection;
	}

	/**
	 * Supported AWS SES regions (all 21 regions).
	 *
	 * @return array<string, string>
	 */
	public static function get_regions(): array {
		return [
			'us-east-1'      => 'US East (N. Virginia)',
			'us-east-2'      => 'US East (Ohio)',
			'us-west-1'      => 'US West (N. California)',
			'us-west-2'      => 'US West (Oregon)',
			'eu-west-1'      => 'Europe (Ireland)',
			'eu-west-2'      => 'Europe (London)',
			'eu-west-3'      => 'Europe (Paris)',
			'eu-central-1'   => 'Europe (Frankfurt)',
			'eu-north-1'     => 'Europe (Stockholm)',
			'eu-south-1'     => 'Europe (Milan)',
			'ap-south-1'     => 'Asia Pacific (Mumbai)',
			'ap-northeast-1' => 'Asia Pacific (Tokyo)',
			'ap-northeast-2' => 'Asia Pacific (Seoul)',
			'ap-northeast-3' => 'Asia Pacific (Osaka)',
			'ap-southeast-1' => 'Asia Pacific (Singapore)',
			'ap-southeast-2' => 'Asia Pacific (Sydney)',
			'af-south-1'     => 'Africa (Cape Town)',
			'ca-central-1'   => 'Canada (Central)',
			'me-south-1'     => 'Middle East (Bahrain)',
			'sa-east-1'      => 'South America (Sao Paulo)',
			'us-gov-west-1'  => 'AWS GovCloud (US-West)',
		];
	}

	/**
	 * List verified SES identities.
	 *
	 * @return array{ok: bool, identities: array<int, array<string, mixed>>, error?: string}
	 */
	public function list_identities(): array {
		$opts   = $this->connection->get_options();
		$key    = (string) $opts->get( 'amazonses', 'client_id', '' );
		$secret = (string) $opts->get( 'amazonses', 'client_secret', '' );
		$region = (string) $opts->get( 'amazonses', 'region', 'us-east-1' );

		$resp = SigV4::request( 'GET', $region, '/v2/email/identities', $key, $secret, '', 'PageSize=50' );
		if ( is_wp_error( $resp ) ) {
			return [ 'ok' => false, 'identities' => [], 'error' => $resp->get_error_message() ];
		}

		$code = (int) wp_remote_retrieve_response_code( $resp );
		$data = Helpers::json_decode_safe( wp_remote_retrieve_body( $resp ) ) ?? [];
		if ( 200 !== $code ) {
			return [ 'ok' => false, 'identities' => [], 'error' => (string) ( $data['message'] ?? $data['Message'] ?? "HTTP {$code}" ) ];
		}

		return [
			'ok'         => true,
			'identities' => is_array( $data['EmailIdentities'] ?? null ) ? $data['EmailIdentities'] : [],
		];
	}

	/**
	 * Register a domain or email identity for verification.
	 *
	 * @param string $identity Domain or email address.
	 *
	 * @return array<string, mixed>
	 */
	public function create_identity( string $identity ): array {
		$opts   = $this->connection->get_options();
		$key    = (string) $opts->get( 'amazonses', 'client_id', '' );
		$secret = (string) $opts->get( 'amazonses', 'client_secret', '' );
		$region = (string) $opts->get( 'amazonses', 'region', 'us-east-1' );

		$body = wp_json_encode( [ 'EmailIdentity' => $identity ] );
		$resp = SigV4::request( 'POST', $region, '/v2/email/identities', $key, $secret, $body );
		if ( is_wp_error( $resp ) ) {
			return [ 'ok' => false, 'error' => $resp->get_error_message() ];
		}
		$code = (int) wp_remote_retrieve_response_code( $resp );
		$data = Helpers::json_decode_safe( wp_remote_retrieve_body( $resp ) ) ?? [];
		if ( $code >= 200 && $code < 300 ) {
			return [ 'ok' => true, 'data' => $data ];
		}
		return [ 'ok' => false, 'error' => (string) ( $data['message'] ?? $data['Message'] ?? "HTTP {$code}" ) ];
	}

	/**
	 * Delete a verified SES identity.
	 *
	 * @param string $identity Domain or email address.
	 *
	 * @return bool
	 */
	public function delete_identity( string $identity ): bool {
		$opts   = $this->connection->get_options();
		$key    = (string) $opts->get( 'amazonses', 'client_id', '' );
		$secret = (string) $opts->get( 'amazonses', 'client_secret', '' );
		$region = (string) $opts->get( 'amazonses', 'region', 'us-east-1' );

		$resp = SigV4::request( 'DELETE', $region, '/v2/email/identities/' . rawurlencode( $identity ), $key, $secret );
		return ! is_wp_error( $resp ) && 200 === (int) wp_remote_retrieve_response_code( $resp );
	}
}
