<?php
/**
 * Scaleway Transactional Email Options.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\Scaleway;

use CoreSMTP\Providers\OptionsAbstract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Options extends OptionsAbstract {

	public function __construct() {
		$this->slug        = 'scaleway';
		$this->title       = __( 'Scaleway TEM', 'core-smtp' );
		$this->description = __( 'European GDPR-compliant transactional email delivery via Scaleway.', 'core-smtp' );
	}

	public function get_fields_schema(): array {
		return [
			'secret_key' => [ 'label' => __( 'Secret Key', 'core-smtp' ), 'type' => 'password', 'required' => true, 'sensitive' => true ],
			'project_id' => [ 'label' => __( 'Project ID', 'core-smtp' ), 'type' => 'text', 'required' => true ],
			'region'     => [
				'label'   => __( 'Region', 'core-smtp' ),
				'type'    => 'select',
				'default' => 'fr-par',
				'options' => [
					'fr-par' => 'Paris (fr-par)',
					'nl-ams' => 'Amsterdam (nl-ams)',
					'pl-waw' => 'Warsaw (pl-waw)',
				],
			],
		];
	}
}
