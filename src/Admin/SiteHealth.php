<?php
/**
 * WordPress Site Health integration for Core SMTP.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Admin;

use CoreSMTP\Helpers\DB;
use CoreSMTP\Options;
use CoreSMTP\Providers\Loader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers Site Health status tests and debug diagnostics.
 */
class SiteHealth {

	public function hooks(): void {
		add_filter( 'site_status_tests', [ $this, 'register_tests' ] );
		add_filter( 'debug_information', [ $this, 'register_debug_info' ] );
	}

	public function register_tests( array $tests ): array {
		$tests['direct']['core_smtp_mailer'] = [
			'label' => __( 'Core SMTP Mailer Configuration', 'core-smtp' ),
			'test'  => [ $this, 'test_mailer_configuration' ],
		];
		$tests['direct']['core_smtp_tables'] = [
			'label' => __( 'Core SMTP Database Tables', 'core-smtp' ),
			'test'  => [ $this, 'test_database_tables' ],
		];
		return $tests;
	}

	public function test_mailer_configuration(): array {
		$conn   = core_smtp()->get_connections_manager()->get_primary_connection();
		$slug   = $conn->get_mailer_slug();
		$opt    = Loader::get_options( $slug );
		$ok     = 'mail' !== $slug && $opt && $opt->is_mailer_complete( $conn );

		return [
			'label'       => $ok ? __( 'Core SMTP mailer is configured', 'core-smtp' ) : __( 'Core SMTP mailer needs configuration', 'core-smtp' ),
			'status'      => $ok ? 'good' : 'recommended',
			'badge'       => [ 'label' => 'Core SMTP', 'color' => $ok ? 'blue' : 'orange' ],
			'description' => '<p>' . esc_html( sprintf( __( 'Active mailer: %s', 'core-smtp' ), Loader::get_mailer_title( $slug ) ) ) . '</p>',
			'actions'     => '<a href="' . esc_url( admin_url( 'admin.php?page=core-smtp-settings' ) ) . '">' . esc_html__( 'Configure Core SMTP', 'core-smtp' ) . '</a>',
			'test'        => 'core_smtp_mailer',
		];
	}

	public function test_database_tables(): array {
		$missing = DB::get_missing_tables( core_smtp()->get_custom_db_tables() );
		$ok      = empty( $missing );

		return [
			'label'       => $ok ? __( 'Core SMTP database tables exist', 'core-smtp' ) : __( 'Core SMTP database tables are missing', 'core-smtp' ),
			'status'      => $ok ? 'good' : 'critical',
			'badge'       => [ 'label' => 'Core SMTP', 'color' => $ok ? 'blue' : 'red' ],
			'description' => $ok
				? '<p>' . esc_html__( 'All Core SMTP custom database tables are present.', 'core-smtp' ) . '</p>'
				: '<p>' . esc_html( sprintf( __( 'Missing tables: %s', 'core-smtp' ), implode( ', ', $missing ) ) ) . '</p>',
			'test'        => 'core_smtp_tables',
		];
	}

	public function register_debug_info( array $info ): array {
		$opts = Options::init();
		$info['core-smtp'] = [
			'label'  => __( 'Core SMTP', 'core-smtp' ),
			'fields' => [
				'version'    => [ 'label' => __( 'Version', 'core-smtp' ), 'value' => CORE_SMTP_VERSION ],
				'mailer'     => [ 'label' => __( 'Primary Mailer', 'core-smtp' ), 'value' => (string) $opts->get( 'mail', 'mailer', 'mail' ) ],
				'logs'       => [ 'label' => __( 'Email Logging', 'core-smtp' ), 'value' => $opts->get( 'logs', 'enabled', true ) ? 'Enabled' : 'Disabled' ],
				'queue'      => [ 'label' => __( 'Queue Enabled', 'core-smtp' ), 'value' => core_smtp()->get_queue()->is_enabled() ? 'Yes' : 'No' ],
				'db_missing' => [ 'label' => __( 'Missing DB Tables', 'core-smtp' ), 'value' => implode( ', ', DB::get_missing_tables( core_smtp()->get_custom_db_tables() ) ) ?: 'None', 'private' => true ],
			],
		];
		return $info;
	}
}
