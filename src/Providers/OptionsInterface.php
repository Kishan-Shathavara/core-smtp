<?php
/**
 * Mailer Options contract and base descriptor.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers;

use CoreSMTP\Connections\ConnectionInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Contract for provider metadata & admin settings fields.
 */
interface OptionsInterface {

	public function get_slug(): string;
	public function get_title(): string;
	public function get_description(): string;
	public function get_supports(): array;
	public function get_fields_schema(): array;
	public function is_mailer_complete( ConnectionInterface $connection ): bool;
}
