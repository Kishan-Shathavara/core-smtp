<?php
/**
 * Microsoft 365 / Outlook Options.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\Outlook;

use CoreSMTP\Connections\ConnectionInterface;
use CoreSMTP\Providers\OptionsAbstract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Options extends OptionsAbstract {

	public function __construct() {
		$this->slug        = 'outlook';
		$this->title       = __( 'Microsoft 365 / Outlook', 'core-smtp' );
		$this->description = __( 'Send emails via Microsoft Graph API using direct Azure AD OAuth 2.0 credentials.', 'core-smtp' );
	}

	public function get_fields_schema(): array {
		return [
			'client_id'     => [ 'label' => __( 'Application (Client) ID', 'core-smtp' ), 'type' => 'text', 'required' => true ],
			'client_secret' => [ 'label' => __( 'Client Secret', 'core-smtp' ), 'type' => 'password', 'required' => true, 'sensitive' => true ],
		];
	}

	public function is_mailer_complete( ConnectionInterface $connection ): bool {
		return parent::is_mailer_complete( $connection ) && ( new Auth( $connection ) )->is_connected();
	}
}
