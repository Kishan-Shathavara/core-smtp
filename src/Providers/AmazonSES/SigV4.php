<?php
/**
 * Pure PHP AWS Signature Version 4 signer for Amazon SES v2 REST API.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\AmazonSES;

use CoreSMTP\Helpers\Helpers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Signs and dispatches AWS SES v2 HTTP requests without external SDK bloat.
 */
class SigV4 {

	/**
	 * Sign and execute an AWS SES v2 REST request via WordPress HTTP API.
	 *
	 * @param string $method     HTTP method (`GET`, `POST`, `DELETE`).
	 * @param string $region     AWS region (e.g. `us-east-1`).
	 * @param string $path       URI path starting with `/`.
	 * @param string $access_key IAM Access Key ID.
	 * @param string $secret_key IAM Secret Access Key.
	 * @param string $body       Raw JSON request body.
	 * @param string $query      Canonical query string (sorted, RFC 3986 encoded).
	 *
	 * @return array|\WP_Error wp_remote_request() response.
	 */
	public static function request(
		string $method,
		string $region,
		string $path,
		string $access_key,
		string $secret_key,
		string $body = '',
		string $query = ''
	) {
		$service = 'ses';
		$host    = "email.{$region}.amazonaws.com";
		$method  = strtoupper( $method );
		$amz_dt  = gmdate( 'Ymd\THis\Z' );
		$date    = substr( $amz_dt, 0, 8 );

		$payload_hash      = hash( 'sha256', $body );
		$canonical_headers = "host:{$host}\nx-amz-date:{$amz_dt}\n";
		$signed_headers    = 'host;x-amz-date';

		$canonical_request = implode(
			"\n",
			[
				$method,
				$path,
				$query,
				$canonical_headers,
				$signed_headers,
				$payload_hash,
			]
		);

		$scope          = "{$date}/{$region}/{$service}/aws4_request";
		$string_to_sign = implode(
			"\n",
			[
				'AWS4-HMAC-SHA256',
				$amz_dt,
				$scope,
				hash( 'sha256', $canonical_request ),
			]
		);

		$k_date    = hash_hmac( 'sha256', $date, 'AWS4' . $secret_key, true );
		$k_region  = hash_hmac( 'sha256', $region, $k_date, true );
		$k_service = hash_hmac( 'sha256', $service, $k_region, true );
		$k_signing = hash_hmac( 'sha256', 'aws4_request', $k_service, true );
		$signature = hash_hmac( 'sha256', $string_to_sign, $k_signing );

		$authorization = sprintf(
			'AWS4-HMAC-SHA256 Credential=%s/%s, SignedHeaders=%s, Signature=%s',
			$access_key,
			$scope,
			$signed_headers,
			$signature
		);

		$url     = "https://{$host}{$path}" . ( '' !== $query ? "?{$query}" : '' );
		$headers = [
			'Host'          => $host,
			'X-Amz-Date'    => $amz_dt,
			'Authorization' => $authorization,
			'Accept'        => 'application/json',
		];
		if ( '' !== $body ) {
			$headers['Content-Type'] = 'application/json';
		}

		return wp_safe_remote_request(
			$url,
			[
				'method'     => $method,
				'timeout'    => 30,
				'headers'    => $headers,
				'body'       => $body,
				'user-agent' => Helpers::get_default_user_agent(),
			]
		);
	}
}
