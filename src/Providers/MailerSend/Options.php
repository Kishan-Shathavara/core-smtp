<?php
/**
 * MailerSend Options.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\MailerSend;

use CoreSMTP\Providers\OptionsAbstract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Options extends OptionsAbstract {

	public function __construct() {
		$this->slug        = 'mailersend';
		$this->title       = __( 'MailerSend (MailerLite)', 'core-smtp' );
		$this->description = __( 'Send transactional emails via MailerSend (MailerLite / Vercom) v1 API.', 'core-smtp' );
	}

	public function get_fields_schema(): array {
		return [
			'api_key'      => [ 'label' => __( 'API Token', 'core-smtp' ), 'type' => 'password', 'required' => true, 'sensitive' => true ],
			'has_pro_plan' => [ 'label' => __( 'Pro Plan (enable custom headers)', 'core-smtp' ), 'type' => 'toggle', 'default' => false ],
		];
	}
}
