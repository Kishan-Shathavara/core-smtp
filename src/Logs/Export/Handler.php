<?php
/**
 * Email Logs multi-format Exporter (CSV, XLSX, EML/ZIP).
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Logs\Export;

use CoreSMTP\Helpers\Uploads;
use CoreSMTP\Logs\Attachments\Attachments;
use CoreSMTP\Logs\Email;
use CoreSMTP\Logs\Logs;
use CoreSMTP\Logs\Tracking\Tracking;
use CoreSMTP\MailCatcher;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exports logged emails in CSV (formula-safe), XLSX, or EML/ZIP format with AJAX batching.
 */
class Handler {

	const EXPORT_DIR = 'export';

	/**
	 * Register AJAX, download, and cleanup hooks.
	 */
	public function hooks(): void {
		add_action( 'wp_ajax_core_smtp_export_logs', [ $this, 'ajax_export_step' ] );
		add_action( 'admin_init', [ $this, 'maybe_handle_download' ] );
		add_action( 'core_smtp_export_cleanup_file', [ $this, 'cleanup_file' ] );
	}

	/**
	 * Return exportable column definitions.
	 *
	 * @return array<string, string>
	 */
	public static function get_columns(): array {
		return [
			'id'            => __( 'Log ID', 'core-smtp' ),
			'status'        => __( 'Status', 'core-smtp' ),
			'subject'       => __( 'Subject', 'core-smtp' ),
			'from'          => __( 'From', 'core-smtp' ),
			'to'            => __( 'To', 'core-smtp' ),
			'cc'            => __( 'CC', 'core-smtp' ),
			'bcc'           => __( 'BCC', 'core-smtp' ),
			'date_sent'     => __( 'Date Sent (UTC)', 'core-smtp' ),
			'mailer'        => __( 'Mailer', 'core-smtp' ),
			'initiator'     => __( 'Source', 'core-smtp' ),
			'attachments'   => __( 'Attachments Count', 'core-smtp' ),
			'opens'         => __( 'Opens', 'core-smtp' ),
			'clicks'        => __( 'Clicks', 'core-smtp' ),
			'error_text'    => __( 'Error Details', 'core-smtp' ),
			'headers'       => __( 'Headers', 'core-smtp' ),
			'content_plain' => __( 'Plain Text Body', 'core-smtp' ),
			'content_html'  => __( 'HTML Body', 'core-smtp' ),
		];
	}

	/**
	 * Escape spreadsheet formula injection (`=`, `+`, `-`, `@`, `\t`, `\r`).
	 *
	 * @param string $val Cell value.
	 *
	 * @return string
	 */
	public static function escape_csv_value( string $val ): string {
		if ( '' !== $val && in_array( $val[0], [ '=', '+', '-', '@', "\t", "\r" ], true ) ) {
			return "'" . $val;
		}
		return $val;
	}

	/**
	 * Build an RFC 2822 EML message string for a logged email.
	 *
	 * @param Email $email Email entity.
	 *
	 * @return string
	 */
	public function build_eml_string( Email $email ): string {
		$mail          = new MailCatcher( true );
		$mail->CharSet = 'UTF-8';
		$from          = (string) ( $email->people['from'] ?? get_option( 'admin_email' ) );

		try {
			$mail->setFrom( $from, '', false );
			foreach ( $email->people['to'] ?? [] as $addr ) {
				$mail->addAddress( (string) $addr );
			}
			foreach ( $email->people['cc'] ?? [] as $addr ) {
				$mail->addCC( (string) $addr );
			}
			foreach ( $email->people['bcc'] ?? [] as $addr ) {
				$mail->addBCC( (string) $addr );
			}
			$mail->Subject = $email->subject;
			if ( '' !== $email->content_html ) {
				$mail->isHTML( true );
				$mail->Body    = $email->content_html;
				$mail->AltBody = $email->content_plain;
			} else {
				$mail->isHTML( false );
				$mail->Body = $email->content_plain;
			}

			foreach ( ( new Attachments() )->get_for_email( $email->id ) as $att ) {
				if ( is_readable( $att['path'] ) ) {
					$mail->addAttachment( $att['path'], $att['filename'] );
				}
			}

			$mail->preSend();
			return $mail->getSentMIMEMessage();
		} catch ( \Exception $e ) {
			return "Subject: {$email->subject}\r\nFrom: {$from}\r\n\r\n{$email->content_plain}";
		}
	}

	/**
	 * Generate export file on disk for given filters/IDs and return path + suggested filename.
	 *
	 * @param string               $format  `csv`, `xlsx`, or `eml`.
	 * @param string[]             $fields  Columns to include for CSV/XLSX.
	 * @param array<string, mixed> $filters Log query filters (`ids`, `date_from`, `date_to`, `search`, `status`).
	 *
	 * @return array{ok: bool, path?: string, filename?: string, mime?: string, count?: int, error?: string}
	 */
	public function generate_file( string $format, array $fields = [], array $filters = [] ): array {
		$format = in_array( $format, [ 'csv', 'xlsx', 'eml' ], true ) ? $format : 'csv';
		$cols   = self::get_columns();
		if ( empty( $fields ) ) {
			$fields = [ 'id', 'status', 'subject', 'from', 'to', 'date_sent', 'mailer', 'initiator', 'error_text' ];
		}
		$fields = array_values( array_intersect( $fields, array_keys( $cols ) ) );

		$filters['limit']  = (int) ( $filters['limit'] ?? 5000 );
		$filters['offset'] = (int) ( $filters['offset'] ?? 0 );

		$res = Logs::query( $filters );
		if ( empty( $res['items'] ) ) {
			return [ 'ok' => false, 'error' => __( 'No matching email logs found to export.', 'core-smtp' ) ];
		}

		$dir        = Uploads::get_upload_dir( self::EXPORT_DIR, true );
		$request_id = wp_generate_password( 20, false, false );
		$stamp      = gmdate( 'Y-m-d-His' );

		if ( 'eml' === $format ) {
			if ( 1 === count( $res['items'] ) ) {
				$email = $res['items'][0];
				$path  = $dir . '/' . $request_id . '.eml';
				@file_put_contents( $path, $this->build_eml_string( $email ) );
				return [
					'ok'       => true,
					'path'     => $path,
					'filename' => 'core-smtp-email-' . $email->id . '.eml',
					'mime'     => 'message/rfc822',
					'count'    => 1,
				];
			}

			if ( ! class_exists( '\\ZipArchive' ) ) {
				return [ 'ok' => false, 'error' => __( 'PHP ZipArchive extension is required for multi-email EML export.', 'core-smtp' ) ];
			}
			$zip_path = $dir . '/' . $request_id . '.zip';
			$zip      = new \ZipArchive();
			if ( true !== $zip->open( $zip_path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE ) ) {
				return [ 'ok' => false, 'error' => __( 'Failed creating EML archive.', 'core-smtp' ) ];
			}
			foreach ( $res['items'] as $email ) {
				$slug = sanitize_title( $email->subject ) ?: 'email';
				$zip->addFromString( "{$email->id}-{$slug}.eml", $this->build_eml_string( $email ) );
			}
			$zip->close();
			return [
				'ok'       => true,
				'path'     => $zip_path,
				'filename' => "core-smtp-eml-{$stamp}.zip",
				'mime'     => 'application/zip',
				'count'    => count( $res['items'] ),
			];
		}

		$headers = array_map( static fn( $f ) => $cols[ $f ], $fields );
		$rows    = [];
		foreach ( $res['items'] as $email ) {
			$rows[] = $this->format_row( $email, $fields );
		}

		if ( 'xlsx' === $format ) {
			$xlsx_path = $dir . '/' . $request_id . '.xlsx';
			if ( ! XLSXWriter::write( $xlsx_path, $headers, $rows ) ) {
				return [ 'ok' => false, 'error' => __( 'Failed creating XLSX export (ZipArchive required).', 'core-smtp' ) ];
			}
			return [
				'ok'       => true,
				'path'     => $xlsx_path,
				'filename' => "core-smtp-logs-{$stamp}.xlsx",
				'mime'     => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
				'count'    => count( $rows ),
			];
		}

		$csv_path = $dir . '/' . $request_id . '.csv';
		$fp       = @fopen( $csv_path, 'wb' );
		if ( ! $fp ) {
			return [ 'ok' => false, 'error' => __( 'Unable to write CSV export file.', 'core-smtp' ) ];
		}
		fputcsv( $fp, $headers );
		foreach ( $rows as $row ) {
			fputcsv( $fp, array_map( [ self::class, 'escape_csv_value' ], $row ) );
		}
		fclose( $fp );

		return [
			'ok'       => true,
			'path'     => $csv_path,
			'filename' => "core-smtp-logs-{$stamp}.csv",
			'mime'     => 'text/csv; charset=utf-8',
			'count'    => count( $rows ),
		];
	}

	/**
	 * Extract formatted cell values for an Email log row.
	 *
	 * @param Email    $email  Email log entity.
	 * @param string[] $fields Selected field keys.
	 *
	 * @return string[]
	 */
	private function format_row( Email $email, array $fields ): array {
		$counts = null;
		$row    = [];
		foreach ( $fields as $f ) {
			switch ( $f ) {
				case 'id':
					$row[] = (string) $email->id;
					break;
				case 'status':
					$row[] = $email->get_status_label();
					break;
				case 'subject':
					$row[] = $email->subject;
					break;
				case 'from':
					$row[] = (string) ( $email->people['from'] ?? '' );
					break;
				case 'to':
					$row[] = implode( ', ', (array) ( $email->people['to'] ?? [] ) );
					break;
				case 'cc':
					$row[] = implode( ', ', (array) ( $email->people['cc'] ?? [] ) );
					break;
				case 'bcc':
					$row[] = implode( ', ', (array) ( $email->people['bcc'] ?? [] ) );
					break;
				case 'date_sent':
					$row[] = $email->date_sent;
					break;
				case 'mailer':
					$row[] = $email->mailer;
					break;
				case 'initiator':
					$row[] = $email->initiator_name;
					break;
				case 'attachments':
					$row[] = (string) $email->attachments;
					break;
				case 'opens':
					$counts ??= Tracking::get_counts_for_email( $email->id );
					$row[] = (string) $counts['opens'];
					break;
				case 'clicks':
					$counts ??= Tracking::get_counts_for_email( $email->id );
					$row[] = (string) $counts['clicks'];
					break;
				case 'error_text':
					$row[] = $email->error_text;
					break;
				case 'headers':
					$row[] = implode( "\n", $email->headers );
					break;
				case 'content_plain':
					$row[] = $email->content_plain;
					break;
				case 'content_html':
					$row[] = $email->content_html;
					break;
				default:
					$row[] = '';
			}
		}
		return $row;
	}

	/**
	 * Handle AJAX export request and issue short-lived download token.
	 */
	public function ajax_export_step(): void {
		check_ajax_referer( 'core_smtp_admin', 'nonce' );
		if ( ! current_user_can( core_smtp()->get_capability_manage_options() ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'core-smtp' ) ], 403 );
		}

		$format    = sanitize_key( (string) ( $_POST['format'] ?? 'csv' ) );
		$fields    = isset( $_POST['fields'] ) && is_array( $_POST['fields'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['fields'] ) ) : [];
		$date_from = sanitize_text_field( (string) ( $_POST['date_from'] ?? '' ) );
		$date_to   = sanitize_text_field( (string) ( $_POST['date_to'] ?? '' ) );
		$search    = sanitize_text_field( (string) ( $_POST['search'] ?? '' ) );

		$result = $this->generate_file(
			$format,
			$fields,
			[
				'date_from' => $date_from,
				'date_to'   => $date_to,
				'search'    => $search,
			]
		);

		if ( ! $result['ok'] ) {
			wp_send_json_error( [ 'message' => $result['error'] ] );
		}

		$token = strtolower( wp_generate_password( 24, false, false ) );
		set_transient(
			'core_smtp_export_' . $token,
			[
				'path'     => $result['path'],
				'filename' => $result['filename'],
				'mime'     => $result['mime'],
			],
			HOUR_IN_SECONDS
		);
		wp_schedule_single_event( time() + DAY_IN_SECONDS, 'core_smtp_export_cleanup_file', [ $result['path'] ] );

		$download_url = add_query_arg(
			[
				'core_smtp_download_export' => $token,
				'_wpnonce'                  => wp_create_nonce( 'core_smtp_download_export_' . $token ),
			],
			admin_url( 'admin.php?page=core-smtp-tools&tab=export' )
		);

		wp_send_json_success(
			[
				'count'        => $result['count'],
				'download_url' => $download_url,
			]
		);
	}

	/**
	 * Stream generated export file when download token is requested.
	 */
	public function maybe_handle_download(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET['core_smtp_download_export'] ) && empty( $_GET['core_smtp_export_single'] ) ) {
			return;
		}
		if ( ! current_user_can( core_smtp()->get_capability_manage_options() ) ) {
			wp_die( esc_html__( 'Permission denied.', 'core-smtp' ), 403 );
		}

		// Single-log direct export link.
		if ( ! empty( $_GET['core_smtp_export_single'] ) ) {
			$id     = absint( $_GET['core_smtp_export_single'] );
			$format = sanitize_key( (string) ( $_GET['format'] ?? 'eml' ) );
			check_admin_referer( 'core_smtp_export_single_' . $id );
			$res = $this->generate_file( $format, array_keys( self::get_columns() ), [ 'ids' => [ $id ] ] );
			if ( ! $res['ok'] ) {
				wp_die( esc_html( $res['error'] ) );
			}
			$this->stream_and_unlink( $res['path'], $res['filename'], $res['mime'], true );
		}

		$token = sanitize_key( (string) wp_unslash( $_GET['core_smtp_download_export'] ) );
		check_admin_referer( 'core_smtp_download_export_' . $token );
		$meta = get_transient( 'core_smtp_export_' . $token );
		delete_transient( 'core_smtp_export_' . $token );

		if ( empty( $meta['path'] ) || ! is_readable( $meta['path'] ) ) {
			wp_die( esc_html__( 'Export file expired or not found.', 'core-smtp' ), 404 );
		}

		$this->stream_and_unlink( $meta['path'], $meta['filename'], $meta['mime'], true );
	}

	private function stream_and_unlink( string $path, string $filename, string $mime, bool $unlink ): void {
		nocache_headers();
		header( 'Content-Type: ' . $mime );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		if ( $unlink ) {
			@unlink( $path );
		}
		exit;
	}

	public function cleanup_file( string $path ): void {
		$export_dir = wp_normalize_path( Uploads::get_upload_dir( self::EXPORT_DIR, false ) );
		$target     = wp_normalize_path( $path );
		if ( 0 === strpos( $target, $export_dir ) && is_file( $target ) ) {
			@unlink( $target );
		}
	}
}
