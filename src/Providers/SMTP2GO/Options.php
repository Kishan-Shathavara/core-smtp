<?php
/**
 * SMTP2GO Options.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\SMTP2GO;

use CoreSMTP\Providers\OptionsAbstract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Options extends OptionsAbstract {

	public function __construct() {
		$this->slug        = 'smtp2go';
		$this->title       = __( 'SMTP2GO', 'core-smtp' );
		$this->description = __( 'Send emails reliably through the SMTP2GO v3 API.', 'core-smtp' );
	}

	public function get_fields_schema(): array {
		return [
			'api_key' => [ 'label' => __( 'API Key', 'core-smtp' ), 'type' => 'password', 'required' => true, 'sensitive' => true ],
		];
	}
}
