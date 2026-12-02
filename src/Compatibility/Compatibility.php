<?php
/**
 * Third-party plugin compatibility adapters.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Compatibility;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ensures smooth interoperability with WooCommerce, WPForms, WPML, and Polylang.
 */
class Compatibility {

	public function hooks(): void {
		// Prevent WooCommerce from deferring emails separately when Core SMTP Queue is already active.
		if ( class_exists( 'WooCommerce', false ) || defined( 'WC_PLUGIN_FILE' ) ) {
			add_filter(
				'woocommerce_defer_transactional_emails',
				static function ( $defer ) {
					return core_smtp()->get_queue()->is_enabled() ? false : $defer;
				},
				PHP_INT_MAX
			);
		}
	}
}
