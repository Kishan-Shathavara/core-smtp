<?php
/**
 * Temporary attachment storage for queued emails.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Queue;

use CoreSMTP\Helpers\Uploads;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Safely stages file and string attachments for queued emails and cleans up processed files.
 */
class Attachments {

	/**
	 * Subfolder inside protected uploads directory.
	 */
	const SUBDIR = 'queue_attachments';

	/**
	 * Stage an attachment file or string payload into protected temporary storage.
	 *
	 * @param array $attachment PHPMailer attachment tuple `[path/string, filename, name, encoding, type, isString, disposition, cid]`.
	 *
	 * @return array<string, mixed>|null Stored descriptor or null on failure.
	 */
	public function store_file( array $attachment ): ?array {
		$dir       = Uploads::get_upload_dir( self::SUBDIR, true );
		$is_string = ! empty( $attachment[5] );
		$source    = (string) ( $attachment[0] ?? '' );
		$name      = (string) ( $attachment[2] ?? ( $attachment[1] ?? 'attachment.dat' ) );
		$encoding  = (string) ( $attachment[3] ?? 'base64' );
		$type      = (string) ( $attachment[4] ?? 'application/octet-stream' );
		$disp      = (string) ( $attachment[6] ?? 'attachment' );
		$cid       = (string) ( $attachment[7] ?? '' );

		$tmp_name = wp_generate_password( 32, false, false ) . '.tmp';
		$dest     = $dir . '/' . $tmp_name;

		if ( $is_string ) {
			$written = @file_put_contents( $dest, $source );
			if ( false === $written ) {
				return null;
			}
		} else {
			if ( ! is_readable( $source ) || ! @copy( $source, $dest ) ) {
				return null;
			}
		}

		return [
			'stored_path' => $dest,
			'name'        => $name,
			'encoding'    => $encoding,
			'type'        => $type,
			'disposition' => $disp,
			'cid'         => $cid,
		];
	}

	/**
	 * Delete staged attachments for a processed queued email.
	 *
	 * @param array<int, array<string, mixed>> $stored_list Stored attachment descriptors.
	 */
	public function delete_email_attachments( array $stored_list ): void {
		foreach ( $stored_list as $item ) {
			if ( ! empty( $item['stored_path'] ) && file_exists( $item['stored_path'] ) ) {
				@unlink( $item['stored_path'] );
			}
		}
	}

	/**
	 * Delete queue attachment files older than `$max_age_seconds` (or all if `$max_age_seconds === 0`).
	 *
	 * @param int $max_age_seconds Minimum age before deletion.
	 */
	public function delete_attachments( int $max_age_seconds = 0 ): void {
		$dir = Uploads::get_upload_dir( self::SUBDIR, false );
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$items = @scandir( $dir );
		if ( ! is_array( $items ) ) {
			return;
		}
		$now = time();
		foreach ( $items as $item ) {
			if ( in_array( $item, [ '.', '..', '.htaccess', 'index.php', 'index.html' ], true ) ) {
				continue;
			}
			$path = $dir . '/' . $item;
			if ( is_file( $path ) && ( 0 === $max_age_seconds || ( $now - (int) @filemtime( $path ) ) >= $max_age_seconds ) ) {
				@unlink( $path );
			}
		}
	}
}
