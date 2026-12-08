<?php
/**
 * Sodium symmetric encryption helper for Core SMTP credentials.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Helpers;

use Exception;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Encrypts and decrypts sensitive settings using libsodium secretbox.
 */
class Crypto {

	/**
	 * Option name storing the base64-encoded secret key.
	 */
	const KEY_OPTION = 'core_smtp_mail_key';

	/**
	 * Encrypt a plaintext string.
	 *
	 * @param string $message Plaintext secret.
	 *
	 * @return string Base64-encoded nonce + ciphertext, or original message if encryption is disabled/unavailable.
	 */
	public static function encrypt( string $message ): string {
		if ( '' === $message ) {
			return '';
		}

		if ( apply_filters( 'core_smtp_helpers_crypto_stop', false ) ) {
			return $message;
		}

		if ( ! function_exists( 'sodium_crypto_secretbox' ) ) {
			return $message;
		}

		$key = self::get_secret_key( true );
		if ( empty( $key ) || strlen( $key ) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES ) {
			return $message;
		}

		try {
			$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$box   = sodium_crypto_secretbox( $message, $nonce, $key );
			$out   = base64_encode( $nonce . $box ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode

			if ( function_exists( 'sodium_memzero' ) ) {
				sodium_memzero( $message );
				sodium_memzero( $key );
			}

			return $out;
		} catch ( Exception $e ) {
			return $message;
		}
	}

	/**
	 * Decrypt an encrypted string. Falls back to returning the input if not encrypted.
	 *
	 * @param string $encrypted Encrypted payload or plaintext fallback.
	 *
	 * @return string
	 */
	public static function decrypt( string $encrypted ): string {
		if ( '' === $encrypted ) {
			return '';
		}

		if ( apply_filters( 'core_smtp_helpers_crypto_stop', false ) ) {
			return $encrypted;
		}

		if ( ! function_exists( 'sodium_crypto_secretbox_open' ) ) {
			return $encrypted;
		}

		$key = self::get_secret_key( false );
		if ( empty( $key ) || strlen( $key ) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES ) {
			return $encrypted;
		}

		$decoded = base64_decode( $encrypted, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( false === $decoded ) {
			return $encrypted;
		}

		$min_len = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES;
		$len     = function_exists( 'mb_strlen' ) ? mb_strlen( $decoded, '8bit' ) : strlen( $decoded );
		if ( $len < $min_len ) {
			return $encrypted;
		}

		$nonce      = function_exists( 'mb_substr' )
			? mb_substr( $decoded, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES, '8bit' )
			: substr( $decoded, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$ciphertext = function_exists( 'mb_substr' )
			? mb_substr( $decoded, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES, null, '8bit' )
			: substr( $decoded, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

		try {
			$plaintext = sodium_crypto_secretbox_open( $ciphertext, $nonce, $key );

			if ( function_exists( 'sodium_memzero' ) ) {
				sodium_memzero( $ciphertext );
				sodium_memzero( $key );
			}

			return false === $plaintext ? $encrypted : $plaintext;
		} catch ( Exception $e ) {
			return $encrypted;
		}
	}

	/**
	 * Retrieve or generate the secret encryption key.
	 *
	 * @param bool $create Whether to create and persist a key if missing.
	 *
	 * @return string Raw binary key.
	 */
	public static function get_secret_key( bool $create = false ): string {
		if ( defined( 'CORE_SMTP_CRYPTO_KEY' ) && is_string( CORE_SMTP_CRYPTO_KEY ) && '' !== CORE_SMTP_CRYPTO_KEY ) {
			return self::normalize_key_length( CORE_SMTP_CRYPTO_KEY );
		}

		$encoded = WP::use_global_plugin_settings()
			? get_blog_option( get_main_site_id(), self::KEY_OPTION, '' )
			: get_option( self::KEY_OPTION, '' );

		$encoded = apply_filters( 'core_smtp_helpers_crypto_get_secret_key', $encoded );

		if ( is_string( $encoded ) && '' !== $encoded ) {
			$decoded = base64_decode( $encoded, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			if ( false !== $decoded && strlen( $decoded ) === self::key_bytes() ) {
				return $decoded;
			}
		}

		if ( ! $create ) {
			return '';
		}

		$secret_key = function_exists( 'sodium_crypto_secretbox_keygen' )
			? sodium_crypto_secretbox_keygen()
			: random_bytes( self::key_bytes() );

		$encoded_new = base64_encode( $secret_key ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		if ( WP::use_global_plugin_settings() ) {
			update_blog_option( get_main_site_id(), self::KEY_OPTION, $encoded_new );
		} else {
			update_option( self::KEY_OPTION, $encoded_new, false );
		}

		return $secret_key;
	}

	/**
	 * Determine secretbox key length safely even if ext-sodium is disabled.
	 *
	 * @return int
	 */
	private static function key_bytes(): int {
		return defined( 'SODIUM_CRYPTO_SECRETBOX_KEYBYTES' ) ? (int) SODIUM_CRYPTO_SECRETBOX_KEYBYTES : 32;
	}

	/**
	 * Derive an exact 32-byte key if a custom constant string was provided.
	 *
	 * @param string $raw Raw key string.
	 *
	 * @return string
	 */
	private static function normalize_key_length( string $raw ): string {
		if ( strlen( $raw ) === self::key_bytes() ) {
			return $raw;
		}
		return hash( 'sha256', $raw, true );
	}
}
