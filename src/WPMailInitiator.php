<?php
/**
 * Traces the caller that invoked wp_mail().
 *
 * @package CoreSMTP
 */

namespace CoreSMTP;

use CoreSMTP\Helpers\WP;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Inspects PHP backtrace on wp_mail() calls to attribute plugin, theme, or WP core initiator.
 */
class WPMailInitiator {

	/**
	 * Source file path of caller.
	 */
	private string $file = '';

	/**
	 * Line number of caller.
	 */
	private int $line = 0;

	/**
	 * Backtrace frames summary.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $backtrace = [];

	/**
	 * Cached resolved initiator info.
	 *
	 * @var array{name: string, type: string, slug: string}|null
	 */
	private ?array $resolved = null;

	/**
	 * Register hook to capture initiator on wp_mail() calls.
	 */
	public function hooks(): void {
		add_action( 'core_smtp_processor_capture_wp_mail_call', [ $this, 'capture_wp_mail_call' ], 0 );
	}

	/**
	 * Capture initiator from backtrace.
	 */
	public function capture_wp_mail_call(): void {
		$this->reset();
		$trace = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace

		$wp_mail_idx = null;
		foreach ( $trace as $idx => $frame ) {
			if ( isset( $frame['function'] ) && 'wp_mail' === $frame['function'] ) {
				$wp_mail_idx = $idx;
				break;
			}
		}

		$file = '';
		$line = 0;
		if ( null !== $wp_mail_idx && isset( $trace[ $wp_mail_idx ]['file'] ) ) {
			$file = (string) $trace[ $wp_mail_idx ]['file'];
			$line = isset( $trace[ $wp_mail_idx ]['line'] ) ? (int) $trace[ $wp_mail_idx ]['line'] : 0;
		} else {
			foreach ( $trace as $frame ) {
				if ( empty( $frame['file'] ) ) {
					continue;
				}
				$norm = wp_normalize_path( $frame['file'] );
				if ( false === strpos( $norm, 'core-smtp/src/' ) ) {
					$file = $frame['file'];
					$line = (int) ( $frame['line'] ?? 0 );
					break;
				}
			}
		}

		$this->set_initiator(
			[
				'file'      => $file,
				'line'      => $line,
				'backtrace' => array_slice( $trace, 0, 15 ),
			]
		);
	}

	/**
	 * Explicitly set initiator state (used by capture and queue replay).
	 *
	 * @param array{file?: string, line?: int, backtrace?: array} $state State array.
	 */
	public function set_initiator( array $state ): void {
		$state           = apply_filters( 'core_smtp_wp_mail_initiator_set_initiator', $state );
		$this->file      = isset( $state['file'] ) ? (string) $state['file'] : '';
		$this->line      = isset( $state['line'] ) ? (int) $state['line'] : 0;
		$this->backtrace = isset( $state['backtrace'] ) && is_array( $state['backtrace'] ) ? $state['backtrace'] : [];
		$this->resolved  = null;
	}

	/**
	 * Reset initiator state.
	 */
	public function reset(): void {
		$this->file      = '';
		$this->line      = 0;
		$this->backtrace = [];
		$this->resolved  = null;
	}

	/**
	 * Get initiator source file.
	 *
	 * @return string
	 */
	public function get_file(): string {
		return $this->file;
	}

	/**
	 * Get initiator line number.
	 *
	 * @return int
	 */
	public function get_line(): int {
		return $this->line;
	}

	/**
	 * Get captured backtrace frames.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_backtrace(): array {
		return $this->backtrace;
	}

	/**
	 * Get resolved initiator name, type, and slug.
	 *
	 * @return array{name: string, type: string, slug: string}
	 */
	public function get_info(): array {
		if ( null === $this->resolved ) {
			$this->resolved = '' !== $this->file
				? WP::get_initiator( $this->file )
				: [ 'name' => __( 'Unknown', 'core-smtp' ), 'type' => 'unknown', 'slug' => 'unknown' ];
		}
		return $this->resolved;
	}

	/**
	 * Get initiator name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return $this->get_info()['name'];
	}

	/**
	 * Get initiator type (`plugin`, `mu-plugin`, `theme`, `wp-core`, `unknown`).
	 *
	 * @return string
	 */
	public function get_type(): string {
		return $this->get_info()['type'];
	}

	/**
	 * Get initiator slug.
	 *
	 * @return string
	 */
	public function get_slug(): string {
		return $this->get_info()['slug'];
	}

	/**
	 * Export state for queue serialization.
	 *
	 * @return array{file: string, line: int, backtrace: array}
	 */
	public function get_state(): array {
		return [
			'file'      => $this->file,
			'line'      => $this->line,
			'backtrace' => $this->backtrace,
		];
	}
}
