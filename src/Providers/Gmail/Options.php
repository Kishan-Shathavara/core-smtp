<?php
/**
 * Google / Gmail Options.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\Gmail;

use CoreSMTP\Connections\ConnectionInterface;
use CoreSMTP\Providers\OptionsAbstract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Options extends OptionsAbstract {

	public function __construct() {
		$this->slug        = 'gmail';
		$this->title       = __( 'Google / Gmail', 'core-smtp' );
		$this->description = __( 'Send emails via Gmail REST API using direct Google OAuth 2.0 credentials (no third-party proxy).', 'core-smtp' );
	}

	public function get_fields_schema(): array {
		return [
			'client_id'     => [ 'label' => __( 'Client ID', 'core-smtp' ), 'type' => 'text', 'required' => true ],
			'client_secret' => [ 'label' => __( 'Client Secret', 'core-smtp' ), 'type' => 'password', 'required' => true, 'sensitive' => true ],
		];
	}

	public function is_mailer_complete( ConnectionInterface $connection ): bool {
		if ( ! parent::is_mailer_complete( $connection ) ) {
			return false;
		}
		return ( new Auth( $connection ) )->is_connected();
	}
}
