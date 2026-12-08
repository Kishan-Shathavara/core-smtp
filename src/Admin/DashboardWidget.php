<?php
/**
 * WordPress Admin Dashboard Widget for Core SMTP.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Admin;

use CoreSMTP\Options;
use CoreSMTP\Reports\Reports;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds the Core SMTP summary stats widget to the main WP Dashboard.
 */
class DashboardWidget {

	const WIDGET_ID = 'core_smtp_reports_widget';

	public function hooks(): void {
		if ( Options::init()->get( 'general', 'dashboard_widget_hidden', false ) ) {
			return;
		}
		add_action( 'wp_dashboard_setup', [ $this, 'register_widget' ] );
	}

	public function register_widget(): void {
		if ( ! current_user_can( core_smtp()->get_capability_manage_options() ) ) {
			return;
		}
		wp_add_dashboard_widget(
			self::WIDGET_ID,
			__( 'Core SMTP — Email Summary', 'core-smtp' ),
			[ $this, 'render' ]
		);
	}

	public function render(): void {
		$end    = gmdate( 'Y-m-d' );
		$start  = gmdate( 'Y-m-d', strtotime( '-30 days' ) );
		$totals = ( new Reports() )->get_totals( $start, $end );
		?>
		<div class="core-smtp-dash-widget">
			<p><strong><?php esc_html_e( 'Last 30 Days', 'core-smtp' ); ?></strong></p>
			<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px;text-align:center;margin-bottom:12px;">
				<div style="padding:10px;background:#f0f6fc;border-radius:4px;">
					<div style="font-size:20px;font-weight:700;"><?php echo esc_html( (string) $totals['total'] ); ?></div>
					<div style="font-size:12px;color:#50575e;"><?php esc_html_e( 'Total', 'core-smtp' ); ?></div>
				</div>
				<div style="padding:10px;background:#edfaef;border-radius:4px;">
					<div style="font-size:20px;font-weight:700;color:#007017;"><?php echo esc_html( (string) ( $totals['delivered'] + $totals['sent'] ) ); ?></div>
					<div style="font-size:12px;color:#007017;"><?php esc_html_e( 'Sent', 'core-smtp' ); ?></div>
				</div>
				<div style="padding:10px;background:#fcf0f1;border-radius:4px;">
					<div style="font-size:20px;font-weight:700;color:#b32d2e;"><?php echo esc_html( (string) $totals['unsent'] ); ?></div>
					<div style="font-size:12px;color:#b32d2e;"><?php esc_html_e( 'Failed', 'core-smtp' ); ?></div>
				</div>
			</div>
			<p style="margin:0;">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=core-smtp' ) ); ?>" class="button button-secondary"><?php esc_html_e( 'Open Dashboard', 'core-smtp' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=core-smtp-logs' ) ); ?>" class="button button-link"><?php esc_html_e( 'View Email Log', 'core-smtp' ); ?></a>
			</p>
		</div>
		<?php
	}
}
