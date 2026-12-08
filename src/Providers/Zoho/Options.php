<?php
/**
 * Zoho Mail Options.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\Zoho;

use CoreSMTP\Connections\ConnectionInterface;
use CoreSMTP\Providers\OptionsAbstract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Options extends OptionsAbstract {

	public function __construct() {
		$this->slug        = 'zoho';
		$this->title       = __( 'Zoho Mail', 'core-smtp' );
		$this->description = __( 'Send emails via Zoho Mail REST API across all 7 Zoho regional data centers.', 'core-smtp' );
	}

	public function get_fields_schema(): array {
		return [
			'domain'        => [ 'label' => __( 'Region / Domain', 'core-smtp' ), 'type' => 'select', 'options' => Auth::DOMAINS, 'default' => 'com', 'required' => true ],
			'client_id'     => [ 'label' => __( 'Client ID', 'core-smtp' ), 'type' => 'text', 'required' => true ],
			'client_secret' => [ 'label' => __( 'Client Secret', 'core-smtp' ), 'type' => 'password', 'required' => true, 'sensitive' => true ],
		];
	}

	public function is_mailer_complete( ConnectionInterface $connection ): bool {
		return parent::is_mailer_complete( $connection ) && ( new Auth( $connection ) )->is_connected();
	}
}
