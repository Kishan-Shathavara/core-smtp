<?php
/**
 * Resend Options.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\Resend;

use CoreSMTP\Providers\OptionsAbstract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Options extends OptionsAbstract {

	public function __construct() {
		$this->slug        = 'resend';
		$this->title       = __( 'Resend', 'core-smtp' );
		$this->description = __( 'Developer-friendly email delivery via the Resend REST API.', 'core-smtp' );
	}

	public function get_fields_schema(): array {
		return [
			'api_key' => [ 'label' => __( 'API Key', 'core-smtp' ), 'type' => 'password', 'required' => true, 'sensitive' => true ],
		];
	}
}
