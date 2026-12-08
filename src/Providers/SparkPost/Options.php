<?php
/**
 * SparkPost Options.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\SparkPost;

use CoreSMTP\Providers\OptionsAbstract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Options extends OptionsAbstract {

	public function __construct() {
		$this->slug        = 'sparkpost';
		$this->title       = __( 'SparkPost (Bird Email)', 'core-smtp' );
		$this->description = __( 'SparkPost joined Bird Email to combine enterprise email delivery via US or EU Transmissions API.', 'core-smtp' );
	}

	public function get_fields_schema(): array {
		return [
			'api_key' => [ 'label' => __( 'API Key', 'core-smtp' ), 'type' => 'password', 'required' => true, 'sensitive' => true ],
			'region'  => [ 'label' => __( 'Region', 'core-smtp' ), 'type' => 'radio', 'options' => [ 'US' => 'US', 'EU' => 'EU' ], 'default' => 'US' ],
		];
	}
}
