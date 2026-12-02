<?php
/**
 * Default PHP mail() Mailer stub (sent via PHPMailer smtp_send path).
 *
 * @package CoreSMTP
 */

namespace CoreSMTP\Providers\Mail;

use CoreSMTP\Connections\ConnectionInterface;
use CoreSMTP\MailCatcherInterface;
use CoreSMTP\Providers\MailerInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Mailer implements MailerInterface {

	public function __construct( MailCatcherInterface $phpmailer, ConnectionInterface $connection ) {}
	public function send(): bool { return true; }
	public function is_mailer_complete(): bool { return true; }
	public function get_last_error(): string { return ''; }
	public function get_message_id(): string { return ''; }
	public function should_verify_sent_status(): bool { return false; }
}
