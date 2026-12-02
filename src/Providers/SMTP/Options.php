<?php
/**
 * Other SMTP Options.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\SMTP;

use CoreSMTP\Providers\OptionsAbstract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Options extends OptionsAbstract {

	public function __construct() {
		$this->slug        = 'smtp';
		$this->title       = __( 'Other SMTP', 'core-smtp' );
		$this->description = __( 'Send emails via any standard SMTP server (host, port, TLS/SSL encryption, and credentials).', 'core-smtp' );
	}

	public function get_supports(): array {
		return [
			'from_email'       => true,
			'from_name'        => true,
			'return_path'      => true,
			'from_email_force' => true,
			'from_name_force'  => true,
		];
	}

	public function get_fields_schema(): array {
		return [
			'host'       => [ 'label' => __( 'SMTP Host', 'core-smtp' ), 'type' => 'text', 'required' => true ],
			'encryption' => [
				'label'   => __( 'Encryption', 'core-smtp' ),
				'type'    => 'radio',
				'options' => [ 'none' => __( 'None', 'core-smtp' ), 'ssl' => __( 'SSL', 'core-smtp' ), 'tls' => __( 'TLS', 'core-smtp' ) ],
				'default' => 'tls',
			],
			'port'       => [ 'label' => __( 'SMTP Port', 'core-smtp' ), 'type' => 'number', 'default' => 587, 'required' => true ],
			'autotls'    => [ 'label' => __( 'Auto TLS', 'core-smtp' ), 'type' => 'toggle', 'default' => true ],
			'auth'       => [ 'label' => __( 'Authentication', 'core-smtp' ), 'type' => 'toggle', 'default' => true ],
			'user'       => [ 'label' => __( 'SMTP Username', 'core-smtp' ), 'type' => 'text' ],
			'pass'       => [ 'label' => __( 'SMTP Password', 'core-smtp' ), 'type' => 'password', 'sensitive' => true ],
		];
	}
}
