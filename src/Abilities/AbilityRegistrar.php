<?php
/**
 * WordPress 6.9+ Abilities API integration for Core SMTP.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Abilities;

use CoreSMTP\DebugEvents\DebugEvents;
use CoreSMTP\Logs\Logs;
use CoreSMTP\Reports\Reports;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers read-only Core SMTP abilities (`get-debug-events`, `list-email-logs`, `get-email-log`, `get-email-stats`).
 */
class AbilityRegistrar {

	public function hooks(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		add_action( 'wp_abilities_api_categories_init', [ $this, 'register_category' ] );
		add_action( 'wp_abilities_api_init', [ $this, 'register_abilities' ] );
	}

	public function register_category(): void {
		if ( function_exists( 'wp_register_ability_category' ) ) {
			wp_register_ability_category(
				'core-smtp',
				[
					'label'       => __( 'Core SMTP', 'core-smtp' ),
					'description' => __( 'Email logs, stats, and debug diagnostics for Core SMTP.', 'core-smtp' ),
				]
			);
		}
	}

	public function register_abilities(): void {
		$perm = static fn() => current_user_can( core_smtp()->get_capability_manage_options() );

		wp_register_ability(
			'core-smtp/get-debug-events',
			[
				'label'               => __( 'Get Debug Events', 'core-smtp' ),
				'description'         => __( 'Retrieve Core SMTP debug and error events.', 'core-smtp' ),
				'category'            => 'core-smtp',
				'permission_callback' => $perm,
				'execute_callback'    => static function ( array $input ) {
					$res = DebugEvents::query(
						[
							'limit'  => (int) ( $input['limit'] ?? 20 ),
							'offset' => (int) ( $input['offset'] ?? 0 ),
						]
					);
					return [
						'total' => $res['total'],
						'items' => array_map(
							static fn( $e ) => [
								'id'         => $e->id,
								'type'       => $e->get_type_label(),
								'content'    => $e->content,
								'created_at' => $e->created_at,
							],
							$res['items']
						),
					];
				},
				'meta' => [ 'annotations' => [ 'readonly' => true ], 'show_in_rest' => true ],
			]
		);

		wp_register_ability(
			'core-smtp/list-email-logs',
			[
				'label'               => __( 'List Email Logs', 'core-smtp' ),
				'description'         => __( 'List logged emails from Core SMTP.', 'core-smtp' ),
				'category'            => 'core-smtp',
				'permission_callback' => $perm,
				'execute_callback'    => static function ( array $input ) {
					$res = Logs::query( $input );
					return [
						'total' => $res['total'],
						'items' => array_map(
							static fn( $e ) => [
								'id'        => $e->id,
								'subject'   => $e->subject,
								'status'    => $e->get_status_label(),
								'mailer'    => $e->mailer,
								'to'        => $e->people['to'] ?? [],
								'date_sent' => $e->date_sent,
							],
							$res['items']
						),
					];
				},
				'meta' => [ 'annotations' => [ 'readonly' => true ], 'show_in_rest' => true ],
			]
		);

		wp_register_ability(
			'core-smtp/get-email-log',
			[
				'label'               => __( 'Get Email Log', 'core-smtp' ),
				'description'         => __( 'Get full details of a single email log entry.', 'core-smtp' ),
				'category'            => 'core-smtp',
				'permission_callback' => $perm,
				'execute_callback'    => static function ( array $input ) {
					$email = Logs::get_email( (int) ( $input['log_id'] ?? 0 ) );
					if ( ! $email ) {
						return new \WP_Error( 'not_found', __( 'Email log not found.', 'core-smtp' ) );
					}
					return [
						'id'            => $email->id,
						'subject'       => $email->subject,
						'status'        => $email->get_status_label(),
						'people'        => $email->people,
						'headers'       => $email->headers,
						'error_text'    => $email->error_text,
						'content_plain' => $email->content_plain,
						'content_html'  => $email->content_html,
						'date_sent'     => $email->date_sent,
					];
				},
				'meta' => [ 'annotations' => [ 'readonly' => true ], 'show_in_rest' => true ],
			]
		);

		wp_register_ability(
			'core-smtp/get-email-stats',
			[
				'label'               => __( 'Get Email Stats', 'core-smtp' ),
				'description'         => __( 'Retrieve aggregate Core SMTP delivery and engagement stats.', 'core-smtp' ),
				'category'            => 'core-smtp',
				'permission_callback' => $perm,
				'execute_callback'    => static function ( array $input ) {
					$from = (string) ( $input['date_from'] ?? gmdate( 'Y-m-d', strtotime( '-30 days' ) ) );
					$to   = (string) ( $input['date_to'] ?? gmdate( 'Y-m-d' ) );
					return ( new Reports() )->get_totals( $from, $to );
				},
				'meta' => [ 'annotations' => [ 'readonly' => true ], 'show_in_rest' => true ],
			]
		);
	}
}
