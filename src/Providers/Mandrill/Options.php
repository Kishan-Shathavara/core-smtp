<?php
/**
 * Mandrill (Mailchimp Transactional) Options.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\Mandrill;

use CoreSMTP\Providers\OptionsAbstract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Options extends OptionsAbstract {

	public function __construct() {
		$this->slug        = 'mandrill';
		$this->title       = __( 'Mandrill (Mailchimp)', 'core-smtp' );
		$this->description = __( 'Send emails via Mailchimp Transactional (Mandrill) API.', 'core-smtp' );
	}

	public function get_fields_schema(): array {
		return [
			'api_key' => [ 'label' => __( 'API Key', 'core-smtp' ), 'type' => 'password', 'required' => true, 'sensitive' => true ],
		];
	}
}
