<?php
/**
 * Email Log Attachments tables schema & migration.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Logs\Attachments;

use CoreSMTP\Helpers\DB;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates `{prefix}core_smtp_attachment_files` and `{prefix}core_smtp_email_attachments`.
 */
class Migration {

	const DB_VERSION     = 1;
	const VERSION_OPTION = 'core_smtp_logs_attachments_db_version';

	public static function run(): void {
		$current = (int) get_option( self::VERSION_OPTION, 0 );
		if (
			$current >= self::DB_VERSION
			&& DB::table_exists( Attachments::get_attachment_files_table_name() )
			&& DB::table_exists( Attachments::get_email_attachments_table_name() )
		) {
			return;
		}

		$files_table = Attachments::get_attachment_files_table_name();
		$map_table   = Attachments::get_email_attachments_table_name();
		$charset     = DB::get_charset_collate();

		$sql1 = "CREATE TABLE {$files_table} (
			id INT UNSIGNED NOT NULL AUTO_INCREMENT,
			hash VARCHAR(128) NOT NULL,
			folder VARCHAR(64) NOT NULL,
			filename TEXT NOT NULL,
			PRIMARY KEY  (id),
			KEY hash (hash)
		) ENGINE=InnoDB {$charset};";

		$sql2 = "CREATE TABLE {$map_table} (
			email_log_id INT UNSIGNED NOT NULL,
			attachment_id INT UNSIGNED NOT NULL,
			filename TEXT NOT NULL,
			UNIQUE KEY uq_email_attachments (email_log_id, attachment_id, filename(150)),
			KEY email_log (email_log_id)
		) ENGINE=InnoDB {$charset};";

		DB::db_delta( $sql1 );
		DB::db_delta( $sql2 );
		update_option( self::VERSION_OPTION, self::DB_VERSION );
	}
}
