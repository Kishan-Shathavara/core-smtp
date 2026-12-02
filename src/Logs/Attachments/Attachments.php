<?php
/**
 * Deduplicated attachment storage & cleanup for Email Logs.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Logs\Attachments;

use CoreSMTP\Helpers\Uploads;
use CoreSMTP\Logs\Logs;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores attachments deduplicated by MD5 hash inside protected `uploads/core-smtp/attachments/`.
 */
class Attachments {

	const SUBDIR = 'attachments';

	public static function get_attachment_files_table_name(): string {
		global $wpdb;
		return ( isset( $wpdb ) ? $wpdb->prefix : 'wp_' ) . 'core_smtp_attachment_files';
	}

	public static function get_email_attachments_table_name(): string {
		global $wpdb;
		return ( isset( $wpdb ) ? $wpdb->prefix : 'wp_' ) . 'core_smtp_email_attachments';
	}

	/**
	 * Store PHPMailer attachments for an email log ID.
	 *
	 * @param int   $email_log_id Email log ID.
	 * @param array $attachments  PHPMailer attachments array.
	 */
	public function save_for_email( int $email_log_id, array $attachments ): void {
		if ( $email_log_id <= 0 || empty( $attachments ) ) {
			return;
		}
		foreach ( $attachments as $att ) {
			$source    = (string) ( $att[0] ?? '' );
			$filename  = sanitize_file_name( (string) ( $att[2] ?? ( $att[1] ?? 'attachment.dat' ) ) );
			$is_string = ! empty( $att[5] );

			if ( $is_string ) {
				$this->add_bytes( $email_log_id, $source, $filename );
			} elseif ( is_file( $source ) && is_readable( $source ) ) {
				$bytes = @file_get_contents( $source );
				if ( false !== $bytes ) {
					$this->add_bytes( $email_log_id, $bytes, $filename );
				}
			}
		}
	}

	/**
	 * Deduplicate by MD5 hash and link attachment to email log row.
	 *
	 * @param int    $email_log_id Email log ID.
	 * @param string $bytes        Raw attachment bytes.
	 * @param string $filename     Original sanitized filename.
	 *
	 * @return int Attachment file ID.
	 */
	public function add_bytes( int $email_log_id, string $bytes, string $filename ): int {
		global $wpdb;
		if ( ! isset( $wpdb ) || $email_log_id <= 0 ) {
			return 0;
		}

		$hash        = md5( $bytes );
		$files_table = self::get_attachment_files_table_name();
		$map_table   = self::get_email_attachments_table_name();

		$existing_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$files_table} WHERE hash = %s LIMIT 1", $hash ) ); // phpcs:ignore WordPress.DB

		if ( $existing_id <= 0 ) {
			$folder   = uniqid( '', false );
			$ext      = pathinfo( $filename, PATHINFO_EXTENSION );
			$rand     = wp_generate_password( 32, false, false ) . ( '' !== $ext ? '.' . $ext : '' );
			$dir      = Uploads::get_upload_dir( self::SUBDIR . '/' . $folder, true );
			$dest     = $dir . '/' . $rand;

			if ( false === @file_put_contents( $dest, $bytes ) ) {
				return 0;
			}

			$wpdb->insert( // phpcs:ignore WordPress.DB
				$files_table,
				[
					'hash'     => $hash,
					'folder'   => $folder,
					'filename' => $rand,
				],
				[ '%s', '%s', '%s' ]
			);
			$existing_id = (int) $wpdb->insert_id;
		}

		if ( $existing_id > 0 ) {
			$wpdb->query(
				$wpdb->prepare(
					"INSERT IGNORE INTO {$map_table} (email_log_id, attachment_id, filename) VALUES (%d, %d, %s)", // phpcs:ignore WordPress.DB
					$email_log_id,
					$existing_id,
					$filename
				)
			);
		}

		return $existing_id;
	}

	/**
	 * Retrieve stored attachments metadata + absolute paths for an email log ID.
	 *
	 * @param int $email_log_id Email log ID.
	 *
	 * @return array<int, array{attachment_id: int, filename: string, path: string, size: int}>
	 */
	public function get_for_email( int $email_log_id ): array {
		global $wpdb;
		if ( ! isset( $wpdb ) || $email_log_id <= 0 ) {
			return [];
		}

		$files_table = self::get_attachment_files_table_name();
		$map_table   = self::get_email_attachments_table_name();
		$base_dir    = Uploads::get_upload_dir( self::SUBDIR, false );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT m.attachment_id, m.filename, f.folder, f.filename AS stored_name
				 FROM {$map_table} m
				 INNER JOIN {$files_table} f ON f.id = m.attachment_id
				 WHERE m.email_log_id = %d", // phpcs:ignore WordPress.DB
				$email_log_id
			),
			ARRAY_A
		);

		$out = [];
		foreach ( is_array( $rows ) ? $rows : [] as $row ) {
			$path  = $base_dir . '/' . $row['folder'] . '/' . $row['stored_name'];
			$out[] = [
				'attachment_id' => (int) $row['attachment_id'],
				'filename'      => (string) $row['filename'],
				'path'          => $path,
				'size'          => is_file( $path ) ? (int) filesize( $path ) : 0,
			];
		}

		return $out;
	}

	/**
	 * Delete attachment mappings for specific email log IDs and purge unreferenced files.
	 *
	 * @param int[] $email_ids Email log IDs.
	 */
	public function delete_for_emails( array $email_ids ): void {
		global $wpdb;
		$email_ids = array_values( array_filter( array_map( 'intval', $email_ids ) ) );
		if ( ! isset( $wpdb ) || empty( $email_ids ) ) {
			return;
		}
		$map_table    = self::get_email_attachments_table_name();
		$placeholders = implode( ',', array_fill( 0, count( $email_ids ), '%d' ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$map_table} WHERE email_log_id IN ({$placeholders})", ...$email_ids ) ); // phpcs:ignore WordPress.DB
		$this->delete_unconnected_files();
	}

	/**
	 * Truncate attachment tables and remove physical files.
	 */
	public function delete_all(): void {
		global $wpdb;
		if ( isset( $wpdb ) ) {
			$wpdb->query( 'TRUNCATE TABLE ' . self::get_email_attachments_table_name() ); // phpcs:ignore WordPress.DB
			$wpdb->query( 'TRUNCATE TABLE ' . self::get_attachment_files_table_name() ); // phpcs:ignore WordPress.DB
		}
		$dir = Uploads::get_upload_dir( self::SUBDIR, false );
		if ( is_dir( $dir ) ) {
			Uploads::rrmdir( $dir );
		}
	}

	/**
	 * Purge orphaned mappings (missing parent log) and unreferenced attachment files.
	 */
	public function cleanup_orphans(): void {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return;
		}
		$map_table  = self::get_email_attachments_table_name();
		$logs_table = Logs::get_table_name();
		$wpdb->query( "DELETE m FROM {$map_table} m LEFT JOIN {$logs_table} l ON l.id = m.email_log_id WHERE l.id IS NULL" ); // phpcs:ignore WordPress.DB
		$this->delete_unconnected_files();
	}

	/**
	 * Delete physical files and DB rows in `attachment_files` with zero remaining mappings.
	 */
	private function delete_unconnected_files(): void {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return;
		}
		$files_table = self::get_attachment_files_table_name();
		$map_table   = self::get_email_attachments_table_name();
		$base_dir    = Uploads::get_upload_dir( self::SUBDIR, false );

		$rows = $wpdb->get_results(
			"SELECT f.id, f.folder, f.filename FROM {$files_table} f LEFT JOIN {$map_table} m ON m.attachment_id = f.id WHERE m.attachment_id IS NULL LIMIT 50", // phpcs:ignore WordPress.DB
			ARRAY_A
		);

		foreach ( is_array( $rows ) ? $rows : [] as $row ) {
			$folder_path = $base_dir . '/' . $row['folder'];
			$file_path   = $folder_path . '/' . $row['filename'];
			if ( is_file( $file_path ) ) {
				@unlink( $file_path );
			}
			if ( is_dir( $folder_path ) ) {
				Uploads::rrmdir( $folder_path );
			}
			$wpdb->delete( $files_table, [ 'id' => (int) $row['id'] ], [ '%d' ] ); // phpcs:ignore WordPress.DB
		}
	}
}
