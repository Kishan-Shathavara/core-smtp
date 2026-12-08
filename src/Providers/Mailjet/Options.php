<?php
/**
 * Mailjet Options.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\Mailjet;

use CoreSMTP\Providers\OptionsAbstract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Options extends OptionsAbstract {

	public function __construct() {
		$this->slug        = 'mailjet';
		$this->title       = __( 'Mailjet (Sinch)', 'core-smtp' );
		$this->description = __( 'Send emails via the Sinch Mailjet v3.1 Send API.', 'core-smtp' );
	}

	public function get_fields_schema(): array {
		return [
			'api_key'    => [ 'label' => __( 'API Key', 'core-smtp' ), 'type' => 'password', 'required' => true, 'sensitive' => true ],
			'secret_key' => [ 'label' => __( 'Secret Key', 'core-smtp' ), 'type' => 'password', 'required' => true, 'sensitive' => true ],
		];
	}
}
