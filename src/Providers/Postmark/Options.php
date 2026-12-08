<?php
/**
 * Postmark Options.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\Postmark;

use CoreSMTP\Providers\OptionsAbstract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Options extends OptionsAbstract {

	public function __construct() {
		$this->slug        = 'postmark';
		$this->title       = __( 'Postmark (ActiveCampaign)', 'core-smtp' );
		$this->description = __( 'Fast transactional email delivery using ActiveCampaign Postmark Server API Tokens and Message Streams.', 'core-smtp' );
	}

	public function get_fields_schema(): array {
		return [
			'server_api_token' => [ 'label' => __( 'Server API Token', 'core-smtp' ), 'type' => 'password', 'required' => true, 'sensitive' => true ],
			'message_stream'   => [ 'label' => __( 'Message Stream ID', 'core-smtp' ), 'type' => 'text', 'default' => 'outbound' ],
		];
	}
}
