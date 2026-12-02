<?php
/**
 * Brevo (Sendinblue) Options.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\Brevo;

use CoreSMTP\Providers\OptionsAbstract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Options extends OptionsAbstract {

	public function __construct() {
		$this->slug        = 'brevo';
		$this->title       = __( 'Brevo', 'core-smtp' );
		$this->description = __( 'Send transactional emails using the Brevo (formerly Sendinblue) v3 SMTP API.', 'core-smtp' );
		$this->recommended = true;
	}

	public function get_fields_schema(): array {
		return [
			'api_key' => [ 'label' => __( 'API Key', 'core-smtp' ), 'type' => 'password', 'required' => true, 'sensitive' => true ],
			'domain'  => [ 'label' => __( 'Sending Domain (optional)', 'core-smtp' ), 'type' => 'text' ],
		];
	}
}
