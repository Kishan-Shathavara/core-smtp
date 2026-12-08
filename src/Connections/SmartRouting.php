<?php
/**
 * Smart Routing rule evaluator.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Connections;

use CoreSMTP\Options;
use CoreSMTP\Processor;
use CoreSMTP\WPMailArgs;
use CoreSMTP\WPMailInitiator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Evaluates configured Smart Routing rules in order and binds the matching connection.
 */
class SmartRouting {

	/**
	 * Connections manager.
	 */
	private ConnectionsManager $connections_manager;

	/**
	 * Processor instance.
	 */
	private Processor $processor;

	/**
	 * Initiator instance.
	 */
	private WPMailInitiator $initiator;

	/**
	 * Constructor.
	 *
	 * @param ConnectionsManager $connections_manager Manager.
	 * @param Processor          $processor           Processor.
	 * @param WPMailInitiator    $initiator           Initiator.
	 */
	public function __construct( ConnectionsManager $connections_manager, Processor $processor, WPMailInitiator $initiator ) {
		$this->connections_manager = $connections_manager;
		$this->processor           = $processor;
		$this->initiator           = $initiator;
	}

	/**
	 * Register hook.
	 */
	public function hooks(): void {
		add_action( 'core_smtp_processor_capture_wp_mail_call', [ $this, 'capture_wp_mail_call' ], 10 );
	}

	/**
	 * Evaluate smart routing rules if enabled and no connection is already pinned.
	 */
	public function capture_wp_mail_call(): void {
		if ( ! Options::init()->get( 'smart_routing', 'enabled', false ) ) {
			return;
		}

		// Do not override explicit connection selection (e.g., backup retry or test email).
		if ( null !== $this->connections_manager->get_mail_connection( false ) ) {
			return;
		}

		$raw_args = $this->processor->get_filtered_wp_mail_args();
		if ( empty( $raw_args ) ) {
			return;
		}

		$args        = new WPMailArgs( $raw_args );
		$mailer_type = $args->get_header( 'x-mailer-type' );
		if ( in_array( $mailer_type, [ 'CoreSMTP/Admin/Test', 'CoreSMTP/Admin/SetupWizard/Test' ], true ) ) {
			return;
		}

		$routes = Options::init()->get( 'smart_routing', 'routes', [] );
		if ( ! is_array( $routes ) || empty( $routes ) ) {
			return;
		}

		$evaluator = new ConditionalLogic( $args, $this->initiator );

		foreach ( $routes as $route ) {
			$connection_id = isset( $route['connection_id'] ) ? (string) $route['connection_id'] : '';
			$conditionals  = isset( $route['conditionals'] ) && is_array( $route['conditionals'] ) ? $route['conditionals'] : [];

			if ( '' === $connection_id || empty( $conditionals ) ) {
				continue;
			}

			$connection = $this->connections_manager->get_connection( $connection_id, false );
			if ( ! $connection ) {
				continue;
			}

			if ( $evaluator->process( $conditionals ) ) {
				$this->connections_manager->set_mail_connection( $connection );
				break;
			}
		}
	}
}
