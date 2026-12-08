<?php
/**
 * Email Queue table schema & migration.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Queue;

use CoreSMTP\Helpers\DB;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates and maintains `{prefix}core_smtp_queue`.
 */
class QueueMigration {

	/**
	 * Schema version.
	 */
	const DB_VERSION = 2;

	/**
	 * Option tracking schema version.
	 */
	const VERSION_OPTION = 'core_smtp_queue_db_version';

	/**
	 * Run migration if needed.
	 */
	public static function run(): void {
		$current = (int) get_option( self::VERSION_OPTION, 0 );
		if ( $current >= self::DB_VERSION && DB::table_exists( Queue::get_table_name() ) ) {
			return;
		}

		$table   = Queue::get_table_name();
		$charset = DB::get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id INT UNSIGNED NOT NULL AUTO_INCREMENT,
			data LONGTEXT NULL,
			status TINYINT UNSIGNED NOT NULL DEFAULT 0,
			attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
			last_error TEXT NULL,
			next_retry_at DATETIME NULL DEFAULT NULL,
			date_enqueued TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
			date_processed TIMESTAMP NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY next_retry_at (next_retry_at),
			KEY date_processed (date_processed)
		) ENGINE=InnoDB {$charset};";

		DB::db_delta( $sql );
		update_option( self::VERSION_OPTION, self::DB_VERSION );
	}
}
