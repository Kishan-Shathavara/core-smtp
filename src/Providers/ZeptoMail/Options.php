<?php
/**
 * ZeptoMail Options.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\ZeptoMail;

use CoreSMTP\Providers\OptionsAbstract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Options extends OptionsAbstract {

	public function __construct() {
		$this->slug        = 'zeptomail';
		$this->title       = __( 'ZeptoMail (Zoho)', 'core-smtp' );
		$this->description = __( 'High-deliverability transactional email API from Zoho ZeptoMail.', 'core-smtp' );
	}

	public function get_fields_schema(): array {
		return [
			'api_key' => [ 'label' => __( 'Send Mail Token', 'core-smtp' ), 'type' => 'password', 'required' => true, 'sensitive' => true ],
			'region'  => [
				'label'   => __( 'Data Center Region', 'core-smtp' ),
				'type'    => 'select',
				'default' => 'com',
				'options' => [
					'com'    => 'US (zeptomail.com)',
					'eu'     => 'EU (zeptomail.eu)',
					'in'     => 'India (zeptomail.in)',
					'com.au' => 'Australia (zeptomail.com.au)',
					'jp'     => 'Japan (zeptomail.jp)',
					'ca'     => 'Canada (zeptomail.ca)',
					'com.cn' => 'China (zeptomail.com.cn)',
				],
			],
		];
	}
}
