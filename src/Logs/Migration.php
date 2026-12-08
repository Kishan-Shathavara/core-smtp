<?php
/**
 * Email Logs table schema & migration.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Logs;

use CoreSMTP\Helpers\DB;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates and maintains `{prefix}core_smtp_logs`.
 */
class Migration {

	const DB_VERSION     = 1;
	const VERSION_OPTION = 'core_smtp_logs_db_version';

	public static function run(): void {
		$current = (int) get_option( self::VERSION_OPTION, 0 );
		if ( $current >= self::DB_VERSION && DB::table_exists( Logs::get_table_name() ) ) {
			return;
		}

		$table   = Logs::get_table_name();
		$charset = DB::get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id INT UNSIGNED NOT NULL AUTO_INCREMENT,
			message_id VARCHAR(255) NULL,
			subject VARCHAR(191) NOT NULL DEFAULT '',
			people TEXT NOT NULL,
			headers TEXT NOT NULL,
			error_text TEXT NULL,
			content_plain LONGTEXT NOT NULL,
			content_html LONGTEXT NOT NULL,
			status TINYINT UNSIGNED NOT NULL DEFAULT 0,
			date_sent TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
			mailer VARCHAR(64) NOT NULL DEFAULT '',
			connection_id VARCHAR(64) NOT NULL DEFAULT 'primary',
			attachments TINYINT UNSIGNED NOT NULL DEFAULT 0,
			initiator_name VARCHAR(255) NULL,
			initiator_file TEXT NULL,
			parent_id INT UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY subject (subject),
			KEY status (status),
			KEY message_id (message_id),
			KEY date_sent (date_sent),
			KEY date_sent_status (date_sent, status),
			KEY date_sent_status_initiator (date_sent, status, initiator_name(100))
		) ENGINE=InnoDB {$charset};";

		DB::db_delta( $sql );
		update_option( self::VERSION_OPTION, self::DB_VERSION );
	}
}
