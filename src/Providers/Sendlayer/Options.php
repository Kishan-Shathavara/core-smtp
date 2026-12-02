<?php
/**
 * SendLayer Options.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\Sendlayer;

use CoreSMTP\Providers\OptionsAbstract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Options extends OptionsAbstract {

	public function __construct() {
		$this->slug        = 'sendlayer';
		$this->title       = __( 'SendLayer', 'core-smtp' );
		$this->description = __( 'Send emails reliably using the SendLayer HTTP API.', 'core-smtp' );
		$this->recommended = true;
	}

	public function get_fields_schema(): array {
		return [
			'api_key' => [ 'label' => __( 'API Key', 'core-smtp' ), 'type' => 'password', 'required' => true, 'sensitive' => true ],
		];
	}
}
