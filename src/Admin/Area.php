<?php
/**
 * Main Admin Area controller (Menus, SPA asset mounting, OAuth callback, Fresh-install Wizard redirect).
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Admin;

use CoreSMTP\Helpers\WP;
use CoreSMTP\Providers\Loader;
use CoreSMTP\Reports\Reports;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Coordinates WordPress admin menus, React SPA mounting, OAuth callbacks, and first-time onboarding redirect.
 */
class Area {

	const SLUG = 'core-smtp';

	private LogsPage $logs_page;
	private SetupWizard $wizard;

	public function __construct() {
		$this->logs_page = new LogsPage();
		$this->wizard    = new SetupWizard();
	}

	public function hooks(): void {
		add_action( 'admin_menu', [ $this, 'register_menus' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
		add_action( 'admin_head', [ $this, 'render_menu_icon_styles' ] );
		add_action( 'admin_init', [ $this, 'maybe_redirect_to_wizard' ], 1 );
		add_action( 'admin_init', [ $this, 'handle_actions' ] );
		add_action( 'admin_init', [ $this->logs_page, 'handle_actions' ] );
		add_filter( 'plugin_action_links_' . plugin_basename( CORE_SMTP_PLUGIN_FILE ), [ $this, 'plugin_action_links' ] );
	}

	/**
	 * Keep the Core SMTP SVG menu icon sized and centered at full opacity across all admin screens.
	 */
	public function render_menu_icon_styles(): void {
		echo '<style>#adminmenu #toplevel_page_core-smtp .wp-menu-image img{width:20px;height:20px;padding:7px 0;opacity:1;display:inline-block;}</style>';
	}

	/**
	 * Return the bundled Core SMTP SVG logo URL for WordPress `add_menu_page()`.
	 *
	 * Uses a direct `.svg` asset URL instead of `data:image/svg+xml;base64,...` so WordPress
	 * `svg-painter.js` does not overwrite the gradient fill with a solid monochrome silhouette.
	 *
	 * @return string SVG asset URL.
	 */
	public static function get_menu_icon(): string {
		return CORE_SMTP_PLUGIN_URL . 'assets/images/core-smtp-logo.svg';
	}

	public function register_menus(): void {
		$cap = core_smtp()->get_capability_manage_options();

		add_menu_page(
			__( 'Core SMTP', 'core-smtp' ),
			__( 'Core SMTP', 'core-smtp' ),
			$cap,
			self::SLUG,
			[ $this, 'render_dashboard_page' ],
			self::get_menu_icon(),
			98
		);

		add_submenu_page( self::SLUG, __( 'Dashboard', 'core-smtp' ), __( 'Dashboard', 'core-smtp' ), $cap, self::SLUG, [ $this, 'render_dashboard_page' ] );
		add_submenu_page( self::SLUG, __( 'Settings', 'core-smtp' ), __( 'Settings', 'core-smtp' ), $cap, 'core-smtp-settings', [ $this, 'render_settings_page' ] );
		add_submenu_page( self::SLUG, __( 'Email Log', 'core-smtp' ), __( 'Email Log', 'core-smtp' ), $cap, 'core-smtp-logs', [ $this->logs_page, 'render' ] );
		add_submenu_page( self::SLUG, __( 'Email Reports', 'core-smtp' ), __( 'Email Reports', 'core-smtp' ), $cap, 'core-smtp-reports', [ $this, 'render_reports_page' ] );
		add_submenu_page( self::SLUG, __( 'Tools', 'core-smtp' ), __( 'Tools', 'core-smtp' ), $cap, 'core-smtp-tools', [ $this, 'render_tools_page' ] );
		add_submenu_page( self::SLUG, __( 'Documentation', 'core-smtp' ), __( 'Documentation', 'core-smtp' ), $cap, 'core-smtp-docs', [ $this, 'render_docs_page' ] );

		// Register Setup Wizard as a hidden page so it only surfaces automatically after a fresh install.
		add_submenu_page( '', __( 'Setup Wizard', 'core-smtp' ), __( 'Setup Wizard', 'core-smtp' ), $cap, 'core-smtp-wizard', [ $this->wizard, 'render' ] );
	}

	/**
	 * Redirect once to the Setup Wizard strictly after a fresh single-site installation.
	 */
	public function maybe_redirect_to_wizard(): void {
		if ( ! get_transient( 'core_smtp_activation_redirect' ) ) {
			return;
		}

		delete_transient( 'core_smtp_activation_redirect' );

		if (
			wp_doing_ajax()
			|| wp_doing_cron()
			|| is_network_admin()
			|| ! current_user_can( core_smtp()->get_capability_manage_options() )
			|| get_option( 'core_smtp_wizard_completed', false )
		) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['activate-multi'] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 'core-smtp-wizard' === $page ) {
			return;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=core-smtp-wizard' ) );
		exit;
	}

	public function enqueue_assets( string $hook ): void {
		if ( false === strpos( $hook, 'core-smtp' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : self::SLUG;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$email_id = isset( $_GET['email_id'] ) ? absint( $_GET['email_id'] ) : 0;

		$wizard_completed = (bool) get_option( 'core_smtp_wizard_completed', false );

		$view_map = [
			'core-smtp'          => 'dashboard',
			'core-smtp-settings' => 'settings',
			'core-smtp-logs'     => 'logs',
			'core-smtp-reports'  => 'reports',
			'core-smtp-tools'    => 'tools',
			'core-smtp-docs'     => 'docs',
			'core-smtp-wizard'   => $wizard_completed ? 'dashboard' : 'wizard',
		];

		$initial_view = $view_map[ $page ] ?? 'dashboard';
		$default_tabs = [
			'settings' => 'general',
			'tools'    => 'test',
			'docs'     => 'overview',
		];
		$initial_tab  = '' !== $tab ? $tab : ( $default_tabs[ $initial_view ] ?? '' );

		$css_path = CORE_SMTP_PLUGIN_DIR . 'assets/build/admin.css';
		$js_path  = CORE_SMTP_PLUGIN_DIR . 'assets/build/admin.js';
		$css_ver  = file_exists( $css_path ) ? (string) filemtime( $css_path ) : CORE_SMTP_VERSION;
		$js_ver   = file_exists( $js_path ) ? (string) filemtime( $js_path ) : CORE_SMTP_VERSION;

		wp_enqueue_style( 'core-smtp-admin', CORE_SMTP_PLUGIN_URL . 'assets/build/admin.css', [], $css_ver );
		wp_enqueue_script( 'core-smtp-admin', CORE_SMTP_PLUGIN_URL . 'assets/build/admin.js', [ 'wp-i18n' ], $js_ver, true );
		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( 'core-smtp-admin', 'core-smtp', CORE_SMTP_PLUGIN_DIR . 'languages' );
		}
		add_filter( 'script_loader_tag', [ $this, 'as_module_script' ], 10, 3 );
		wp_localize_script(
			'core-smtp-admin',
			'coreSmtpApp',
			[
				'restUrl'         => esc_url_raw( rest_url( 'core-smtp/v1' ) ),
				'pluginUrl'       => esc_url_raw( CORE_SMTP_PLUGIN_URL ),
				'nonce'           => wp_create_nonce( 'wp_rest' ),
				'initialView'     => $initial_view,
				'initialTab'      => $initial_tab,
				'initialLogId'    => $email_id,
				'wizardCompleted' => $wizard_completed,
				'isNetworkAdmin'  => is_network_admin(),
			]
		);
	}

	/**
	 * Load the code-split React bundle as an ES module cleanly in WordPress 6.0+.
	 *
	 * @param string $tag    Script HTML tag.
	 * @param string $handle Script handle.
	 * @param string $src    Script URL.
	 *
	 * @return string
	 */
	public function as_module_script( string $tag, string $handle, string $src ): string {
		if ( 'core-smtp-admin' !== $handle ) {
			return $tag;
		}
		return '<script type="module" src="' . esc_url( $src ) . '" id="core-smtp-admin-js"></script>' . "\n";
	}

	public function plugin_action_links( array $links ): array {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'admin.php?page=core-smtp-settings' ) ) . '">' . esc_html__( 'Settings', 'core-smtp' ) . '</a>'
		);
		return $links;
	}

	/**
	 * Handle non-SPA direct endpoints: Summary Report preview and OAuth2 callbacks.
	 */
	public function handle_actions(): void {
		if ( ! current_user_can( core_smtp()->get_capability_manage_options() ) ) {
			return;
		}

		// Summary report preview.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['page'], $_GET['mode'] ) && self::SLUG === $_GET['page'] && 'summary_report_preview' === $_GET['mode'] ) {
			echo ( new Reports() )->render_summary_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			exit;
		}

		// OAuth2 callback (`page=core-smtp&tab=auth&code=...&state=...`).
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['tab'], $_GET['code'], $_GET['state'] ) && 'auth' === $_GET['tab'] ) {
			$state_parts = explode( '|', sanitize_text_field( wp_unslash( $_GET['state'] ) ), 3 );
			if ( 3 === count( $state_parts ) && wp_verify_nonce( $state_parts[1], 'core_smtp_oauth_' . $state_parts[0] ) ) {
				$conn = core_smtp()->get_connections_manager()->get_connection( $state_parts[2], true );
				$auth = Loader::get_auth( $state_parts[0], $conn );
				if ( $auth ) {
					$res = $auth->handle_callback( sanitize_text_field( wp_unslash( $_GET['code'] ) ) );
					WP::add_admin_notice(
						$res['ok'] ? __( 'OAuth authorization succeeded.', 'core-smtp' ) : (string) ( $res['error'] ?? __( 'OAuth failed.', 'core-smtp' ) ),
						$res['ok'] ? WP::ADMIN_NOTICE_SUCCESS : WP::ADMIN_NOTICE_ERROR
					);
				}
			}
		}
	}

	/**
	 * Render React SPA mount container for all Core SMTP admin screens.
	 */
	private function render_react_mount(): void {
		echo '<div id="core-smtp-root" class="wrap"></div>';
	}

	public function render_dashboard_page(): void {
		$this->render_react_mount();
	}

	public function render_settings_page(): void {
		$this->render_react_mount();
	}

	public function render_logs_page(): void {
		$this->logs_page->render();
	}

	public function render_reports_page(): void {
		$this->render_react_mount();
	}

	public function render_tools_page(): void {
		$this->render_react_mount();
	}

	public function render_docs_page(): void {
		$this->render_react_mount();
	}

	public function render_wizard_page(): void {
		$this->wizard->render();
	}
}
