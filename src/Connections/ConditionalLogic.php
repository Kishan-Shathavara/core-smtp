<?php
/**
 * Conditional logic evaluator for Smart Routing.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Connections;

use CoreSMTP\WPMailArgs;
use CoreSMTP\WPMailInitiator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Evaluates OR-of-AND rule groups against email properties and initiator metadata.
 */
class ConditionalLogic {

	/**
	 * Supported comparison operators.
	 */
	const OPERATORS = [
		'==' => 'Is',
		'!=' => 'Is not',
		'c'  => 'Contains',
		'!c' => 'Does not contain',
		'^'  => 'Starts with',
		'~'  => 'Ends with',
	];

	/**
	 * Email argument wrapper.
	 */
	private WPMailArgs $args;

	/**
	 * Initiator metadata.
	 */
	private WPMailInitiator $initiator;

	/**
	 * Constructor.
	 *
	 * @param WPMailArgs      $args      Parsed wp_mail() args.
	 * @param WPMailInitiator $initiator Initiator tracker.
	 */
	public function __construct( WPMailArgs $args, WPMailInitiator $initiator ) {
		$this->args      = $args;
		$this->initiator = $initiator;
	}

	/**
	 * Available routing rule properties and metadata.
	 *
	 * @return array<string, array{label: string, type: string}>
	 */
	public static function get_properties(): array {
		return [
			'subject'      => [ 'label' => __( 'Subject', 'core-smtp' ), 'type' => 'text' ],
			'message'      => [ 'label' => __( 'Message', 'core-smtp' ), 'type' => 'text' ],
			'from_email'   => [ 'label' => __( 'From Email', 'core-smtp' ), 'type' => 'text' ],
			'from_name'    => [ 'label' => __( 'From Name', 'core-smtp' ), 'type' => 'text' ],
			'to_email'     => [ 'label' => __( 'To Email', 'core-smtp' ), 'type' => 'text' ],
			'cc'           => [ 'label' => __( 'CC', 'core-smtp' ), 'type' => 'text' ],
			'bcc'          => [ 'label' => __( 'BCC', 'core-smtp' ), 'type' => 'text' ],
			'reply_to'     => [ 'label' => __( 'Reply-To', 'core-smtp' ), 'type' => 'text' ],
			'header_name'  => [ 'label' => __( 'Header Name', 'core-smtp' ), 'type' => 'text' ],
			'header_value' => [ 'label' => __( 'Header Value', 'core-smtp' ), 'type' => 'text' ],
			'initiator'    => [ 'label' => __( 'Initiator (Plugin / Theme / Core)', 'core-smtp' ), 'type' => 'select' ],
		];
	}

	/**
	 * Evaluate OR-of-AND rule groups.
	 *
	 * Top-level array items are OR-combined; rules inside each group are AND-combined.
	 *
	 * @param array<int, array<int, array{property?: string, operator?: string, value?: string}>> $conditionals Rule groups.
	 *
	 * @return bool
	 */
	public function process( array $conditionals ): bool {
		if ( empty( $conditionals ) ) {
			return false;
		}

		foreach ( $conditionals as $group ) {
			if ( empty( $group ) || ! is_array( $group ) ) {
				continue;
			}

			$pass_group = true;
			foreach ( $group as $rule ) {
				if ( empty( $rule['property'] ) || empty( $rule['operator'] ) ) {
					$pass_group = false;
					break;
				}
				if ( ! $this->evaluate_rule( (string) $rule['property'], (string) $rule['operator'], (string) ( $rule['value'] ?? '' ) ) ) {
					$pass_group = false;
					break;
				}
			}

			if ( $pass_group ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Evaluate a single rule against resolved email property value(s).
	 *
	 * @param string $property Property name.
	 * @param string $operator Comparison operator.
	 * @param string $expected Expected value.
	 *
	 * @return bool
	 */
	private function evaluate_rule( string $property, string $operator, string $expected ): bool {
		$actual = $this->get_property_value( $property );
		$right  = strtolower( trim( $expected ) );

		if ( is_array( $actual ) ) {
			if ( '!=' === $operator || '!c' === $operator ) {
				// For negative operators across arrays, every item must satisfy the negative check.
				foreach ( $actual as $item ) {
					if ( ! $this->compare( strtolower( trim( (string) $item ) ), $operator, $right ) ) {
						return false;
					}
				}
				return true;
			}
			foreach ( $actual as $item ) {
				if ( $this->compare( strtolower( trim( (string) $item ) ), $operator, $right ) ) {
					return true;
				}
			}
			return false;
		}

		return $this->compare( strtolower( trim( (string) $actual ) ), $operator, $right );
	}

	/**
	 * Perform string comparison for an operator.
	 *
	 * @param string $left     Actual lowercase trimmed value.
	 * @param string $operator Operator symbol.
	 * @param string $right    Expected lowercase trimmed value.
	 *
	 * @return bool
	 */
	private function compare( string $left, string $operator, string $right ): bool {
		switch ( $operator ) {
			case '==':
				return $left === $right;
			case '!=':
				return $left !== $right;
			case 'c':
				return '' !== $right && false !== strpos( $left, $right );
			case '!c':
				return '' === $right || false === strpos( $left, $right );
			case '^':
				return '' !== $right && 0 === strpos( $left, $right );
			case '~':
				if ( '' === $right ) {
					return false;
				}
				$offset = strlen( $left ) - strlen( $right );
				return $offset >= 0 && false !== strpos( $left, $right, $offset );
			default:
				return false;
		}
	}

	/**
	 * Extract target property value from email args or initiator.
	 *
	 * @param string $property Property identifier.
	 *
	 * @return string|string[]
	 */
	private function get_property_value( string $property ) {
		switch ( $property ) {
			case 'subject':
				return $this->args->get_subject();
			case 'message':
				return $this->args->get_message();
			case 'from_email':
				$from = $this->args->get_from()['email'];
				return '' !== $from ? $from : (string) apply_filters( 'wp_mail_from', '' );
			case 'from_name':
				$name = $this->args->get_from()['name'];
				return '' !== $name ? $name : (string) apply_filters( 'wp_mail_from_name', '' );
			case 'to_email':
				return $this->args->get_to_string();
			case 'cc':
				return $this->args->get_header( 'cc' );
			case 'bcc':
				return $this->args->get_header( 'bcc' );
			case 'reply_to':
				return $this->args->get_header( 'reply-to' );
			case 'header_name':
				return array_keys( $this->args->get_headers() );
			case 'header_value':
				return array_values( $this->args->get_headers() );
			case 'initiator':
				return $this->initiator->get_slug();
			default:
				return '';
		}
	}
}
