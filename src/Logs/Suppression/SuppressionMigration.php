<?php
/**
 * Suppression List database migration.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Logs\Suppression;

use CoreSMTP\Helpers\DB;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates and maintains `{prefix}core_smtp_suppressions`.
 */
class SuppressionMigration {

	const DB_VERSION     = 1;
	const VERSION_OPTION = 'core_smtp_suppressions_db_version';

	public static function run(): void {
		$current = (int) get_option( self::VERSION_OPTION, 0 );
		if ( $current >= self::DB_VERSION && DB::table_exists( Suppression::get_table_name() ) ) {
			return;
		}

		$table   = Suppression::get_table_name();
		$charset = DB::get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id INT UNSIGNED NOT NULL AUTO_INCREMENT,
			email VARCHAR(191) NOT NULL,
			reason VARCHAR(255) NOT NULL DEFAULT '',
			source VARCHAR(32) NOT NULL DEFAULT 'bounce',
			mailer VARCHAR(64) NOT NULL DEFAULT '',
			log_id INT UNSIGNED NOT NULL DEFAULT 0,
			created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY email (email),
			KEY created_at (created_at)
		) ENGINE=InnoDB {$charset};";

		DB::db_delta( $sql );
		update_option( self::VERSION_OPTION, self::DB_VERSION );
	}
}
