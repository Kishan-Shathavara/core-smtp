<?php
/**
 * Core lifecycle coordinator and service container for Core SMTP.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP;

use CoreSMTP\Connections\BackupConnections;
use CoreSMTP\Connections\ConnectionsManager;
use CoreSMTP\Connections\SmartRouting;
use CoreSMTP\Control\Control;
use CoreSMTP\DebugEvents\DebugEvents;
use CoreSMTP\Helpers\DB;
use CoreSMTP\Helpers\WP;
use CoreSMTP\Queue\OptimizedEmailSending;
use CoreSMTP\Queue\Queue;
use CoreSMTP\Queue\QueueMigration;
use CoreSMTP\Queue\RateLimiting;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Singleton plugin coordinator wiring all Core SMTP modules cleanly.
 */
class Core {

	/**
	 * Plugin slug.
	 */
	const SLUG = 'core-smtp';

	/**
	 * Registered WP-Cron hooks cleaned up on deactivation/uninstall.
	 */
	const CRON_HOOKS = [
		Queue::PROCESS_HOOK,
		Queue::CLEANUP_HOOK,
		DebugEvents::CLEANUP_HOOK,
		'core_smtp_email_log_cleanup',
		'core_smtp_summary_report_email',
		'core_smtp_verify_sent_status',
	];

	/**
	 * Singleton instance.
	 */
	private static ?self $instance = null;

	private ?ConnectionsManager $connections_manager = null;
	private ?Processor $processor = null;
	private ?WPMailInitiator $wp_mail_initiator = null;
	private ?BackupConnections $backup_connections = null;
	private ?SmartRouting $smart_routing = null;
	private ?Queue $queue = null;
	private ?RateLimiting $rate_limiting = null;
	private ?Control $control = null;
	private ?\CoreSMTP\Logs\Logs $logs = null;
	private ?\CoreSMTP\Alerts\Alerts $alerts = null;
	private ?\CoreSMTP\Reports\Reports $reports = null;
	private ?\CoreSMTP\Admin\Area $admin = null;

	/**
	 * Retrieve singleton instance.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor registers WordPress lifecycle hooks.
	 */
	private function __construct() {
		$this->hooks();
	}

	/**
	 * Register core WordPress hooks.
	 */
	private function hooks(): void {
		register_activation_hook( CORE_SMTP_PLUGIN_FILE, [ $this, 'activate' ] );
		register_deactivation_hook( CORE_SMTP_PLUGIN_FILE, [ $this, 'deactivate' ] );

		add_action( 'plugins_loaded', [ $this, 'on_plugins_loaded' ], 1 );
		add_action( 'init', [ $this, 'on_init' ], 5 );
		add_action( 'upgrader_process_complete', [ $this, 'on_upgrader_process_complete' ], 10, 2 );

		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( '\\CoreSMTP\\WPCLI\\Bootstrap' ) ) {
			add_action( 'init', [ new \CoreSMTP\WPCLI\Bootstrap(), 'register' ], 20 );
		}
	}

	/**
	 * Run migrations and set one-time fresh-install wizard redirect flag on activation.
	 *
	 * @param bool $network_wide Whether network-activated.
	 */
	public function activate( bool $network_wide = false ): void {
		$is_fresh_install = (
			false === get_option( 'core_smtp_activated_time', false )
			&& false === get_option( 'core_smtp_version', false )
			&& false === get_option( 'core_smtp', false )
			&& ! get_option( 'core_smtp_wizard_completed', false )
		);

		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites( [ 'fields' => 'ids' ] ) as $site_id ) {
				switch_to_blog( (int) $site_id );
				$this->run_migrations();
				restore_current_blog();
			}
		} else {
			$this->run_migrations();
		}

		if ( ! get_option( 'core_smtp_activated_time', false ) ) {
			update_option( 'core_smtp_activated_time', time(), false );
		}
		update_option( 'core_smtp_version', CORE_SMTP_VERSION, false );

		if ( $is_fresh_install && ! $network_wide && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			set_transient( 'core_smtp_activation_redirect', '1', MINUTE_IN_SECONDS );
		}
	}

	/**
	 * Ensure plugin updates never trigger the first-time Setup Wizard.
	 *
	 * @param object               $upgrader Upgrader instance.
	 * @param array<string, mixed> $options  Upgrade context.
	 */
	public function on_upgrader_process_complete( $upgrader, array $options ): void {
		if ( ( $options['action'] ?? '' ) === 'update' && ( $options['type'] ?? '' ) === 'plugin' ) {
			delete_transient( 'core_smtp_activation_redirect' );
			if ( get_option( 'core_smtp_activated_time', false ) || get_option( 'core_smtp', false ) ) {
				update_option( 'core_smtp_wizard_completed', 1, false );
			}
		}
	}

	/**
	 * Clear scheduled cron hooks on deactivation.
	 */
	public function deactivate(): void {
		foreach ( self::CRON_HOOKS as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
	}

	/**
	 * Initialize mail pipeline, routing, logs, alerts, and compatibility on `plugins_loaded`.
	 */
	public function on_plugins_loaded(): void {
		$this->replace_phpmailer();
		$this->get_processor()->hooks();
		$this->get_wp_mail_initiator()->hooks();
		$this->get_smart_routing()->hooks();
		$this->get_backup_connections()->hooks();
		$this->get_control()->hooks();
		$this->get_queue()->hooks();
		( new OptimizedEmailSending() )->hooks();
		$this->get_rate_limiting()->hooks();
		( new DebugEvents() )->hooks();

		if ( class_exists( '\\CoreSMTP\\Logs\\Logs' ) ) {
			$this->get_logs()->hooks();
		}
		if ( class_exists( '\\CoreSMTP\\Logs\\Tracking\\Tracking' ) ) {
			( new \CoreSMTP\Logs\Tracking\Tracking() )->hooks();
		}
		if ( class_exists( '\\CoreSMTP\\Logs\\Webhooks\\Webhooks' ) ) {
			( new \CoreSMTP\Logs\Webhooks\Webhooks() )->hooks();
		}
		if ( class_exists( '\\CoreSMTP\\Logs\\DeliveryVerification\\DeliveryVerification' ) ) {
			( new \CoreSMTP\Logs\DeliveryVerification\DeliveryVerification() )->hooks();
		}
		if ( class_exists( '\\CoreSMTP\\Alerts\\Alerts' ) ) {
			$this->get_alerts()->hooks();
		}
		if ( class_exists( '\\CoreSMTP\\Reports\\Reports' ) ) {
			$this->get_reports()->hooks();
		}
		if ( class_exists( '\\CoreSMTP\\Compatibility\\Compatibility' ) ) {
			( new \CoreSMTP\Compatibility\Compatibility() )->hooks();
		}
		if ( class_exists( '\\CoreSMTP\\Abilities\\AbilityRegistrar' ) ) {
			( new \CoreSMTP\Abilities\AbilityRegistrar() )->hooks();
		}
		if ( class_exists( '\\CoreSMTP\\Multisite\\Multisite' ) ) {
			( new \CoreSMTP\Multisite\Multisite() )->hooks();
		}
		if ( class_exists( '\\CoreSMTP\\Admin\\RestController' ) ) {
			( new \CoreSMTP\Admin\RestController() )->hooks();
		}
	}

	/**
	 * Initialize translations, DB migrations, admin area, and conflict checks on `init`.
	 */
	public function on_init(): void {
		if ( WP::in_wp_admin() ) {
			load_plugin_textdomain( 'core-smtp', false, dirname( plugin_basename( CORE_SMTP_PLUGIN_FILE ) ) . '/languages' );

			$stored_ver = (string) get_option( 'core_smtp_version', '' );
			if ( '' !== $stored_ver && CORE_SMTP_VERSION !== $stored_ver ) {
				delete_transient( 'core_smtp_activation_redirect' );
				update_option( 'core_smtp_wizard_completed', 1, false );
				update_option( 'core_smtp_version', CORE_SMTP_VERSION, false );
			}

			$this->run_migrations();

			global $pagenow;
			if ( WP::is_admin_page() || 'plugins.php' === ( $pagenow ?? '' ) ) {
				$conflicts = new Conflicts();
				$conflicts->detect();
				if ( WP::is_admin_page() ) {
					$conflicts->notify();
				}
			}
		}

		if ( is_admin() ) {
			if ( class_exists( '\\CoreSMTP\\Admin\\Area' ) ) {
				$this->get_admin()->hooks();
			}
			if ( class_exists( '\\CoreSMTP\\Admin\\DashboardWidget' ) ) {
				( new \CoreSMTP\Admin\DashboardWidget() )->hooks();
			}
			if ( class_exists( '\\CoreSMTP\\Admin\\AdminBarMenu' ) ) {
				( new \CoreSMTP\Admin\AdminBarMenu() )->hooks();
			}
			if ( class_exists( '\\CoreSMTP\\Admin\\SiteHealth' ) ) {
				( new \CoreSMTP\Admin\SiteHealth() )->hooks();
			}
			if ( class_exists( '\\CoreSMTP\\Logs\\Export\\Handler' ) ) {
				( new \CoreSMTP\Logs\Export\Handler() )->hooks();
			}
			if ( class_exists( '\\CoreSMTP\\Logs\\Importers\\Importers' ) ) {
				( new \CoreSMTP\Logs\Importers\Importers() )->hooks();
			}
		}

		if ( current_user_can( $this->get_capability_manage_options() ) ) {
			add_action( 'admin_notices', [ WP::class, 'display_admin_notices' ] );
			if ( WP::use_global_plugin_settings() ) {
				add_action( 'network_admin_notices', [ WP::class, 'display_admin_notices' ] );
			}
		}
	}

	/**
	 * Replace WordPress's global $phpmailer with CoreSMTP\MailCatcher.
	 */
	public function replace_phpmailer(): void {
		global $phpmailer;
		if ( ! ( $phpmailer instanceof MailCatcher ) ) {
			$phpmailer = new MailCatcher( true );
		}
	}

	/**
	 * Create/upgrade all custom plugin database tables.
	 */
	public function run_migrations(): void {
		\CoreSMTP\DebugEvents\Migration::run();
		QueueMigration::run();

		if ( class_exists( '\\CoreSMTP\\Logs\\Migration' ) ) {
			\CoreSMTP\Logs\Migration::run();
		}
		if ( class_exists( '\\CoreSMTP\\Logs\\Attachments\\Migration' ) ) {
			\CoreSMTP\Logs\Attachments\Migration::run();
		}
		if ( class_exists( '\\CoreSMTP\\Logs\\Tracking\\Migration' ) ) {
			\CoreSMTP\Logs\Tracking\Migration::run();
		}
		if ( class_exists( '\\CoreSMTP\\Logs\\Suppression\\SuppressionMigration' ) ) {
			\CoreSMTP\Logs\Suppression\SuppressionMigration::run();
		}
	}

	/**
	 * Return list of all custom database table names managed by Core SMTP.
	 *
	 * @return string[]
	 */
	public function get_custom_db_tables(): array {
		$tables = [
			DebugEvents::get_table_name(),
			Queue::get_table_name(),
		];
		if ( class_exists( '\\CoreSMTP\\Logs\\Logs' ) ) {
			$tables[] = \CoreSMTP\Logs\Logs::get_table_name();
		}
		if ( class_exists( '\\CoreSMTP\\Logs\\Attachments\\Attachments' ) ) {
			$tables[] = \CoreSMTP\Logs\Attachments\Attachments::get_attachment_files_table_name();
			$tables[] = \CoreSMTP\Logs\Attachments\Attachments::get_email_attachments_table_name();
		}
		if ( class_exists( '\\CoreSMTP\\Logs\\Tracking\\Tracking' ) ) {
			$tables[] = \CoreSMTP\Logs\Tracking\Tracking::get_events_table_name();
			$tables[] = \CoreSMTP\Logs\Tracking\Tracking::get_links_table_name();
		}
		if ( class_exists( '\\CoreSMTP\\Logs\\Suppression\\Suppression' ) ) {
			$tables[] = \CoreSMTP\Logs\Suppression\Suppression::get_table_name();
		}
		return $tables;
	}

	/**
	 * Check for missing tables and repair via migrations.
	 *
	 * @return string[] Remaining missing tables after repair attempt.
	 */
	public function repair_db_tables(): array {
		delete_option( \CoreSMTP\DebugEvents\Migration::VERSION_OPTION );
		delete_option( QueueMigration::VERSION_OPTION );
		if ( class_exists( '\\CoreSMTP\\Logs\\Migration' ) ) {
			delete_option( \CoreSMTP\Logs\Migration::VERSION_OPTION );
		}
		if ( class_exists( '\\CoreSMTP\\Logs\\Attachments\\Migration' ) ) {
			delete_option( \CoreSMTP\Logs\Attachments\Migration::VERSION_OPTION );
		}
		if ( class_exists( '\\CoreSMTP\\Logs\\Tracking\\Migration' ) ) {
			delete_option( \CoreSMTP\Logs\Tracking\Migration::VERSION_OPTION );
		}
		if ( class_exists( '\\CoreSMTP\\Logs\\Suppression\\SuppressionMigration' ) ) {
			delete_option( \CoreSMTP\Logs\Suppression\SuppressionMigration::VERSION_OPTION );
		}

		$this->run_migrations();
		return DB::get_missing_tables( $this->get_custom_db_tables() );
	}

	/**
	 * Required capability for managing Core SMTP settings.
	 *
	 * @return string
	 */
	public function get_capability_manage_options(): string {
		return WP::use_global_plugin_settings() ? 'manage_network_options' : (string) apply_filters( 'core_smtp_capability_manage_options', 'manage_options' );
	}

	public function get_connections_manager(): ConnectionsManager {
		return $this->connections_manager ??= new ConnectionsManager();
	}

	public function get_processor(): Processor {
		return $this->processor ??= new Processor( $this->get_connections_manager() );
	}

	public function get_wp_mail_initiator(): WPMailInitiator {
		return $this->wp_mail_initiator ??= new WPMailInitiator();
	}

	public function get_backup_connections(): BackupConnections {
		return $this->backup_connections ??= new BackupConnections( $this->get_connections_manager(), $this->get_processor() );
	}

	public function get_smart_routing(): SmartRouting {
		return $this->smart_routing ??= new SmartRouting( $this->get_connections_manager(), $this->get_processor(), $this->get_wp_mail_initiator() );
	}

	public function get_queue(): Queue {
		return $this->queue ??= new Queue();
	}

	public function get_rate_limiting(): RateLimiting {
		return $this->rate_limiting ??= new RateLimiting( $this->get_queue() );
	}

	public function get_control(): Control {
		return $this->control ??= new Control();
	}

	public function get_logs(): \CoreSMTP\Logs\Logs {
		return $this->logs ??= new \CoreSMTP\Logs\Logs();
	}

	public function get_alerts(): \CoreSMTP\Alerts\Alerts {
		return $this->alerts ??= new \CoreSMTP\Alerts\Alerts();
	}

	public function get_reports(): \CoreSMTP\Reports\Reports {
		return $this->reports ??= new \CoreSMTP\Reports\Reports();
	}

	public function get_admin(): \CoreSMTP\Admin\Area {
		return $this->admin ??= new \CoreSMTP\Admin\Area();
	}
}
