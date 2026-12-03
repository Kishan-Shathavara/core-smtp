<?php
/**
 * Raw RFC 2822 email parser and Core SMTP logger for direct PHP `mail()` / sendmail relays.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Logs;

use CoreSMTP\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Parses raw RFC 2822 emails and persists non-CoreSMTP messages into Email Logs.
 */
class RawMailParser {

	/**
	 * Determine whether a raw RFC 2822 message was already sent via Core SMTP `MailCatcher`.
	 *
	 * @param string $raw Raw RFC 2822 email payload.
	 *
	 * @return bool
	 */
	public static function is_core_smtp_message( string $raw ): bool {
		$parsed = self::split_headers_and_body( $raw );
		foreach ( $parsed['header_map'] as $name => $values ) {
			if ( 'x-core-smtp-logged' === $name ) {
				return true;
			}
			if ( 'x-mailer' === $name ) {
				foreach ( $values as $v ) {
					if ( 0 === stripos( trim( $v ), 'CoreSMTP/Mailer/' ) ) {
						return true;
					}
				}
			}
		}
		return false;
	}

	/**
	 * Record a raw RFC 2822 email into `{prefix}core_smtp_logs` unless already logged by Core SMTP.
	 *
	 * @param string $raw        Raw RFC 2822 message from sendmail STDIN.
	 * @param bool   $sent       Whether downstream delivery succeeded.
	 * @param string $error_text Optional downstream delivery stderr/error message.
	 *
	 * @return int Inserted log ID, or 0 when skipped.
	 */
	public static function record( string $raw, bool $sent = true, string $error_text = '' ): int {
		if ( ! Logs::is_enabled() || '' === trim( $raw ) || self::is_core_smtp_message( $raw ) ) {
			return 0;
		}

		$data  = self::parse( $raw );
		$email = new Email();

		$email->subject        = $data['subject'];
		$email->status         = $sent ? Email::STATUS_SENT : Email::STATUS_UNSENT;
		$email->mailer         = 'php-mail';
		$email->connection_id  = 'php-mail';
		$email->message_id     = $data['message_id'];
		$email->attachments    = $data['attachments'];
		$email->error_text     = $error_text;
		$email->initiator_name = 'PHP mail()';
		$email->initiator_file = $data['initiator_file'];
		$email->people         = [
			'from' => $data['from'],
			'to'   => $data['to'],
			'cc'   => $data['cc'],
			'bcc'  => $data['bcc'],
		];
		$email->headers = $data['headers'];

		if ( Options::init()->get( 'logs', 'log_email_content', true ) ) {
			$email->content_plain = $data['content_plain'];
			$email->content_html  = $data['content_html'];
		}

		return $email->save();
	}

	/**
	 * Parse raw RFC 2822 message into structured log fields.
	 *
	 * @param string $raw Raw RFC 2822 message.
	 *
	 * @return array<string, mixed>
	 */
	public static function parse( string $raw ): array {
		$split = self::split_headers_and_body( $raw );
		$map   = $split['header_map'];

		$subject_raw = self::first_header( $map, 'subject' );
		$subject     = self::decode_mime_words( $subject_raw );

		$from_list = self::extract_emails( self::first_header( $map, 'from' ) );
		$to_list   = self::extract_emails( implode( ', ', $map['to'] ?? [] ) );
		$cc_list   = self::extract_emails( implode( ', ', $map['cc'] ?? [] ) );
		$bcc_list  = self::extract_emails( implode( ', ', $map['bcc'] ?? [] ) );

		$message_id = trim( self::first_header( $map, 'message-id' ), "<> \t\r\n" );

		$initiator_file = '';
		$origin_hdr     = trim( self::first_header( $map, 'x-php-originating-script' ) );
		if ( '' !== $origin_hdr ) {
			// PHP formats `X-PHP-Originating-Script` as `<uid>:<filename>`.
			$initiator_file = preg_replace( '/^\d+:/', '', $origin_hdr ) ?? $origin_hdr;
		}

		$content_type = self::first_header( $map, 'content-type' ) ?: 'text/plain';
		$encoding     = self::first_header( $map, 'content-transfer-encoding' );

		$plain       = '';
		$html        = '';
		$attachments = 0;
		self::extract_bodies( $content_type, $encoding, $split['body'], $plain, $html, $attachments );

		return [
			'subject'        => $subject,
			'from'           => $from_list[0] ?? '',
			'to'             => $to_list,
			'cc'             => $cc_list,
			'bcc'            => $bcc_list,
			'message_id'     => $message_id,
			'initiator_file' => $initiator_file,
			'headers'        => $split['headers'],
			'content_plain'  => $plain,
			'content_html'   => $html,
			'attachments'    => $attachments,
		];
	}

	/**
	 * Split raw email into unfolded header lines/map and body string.
	 *
	 * @param string $raw Raw message.
	 *
	 * @return array{headers: string[], header_map: array<string, string[]>, body: string}
	 */
	private static function split_headers_and_body( string $raw ): array {
		$normalized = str_replace( [ "\r\n", "\r" ], "\n", $raw );
		$pos        = strpos( $normalized, "\n\n" );

		if ( false === $pos ) {
			$header_block = $normalized;
			$body         = '';
		} else {
			$header_block = substr( $normalized, 0, $pos );
			$body         = substr( $normalized, $pos + 2 );
		}

		$unfolded   = preg_replace( "/\n[ \t]+/", ' ', $header_block ) ?? $header_block;
		$lines      = '' === trim( $unfolded ) ? [] : explode( "\n", $unfolded );
		$headers    = [];
		$header_map = [];

		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line || false === strpos( $line, ':' ) ) {
				continue;
			}
			[ $name, $val ] = explode( ':', $line, 2 );
			$key            = strtolower( trim( $name ) );
			$value          = trim( $val );
			$headers[]      = trim( $name ) . ': ' . $value;
			$header_map[ $key ][] = $value;
		}

		return [
			'headers'    => $headers,
			'header_map' => $header_map,
			'body'       => $body,
		];
	}

	/**
	 * Recursively extract plain text, HTML body, and attachment count from MIME bodies.
	 */
	private static function extract_bodies(
		string $content_type,
		string $transfer_encoding,
		string $body,
		string &$plain,
		string &$html,
		int &$attachments
	): void {
		$ctype_lower = strtolower( trim( strtok( $content_type, ';' ) ?: 'text/plain' ) );

		if ( 0 === strpos( $ctype_lower, 'multipart/' ) ) {
			if ( ! preg_match( '/boundary\s*=\s*"?([^"\s;]+)"?/i', $content_type, $m ) ) {
				if ( '' === $plain ) {
					$plain = trim( $body );
				}
				return;
			}
			$boundary = '--' . $m[1];
			$parts    = explode( $boundary, $body );
			array_shift( $parts );
			foreach ( $parts as $part ) {
				$trimmed = ltrim( $part, "\r\n" );
				if ( '' === $trimmed || 0 === strpos( $trimmed, '--' ) ) {
					continue;
				}
				$split       = self::split_headers_and_body( $trimmed );
				$part_ctype  = self::first_header( $split['header_map'], 'content-type' ) ?: 'text/plain';
				$part_enc    = self::first_header( $split['header_map'], 'content-transfer-encoding' );
				$part_disp   = strtolower( self::first_header( $split['header_map'], 'content-disposition' ) );
				$part_ctype_l = strtolower( trim( strtok( $part_ctype, ';' ) ?: '' ) );

				if ( false !== strpos( $part_disp, 'attachment' ) ) {
					$attachments++;
					continue;
				}

				if ( 0 === strpos( $part_ctype_l, 'multipart/' ) ) {
					self::extract_bodies( $part_ctype, $part_enc, $split['body'], $plain, $html, $attachments );
					continue;
				}

				$decoded = self::decode_body( $split['body'], $part_enc );
				if ( 'text/html' === $part_ctype_l && '' === $html ) {
					$html = trim( $decoded );
				} elseif ( 'text/plain' === $part_ctype_l && '' === $plain ) {
					$plain = trim( $decoded );
				} elseif ( preg_match( '/filename\s*=/i', $part_disp ) || preg_match( '/name\s*=/i', $part_ctype ) ) {
					$attachments++;
				}
			}
			return;
		}

		$decoded = trim( self::decode_body( $body, $transfer_encoding ) );
		if ( 'text/html' === $ctype_lower ) {
			$html = $decoded;
		} else {
			$plain = $decoded;
		}
	}

	private static function decode_body( string $body, string $encoding ): string {
		$enc = strtolower( trim( $encoding ) );
		if ( 'base64' === $enc ) {
			$decoded = base64_decode( str_replace( [ "\r", "\n" ], '', $body ), true );
			return false !== $decoded ? $decoded : $body;
		}
		if ( 'quoted-printable' === $enc ) {
			return quoted_printable_decode( $body );
		}
		return $body;
	}

	private static function decode_mime_words( string $value ): string {
		$value = trim( $value );
		if ( '' === $value || false === strpos( $value, '=?' ) ) {
			return $value;
		}
		if ( function_exists( 'mb_decode_mimeheader' ) ) {
			$decoded = @mb_decode_mimeheader( $value );
			if ( is_string( $decoded ) && '' !== $decoded ) {
				return $decoded;
			}
		}
		if ( function_exists( 'iconv_mime_decode' ) ) {
			$decoded = @iconv_mime_decode( $value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8' );
			if ( is_string( $decoded ) && '' !== $decoded ) {
				return $decoded;
			}
		}
		return $value;
	}

	/**
	 * Extract email addresses from a header string.
	 *
	 * @return string[]
	 */
	private static function extract_emails( string $header_value ): array {
		if ( '' === trim( $header_value ) ) {
			return [];
		}
		if ( ! preg_match_all( '/[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}/i', $header_value, $m ) ) {
			return [];
		}
		return array_values( array_unique( array_map( 'strtolower', $m[0] ) ) );
	}

	private static function first_header( array $map, string $key ): string {
		return isset( $map[ $key ][0] ) ? (string) $map[ $key ][0] : '';
	}
}
