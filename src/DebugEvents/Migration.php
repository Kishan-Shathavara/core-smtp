<?php
/**
 * Debug Events table schema & migration.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\DebugEvents;

use CoreSMTP\Helpers\DB;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates and maintains `{prefix}core_smtp_debug_events`.
 */
class Migration {

	/**
	 * Schema version.
	 */
	const DB_VERSION = 1;

	/**
	 * Option key tracking schema version.
	 */
	const VERSION_OPTION = 'core_smtp_debug_events_db_version';

	/**
	 * Ensure table exists and matches current version.
	 */
	public static function run(): void {
		$current = (int) get_option( self::VERSION_OPTION, 0 );
		if ( $current >= self::DB_VERSION && DB::table_exists( DebugEvents::get_table_name() ) ) {
			return;
		}

		$table   = DebugEvents::get_table_name();
		$charset = DB::get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id INT UNSIGNED NOT NULL AUTO_INCREMENT,
			content TEXT NULL,
			initiator TEXT NULL,
			event_type TINYINT UNSIGNED NOT NULL DEFAULT 0,
			created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY event_type (event_type),
			KEY created_at (created_at)
		) ENGINE=InnoDB {$charset};";

		DB::db_delta( $sql );
		update_option( self::VERSION_OPTION, self::DB_VERSION );
	}
}
