<?php
/**
 * Email Tracking tables schema & migration.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Logs\Tracking;

use CoreSMTP\Helpers\DB;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates `{prefix}core_smtp_tracking_events` and `{prefix}core_smtp_tracking_links`.
 */
class Migration {

	const DB_VERSION     = 1;
	const VERSION_OPTION = 'core_smtp_email_tracking_db_version';

	public static function run(): void {
		$current = (int) get_option( self::VERSION_OPTION, 0 );
		if (
			$current >= self::DB_VERSION
			&& DB::table_exists( Tracking::get_events_table_name() )
			&& DB::table_exists( Tracking::get_links_table_name() )
		) {
			return;
		}

		$events_table = Tracking::get_events_table_name();
		$links_table  = Tracking::get_links_table_name();
		$charset      = DB::get_charset_collate();

		$sql1 = "CREATE TABLE {$events_table} (
			id INT UNSIGNED NOT NULL AUTO_INCREMENT,
			email_log_id INT UNSIGNED NOT NULL,
			event_type VARCHAR(20) NOT NULL,
			date_created TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
			object_id INT UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY email_log (email_log_id),
			KEY event_type (event_type)
		) ENGINE=InnoDB {$charset};";

		$sql2 = "CREATE TABLE {$links_table} (
			id INT UNSIGNED NOT NULL AUTO_INCREMENT,
			email_log_id INT UNSIGNED NOT NULL,
			url TEXT NOT NULL,
			PRIMARY KEY  (id),
			KEY email_log (email_log_id)
		) ENGINE=InnoDB {$charset};";

		DB::db_delta( $sql1 );
		DB::db_delta( $sql2 );
		update_option( self::VERSION_OPTION, self::DB_VERSION );
	}
}
