<?php
/**
 * Mailtrap API Options.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\Mailtrap;

use CoreSMTP\Providers\OptionsAbstract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Options extends OptionsAbstract {

	public function __construct() {
		$this->slug        = 'mailtrap';
		$this->title       = __( 'Mailtrap', 'core-smtp' );
		$this->description = __( 'Email delivery & optional sandbox testing via Mailtrap REST API.', 'core-smtp' );
	}

	public function get_fields_schema(): array {
		return [
			'api_key'          => [ 'label' => __( 'API Token', 'core-smtp' ), 'type' => 'password', 'required' => true, 'sensitive' => true ],
			'sandbox_inbox_id' => [ 'label' => __( 'Sandbox Inbox ID (optional)', 'core-smtp' ), 'type' => 'text', 'required' => false ],
		];
	}
}
