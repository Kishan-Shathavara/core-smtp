<?php
/**
 * Mailgun Options.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\Mailgun;

use CoreSMTP\Providers\OptionsAbstract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Options extends OptionsAbstract {

	public function __construct() {
		$this->slug        = 'mailgun';
		$this->title       = __( 'Mailgun (Sinch)', 'core-smtp' );
		$this->description = __( 'Send transactional emails via Sinch Mailgun US or EU HTTP API.', 'core-smtp' );
	}

	public function get_supports(): array {
		return [
			'from_email'       => true,
			'from_name'        => true,
			'return_path'      => true,
			'from_email_force' => true,
			'from_name_force'  => true,
		];
	}

	public function get_fields_schema(): array {
		return [
			'api_key'             => [ 'label' => __( 'Private API Key', 'core-smtp' ), 'type' => 'password', 'required' => true, 'sensitive' => true ],
			'domain'              => [ 'label' => __( 'Domain Name', 'core-smtp' ), 'type' => 'text', 'required' => true ],
			'region'              => [ 'label' => __( 'Region', 'core-smtp' ), 'type' => 'radio', 'options' => [ 'US' => 'US', 'EU' => 'EU' ], 'default' => 'US' ],
			'webhook_signing_key' => [ 'label' => __( 'Webhook Signing Key (optional)', 'core-smtp' ), 'type' => 'password', 'sensitive' => true ],
		];
	}
}
