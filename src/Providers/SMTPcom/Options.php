<?php
/**
 * SMTP.com Options.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\SMTPcom;

use CoreSMTP\Providers\OptionsAbstract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Options extends OptionsAbstract {

	public function __construct() {
		$this->slug        = 'smtpcom';
		$this->title       = __( 'SMTP.com', 'core-smtp' );
		$this->description = __( 'High-volume transactional email delivery via SMTP.com v4 API.', 'core-smtp' );
		$this->recommended = true;
	}

	public function get_fields_schema(): array {
		return [
			'api_key' => [ 'label' => __( 'API Key', 'core-smtp' ), 'type' => 'password', 'required' => true, 'sensitive' => true ],
			'channel' => [ 'label' => __( 'Sender Name / Channel', 'core-smtp' ), 'type' => 'text', 'required' => true ],
		];
	}
}
