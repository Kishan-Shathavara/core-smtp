<?php
/**
 * WordPress REST API Controller powering the Core SMTP React 19 Admin SPA.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Admin;

use CoreSMTP\Alerts\Alerts;
use CoreSMTP\Connections\ConditionalLogic;
use CoreSMTP\Connections\PrimaryConnection;
use CoreSMTP\Control\Control;
use CoreSMTP\DebugEvents\DebugEvents;
use CoreSMTP\EmailSendingDebug;
use CoreSMTP\Helpers\DB;
use CoreSMTP\Helpers\Helpers;
use CoreSMTP\Helpers\WP;
use CoreSMTP\Logs\Attachments\Attachments;
use CoreSMTP\Logs\DeliveryVerification\DeliveryVerification;
use CoreSMTP\Logs\Email;
use CoreSMTP\Logs\Export\Handler as ExportHandler;
use CoreSMTP\Logs\Importers\Importers;
use CoreSMTP\Logs\Logs;
use CoreSMTP\Logs\Suppression\Suppression;
use CoreSMTP\Logs\Tracking\Tracking;
use CoreSMTP\Logs\Webhooks\Webhooks;
use CoreSMTP\Multisite\Multisite;
use CoreSMTP\Options;
use CoreSMTP\Providers\AmazonSES\Auth as SESAuth;
use CoreSMTP\Providers\AuthAbstract;
use CoreSMTP\Providers\Loader;
use CoreSMTP\Providers\Preflight;
use CoreSMTP\Reports\Reports;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exposes `core-smtp/v1/admin/*` endpoints with capability and nonce protection.
 */
class RestController {

	const REST_NAMESPACE = 'core-smtp/v1';

	public function hooks(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/**
	 * Permission callback enforcing Core SMTP management capability.
	 *
	 * @return bool
	 */
	public function check_permission(): bool {
		$allowed = current_user_can( core_smtp()->get_capability_manage_options() );
		if (
			$allowed
			&& is_multisite()
			&& ! WP::use_global_plugin_settings()
			&& current_user_can( 'manage_network_options' )
			&& ! empty( $_SERVER['HTTP_X_CORE_SMTP_NETWORK_ADMIN'] )
			&& function_exists( 'switch_to_blog' )
		) {
			$target_site = Multisite::get_selected_site_id();
			if ( $target_site > 0 && get_current_blog_id() !== $target_site ) {
				switch_to_blog( $target_site );
			}
		}
		return $allowed;
	}

	/**
	 * Register all admin REST routes.
	 */
	public function register_routes(): void {
		$routes = [
			[ '/admin/bootstrap', 'GET', 'get_bootstrap' ],
			[ '/admin/dashboard', 'GET', 'get_dashboard' ],
			[ '/admin/dashboard/layout', 'POST', 'save_dashboard_layout' ],
			[ '/admin/settings', 'GET', 'get_settings' ],
			[ '/admin/settings', 'POST', 'save_settings' ],
			[ '/admin/settings/reset-mailer', 'POST', 'reset_mailer' ],
			[ '/admin/preflight', 'POST', 'run_preflight' ],
			[ '/admin/connections', 'POST', 'create_connection' ],
			[ '/admin/connections/(?P<id>[a-zA-Z0-9_\-]+)/promote', 'POST', 'promote_connection' ],
			[ '/admin/connections/(?P<id>[a-zA-Z0-9_\-]+)', 'DELETE', 'delete_connection' ],
			[ '/admin/oauth/(?P<provider>[a-z0-9]+)/disconnect', 'POST', 'oauth_disconnect' ],
			[ '/admin/amazonses/identities', 'POST', 'amazonses_identity_action' ],
			[ '/admin/logs', 'GET', 'list_logs' ],
			[ '/admin/logs/bulk', 'POST', 'bulk_logs' ],
			[ '/admin/logs/(?P<id>\d+)', 'GET', 'get_log' ],
			[ '/admin/logs/(?P<id>\d+)', 'DELETE', 'delete_log' ],
			[ '/admin/logs/(?P<id>\d+)/resend', 'POST', 'resend_log' ],
			[ '/admin/logs/(?P<id>\d+)/recheck', 'POST', 'recheck_log' ],
			[ '/admin/reports', 'GET', 'get_reports' ],
			[ '/admin/tools/test-email', 'POST', 'send_test_email' ],
			[ '/admin/tools/domain-check', 'POST', 'run_domain_check' ],
			[ '/admin/tools/export', 'POST', 'export_logs' ],
			[ '/admin/tools/import-settings', 'POST', 'import_settings' ],
			[ '/admin/tools/import-logs', 'POST', 'import_logs' ],
			[ '/admin/tools/debug-events', 'GET', 'get_debug_events' ],
			[ '/admin/tools/debug-events', 'DELETE', 'delete_debug_events' ],
			[ '/admin/tools/queue', 'GET', 'get_queue_status' ],
			[ '/admin/tools/queue/process', 'POST', 'process_queue' ],
			[ '/admin/tools/queue/(?P<id>\d+)/send', 'POST', 'send_queued_item' ],
			[ '/admin/tools/queue/(?P<id>\d+)', 'DELETE', 'delete_queued_item' ],
			[ '/admin/tools/suppressions', 'GET', 'get_suppressions' ],
			[ '/admin/tools/suppressions', 'POST', 'add_suppression' ],
			[ '/admin/tools/suppressions/(?P<id>\d+)', 'DELETE', 'delete_suppression' ],
			[ '/admin/webhooks/(?P<mailer>[a-z0-9]+)/register', 'POST', 'register_webhook' ],
			[ '/admin/tools/test-alerts', 'POST', 'send_test_alerts' ],
			[ '/admin/multisite/select-site', 'POST', 'select_multisite_site' ],
			[ '/admin/wizard/complete', 'POST', 'complete_wizard' ],
			[ '/admin/wizard/dismiss', 'POST', 'dismiss_wizard' ],
		];

		foreach ( $routes as [ $path, $method, $handler ] ) {
			register_rest_route(
				self::REST_NAMESPACE,
				$path,
				[
					'methods'             => $method,
					'callback'            => [ $this, $handler ],
					'permission_callback' => [ $this, 'check_permission' ],
				]
			);
		}
	}

	/**
	 * Bootstrap metadata, schemas, connections list, and available importers.
	 */
	public function get_bootstrap(): \WP_REST_Response {
		$providers = [];
		foreach ( Loader::get_all_options() as $slug => $opt ) {
			$providers[] = [
				'slug'                      => $slug,
				'title'                     => $opt->get_title(),
				'description'               => $opt->get_description(),
				'recommended'               => $opt->is_recommended(),
				'supports'                  => $opt->get_supports(),
				'fields'                    => $opt->get_fields_schema(),
				'has_oauth'                 => in_array( $slug, [ 'gmail', 'outlook', 'zoho' ], true ),
				'webhook_url'               => in_array( $slug, Webhooks::SUPPORTED_MAILERS, true ) ? Webhooks::get_webhook_url( $slug ) : '',
				'can_auto_register_webhook' => in_array( $slug, Webhooks::AUTO_REGISTER_MAILERS, true ),
			];
		}

		return new \WP_REST_Response(
			[
				'version'               => CORE_SMTP_VERSION,
				'plugin_url'            => CORE_SMTP_PLUGIN_URL,
				'site_name'             => get_bloginfo( 'name' ),
				'site_domain'           => WP::get_site_domain(),
				'admin_email'           => get_option( 'admin_email', '' ),
				'is_multisite'          => is_multisite(),
				'network_wide'          => WP::use_global_plugin_settings(),
				'selected_site_id'      => is_multisite() ? Multisite::get_selected_site_id() : 0,
				'multisite_sites'       => ( is_multisite() && current_user_can( 'manage_network_options' ) ) ? Multisite::get_sites_list() : [],
				'theme'                 => (string) Options::init()->get( 'general', 'theme', 'light' ),
				'providers'             => $providers,
				'connections'           => $this->serialize_connections(),
				'control_sections'      => Control::get_sections(),
				'routing_properties'    => ConditionalLogic::get_properties(),
				'routing_operators'     => ConditionalLogic::OPERATORS,
				'alert_channels'        => Alerts::CHANNELS,
				'export_columns'        => ExportHandler::get_columns(),
				'import_sources'        => Importers::get_available_settings_sources(),
				'wp_mail_logging_count' => Importers::get_wp_mail_logging_count(),
				'missing_tables'        => DB::get_missing_tables( core_smtp()->get_custom_db_tables() ),
				'summary_preview_url'   => admin_url( 'admin.php?page=core-smtp&mode=summary_report_preview' ),
				'wizard_completed'      => (bool) get_option( 'core_smtp_wizard_completed', false ),
			],
			200
		);
	}

	/**
	 * Dashboard metrics, daily series, sources, connections health, and recent logs.
	 */
	public function get_dashboard( \WP_REST_Request $request ): \WP_REST_Response {
		$days          = max( 1, min( 366, (int) ( $request->get_param( 'days' ) ?: 30 ) ) );
		$force_refresh = ! empty( $request->get_param( 'refresh_dns' ) );
		$end           = gmdate( 'Y-m-d' );
		$start         = gmdate( 'Y-m-d', strtotime( '-' . ( $days - 1 ) . ' days' ) );
		$prev_end      = gmdate( 'Y-m-d', strtotime( "-{$days} days" ) );
		$prev_strt     = gmdate( 'Y-m-d', strtotime( '-' . ( ( $days * 2 ) - 1 ) . ' days' ) );

		$recent = Logs::query( [ 'limit' => 6 ] )['items'];
		if ( ! empty( $recent ) ) {
			( new DeliveryVerification() )->verify_pending_for_emails( $recent );
		}

		$reports  = new Reports();
		$totals   = $reports->get_totals( $start, $end );
		$previous = $reports->get_totals( $prev_strt, $prev_end );
		$series   = $reports->get_daily_series( $start, $end );
		$sources  = $reports->get_by_initiator( $start, $end, 6 );
		$failures = EmailSendingDebug::get_failed();

		$recent_out = [];
		foreach ( $recent as $em ) {
			$recent_out[] = $this->serialize_log_summary( $em );
		}

		$series_out = [];
		foreach ( $series as $day => $row ) {
			$series_out[] = array_merge( [ 'date' => $day ], $row );
		}

		return new \WP_REST_Response(
			[
				'days'          => $days,
				'totals'        => $totals,
				'previous'      => $previous,
				'series'        => $series_out,
				'sources'       => $sources,
				'recent_logs'   => $recent_out,
				'connections'   => $this->serialize_connections( $failures ),
				'domain_status' => $this->get_dashboard_domain_status( $force_refresh ),
				'layout'        => $this->get_user_dashboard_layout(),
				'queue_pending' => core_smtp()->get_queue()->count_queued_emails(),
				'queue_enabled' => core_smtp()->get_queue()->is_enabled(),
			],
			200
		);
	}

	/**
	 * Default ordered 12-column dashboard widget definitions.
	 *
	 * @return array<int, array{id: string, colSpan: int, height: int|null}>
	 */
	private function get_default_dashboard_layout(): array {
		return [
			[ 'id' => 'metrics', 'colSpan' => 12, 'height' => null ],
			[ 'id' => 'delivery_volume', 'colSpan' => 8, 'height' => null ],
			[ 'id' => 'domain_status', 'colSpan' => 4, 'height' => null ],
			[ 'id' => 'recent_activity', 'colSpan' => 8, 'height' => null ],
			[ 'id' => 'connections', 'colSpan' => 4, 'height' => null ],
			[ 'id' => 'queue_status', 'colSpan' => 6, 'height' => null ],
			[ 'id' => 'top_sources', 'colSpan' => 6, 'height' => null ],
		];
	}

	/**
	 * Sanitize dashboard widget layout list while keeping every default widget present.
	 *
	 * @param mixed $raw Incoming layout array.
	 *
	 * @return array<int, array{id: string, colSpan: int, height: int|null}>
	 */
	private function sanitize_dashboard_layout( $raw ): array {
		$defaults    = $this->get_default_dashboard_layout();
		$default_map = [];
		foreach ( $defaults as $def ) {
			$default_map[ $def['id'] ] = $def;
		}

		$clean = [];
		$seen  = [];
		if ( is_array( $raw ) ) {
			foreach ( $raw as $item ) {
				if ( ! is_array( $item ) || empty( $item['id'] ) ) {
					continue;
				}
				$id = sanitize_key( (string) $item['id'] );
				if ( ! isset( $default_map[ $id ] ) || isset( $seen[ $id ] ) ) {
					continue;
				}
				$col = isset( $item['colSpan'] ) ? (int) $item['colSpan'] : $default_map[ $id ]['colSpan'];
				$col = max( 3, min( 12, $col ) );
				$h   = null;
				if ( isset( $item['height'] ) && is_numeric( $item['height'] ) && (int) $item['height'] > 0 ) {
					$h = max( 180, min( 900, (int) $item['height'] ) );
				}
				$clean[]     = [
					'id'      => $id,
					'colSpan' => $col,
					'height'  => $h,
				];
				$seen[ $id ] = true;
			}
		}

		foreach ( $defaults as $def ) {
			if ( ! isset( $seen[ $def['id'] ] ) ) {
				$clean[] = $def;
			}
		}

		return $clean;
	}

	/**
	 * Load sanitized per-user dashboard widget layout.
	 */
	private function get_user_dashboard_layout(): array {
		$uid = get_current_user_id();
		if ( $uid <= 0 ) {
			return $this->get_default_dashboard_layout();
		}
		$saved = get_user_meta( $uid, 'core_smtp_dashboard_layout', true );
		if ( empty( $saved ) || ! is_array( $saved ) ) {
			return $this->get_default_dashboard_layout();
		}
		return $this->sanitize_dashboard_layout( $saved );
	}

	/**
	 * Persist or reset the current user's dashboard widget layout.
	 */
	public function save_dashboard_layout( \WP_REST_Request $request ): \WP_REST_Response {
		$body = $request->get_json_params() ?: [];
		$uid  = get_current_user_id();

		if ( ! empty( $body['reset'] ) ) {
			if ( $uid > 0 ) {
				delete_user_meta( $uid, 'core_smtp_dashboard_layout' );
			}
			return new \WP_REST_Response(
				[
					'ok'     => true,
					'reset'  => true,
					'layout' => $this->get_default_dashboard_layout(),
				],
				200
			);
		}

		$clean = $this->sanitize_dashboard_layout( $body['layout'] ?? [] );
		if ( $uid > 0 ) {
			update_user_meta( $uid, 'core_smtp_dashboard_layout', $clean );
		}

		return new \WP_REST_Response(
			[
				'ok'     => true,
				'reset'  => false,
				'layout' => $clean,
			],
			200
		);
	}

	/**
	 * Build or read cached DNS status summary (MX, SPF, DKIM, DMARC) for the active domain.
	 */
	private function get_dashboard_domain_status( bool $force_refresh = false ): array {
		$site_domain  = WP::get_site_domain();
		$primary_from = (string) core_smtp()->get_connections_manager()->get_primary_connection()->get_options()->get( 'mail', 'from_email', '' );
		$checker      = new DomainChecker();
		$from_domain  = '' !== $primary_from ? $checker->extract_domain( $primary_from ) : '';
		$target       = '' !== $from_domain ? $from_domain : $site_domain;
		$source       = '' !== $from_domain ? 'from_email' : 'site_domain';

		if ( ! $checker->is_valid_domain( strtolower( $target ) ) ) {
			return [
				'domain'        => $target,
				'source'        => $source,
				'site_domain'   => $site_domain,
				'status'        => 'issue',
				'passed_count'  => 0,
				'issue_count'   => 1,
				'error_count'   => 0,
				'warning_count' => 1,
				'message'       => __( 'Local or non-public hostnames cannot be verified via public DNS.', 'core-smtp' ),
				'checks'        => new \stdClass(),
				'checked_at'    => time(),
			];
		}

		$cache_key = 'core_smtp_dash_dns_' . md5( $target );
		if ( ! $force_refresh ) {
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) && isset( $cached['checks'] ) ) {
				$cached['source']      = $source;
				$cached['site_domain'] = $site_domain;
				return $cached;
			}
		}

		$result = $checker->check( $target );
		$result['source']      = $source;
		$result['site_domain'] = $site_domain;
		$result['checked_at']  = time();
		set_transient( $cache_key, $result, 15 * MINUTE_IN_SECONDS );

		return $result;
	}

	/**
	 * Retrieve sanitized settings for a connection + global plugin tabs.
	 */
	public function get_settings( \WP_REST_Request $request ): \WP_REST_Response {
		$conn_id = sanitize_key( (string) ( $request->get_param( 'connection_id' ) ?: PrimaryConnection::ID ) );
		return new \WP_REST_Response( $this->build_settings_payload( $conn_id ), 200 );
	}

	/**
	 * Build normalized settings payload with masked secrets for a connection.
	 *
	 * @param string $conn_id Connection identifier.
	 *
	 * @return array<string, mixed>
	 */
	private function build_settings_payload( string $conn_id ): array {
		$cm         = core_smtp()->get_connections_manager();
		$connection = $cm->get_connection( $conn_id, true );
		$conn_opts  = $connection->get_options();
		$global     = Options::init();

		$masked_provider = [];
		$const_locked    = [];
		$oauth_state     = [];
		$ses_identities  = [];

		foreach ( Options::MAILERS as $slug ) {
			if ( 'mail' === $slug ) {
				$masked_provider['mail'] = [];
				continue;
			}
			$grp  = $conn_opts->get_group( $slug );
			$sens = Options::ENCRYPTED_FIELDS[ $slug ] ?? [];
			foreach ( $grp as $k => $v ) {
				if ( in_array( $k, $sens, true ) && '' !== (string) $v ) {
					$grp[ $k ] = '********';
				}
				if ( $conn_opts->is_const_defined( $slug, (string) $k ) ) {
					$const_locked[ "{$slug}.{$k}" ] = true;
				}
			}
			$masked_provider[ $slug ] = $grp;
		}

		foreach ( [ 'gmail', 'outlook', 'zoho' ] as $oauth_slug ) {
			$auth = Loader::get_auth( $oauth_slug, $connection );
			if ( $auth instanceof AuthAbstract ) {
				$oauth_state[ $oauth_slug ] = [
					'connected'    => $auth->is_connected(),
					'auth_url'     => $auth->get_auth_url(),
					'redirect_uri' => $auth->get_redirect_uri(),
					'user_details' => $conn_opts->get( $oauth_slug, 'user_details', [] ),
				];
			}
		}

		if ( 'amazonses' === $connection->get_mailer_slug() && '' !== (string) $conn_opts->get( 'amazonses', 'client_id', '' ) ) {
			$ses_identities = ( new SESAuth( $connection ) )->list_identities();
		}

		$alerts_data = [];
		foreach ( array_keys( Alerts::CHANNELS ) as $ch ) {
			$grp = $global->get_group( 'alert_' . $ch );
			if ( 'twilio_sms' === $ch && ! empty( $grp['auth_token'] ) ) {
				$grp['auth_token'] = '********';
			}
			if ( 'whatsapp' === $ch && ! empty( $grp['access_token'] ) ) {
				$grp['access_token'] = '********';
			}
			$alerts_data[ 'alert_' . $ch ] = $grp;
		}

		$uid          = get_current_user_id();
		$oauth_notice = null;
		if ( $uid > 0 && function_exists( 'get_transient' ) ) {
			$flash = get_transient( 'core_smtp_oauth_flash_' . $uid );
			if ( is_array( $flash ) && ! empty( $flash['message'] ) ) {
				$oauth_notice = $flash;
				delete_transient( 'core_smtp_oauth_flash_' . $uid );
			}
		}

		return [
			'connection_id'     => $connection->get_id(),
			'connection_name'   => $connection->get_name(),
			'is_primary'        => $connection->is_primary(),
			'mail'              => $conn_opts->get_group( 'mail' ),
			'providers'         => $masked_provider,
			'const_locked'      => $const_locked,
			'oauth'             => $oauth_state,
			'oauth_notice'      => $oauth_notice,
			'ses_identities'    => $ses_identities,
			'backup_connection' => $global->get_group( 'backup_connection' ),
			'smart_routing'     => $global->get_group( 'smart_routing' ),
			'logs'              => $global->get_group( 'logs' ),
			'alerts'            => array_merge( [ 'alert_events' => $global->get_group( 'alert_events' ) ], $alerts_data ),
			'control'           => $global->get_group( 'control' ),
			'general'           => $global->get_group( 'general' ),
			'rate_limit'        => $global->get_group( 'rate_limit' ),
			'debug_events'      => $global->get_group( 'debug_events' ),
			'connections'       => $this->serialize_connections(),
		];
	}

	/**
	 * Persist settings payload from React Settings workspace.
	 */
	public function save_settings( \WP_REST_Request $request ): \WP_REST_Response {
		$body       = $request->get_json_params() ?: [];
		$conn_id    = sanitize_key( (string) ( $body['connection_id'] ?? PrimaryConnection::ID ) );
		$cm         = core_smtp()->get_connections_manager();
		$connection = $cm->get_connection( $conn_id, true );
		$conn_opts  = $connection->get_options();
		$global     = Options::init();

		$conn_update = [];
		if ( ! $connection->is_primary() && isset( $body['connection_name'] ) ) {
			$conn_update['connection'] = [ 'name' => sanitize_text_field( (string) $body['connection_name'] ) ];
		}
		if ( isset( $body['mail'] ) && is_array( $body['mail'] ) ) {
			$m                   = $body['mail'];
			$mailer              = sanitize_key( (string) ( $m['mailer'] ?? 'mail' ) );
			$conn_update['mail'] = [
				'from_email'       => sanitize_email( (string) ( $m['from_email'] ?? '' ) ),
				'from_name'        => sanitize_text_field( (string) ( $m['from_name'] ?? '' ) ),
				'from_email_force' => ! empty( $m['from_email_force'] ),
				'from_name_force'  => ! empty( $m['from_name_force'] ),
				'return_path'      => ! empty( $m['return_path'] ),
				'mailer'           => in_array( $mailer, Options::MAILERS, true ) ? $mailer : 'mail',
			];
		}

		if ( ! empty( $body['providers'] ) && is_array( $body['providers'] ) ) {
			foreach ( $body['providers'] as $slug => $fields ) {
				$slug = sanitize_key( (string) $slug );
				// Never let the empty "mail" provider schema overwrite $conn_update['mail'] (sender & active mailer group).
				if ( 'mail' === $slug || ! in_array( $slug, Options::MAILERS, true ) || ! is_array( $fields ) ) {
					continue;
				}
				$clean = [];
				foreach ( $fields as $k => $v ) {
					$key = sanitize_key( (string) $k );
					if ( in_array( $key, [ 'auth', 'autotls', 'has_pro_plan' ], true ) ) {
						$clean[ $key ] = (bool) $v;
					} elseif ( 'port' === $key ) {
						$clean[ $key ] = (int) $v;
					} elseif ( is_string( $v ) ) {
						$clean[ $key ] = trim( $v );
					}
				}
				$conn_update[ $slug ] = $clean;
			}
		}

		if ( ! empty( $conn_update ) ) {
			$conn_opts->set( $conn_update );
		}

		$global_update = [];
		if ( $connection->is_primary() && isset( $body['backup_connection'] ) && is_array( $body['backup_connection'] ) ) {
			$global_update['backup_connection'] = [
				'connection_id' => sanitize_key( (string) ( $body['backup_connection']['connection_id'] ?? '' ) ),
			];
		}
		if ( isset( $body['smart_routing'] ) && is_array( $body['smart_routing'] ) ) {
			$global_update['smart_routing'] = $this->sanitize_smart_routing( $body['smart_routing'] );
		}
		if ( isset( $body['logs'] ) && is_array( $body['logs'] ) ) {
			$l                     = $body['logs'];
			$global_update['logs'] = [
				'enabled'              => ! empty( $l['enabled'] ),
				'log_blocked_emails'   => ! empty( $l['log_blocked_emails'] ),
				'log_email_content'    => ! empty( $l['log_email_content'] ),
				'save_attachments'     => ! empty( $l['save_attachments'] ),
				'open_email_tracking'  => ! empty( $l['open_email_tracking'] ),
				'click_link_tracking'  => ! empty( $l['click_link_tracking'] ),
				'log_retention_period' => absint( $l['log_retention_period'] ?? 0 ),
			];
		}
		if ( isset( $body['alerts'] ) && is_array( $body['alerts'] ) ) {
			$global_update = array_merge( $global_update, $this->build_alerts_update( $body['alerts'], $global ) );
		}
		if ( isset( $body['control'] ) && is_array( $body['control'] ) ) {
			$ctrl = [];
			foreach ( Control::get_all_keys() as $k ) {
				$ctrl[ $k ] = ! empty( $body['control'][ $k ] );
			}
			$global_update['control'] = $ctrl;
		}
		if ( isset( $body['general'] ) && is_array( $body['general'] ) ) {
			$cur_g                    = $global->get_group( 'general' );
			$g                        = $body['general'];
			$raw_theme                = sanitize_key( (string) ( $g['theme'] ?? ( $cur_g['theme'] ?? 'light' ) ) );
			$global_update['general'] = [
				'do_not_send'                    => array_key_exists( 'do_not_send', $g ) ? ! empty( $g['do_not_send'] ) : ! empty( $cur_g['do_not_send'] ),
				'email_delivery_errors_hidden'   => array_key_exists( 'email_delivery_errors_hidden', $g ) ? ! empty( $g['email_delivery_errors_hidden'] ) : ! empty( $cur_g['email_delivery_errors_hidden'] ),
				'dashboard_widget_hidden'        => array_key_exists( 'dashboard_widget_hidden', $g ) ? ! empty( $g['dashboard_widget_hidden'] ) : ! empty( $cur_g['dashboard_widget_hidden'] ),
				'summary_report_email_disabled'  => array_key_exists( 'summary_report_email_disabled', $g ) ? ! empty( $g['summary_report_email_disabled'] ) : ! empty( $cur_g['summary_report_email_disabled'] ),
				'optimize_email_sending_enabled' => array_key_exists( 'optimize_email_sending_enabled', $g ) ? ! empty( $g['optimize_email_sending_enabled'] ) : ! empty( $cur_g['optimize_email_sending_enabled'] ),
				'auto_suppression'               => array_key_exists( 'auto_suppression', $g ) ? ! empty( $g['auto_suppression'] ) : (bool) ( $cur_g['auto_suppression'] ?? true ),
				'theme'                          => in_array( $raw_theme, [ 'light', 'dark' ], true ) ? $raw_theme : 'light',
				'uninstall'                      => array_key_exists( 'uninstall', $g ) ? ! empty( $g['uninstall'] ) : ! empty( $cur_g['uninstall'] ),
				'network_wide'                   => array_key_exists( 'network_wide', $g ) ? ! empty( $g['network_wide'] ) : ! empty( $cur_g['network_wide'] ),
			];
		}
		if ( isset( $body['rate_limit'] ) && is_array( $body['rate_limit'] ) ) {
			$rl                          = $body['rate_limit'];
			$global_update['rate_limit'] = [
				'enabled' => ! empty( $rl['enabled'] ),
				'minute'  => absint( $rl['minute'] ?? 0 ),
				'hour'    => absint( $rl['hour'] ?? 0 ),
				'day'     => absint( $rl['day'] ?? 0 ),
				'week'    => absint( $rl['week'] ?? 0 ),
				'month'   => absint( $rl['month'] ?? 0 ),
			];
		}
		if ( isset( $body['debug_events'] ) && is_array( $body['debug_events'] ) ) {
			$cur_dbg = $global->get_group( 'debug_events' );
			$global_update['debug_events'] = [
				'email_debug'      => array_key_exists( 'email_debug', $body['debug_events'] )
					? ! empty( $body['debug_events']['email_debug'] )
					: ! empty( $cur_dbg['email_debug'] ),
				'retention_period' => array_key_exists( 'retention_period', $body['debug_events'] )
					? absint( $body['debug_events']['retention_period'] )
					: absint( $cur_dbg['retention_period'] ?? 2592000 ),
			];
		}

		if ( ! empty( $global_update ) ) {
			$global->set( $global_update );
		}

		$refreshed          = $this->build_settings_payload( $conn_id );
		$refreshed['saved'] = true;
		return new \WP_REST_Response( $refreshed, 200 );
	}

	/**
	 * Delete all configured mailer credentials and reset transport to Default (none).
	 */
	public function reset_mailer( \WP_REST_Request $request ): \WP_REST_Response {
		$body       = $request->get_json_params() ?: [];
		$conn_id    = sanitize_key( (string) ( $body['connection_id'] ?? PrimaryConnection::ID ) );
		$connection = core_smtp()->get_connections_manager()->get_connection( $conn_id, true );
		$conn_opts  = $connection->get_options();

		if ( $conn_opts->is_const_defined( 'mail', 'mailer' ) ) {
			return new \WP_REST_Response(
				[
					'message' => __( 'The active mailer is locked by the CORE_SMTP_MAILER constant in wp-config.php.', 'core-smtp' ),
				],
				400
			);
		}

		$conn_opts->reset_mailer();

		$refreshed          = $this->build_settings_payload( $conn_id );
		$refreshed['reset'] = true;
		return new \WP_REST_Response( $refreshed, 200 );
	}

	public function run_preflight( \WP_REST_Request $request ): \WP_REST_Response {
		$body    = $request->get_json_params() ?: [];
		$conn_id = sanitize_key( (string) ( $body['connection_id'] ?? PrimaryConnection::ID ) );
		$conn    = core_smtp()->get_connections_manager()->get_connection( $conn_id, true );
		$result  = ( new Preflight() )->check( $conn );
		return new \WP_REST_Response( $result, 200 );
	}

	public function create_connection( \WP_REST_Request $request ): \WP_REST_Response {
		$body   = $request->get_json_params() ?: [];
		$name   = sanitize_text_field( (string) ( $body['name'] ?? __( 'Secondary Connection', 'core-smtp' ) ) );
		$mailer = sanitize_key( (string) ( $body['mailer'] ?? 'smtp' ) );
		$from   = sanitize_email( (string) ( $body['from_email'] ?? '' ) );

		$id = core_smtp()->get_connections_manager()->create_additional_connection(
			$name,
			[
				'mail' => [
					'mailer'     => in_array( $mailer, Options::MAILERS, true ) ? $mailer : 'smtp',
					'from_email' => $from,
					'from_name'  => sanitize_text_field( (string) ( $body['from_name'] ?? get_bloginfo( 'name' ) ) ),
				],
			]
		);

		return new \WP_REST_Response(
			[
				'id'          => $id,
				'connections' => $this->serialize_connections(),
			],
			201
		);
	}

	public function promote_connection( \WP_REST_Request $request ): \WP_REST_Response {
		$id = sanitize_key( (string) $request->get_param( 'id' ) );
		$ok = core_smtp()->get_connections_manager()->switch_with_primary( $id );
		return new \WP_REST_Response( [ 'ok' => $ok, 'connections' => $this->serialize_connections() ], $ok ? 200 : 400 );
	}

	public function delete_connection( \WP_REST_Request $request ): \WP_REST_Response {
		$id = sanitize_key( (string) $request->get_param( 'id' ) );
		$ok = core_smtp()->get_connections_manager()->delete_additional_connection( $id );
		return new \WP_REST_Response( [ 'ok' => $ok, 'connections' => $this->serialize_connections() ], $ok ? 200 : 400 );
	}

	public function oauth_disconnect( \WP_REST_Request $request ): \WP_REST_Response {
		$provider = sanitize_key( (string) $request->get_param( 'provider' ) );
		$body     = $request->get_json_params() ?: [];
		$conn_id  = sanitize_key( (string) ( $body['connection_id'] ?? PrimaryConnection::ID ) );
		$conn     = core_smtp()->get_connections_manager()->get_connection( $conn_id, true );
		$auth     = Loader::get_auth( $provider, $conn );
		if ( ! ( $auth instanceof AuthAbstract ) ) {
			return new \WP_REST_Response( [ 'ok' => false ], 404 );
		}
		$auth->disconnect();
		return new \WP_REST_Response( [ 'ok' => true ], 200 );
	}

	public function amazonses_identity_action( \WP_REST_Request $request ): \WP_REST_Response {
		$body     = $request->get_json_params() ?: [];
		$conn_id  = sanitize_key( (string) ( $body['connection_id'] ?? PrimaryConnection::ID ) );
		$action   = sanitize_key( (string) ( $body['action'] ?? 'list' ) );
		$identity = sanitize_text_field( (string) ( $body['identity'] ?? '' ) );
		$conn     = core_smtp()->get_connections_manager()->get_connection( $conn_id, true );
		$auth     = new SESAuth( $conn );

		if ( 'create' === $action && '' !== $identity ) {
			return new \WP_REST_Response( $auth->create_identity( $identity ), 200 );
		}
		if ( 'delete' === $action && '' !== $identity ) {
			return new \WP_REST_Response( [ 'ok' => $auth->delete_identity( $identity ) ], 200 );
		}
		return new \WP_REST_Response( $auth->list_identities(), 200 );
	}

	public function list_logs( \WP_REST_Request $request ): \WP_REST_Response {
		$page     = max( 1, (int) ( $request->get_param( 'page' ) ?: 1 ) );
		$per_page = max( 1, min( 100, (int) ( $request->get_param( 'per_page' ) ?: 20 ) ) );
		$status_p = $request->get_param( 'status' );
		$status   = ( null !== $status_p && '' !== $status_p ) ? (int) $status_p : null;

		$query_args = [
			'status'    => $status,
			'search'    => sanitize_text_field( (string) ( $request->get_param( 'search' ) ?: '' ) ),
			'place'     => sanitize_key( (string) ( $request->get_param( 'place' ) ?: 'all' ) ),
			'date_from' => sanitize_text_field( (string) ( $request->get_param( 'date_from' ) ?: '' ) ),
			'date_to'   => sanitize_text_field( (string) ( $request->get_param( 'date_to' ) ?: '' ) ),
			'limit'     => $per_page,
			'offset'    => ( $page - 1 ) * $per_page,
		];
		$res        = Logs::query( $query_args );

		$force_sync = ! empty( $request->get_param( 'refresh_status' ) );
		if ( ! empty( $res['items'] ) ) {
			$changed = ( new DeliveryVerification() )->verify_pending_for_emails( $res['items'], $force_sync ? 5 : 3, $force_sync );
			if ( $changed && null !== $status ) {
				$res = Logs::query( $query_args );
			}
		}

		$items = [];
		foreach ( $res['items'] as $em ) {
			$items[] = $this->serialize_log_summary( $em );
		}

		return new \WP_REST_Response(
			[
				'total'       => $res['total'],
				'page'        => $page,
				'per_page'    => $per_page,
				'total_pages' => max( 1, (int) ceil( $res['total'] / $per_page ) ),
				'items'       => $items,
				'site_domain' => WP::get_site_domain(),
				'tracking'    => [
					'open'  => (bool) Options::init()->get( 'logs', 'open_email_tracking', false ),
					'click' => (bool) Options::init()->get( 'logs', 'click_link_tracking', false ),
				],
			],
			200
		);
	}

	public function get_log( \WP_REST_Request $request ): \WP_REST_Response {
		$id    = (int) $request->get_param( 'id' );
		$email = Logs::get_email( $id );
		if ( ! $email ) {
			return new \WP_REST_Response( [ 'error' => __( 'Email log not found.', 'core-smtp' ) ], 404 );
		}

		if ( in_array( $email->status, [ Email::STATUS_WAITING, Email::STATUS_SENT, Email::STATUS_DELIVERED ], true ) ) {
			( new DeliveryVerification() )->verify_pending_for_emails( [ $email ], 1 );
		}

		$summary                = $this->serialize_log_summary( $email );
		$summary['headers']     = $email->headers;
		$summary['error_text']  = $email->error_text;
		$summary['plain']       = $email->content_plain;
		$summary['html']        = $email->content_html;
		$summary['people']      = $email->people;
		$summary['message_id']  = $email->message_id;
		$summary['parent_id']   = $email->parent_id;
		$summary['initiator_file'] = $email->initiator_file;
		$summary['attachments'] = array_map(
			static fn( $a ) => [
				'filename' => $a['filename'],
				'size'     => Helpers::format_bytes( $a['size'] ),
			],
			( new Attachments() )->get_for_email( $email->id )
		);
		$summary['preview_url'] = html_entity_decode( wp_nonce_url( admin_url( 'admin.php?page=core-smtp-logs&mode=preview&email_id=' . $email->id ), 'core_smtp_log_preview_' . $email->id ) );
		$summary['print_url']   = html_entity_decode( wp_nonce_url( admin_url( 'admin.php?page=core-smtp-logs&mode=print&email_id=' . $email->id ), 'core_smtp_log_print_' . $email->id ) );
		$summary['export_eml']  = html_entity_decode( wp_nonce_url( admin_url( 'admin.php?page=core-smtp-tools&tab=export&core_smtp_export_single=' . $email->id . '&format=eml' ), 'core_smtp_export_single_' . $email->id ) );
		$summary['export_csv']  = html_entity_decode( wp_nonce_url( admin_url( 'admin.php?page=core-smtp-tools&tab=export&core_smtp_export_single=' . $email->id . '&format=csv' ), 'core_smtp_export_single_' . $email->id ) );

		return new \WP_REST_Response( $summary, 200 );
	}

	public function delete_log( \WP_REST_Request $request ): \WP_REST_Response {
		Logs::delete( [ (int) $request->get_param( 'id' ) ] );
		return new \WP_REST_Response( [ 'ok' => true ], 200 );
	}

	public function resend_log( \WP_REST_Request $request ): \WP_REST_Response {
		$id          = (int) $request->get_param( 'id' );
		$body        = $request->get_json_params() ?: [];
		$conn_id     = sanitize_key( (string) ( $body['connection_id'] ?? 'primary' ) );
		$override_to = null;

		if ( array_key_exists( 'to', $body ) && null !== $body['to'] && '' !== $body['to'] ) {
			$raw_list    = is_array( $body['to'] ) ? $body['to'] : explode( ',', (string) $body['to'] );
			$override_to = array_values(
				array_filter(
					array_map( static fn( $e ) => sanitize_email( trim( (string) $e ) ), $raw_list ),
					'is_email'
				)
			);
			if ( empty( $override_to ) ) {
				return new \WP_REST_Response( [ 'ok' => false, 'message' => __( 'Please enter at least one valid recipient email address.', 'core-smtp' ) ], 400 );
			}
		}

		$ok = Logs::resend( $id, $conn_id, $override_to );
		return new \WP_REST_Response( [ 'ok' => $ok ], $ok ? 200 : 400 );
	}

	public function recheck_log( \WP_REST_Request $request ): \WP_REST_Response {
		$id = (int) $request->get_param( 'id' );
		( new DeliveryVerification() )->recheck_now( $id );
		return $this->get_log( $request );
	}

	public function bulk_logs( \WP_REST_Request $request ): \WP_REST_Response {
		$body   = $request->get_json_params() ?: [];
		$action = sanitize_key( (string) ( $body['action'] ?? '' ) );
		$ids    = array_map( 'absint', (array) ( $body['ids'] ?? [] ) );

		if ( 'delete_all' === $action ) {
			Logs::delete_all();
			return new \WP_REST_Response( [ 'ok' => true, 'affected' => 'all' ], 200 );
		}
		if ( 'delete' === $action && ! empty( $ids ) ) {
			Logs::delete( $ids );
			return new \WP_REST_Response( [ 'ok' => true, 'affected' => count( $ids ) ], 200 );
		}
		if ( 'resend' === $action && ! empty( $ids ) ) {
			$resent = 0;
			foreach ( $ids as $id ) {
				if ( Logs::resend( $id ) ) {
					$resent++;
				}
			}
			return new \WP_REST_Response( [ 'ok' => true, 'affected' => $resent ], 200 );
		}
		return new \WP_REST_Response( [ 'ok' => false ], 400 );
	}

	public function get_reports( \WP_REST_Request $request ): \WP_REST_Response {
		$days    = max( 1, min( 366, (int) ( $request->get_param( 'days' ) ?: 30 ) ) );
		$search  = sanitize_text_field( (string) ( $request->get_param( 'search' ) ?: '' ) );
		$end     = gmdate( 'Y-m-d' );
		$start   = gmdate( 'Y-m-d', strtotime( '-' . ( $days - 1 ) . ' days' ) );
		$reports = new Reports();

		$series_out = [];
		foreach ( $reports->get_daily_series( $start, $end ) as $day => $row ) {
			$series_out[] = array_merge( [ 'date' => $day ], $row );
		}

		return new \WP_REST_Response(
			[
				'days'         => $days,
				'totals'       => $reports->get_totals( $start, $end ),
				'series'       => $series_out,
				'by_subject'   => $reports->get_by_subject( $start, $end, $search, 50 ),
				'by_initiator' => $reports->get_by_initiator( $start, $end, 10 ),
			],
			200
		);
	}

	public function send_test_email( \WP_REST_Request $request ): \WP_REST_Response {
		$body    = $request->get_json_params() ?: [];
		$to      = sanitize_email( (string) ( $body['to'] ?? '' ) );
		$is_html = isset( $body['is_html'] ) ? (bool) $body['is_html'] : true;
		$conn_id = sanitize_key( (string) ( $body['connection_id'] ?? PrimaryConnection::ID ) );

		$conn   = core_smtp()->get_connections_manager()->get_connection( $conn_id, true );
		$tester = ( new TestEmail() )->with_connection( $conn )->as_html( $is_html );
		$ok     = $tester->send( $to );

		return new \WP_REST_Response(
			[
				'ok'          => $ok,
				'error'       => $tester->get_last_error(),
				'diagnostics' => $tester->get_diagnostics(),
			],
			200
		);
	}

	public function run_domain_check( \WP_REST_Request $request ): \WP_REST_Response {
		$body     = $request->get_json_params() ?: [];
		$raw      = array_key_exists( 'domain', $body ) ? (string) $body['domain'] : WP::get_site_domain();
		$domain   = sanitize_text_field( $raw );
		$selector = sanitize_text_field( (string) ( $body['selector'] ?? '' ) );

		$checker    = new DomainChecker();
		$validation = $checker->validate_input( $domain, $selector );
		if ( ! $validation['valid'] ) {
			return new \WP_REST_Response(
				[
					'ok'               => false,
					'valid'            => false,
					'domain'           => '',
					'suggested_domain' => $validation['suggested_domain'],
					'message'          => $validation['error'],
					'error'            => $validation['error'],
					'checks'           => new \stdClass(),
				],
				400
			);
		}

		$result = $checker->check( $validation['domain'], $selector );
		if ( '' === $selector ) {
			set_transient(
				'core_smtp_dash_dns_' . md5( $validation['domain'] ),
				array_merge( $result, [ 'checked_at' => time() ] ),
				15 * MINUTE_IN_SECONDS
			);
		}
		return new \WP_REST_Response( $result, 200 );
	}

	public function export_logs( \WP_REST_Request $request ): \WP_REST_Response {
		$body   = $request->get_json_params() ?: [];
		$format = sanitize_key( (string) ( $body['format'] ?? 'csv' ) );
		$fields = array_map( 'sanitize_key', (array) ( $body['fields'] ?? [] ) );
		$res    = ( new ExportHandler() )->generate_file(
			$format,
			$fields,
			[
				'date_from' => sanitize_text_field( (string) ( $body['date_from'] ?? '' ) ),
				'date_to'   => sanitize_text_field( (string) ( $body['date_to'] ?? '' ) ),
				'search'    => sanitize_text_field( (string) ( $body['search'] ?? '' ) ),
			]
		);

		if ( empty( $res['ok'] ) ) {
			return new \WP_REST_Response( [ 'ok' => false, 'error' => $res['error'] ?? __( 'Export failed.', 'core-smtp' ) ], 400 );
		}

		$token = strtolower( wp_generate_password( 24, false, false ) );
		set_transient(
			'core_smtp_export_' . $token,
			[
				'path'     => $res['path'],
				'filename' => $res['filename'],
				'mime'     => $res['mime'],
			],
			HOUR_IN_SECONDS
		);
		wp_schedule_single_event( time() + DAY_IN_SECONDS, 'core_smtp_export_cleanup_file', [ $res['path'] ] );

		$download_url = add_query_arg(
			[
				'core_smtp_download_export' => $token,
				'_wpnonce'                  => wp_create_nonce( 'core_smtp_download_export_' . $token ),
			],
			admin_url( 'admin.php?page=core-smtp-tools&tab=export' )
		);

		return new \WP_REST_Response( [ 'ok' => true, 'count' => $res['count'], 'download_url' => $download_url ], 200 );
	}

	public function import_settings( \WP_REST_Request $request ): \WP_REST_Response {
		$body   = $request->get_json_params() ?: [];
		$source = sanitize_key( (string) ( $body['source'] ?? '' ) );
		$ok     = Importers::import_settings_from( $source );
		return new \WP_REST_Response( [ 'ok' => $ok ], $ok ? 200 : 400 );
	}

	public function import_logs( \WP_REST_Request $request ): \WP_REST_Response {
		$body    = $request->get_json_params() ?: [];
		$last_id = absint( $body['last_id'] ?? 0 );
		return new \WP_REST_Response( Importers::import_wp_mail_logging_batch( $last_id, 100 ), 200 );
	}

	public function get_debug_events( \WP_REST_Request $request ): \WP_REST_Response {
		$res = DebugEvents::query(
			[
				'limit'  => 50,
				'search' => sanitize_text_field( (string) ( $request->get_param( 'search' ) ?: '' ) ),
			]
		);
		$items = array_map(
			static fn( $e ) => [
				'id'         => $e->id,
				'type'       => $e->get_type_label(),
				'event_type' => $e->event_type,
				'content'    => $e->content,
				'initiator'  => $e->initiator,
				'created_at' => $e->created_at,
			],
			$res['items']
		);
		return new \WP_REST_Response( [ 'total' => $res['total'], 'items' => $items ], 200 );
	}

	public function delete_debug_events(): \WP_REST_Response {
		DebugEvents::delete_all();
		return new \WP_REST_Response( [ 'ok' => true ], 200 );
	}

	public function get_queue_status(): \WP_REST_Response {
		$queue = core_smtp()->get_queue();
		return new \WP_REST_Response(
			[
				'enabled' => $queue->is_enabled(),
				'pending' => $queue->count_queued_emails(),
				'items'   => $queue->get_queued_items( 50 ),
			],
			200
		);
	}

	public function process_queue(): \WP_REST_Response {
		$queue     = core_smtp()->get_queue();
		$processed = $queue->process();
		return new \WP_REST_Response(
			[
				'ok'        => true,
				'processed' => $processed,
				'pending'   => $queue->count_queued_emails(),
				'items'     => $queue->get_queued_items( 50 ),
			],
			200
		);
	}

	public function send_queued_item( \WP_REST_Request $request ): \WP_REST_Response {
		$id    = absint( $request->get_param( 'id' ) );
		$queue = core_smtp()->get_queue();
		$ok    = $queue->send_email( $id );
		return new \WP_REST_Response(
			[
				'ok'      => $ok,
				'pending' => $queue->count_queued_emails(),
				'items'   => $queue->get_queued_items( 50 ),
			],
			200
		);
	}

	public function delete_queued_item( \WP_REST_Request $request ): \WP_REST_Response {
		$id    = absint( $request->get_param( 'id' ) );
		$queue = core_smtp()->get_queue();
		$ok    = $queue->delete_queued_item( $id );
		return new \WP_REST_Response(
			[
				'ok'      => $ok,
				'pending' => $queue->count_queued_emails(),
				'items'   => $queue->get_queued_items( 50 ),
			],
			$ok ? 200 : 404
		);
	}

	public function get_suppressions( \WP_REST_Request $request ): \WP_REST_Response {
		$search = sanitize_text_field( (string) ( $request->get_param( 'search' ) ?: '' ) );
		$limit  = max( 1, min( 200, (int) ( $request->get_param( 'limit' ) ?: 50 ) ) );
		$offset = max( 0, (int) ( $request->get_param( 'offset' ) ?: 0 ) );
		return new \WP_REST_Response(
			Suppression::query(
				[
					'search' => $search,
					'limit'  => $limit,
					'offset' => $offset,
				]
			),
			200
		);
	}

	public function add_suppression( \WP_REST_Request $request ): \WP_REST_Response {
		$body   = $request->get_json_params() ?: [];
		$email  = sanitize_email( (string) ( $body['email'] ?? '' ) );
		$reason = sanitize_text_field( (string) ( $body['reason'] ?? __( 'Manually suppressed by administrator.', 'core-smtp' ) ) );
		if ( ! is_email( $email ) ) {
			return new \WP_REST_Response( [ 'ok' => false, 'message' => __( 'Please enter a valid email address.', 'core-smtp' ) ], 400 );
		}
		$ok = Suppression::add( $email, $reason, 'manual' );
		return new \WP_REST_Response( array_merge( [ 'ok' => $ok ], Suppression::query( [ 'limit' => 50 ] ) ), $ok ? 201 : 400 );
	}

	public function delete_suppression( \WP_REST_Request $request ): \WP_REST_Response {
		$id = absint( $request->get_param( 'id' ) );
		$ok = Suppression::remove( $id );
		return new \WP_REST_Response( [ 'ok' => $ok ], $ok ? 200 : 404 );
	}

	public function select_multisite_site( \WP_REST_Request $request ): \WP_REST_Response {
		if ( ! is_multisite() || ! current_user_can( 'manage_network_options' ) ) {
			return new \WP_REST_Response( [ 'ok' => false ], 403 );
		}
		$body    = $request->get_json_params() ?: [];
		$site_id = absint( $body['site_id'] ?? 0 );
		if ( $site_id <= 0 ) {
			return new \WP_REST_Response( [ 'ok' => false ], 400 );
		}
		Multisite::set_selected_site_id( $site_id );
		return new \WP_REST_Response( [ 'ok' => true, 'selected_site_id' => $site_id ], 200 );
	}

	public function register_webhook( \WP_REST_Request $request ): \WP_REST_Response {
		$mailer  = sanitize_key( (string) $request->get_param( 'mailer' ) );
		$body    = $request->get_json_params() ?: [];
		$conn_id = sanitize_key( (string) ( $body['connection_id'] ?? PrimaryConnection::ID ) );
		$conn    = core_smtp()->get_connections_manager()->get_connection( $conn_id, true );
		$res     = Webhooks::register_provider_webhook( $mailer, $conn );
		return new \WP_REST_Response( $res, ! empty( $res['ok'] ) ? 200 : 400 );
	}

	/**
	 * Sanitize incoming Alerts settings payload while preserving masked credentials.
	 */
	private function build_alerts_update( array $alerts_body, Options $global ): array {
		$update       = [];
		$existing_all = $global->get_all_raw( true );

		if ( isset( $alerts_body['alert_events'] ) && is_array( $alerts_body['alert_events'] ) ) {
			$update['alert_events'] = [
				'email_hard_bounced' => ! empty( $alerts_body['alert_events']['email_hard_bounced'] ),
			];
		}

		foreach ( array_keys( Alerts::CHANNELS ) as $ch ) {
			$key = 'alert_' . $ch;
			if ( ! isset( $alerts_body[ $key ] ) || ! is_array( $alerts_body[ $key ] ) ) {
				continue;
			}

			$clean = [];
			foreach ( $alerts_body[ $key ] as $ak => $av ) {
				$ak = sanitize_key( (string) $ak );
				if ( 'enabled' === $ak ) {
					$clean[ $ak ] = (bool) $av;
				} elseif ( '********' === $av ) {
					$clean[ $ak ] = $existing_all[ $key ][ $ak ] ?? '';
				} elseif ( 'webhook_url' === $ak && is_string( $av ) ) {
					$clean[ $ak ] = esc_url_raw( trim( $av ) );
				} elseif ( 'connection_id' === $ak && is_string( $av ) ) {
					$clean[ $ak ] = '' === trim( $av ) ? '' : sanitize_key( $av );
				} elseif ( is_string( $av ) ) {
					$clean[ $ak ] = sanitize_text_field( $av );
				}
			}
			$update[ $key ] = $clean;
		}

		return $update;
	}

	public function send_test_alerts( ?\WP_REST_Request $request = null ): \WP_REST_Response {
		$body = $request ? ( $request->get_json_params() ?: [] ) : [];
		if ( isset( $body['alerts'] ) && is_array( $body['alerts'] ) ) {
			$global = Options::init();
			$update = $this->build_alerts_update( $body['alerts'], $global );
			if ( ! empty( $update ) ) {
				$global->set( $update );
			}
		}

		$raw_results = core_smtp()->get_alerts()->dispatch_now(
			Alerts::FAILED_EMAIL,
			[
				'subject'       => __( 'Core SMTP Test Alert', 'core-smtp' ),
				'to'            => [ get_option( 'admin_email', 'admin@example.com' ) ],
				'error_message' => __( 'Simulated test alert triggered from Core SMTP.', 'core-smtp' ),
				'is_test'       => true,
			]
		);

		if ( empty( $raw_results ) ) {
			return new \WP_REST_Response(
				[
					'ok'           => false,
					'no_channels'  => true,
					'message'      => __( 'No alert channels are enabled. Toggle on at least one channel and configure it before testing.', 'core-smtp' ),
					'results'      => new \stdClass(),
					'passed_count' => 0,
					'failed_count' => 0,
					'total_count'  => 0,
				],
				200
			);
		}

		$results      = [];
		$passed_count = 0;
		$failed_count = 0;
		foreach ( $raw_results as $slug => $res ) {
			$ok = ! empty( $res['ok'] );
			if ( $ok ) {
				++$passed_count;
			} else {
				++$failed_count;
			}
			$results[ $slug ] = [
				'ok'    => $ok,
				'error' => (string) ( $res['error'] ?? '' ),
				'label' => Alerts::CHANNELS[ $slug ] ?? ucfirst( (string) $slug ),
			];
		}

		$total_count = $passed_count + $failed_count;
		$all_ok      = 0 === $failed_count && $total_count > 0;
		if ( $all_ok ) {
			$message = sprintf(
				/* translators: %d: Number of alert channels. */
				_n( 'Test alert delivered to %d enabled channel.', 'Test alerts delivered to all %d enabled channels.', $passed_count, 'core-smtp' ),
				$passed_count
			);
		} elseif ( $passed_count > 0 ) {
			$message = sprintf(
				/* translators: 1: Passed channels, 2: Failed channels. */
				__( '%1$d channel(s) succeeded, %2$d failed. Review details below.', 'core-smtp' ),
				$passed_count,
				$failed_count
			);
		} else {
			$message = sprintf(
				/* translators: %d: Number of failed alert channels. */
				_n( 'Test alert failed on %d enabled channel. Review details below.', 'Test alerts failed on all %d enabled channels. Review details below.', $failed_count, 'core-smtp' ),
				$failed_count
			);
		}

		return new \WP_REST_Response(
			[
				'ok'           => $all_ok,
				'no_channels'  => false,
				'message'      => $message,
				'results'      => $results,
				'passed_count' => $passed_count,
				'failed_count' => $failed_count,
				'total_count'  => $total_count,
			],
			200
		);
	}

	public function complete_wizard( \WP_REST_Request $request ): \WP_REST_Response {
		$body      = $request->get_json_params() ?: [];
		$save_resp = $this->save_settings( $request );
		update_option( 'core_smtp_wizard_completed', 1, false );
		delete_transient( 'core_smtp_activation_redirect' );

		$conn      = core_smtp()->get_connections_manager()->get_primary_connection();
		$preflight = ( new Preflight() )->check( $conn );
		$test_to   = sanitize_email( (string) ( $body['test_recipient'] ?? '' ) );
		$test_out  = null;

		if ( '' !== $test_to ) {
			$tester   = ( new TestEmail() )->with_connection( $conn )->with_context( 'CoreSMTP/Admin/SetupWizard/Test' );
			$ok       = $tester->send( $test_to );
			$test_out = [ 'ok' => $ok, 'error' => $tester->get_last_error() ];
		}

		return new \WP_REST_Response(
			[
				'ok'               => true,
				'wizard_completed' => true,
				'preflight'        => $preflight,
				'test'             => $test_out,
				'settings'         => $save_resp->get_data(),
			],
			200
		);
	}

	/**
	 * Dismiss the first-time Setup Wizard permanently so it never reappears.
	 */
	public function dismiss_wizard(): \WP_REST_Response {
		update_option( 'core_smtp_wizard_completed', 1, false );
		delete_transient( 'core_smtp_activation_redirect' );
		return new \WP_REST_Response(
			[
				'ok'               => true,
				'wizard_completed' => true,
			],
			200
		);
	}

	/**
	 * Serialize connections summary for React selector pills.
	 *
	 * @param array<string, array<string, mixed>> $failures Active connection failures.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function serialize_connections( array $failures = [] ): array {
		$out = [];
		foreach ( core_smtp()->get_connections_manager()->get_all_connections() as $cid => $conn ) {
			$slug  = $conn->get_mailer_slug();
			$opt   = Loader::get_options( $slug );
			$out[] = [
				'id'         => $cid,
				'name'       => $conn->get_name(),
				'title'      => $conn->get_title(),
				'mailer'     => $slug,
				'is_primary' => $conn->is_primary(),
				'complete'   => $opt ? $opt->is_mailer_complete( $conn ) : false,
				'has_error'  => isset( $failures[ $cid ] ),
				'error_msg'  => (string) ( $failures[ $cid ]['message'] ?? '' ),
			];
		}
		return $out;
	}

	private function serialize_log_summary( Email $em ): array {
		$counts = Tracking::get_counts_for_email( $em->id );
		return [
			'id'                => $em->id,
			'subject'           => $em->subject,
			'to'                => (array) ( $em->people['to'] ?? [] ),
			'from'              => (string) ( $em->people['from'] ?? '' ),
			'status'            => $em->status,
			'status_label'      => $em->get_status_label(),
			'error_text'        => $em->error_text,
			'mailer'            => $em->mailer,
			'connection_id'     => $em->get_connection_id(),
			'can_verify_status' => '' !== $em->message_id && DeliveryVerification::supports_mailer( $em->mailer ),
			'initiator_name'    => $em->initiator_name,
			'attachments'       => $em->attachments,
			'opens'             => $counts['opens'],
			'clicks'            => $counts['clicks'],
			'date_sent'         => $em->date_sent,
			'date_formatted'    => WP::datetime_format( $em->date_sent ),
		];
	}

	private function sanitize_smart_routing( array $sr ): array {
		$routes = [];
		foreach ( (array) ( $sr['routes'] ?? [] ) as $route ) {
			if ( ! is_array( $route ) || empty( $route['connection_id'] ) ) {
				continue;
			}
			$groups = [];
			foreach ( (array) ( $route['conditionals'] ?? [] ) as $group ) {
				if ( ! is_array( $group ) ) {
					continue;
				}
				$rules = [];
				foreach ( $group as $rule ) {
					if ( empty( $rule['property'] ) || empty( $rule['operator'] ) ) {
						continue;
					}
					$rules[] = [
						'property' => sanitize_key( (string) $rule['property'] ),
						'operator' => sanitize_text_field( (string) $rule['operator'] ),
						'value'    => sanitize_text_field( (string) ( $rule['value'] ?? '' ) ),
					];
				}
				if ( ! empty( $rules ) ) {
					$groups[] = $rules;
				}
			}
			if ( ! empty( $groups ) ) {
				$routes[] = [
					'connection_id' => sanitize_key( (string) $route['connection_id'] ),
					'conditionals'  => $groups,
				];
			}
		}

		return [
			'enabled' => ! empty( $sr['enabled'] ),
			'routes'  => $routes,
		];
	}
}
