<?php
/**
 * Base Mailer Options metadata & settings schema.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers;

use CoreSMTP\Connections\ConnectionInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared provider metadata and declarative field definitions for Admin UI & CLI.
 */
abstract class OptionsAbstract implements OptionsInterface {

	protected string $slug = '';
	protected string $title = '';
	protected string $description = '';
	protected bool $recommended = false;

	/**
	 * Supported capability flags (`from_email`, `from_name`, `return_path`, `from_email_force`, `from_name_force`).
	 *
	 * @return array<string, bool>
	 */
	public function get_supports(): array {
		return [
			'from_email'       => true,
			'from_name'        => true,
			'return_path'      => false,
			'from_email_force' => true,
			'from_name_force'  => true,
		];
	}

	public function get_slug(): string {
		return $this->slug;
	}

	public function get_title(): string {
		return $this->title;
	}

	public function get_description(): string {
		return $this->description;
	}

	public function is_recommended(): bool {
		return $this->recommended;
	}

	/**
	 * Default completeness check validates all `required => true` fields in schema.
	 *
	 * @param ConnectionInterface $connection Connection instance.
	 *
	 * @return bool
	 */
	public function is_mailer_complete( ConnectionInterface $connection ): bool {
		$opts = $connection->get_options();
		foreach ( $this->get_fields_schema() as $key => $field ) {
			if ( ! empty( $field['required'] ) ) {
				$val = $opts->get( $this->slug, $key, '' );
				if ( '' === (string) $val ) {
					return false;
				}
			}
		}
		return true;
	}
}
