<?php
/**
 * Amazon SES Options.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\AmazonSES;

use CoreSMTP\Providers\OptionsAbstract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Options extends OptionsAbstract {

	public function __construct() {
		$this->slug        = 'amazonses';
		$this->title       = __( 'Amazon SES', 'core-smtp' );
		$this->description = __( 'Send high-deliverability emails directly via Amazon SES v2 API using pure PHP AWS SigV4 signing.', 'core-smtp' );
	}

	public function get_fields_schema(): array {
		return [
			'client_id'     => [ 'label' => __( 'Access Key ID', 'core-smtp' ), 'type' => 'text', 'required' => true ],
			'client_secret' => [ 'label' => __( 'Secret Access Key', 'core-smtp' ), 'type' => 'password', 'required' => true, 'sensitive' => true ],
			'region'        => [ 'label' => __( 'Region', 'core-smtp' ), 'type' => 'select', 'options' => Auth::get_regions(), 'default' => 'us-east-1', 'required' => true ],
		];
	}
}
