<?php
/**
 * Mailer provider registry and factory.
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers;

use CoreSMTP\Connections\ConnectionInterface;
use CoreSMTP\MailCatcherInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves all 22 Core SMTP providers (Options, Mailer, Auth).
 */
class Loader {

	/**
	 * Map of mailer slug => subnamespace under CoreSMTP\Providers\.
	 */
	const PROVIDERS = [
		'mail'         => 'Mail',
		'smtp'         => 'SMTP',
		'sendlayer'    => 'Sendlayer',
		'smtpcom'      => 'SMTPcom',
		'brevo'        => 'Brevo',
		'amazonses'    => 'AmazonSES',
		'gmail'        => 'Gmail',
		'outlook'      => 'Outlook',
		'zoho'         => 'Zoho',
		'mailgun'      => 'Mailgun',
		'sendgrid'     => 'Sendgrid',
		'postmark'     => 'Postmark',
		'sparkpost'    => 'SparkPost',
		'mailersend'   => 'MailerSend',
		'mailjet'      => 'Mailjet',
		'mandrill'     => 'Mandrill',
		'resend'       => 'Resend',
		'elasticemail' => 'ElasticEmail',
		'smtp2go'      => 'SMTP2GO',
		'zeptomail'    => 'ZeptoMail',
		'mailtrap'     => 'Mailtrap',
		'scaleway'     => 'Scaleway',
	];

	/**
	 * Return all OptionsInterface instances keyed by slug.
	 *
	 * @return array<string, OptionsInterface>
	 */
	public static function get_all_options(): array {
		$out = [];
		foreach ( self::PROVIDERS as $slug => $ns ) {
			$opt = self::get_options( $slug );
			if ( $opt ) {
				$out[ $slug ] = $opt;
			}
		}
		return $out;
	}

	/**
	 * Instantiate Options descriptor for a mailer slug.
	 *
	 * @param string $slug Mailer slug.
	 *
	 * @return OptionsInterface|null
	 */
	public static function get_options( string $slug ): ?OptionsInterface {
		$ns = self::PROVIDERS[ $slug ] ?? null;
		if ( ! $ns ) {
			return null;
		}
		$class = "CoreSMTP\\Providers\\{$ns}\\Options";
		return class_exists( $class ) ? new $class() : null;
	}

	/**
	 * Instantiate Mailer transport for a slug and connection.
	 *
	 * @param string               $slug       Mailer slug.
	 * @param MailCatcherInterface $phpmailer  MailCatcher.
	 * @param ConnectionInterface  $connection Connection.
	 *
	 * @return MailerInterface|null
	 */
	public static function get_mailer( string $slug, MailCatcherInterface $phpmailer, ConnectionInterface $connection ): ?MailerInterface {
		$ns = self::PROVIDERS[ $slug ] ?? null;
		if ( ! $ns ) {
			return null;
		}
		$class = "CoreSMTP\\Providers\\{$ns}\\Mailer";
		return class_exists( $class ) ? new $class( $phpmailer, $connection ) : null;
	}

	/**
	 * Instantiate OAuth2/IAM Auth helper if provider supports it.
	 *
	 * @param string              $slug       Mailer slug.
	 * @param ConnectionInterface $connection Connection.
	 *
	 * @return AuthAbstract|null
	 */
	public static function get_auth( string $slug, ConnectionInterface $connection ): ?AuthAbstract {
		$ns = self::PROVIDERS[ $slug ] ?? null;
		if ( ! $ns ) {
			return null;
		}
		$class = "CoreSMTP\\Providers\\{$ns}\\Auth";
		return class_exists( $class ) ? new $class( $connection ) : null;
	}

	/**
	 * Get human-readable title for a mailer slug.
	 *
	 * @param string $slug Mailer slug.
	 *
	 * @return string
	 */
	public static function get_mailer_title( string $slug ): string {
		$opt = self::get_options( $slug );
		return $opt ? $opt->get_title() : ucfirst( $slug );
	}
}
