<?php
/**
 * Other SMTP Mailer stub (sent via PHPMailer SMTP transport).
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\SMTP;

use CoreSMTP\Connections\ConnectionInterface;
use CoreSMTP\MailCatcherInterface;
use CoreSMTP\Providers\MailerInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Mailer implements MailerInterface {

	private ConnectionInterface $connection;

	public function __construct( MailCatcherInterface $phpmailer, ConnectionInterface $connection ) {
		$this->connection = $connection;
	}

	public function send(): bool {
		return true;
	}

	public function is_mailer_complete(): bool {
		return ( new Options() )->is_mailer_complete( $this->connection );
	}

	public function get_last_error(): string { return ''; }
	public function get_message_id(): string { return ''; }
	public function should_verify_sent_status(): bool { return false; }
}
