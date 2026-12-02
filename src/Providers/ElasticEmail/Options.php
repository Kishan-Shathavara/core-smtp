<?php
/**
 * Elastic Email Options.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\ElasticEmail;

use CoreSMTP\Providers\OptionsAbstract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Options extends OptionsAbstract {

	public function __construct() {
		$this->slug        = 'elasticemail';
		$this->title       = __( 'Elastic Email', 'core-smtp' );
		$this->description = __( 'Send transactional emails via Elastic Email v4 REST API.', 'core-smtp' );
	}

	public function get_fields_schema(): array {
		return [
			'api_key' => [ 'label' => __( 'API Key', 'core-smtp' ), 'type' => 'password', 'required' => true, 'sensitive' => true ],
		];
	}
}
