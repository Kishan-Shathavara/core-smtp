<?php
/**
 * SendGrid Options.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\Sendgrid;

use CoreSMTP\Providers\OptionsAbstract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Options extends OptionsAbstract {

	public function __construct() {
		$this->slug        = 'sendgrid';
		$this->title       = __( 'SendGrid (Twilio)', 'core-smtp' );
		$this->description = __( 'Send emails reliably using the Twilio SendGrid v3 Web API.', 'core-smtp' );
	}

	public function get_fields_schema(): array {
		return [
			'api_key' => [ 'label' => __( 'API Key', 'core-smtp' ), 'type' => 'password', 'required' => true, 'sensitive' => true ],
			'domain'  => [ 'label' => __( 'Sending Domain (optional)', 'core-smtp' ), 'type' => 'text' ],
		];
	}
}
