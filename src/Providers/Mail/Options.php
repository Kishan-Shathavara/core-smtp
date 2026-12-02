<?php
/**
 * Default PHP mail() Options.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\Mail;

use CoreSMTP\Connections\ConnectionInterface;
use CoreSMTP\Providers\OptionsAbstract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Options extends OptionsAbstract {

	public function __construct() {
		$this->slug        = 'mail';
		$this->title       = __( 'Default (none)', 'core-smtp' );
		$this->description = __( 'Uses the default PHP mail() function. Not recommended for production deliverability.', 'core-smtp' );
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
		return [];
	}

	public function is_mailer_complete( ConnectionInterface $connection ): bool {
		return true;
	}
}
