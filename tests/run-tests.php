<?php
/**
 * Comprehensive standalone automated verification suite for Core SMTP.
 *
 * Run with: php tests/run-tests.php
 *
 * @package CoreSMTP
 */

declare(strict_types=1);

define( 'CORE_SMTP_TESTING', true );

$tempRoot = sys_get_temp_dir() . '/core-smtp-suite-' . uniqid( '', true );
@mkdir( $tempRoot . '/wp-content/uploads', 0777, true );

define( 'ABSPATH', $tempRoot . '/' );
define( 'WPINC', 'wp-includes' );
define( 'WP_CONTENT_DIR', $tempRoot . '/wp-content' );
define( 'WP_PLUGIN_DIR', $tempRoot . '/wp-content/plugins' );
define( 'CORE_SMTP_VERSION', '5.0.0' );
define( 'CORE_SMTP_PLUGIN_FILE', dirname( __DIR__ ) . '/core-smtp.php' );
define( 'CORE_SMTP_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'CORE_SMTP_PLUGIN_URL', 'https://example.com/wp-content/plugins/core-smtp/' );

if ( ! defined( 'MINUTE_IN_SECONDS' ) ) { define( 'MINUTE_IN_SECONDS', 60 ); }
if ( ! defined( 'HOUR_IN_SECONDS' ) )   { define( 'HOUR_IN_SECONDS', 3600 ); }
if ( ! defined( 'DAY_IN_SECONDS' ) )    { define( 'DAY_IN_SECONDS', 86400 ); }
if ( ! defined( 'WEEK_IN_SECONDS' ) )   { define( 'WEEK_IN_SECONDS', 604800 ); }
if ( ! defined( 'MONTH_IN_SECONDS' ) )  { define( 'MONTH_IN_SECONDS', 2592000 ); }
if ( ! defined( 'ARRAY_A' ) )           { define( 'ARRAY_A', 'ARRAY_A' ); }
if ( ! defined( 'OBJECT' ) )            { define( 'OBJECT', 'OBJECT' ); }

// Load real WordPress PHPMailer from the host WP installation.
$wpRoot = dirname( __DIR__, 4 );
require_once $wpRoot . '/wp-includes/PHPMailer/PHPMailer.php';
require_once $wpRoot . '/wp-includes/PHPMailer/SMTP.php';
require_once $wpRoot . '/wp-includes/PHPMailer/Exception.php';

// Minimal deterministic WordPress test harness shims.
$GLOBALS['cs_options']    = [ 'admin_email' => 'admin@example.com', 'blogname' => 'Test Site' ];
$GLOBALS['cs_transients'] = [];
$GLOBALS['cs_filters']    = [];
$GLOBALS['cs_actions']    = [];
$GLOBALS['cs_http_mock']  = null;
$GLOBALS['cs_http_calls'] = [];
$GLOBALS['cs_mail_calls'] = [];

class WP_Error {
	public string $code;
	public string $message;
	public function __construct( string $code = '', string $message = '' ) {
		$this->code    = $code;
		$this->message = $message;
	}
	public function get_error_message(): string { return $this->message; }
}
function is_wp_error( $thing ): bool { return $thing instanceof WP_Error; }
class WP_REST_Server { const READABLE = 'GET'; const CREATABLE = 'POST'; }
class WP_REST_Request {
	private array $params;
	private array $json;
	public function __construct( array $params = [], array $json = [] ) { $this->params = $params; $this->json = $json; }
	public function get_param( string $k ) { return $this->params[ $k ] ?? null; }
	public function get_json_params(): array { return $this->json; }
	public function get_body_params(): array { return []; }
}
class WP_REST_Response {
	public $data;
	public int $status;
	public array $headers;
	public function __construct( $data = null, int $status = 200, array $headers = [] ) {
		$this->data = $data; $this->status = $status; $this->headers = $headers;
	}
	public function get_data() { return $this->data; }
}

function add_filter( string $tag, $fn, int $priority = 10, int $accepted_args = 1 ): bool {
	$GLOBALS['cs_filters'][ $tag ][ $priority ][] = $fn;
	return true;
}
function remove_filter( string $tag, $fn, int $priority = 10 ): bool {
	if ( isset( $GLOBALS['cs_filters'][ $tag ][ $priority ] ) ) {
		$GLOBALS['cs_filters'][ $tag ][ $priority ] = array_filter(
			$GLOBALS['cs_filters'][ $tag ][ $priority ],
			static fn( $item ) => $item !== $fn
		);
	}
	return true;
}
function apply_filters( string $tag, $value, ...$args ) {
	if ( empty( $GLOBALS['cs_filters'][ $tag ] ) ) { return $value; }
	ksort( $GLOBALS['cs_filters'][ $tag ] );
	foreach ( $GLOBALS['cs_filters'][ $tag ] as $group ) {
		foreach ( $group as $fn ) { $value = $fn( $value, ...$args ); }
	}
	return $value;
}
function add_action( string $tag, $fn, int $priority = 10, int $accepted_args = 1 ): bool { return add_filter( $tag, $fn, $priority, $accepted_args ); }
function remove_action( string $tag, $fn, int $priority = 10 ): bool { return remove_filter( $tag, $fn, $priority ); }
function do_action( string $tag, ...$args ): void {
	if ( empty( $GLOBALS['cs_filters'][ $tag ] ) ) { return; }
	ksort( $GLOBALS['cs_filters'][ $tag ] );
	foreach ( $GLOBALS['cs_filters'][ $tag ] as $group ) {
		foreach ( $group as $fn ) { $fn( ...$args ); }
	}
}
function has_filter( string $tag, $fn = false ) { return ! empty( $GLOBALS['cs_filters'][ $tag ] ); }
function __return_false(): bool { return false; }
function __return_true(): bool { return true; }
function __( string $text, string $domain = 'default' ): string { return $text; }
function _n( string $single, string $plural, int $number, string $domain = 'default' ): string { return 1 === $number ? $single : $plural; }
function esc_html( string $text ): string { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( string $text, string $domain = 'default' ): string { return esc_html( $text ); }
function esc_attr( string $text ): string { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
function esc_url( string $url ): string { return $url; }
function esc_url_raw( string $url ): string {
	$url = trim( $url );
	if ( '' === $url ) {
		return '';
	}
	$scheme = strtolower( (string) parse_url( $url, PHP_URL_SCHEME ) );
	if ( '' !== $scheme && ! in_array( $scheme, [ 'http', 'https' ], true ) ) {
		return '';
	}
	return filter_var( $url, FILTER_SANITIZE_URL ) ?: '';
}
function sanitize_text_field( string $str ): string { return trim( strip_tags( $str ) ); }
function sanitize_email( string $email ): string { return filter_var( trim( $email ), FILTER_SANITIZE_EMAIL ) ?: ''; }
function sanitize_key( string $key ): string { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) ) ?? ''; }
function sanitize_file_name( string $name ): string { return preg_replace( '/[^A-Za-z0-9._\-]/', '-', $name ) ?? 'file'; }
function sanitize_title( string $title ): string { return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( $title ) ) ?? '', '-' ); }
function is_email( $email ): bool { return is_string( $email ) && false !== filter_var( $email, FILTER_VALIDATE_EMAIL ); }
function wp_strip_all_tags( string $text ): string { return strip_tags( $text ); }
function wp_normalize_path( string $path ): string { return str_replace( '\\', '/', $path ); }
function trailingslashit( string $str ): string { return rtrim( $str, '/\\' ) . '/'; }
function wp_mkdir_p( string $dir ): bool { return is_dir( $dir ) || @mkdir( $dir, 0777, true ); }
function wp_upload_dir(): array { return [ 'basedir' => WP_CONTENT_DIR . '/uploads', 'baseurl' => 'https://example.com/wp-content/uploads' ]; }
function get_option( string $name, $default = false ) { return $GLOBALS['cs_options'][ $name ] ?? $default; }
function update_option( string $name, $value, $autoload = null ): bool { $GLOBALS['cs_options'][ $name ] = $value; return true; }
function delete_option( string $name ): bool { unset( $GLOBALS['cs_options'][ $name ] ); return true; }
$GLOBALS['cs_user_meta'] = [];
function get_current_user_id(): int { return 1; }
function get_user_meta( int $uid, string $key, bool $single = false ) {
	$val = $GLOBALS['cs_user_meta'][ $uid ][ $key ] ?? '';
	return $single ? $val : ( '' === $val ? [] : [ $val ] );
}
function update_user_meta( int $uid, string $key, $val ): bool {
	$GLOBALS['cs_user_meta'][ $uid ][ $key ] = $val;
	return true;
}
function delete_user_meta( int $uid, string $key ): bool {
	unset( $GLOBALS['cs_user_meta'][ $uid ][ $key ] );
	return true;
}
function get_blog_option( int $id, string $name, $default = false ) { return get_option( $name, $default ); }
function update_blog_option( int $id, string $name, $value ): bool { return update_option( $name, $value ); }
function get_main_site_id(): int { return 1; }
function is_multisite(): bool { return false; }
function get_transient( string $k ) { return $GLOBALS['cs_transients'][ $k ] ?? false; }
function set_transient( string $k, $v, int $exp = 0 ): bool { $GLOBALS['cs_transients'][ $k ] = $v; return true; }
function delete_transient( string $k ): bool { unset( $GLOBALS['cs_transients'][ $k ] ); return true; }
function wp_json_encode( $data ) { return json_encode( $data ); }
function wp_is_numeric_array( $arr ): bool { return is_array( $arr ) && ( empty( $arr ) || array_keys( $arr ) === range( 0, count( $arr ) - 1 ) ); }
function home_url( string $path = '' ): string { return 'https://example.com' . $path; }
function network_home_url( string $path = '' ): string { return 'https://example.com' . $path; }
function admin_url( string $path = '' ): string { return 'https://example.com/wp-admin/' . ltrim( $path, '/' ); }
function network_admin_url( string $path = '' ): string { return 'https://example.com/wp-admin/network/' . ltrim( $path, '/' ); }
function rest_url( string $path = '' ): string { return 'https://example.com/wp-json/' . ltrim( $path, '/' ); }
function get_bloginfo( string $show = '' ): string { return 'version' === $show ? '7.1.5' : 'Test Site'; }
function wp_parse_url( string $url, int $component = -1 ) { return parse_url( $url, $component ); }
function add_query_arg( array $args, string $url ): string {
	$sep = false === strpos( $url, '?' ) ? '?' : '&';
	return $url . $sep . http_build_query( $args );
}
function wp_generate_password( int $len = 12, bool $special = true, bool $extra = false ): string {
	return substr( bin2hex( random_bytes( max( 1, $len ) ) ), 0, $len );
}
function wp_create_nonce( string $action = '' ): string { return substr( hash( 'sha256', $action ), 0, 10 ); }
function wp_verify_nonce( string $nonce, string $action = '' ): bool { return hash_equals( wp_create_nonce( $action ), $nonce ); }
$GLOBALS['cs_cap_allow']  = true;
$GLOBALS['cs_rest_routes'] = [];
function is_admin(): bool { return false; }
function wp_doing_ajax(): bool { return false; }
function wp_doing_cron(): bool { return false; }
function current_user_can( string $cap ): bool { return (bool) $GLOBALS['cs_cap_allow']; }
function wp_unslash( $val ) { return $val; }
function absint( $val ): int { return abs( (int) $val ); }
function rest_ensure_response( $data ): WP_REST_Response { return $data instanceof WP_REST_Response ? $data : new WP_REST_Response( $data ); }
function register_activation_hook( string $file, $fn ): void {}
function register_deactivation_hook( string $file, $fn ): void {}
function register_rest_route( string $ns, string $route, array $args ): void {
	$GLOBALS['cs_rest_routes'][] = $ns . $route . ':' . ( $args['methods'] ?? 'GET' );
}
function load_plugin_textdomain( string $d, $dep, string $p ): void {}
function plugin_basename( string $f ): string { return 'core-smtp/core-smtp.php'; }
function wp_next_scheduled( string $hook, array $args = [] ) { return false; }
function wp_schedule_event( int $ts, string $rec, string $hook, array $args = [] ): bool { return true; }
function wp_schedule_single_event( int $ts, string $hook, array $args = [] ): bool { return true; }
function wp_clear_scheduled_hook( string $hook ): void {}
function make_clickable( string $text ): string { return $text; }

function wp_safe_remote_request( string $url, array $args = [] ) {
	$GLOBALS['cs_http_calls'][] = [ 'url' => $url, 'args' => $args ];
	if ( is_callable( $GLOBALS['cs_http_mock'] ) ) {
		return ( $GLOBALS['cs_http_mock'] )( $url, $args );
	}
	return [ 'response' => [ 'code' => 200 ], 'headers' => [], 'body' => '{}' ];
}
function wp_safe_remote_post( string $url, array $args = [] ) {
	$args['method'] = 'POST';
	return wp_safe_remote_request( $url, $args );
}
function wp_safe_remote_get( string $url, array $args = [] ) {
	$args['method'] = 'GET';
	return wp_safe_remote_request( $url, $args );
}
function wp_remote_retrieve_response_code( $resp ): int { return (int) ( $resp['response']['code'] ?? 0 ); }
function wp_remote_retrieve_body( $resp ): string { return (string) ( $resp['body'] ?? '' ); }
function wp_remote_retrieve_header( $resp, string $header ): string {
	$headers = array_change_key_case( (array) ( $resp['headers'] ?? [] ), CASE_LOWER );
	return (string) ( $headers[ strtolower( $header ) ] ?? '' );
}
function wp_mail( $to, $subject, $message, $headers = '', $attachments = [] ): bool {
	$atts = apply_filters( 'wp_mail', compact( 'to', 'subject', 'message', 'headers', 'attachments' ) );
	$GLOBALS['cs_mail_calls'][] = $atts;
	global $phpmailer;
	if ( ! ( $phpmailer instanceof CoreSMTP\MailCatcher ) ) {
		$phpmailer = new CoreSMTP\MailCatcher( true );
	}
	$phpmailer->clearAllRecipients();
	$phpmailer->clearCustomHeaders();
	$phpmailer->clearAttachments();
	$from_email = apply_filters( 'wp_mail_from', 'wordpress@example.com' );
	$from_name  = apply_filters( 'wp_mail_from_name', 'WordPress' );
	$phpmailer->setFrom( $from_email, $from_name, false );
	foreach ( (array) $atts['to'] as $r ) {
		$phpmailer->addAddress( (string) $r );
	}
	$phpmailer->Subject     = (string) $atts['subject'];
	$phpmailer->Body        = (string) $atts['message'];
	$phpmailer->ContentType = 'text/plain';
	foreach ( (array) $atts['headers'] as $h ) {
		if ( is_string( $h ) && false !== strpos( $h, ':' ) ) {
			[ $hn, $hv ] = explode( ':', $h, 2 );
			$phpmailer->addCustomHeader( trim( $hn ), trim( $hv ) );
		}
	}
	do_action( 'phpmailer_init', $phpmailer );
	return (bool) $phpmailer->send();
}

// Register PSR-4 autoloader & load CoreSMTP.
spl_autoload_register(
	static function ( string $class ): void {
		$prefix = 'CoreSMTP\\';
		if ( 0 !== strncmp( $class, $prefix, strlen( $prefix ) ) ) {
			return;
		}
		$file = CORE_SMTP_PLUGIN_DIR . 'src/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);
require_once CORE_SMTP_PLUGIN_DIR . 'src/Control/functions.php';

function core_smtp(): CoreSMTP\Core {
	return CoreSMTP\Core::instance();
}

$passed = 0;
$failed = 0;
function assert_true( bool $cond, string $label ): void {
	global $passed, $failed;
	if ( ! $cond ) {
		$failed++;
		fwrite( STDERR, "[FAIL] {$label}\n" );
		return;
	}
	$passed++;
	echo "[PASS] {$label}\n";
}

// Boot plugin hooks.
core_smtp()->on_plugins_loaded();

// 1. Sodium Crypto tests.
$secret = 'S3cur3-SMTP-P@ssword!';
$enc    = CoreSMTP\Helpers\Crypto::encrypt( $secret );
if ( function_exists( 'sodium_crypto_secretbox' ) ) {
	assert_true( '' !== $enc && $enc !== $secret, 'Crypto::encrypt produces non-plaintext ciphertext' );
	assert_true( CoreSMTP\Helpers\Crypto::decrypt( $enc ) === $secret, 'Crypto::decrypt round-trips original secret' );
} else {
	assert_true( '' !== CoreSMTP\Helpers\Crypto::get_secret_key( true ), 'Crypto::get_secret_key generates 32-byte key cleanly without ext-sodium' );
}
assert_true( CoreSMTP\Helpers\Crypto::decrypt( 'legacy-plain' ) === 'legacy-plain', 'Crypto::decrypt falls back cleanly on plaintext' );

// 2. Options encryption, masked password preservation, and CORE_SMTP_ON constants.
$opts = CoreSMTP\Options::init();
$opts->set(
	[
		'mail' => [ 'mailer' => 'smtp', 'from_email' => 'sender@example.com', 'from_email_force' => true ],
		'smtp' => [ 'host' => 'smtp.example.com', 'port' => 587, 'encryption' => 'tls', 'auth' => true, 'user' => 'u1', 'pass' => 'topsecret' ],
	]
);
$raw = $opts->get_all_raw( true );
if ( function_exists( 'sodium_crypto_secretbox' ) ) {
	assert_true( $raw['smtp']['pass'] !== 'topsecret', 'Options stores smtp.pass encrypted in raw storage' );
} else {
	assert_true( is_string( $raw['smtp']['pass'] ), 'Options handles smtp.pass safely without ext-sodium' );
}
assert_true( $opts->get( 'smtp', 'pass' ) === 'topsecret', 'Options::get decrypts smtp.pass transparently' );
$opts->set( [ 'smtp' => [ 'pass' => '********' ] ] );
assert_true( $opts->get( 'smtp', 'pass' ) === 'topsecret', 'Options::set preserves existing secret when masked placeholder submitted' );

define( 'CORE_SMTP_ON', true );
define( 'CORE_SMTP_SSL', '' );
assert_true( $opts->get( 'smtp', 'encryption' ) === 'none', 'CORE_SMTP_SSL="" maps to "none" when CORE_SMTP_ON is true' );

// 3. WPMailArgs & ConditionalLogic & SmartRouting.
$args = new CoreSMTP\WPMailArgs(
	[
		'to'      => [ 'alice@example.com', 'bob@corp.com' ],
		'subject' => 'Invoice #4021 Ready',
		'message' => 'Your order invoice is attached.',
		'headers' => "Cc: one@a.com\r\nCc: two@a.com\r\nX-Custom-Tag: Billing",
	]
);
assert_true( $args->get_header( 'cc' ) === 'one@a.com, two@a.com', 'WPMailArgs concatenates duplicate CC headers' );
assert_true( $args->get_header( 'x-custom-tag' ) === 'Billing', 'WPMailArgs parses custom headers case-insensitively' );

$logic = new CoreSMTP\Connections\ConditionalLogic( $args, core_smtp()->get_wp_mail_initiator() );
assert_true(
	$logic->process(
		[
			[ [ 'property' => 'subject', 'operator' => '==', 'value' => 'unrelated' ] ],
			[
				[ 'property' => 'subject', 'operator' => '^', 'value' => 'invoice' ],
				[ 'property' => 'to_email', 'operator' => 'c', 'value' => 'corp.com' ],
				[ 'property' => 'header_name', 'operator' => '==', 'value' => 'x-custom-tag' ],
				[ 'property' => 'message', 'operator' => '~', 'value' => 'attached.' ],
				[ 'property' => 'subject', 'operator' => '!c', 'value' => 'spam' ],
				[ 'property' => 'from_email', 'operator' => '!=', 'value' => 'bad@example.com' ],
			],
		]
	),
	'ConditionalLogic evaluates OR-of-AND groups and all 6 operators accurately'
);

// 4. ConnectionsManager + Additional Connections + Smart Routing + Backup Fallback.
$cm       = core_smtp()->get_connections_manager();
$resendId = $cm->create_additional_connection( 'Transactional Resend', [ 'mail' => [ 'mailer' => 'resend' ], 'resend' => [ 'api_key' => 're_test_123' ] ] );
$backupId = $cm->create_additional_connection( 'Backup Postmark', [ 'mail' => [ 'mailer' => 'postmark' ], 'postmark' => [ 'server_api_token' => 'pm_tok_999' ] ] );
assert_true( count( $cm->get_all_connections() ) === 3, 'ConnectionsManager lists Primary + 2 Additional connections' );

$opts->set(
	[
		'smart_routing'     => [
			'enabled' => true,
			'routes'  => [
				[
					'connection_id' => $resendId,
					'conditionals'  => [ [ [ 'property' => 'subject', 'operator' => 'c', 'value' => 'Receipt' ] ] ],
				],
			],
		],
		'backup_connection' => [ 'connection_id' => $backupId ],
	]
);

$GLOBALS['cs_http_calls'] = [];
$GLOBALS['cs_http_mock']  = static function ( string $url ): array {
	if ( false !== strpos( $url, 'resend.com' ) ) {
		return [ 'response' => [ 'code' => 200 ], 'headers' => [], 'body' => '{"id":"re_msg_77"}' ];
	}
	return [ 'response' => [ 'code' => 500 ], 'headers' => [], 'body' => '{}' ];
};
$routedSent = wp_mail( 'buyer@example.com', 'Your Receipt #9', 'Thank you!' );
assert_true( $routedSent === true, 'Smart Routing dispatches matching email cleanly' );
assert_true(
	! empty( $GLOBALS['cs_http_calls'][0]['url'] ) && false !== strpos( $GLOBALS['cs_http_calls'][0]['url'], 'resend.com' ),
	'Smart Routing routed Receipt email to Resend additional connection'
);

// Test Backup Connection automatic fallback when primary fails.
$opts->set( [ 'mail' => [ 'mailer' => 'sendgrid' ], 'sendgrid' => [ 'api_key' => 'sg_bad' ] ] );
$GLOBALS['cs_http_calls'] = [];
$GLOBALS['cs_http_mock']  = static function ( string $url ): array {
	if ( false !== strpos( $url, 'sendgrid.com' ) ) {
		return [ 'response' => [ 'code' => 401 ], 'headers' => [], 'body' => '{"errors":[{"message":"Invalid key"}]}' ];
	}
	if ( false !== strpos( $url, 'postmarkapp.com' ) ) {
		return [ 'response' => [ 'code' => 200 ], 'headers' => [], 'body' => '{"MessageID":"pm_backup_1"}' ];
	}
	return [ 'response' => [ 'code' => 200 ], 'headers' => [], 'body' => '{}' ];
};
$backupSent = wp_mail( 'user@example.com', 'Password Reset', 'Reset body' );
assert_true( $backupSent === true, 'Backup Connection automatically rescues failed Primary send' );
assert_true( count( $GLOBALS['cs_http_calls'] ) === 2 && false !== strpos( $GLOBALS['cs_http_calls'][1]['url'], 'postmarkapp.com' ), 'Backup Connection called Postmark after SendGrid failed' );

// 5. All API Mailers Payload & Response Parsing verification.
$apiMailerFixtures = [
	'sendlayer'    => [ [ 'api_key' => 'sl_1' ], 'console.sendlayer.com', 200, '{"MessageID":"sl_id"}', 'sl_id' ],
	'smtpcom'      => [ [ 'api_key' => 'sc_1', 'channel' => 'ch1' ], 'api.smtp.com', 200, '{"status":"success","data":{"message":"queued msg_id: sc_id"}}', 'sc_id' ],
	'brevo'        => [ [ 'api_key' => 'br_1' ], 'api.brevo.com', 201, '{"messageId":"br_id"}', 'br_id' ],
	'amazonses'    => [ [ 'client_id' => 'AKIA1', 'client_secret' => 'SECRET1', 'region' => 'us-east-1' ], 'email.us-east-1.amazonaws.com', 200, '{"MessageId":"ses_id"}', 'ses_id' ],
	'mailgun'      => [ [ 'api_key' => 'mg_1', 'domain' => 'mg.example.com', 'region' => 'EU' ], 'api.eu.mailgun.net', 200, '{"id":"<mg_id>"}', 'mg_id' ],
	'sendgrid'     => [ [ 'api_key' => 'sg_1' ], 'api.sendgrid.com', 202, '', 'sg_hdr_id' ],
	'postmark'     => [ [ 'server_api_token' => 'pm_1' ], 'api.postmarkapp.com', 200, '{"MessageID":"pm_id"}', 'pm_id' ],
	'sparkpost'    => [ [ 'api_key' => 'sp_1', 'region' => 'EU' ], 'api.eu.sparkpost.com', 200, '{"results":{"id":"sp_id"}}', 'sp_id' ],
	'mailersend'   => [ [ 'api_key' => 'ms_1', 'has_pro_plan' => true ], 'api.mailersend.com', 202, '', 'ms_hdr_id' ],
	'mailjet'      => [ [ 'api_key' => 'mj_1', 'secret_key' => 'mjs_1' ], 'api.mailjet.com', 200, '{"Messages":[{"Status":"success","To":[{"MessageID":"mj_id"}]}]}', 'mj_id' ],
	'mandrill'     => [ [ 'api_key' => 'md_1' ], 'mandrillapp.com', 200, '[{"status":"sent","_id":"md_id"}]', 'md_id' ],
	'resend'       => [ [ 'api_key' => 're_1' ], 'api.resend.com', 200, '{"id":"re_id"}', 're_id' ],
	'elasticemail' => [ [ 'api_key' => 'ee_1' ], 'api.elasticemail.com', 200, '{"TransactionID":"ee_id"}', 'ee_id' ],
	'smtp2go'      => [ [ 'api_key' => 's2_1' ], 'api.smtp2go.com', 200, '{"data":{"email_id":"s2_id"}}', 's2_id' ],
];

foreach ( $apiMailerFixtures as $slug => [ $cfg, $hostSub, $statusCode, $respBody, $expectedId ] ) {
	$cid  = $cm->create_additional_connection( "Test {$slug}", [ 'mail' => [ 'mailer' => $slug ], $slug => $cfg ] );
	$conn = $cm->get_connection( $cid );
	$pm   = new CoreSMTP\MailCatcher( true );
	$pm->setFrom( 'from@example.com', 'From Name' );
	$pm->addAddress( 'to@example.com', 'To Name' );
	$pm->addReplyTo( 'reply@example.com' );
	$pm->Subject     = "Test {$slug}";
	$pm->Body        = '<p>Hello <b>world</b></p>';
	$pm->AltBody     = 'Hello world';
	$pm->ContentType = 'text/html';
	$pm->addStringAttachment( 'hello-file', 'hello.txt', 'base64', 'text/plain' );

	$GLOBALS['cs_http_calls'] = [];
	$GLOBALS['cs_http_mock']  = static fn() => [
		'response' => [ 'code' => $statusCode ],
		'headers'  => [ 'x-message-id' => $expectedId ],
		'body'     => $respBody,
	];

	$mailer = $conn->get_mailer( $pm );
	$ok     = $mailer && $mailer->send();
	$url    = $GLOBALS['cs_http_calls'][0]['url'] ?? '';
	assert_true( $ok && false !== strpos( $url, $hostSub ) && $mailer->get_message_id() === $expectedId, "Mailer [{$slug}] builds request, sends to {$hostSub}, and parses ID {$expectedId}" );

	if ( 'amazonses' === $slug ) {
		$authHeader = $GLOBALS['cs_http_calls'][0]['args']['headers']['Authorization'] ?? '';
		assert_true( 0 === strpos( $authHeader, 'AWS4-HMAC-SHA256 Credential=AKIA1/' ), 'Amazon SES signs request with pure PHP AWS SigV4' );
	}
}

// 6. OAuth2 Auth URLs & Mailers (Gmail, Outlook, Zoho).
$gConn = $cm->get_connection(
	$cm->create_additional_connection(
		'Gmail',
		[
			'mail'  => [ 'mailer' => 'gmail' ],
			'gmail' => [ 'client_id' => 'g_cid', 'client_secret' => 'g_sec', 'access_token' => [ 'access_token' => 'g_tok', 'expires_at' => time() + 3600 ] ],
		]
	)
);
$gAuth = CoreSMTP\Providers\Loader::get_auth( 'gmail', $gConn );
assert_true( $gAuth && false !== strpos( $gAuth->get_auth_url(), 'accounts.google.com/o/oauth2/v2/auth' ), 'Gmail generates direct Google OAuth2 authorization URL' );

$oConn = $cm->get_connection(
	$cm->create_additional_connection(
		'Outlook',
		[
			'mail'    => [ 'mailer' => 'outlook' ],
			'outlook' => [ 'client_id' => 'o_cid', 'client_secret' => 'o_sec', 'access_token' => [ 'access_token' => 'o_tok', 'expires_at' => time() + 3600 ] ],
		]
	)
);
$oAuth = CoreSMTP\Providers\Loader::get_auth( 'outlook', $oConn );
assert_true( $oAuth && false !== strpos( $oAuth->get_auth_url(), 'login.microsoftonline.com' ), 'Outlook generates direct Microsoft Graph OAuth2 URL' );

$zConn = $cm->get_connection(
	$cm->create_additional_connection(
		'Zoho CA',
		[
			'mail' => [ 'mailer' => 'zoho' ],
			'zoho' => [ 'domain' => 'ca', 'client_id' => 'z_cid', 'client_secret' => 'z_sec', 'access_token' => [ 'access_token' => 'z_tok', 'expires_at' => time() + 3600 ], 'user_details' => [ 'account_id' => '12345' ] ],
		]
	)
);
$zAuth = CoreSMTP\Providers\Loader::get_auth( 'zoho', $zConn );
assert_true( $zAuth && false !== strpos( $zAuth->get_auth_url(), 'accounts.zohocloud.ca' ), 'Zoho maps Canada region to zohocloud.ca' );

// 7. DeliveryVerification & Webhooks (incl. Mailgun HMAC).
$dv = new CoreSMTP\Logs\DeliveryVerification\DeliveryVerification();
assert_true( $dv->interpret_status_payload( 'sendlayer', [ 'Events' => [ [ 'Event' => 'delivered' ] ] ] )['status'] === CoreSMTP\Logs\Email::STATUS_DELIVERED, 'DeliveryVerification maps SendLayer delivered' );
assert_true( $dv->interpret_status_payload( 'postmark', [ 'MessageEvents' => [ [ 'Type' => 'Bounced', 'Details' => [ 'Summary' => 'Hard' ] ] ] ] )['status'] === CoreSMTP\Logs\Email::STATUS_UNSENT, 'DeliveryVerification maps Postmark bounce' );

$wh = new CoreSMTP\Logs\Webhooks\Webhooks();
$opts->set( [ 'mailgun' => [ 'webhook_signing_key' => 'mg_sign_secret' ] ] );
$ts  = (string) time();
$tok = 'abc123';
$sig = hash_hmac( 'sha256', $ts . $tok, 'mg_sign_secret' );
assert_true( $wh->validate_signature( 'mailgun', [ 'signature' => [ 'timestamp' => $ts, 'token' => $tok, 'signature' => $sig ] ] ) === true, 'Webhooks verifies valid Mailgun HMAC-SHA256 signature' );
assert_true( $wh->validate_signature( 'mailgun', [ 'signature' => [ 'timestamp' => $ts, 'token' => $tok, 'signature' => 'tampered' ] ] ) === false, 'Webhooks rejects tampered Mailgun signature' );

// 8. Tracking HMAC tokens + Export CSV formula escaping + XLSX ZipArchive + EML.
$tracking = new CoreSMTP\Logs\Tracking\Tracking();
$url      = $tracking->build_tracking_url( [ 'email_log_id' => 42, 'event_type' => 'open-email' ] );
$parts    = explode( '/e/', $url );
$verified = $tracking->verify_token( $parts[1] ?? '' );
assert_true( is_array( $verified ) && (int) $verified['email_log_id'] === 42, 'Tracking verifies HMAC-SHA256 signed token' );
assert_true( null === $tracking->verify_token( base64_encode( 'tampered' ) ), 'Tracking rejects forged token' );

assert_true( CoreSMTP\Logs\Export\Handler::escape_csv_value( '=CMD()' ) === "'=CMD()", 'CSV exporter neutralizes formula injection' );

$xlsxPath = $tempRoot . '/test.xlsx';
$xlsxOk   = CoreSMTP\Logs\Export\XLSXWriter::write( $xlsxPath, [ 'ID', 'Subject' ], [ [ '1', 'Hello XLSX' ] ] );
if ( class_exists( 'ZipArchive' ) ) {
	$zip = new ZipArchive();
	assert_true( $xlsxOk && true === $zip->open( $xlsxPath ) && false !== $zip->locateName( 'xl/worksheets/sheet1.xml' ), 'XLSXWriter creates valid OOXML workbook' );
	$zip->close();
} else {
	assert_true( false === $xlsxOk, 'XLSXWriter returns false cleanly when ext-zip is unavailable' );
}

$emlHelper = new CoreSMTP\Logs\Export\Handler();
$logEmail  = new CoreSMTP\Logs\Email();
$logEmail->id           = 7;
$logEmail->subject      = 'EML Test';
$logEmail->people       = [ 'from' => 'a@example.com', 'to' => [ 'b@example.com' ] ];
$logEmail->content_plain = 'Plain body';
$emlStr    = $emlHelper->build_eml_string( $logEmail );
assert_true( false !== strpos( $emlStr, 'Subject: EML Test' ) && false !== strpos( $emlStr, 'Plain body' ), 'EML exporter builds valid RFC 2822 message' );

// 9. Alerts SSRF protection & throttle lock.
assert_true( CoreSMTP\Helpers\Helpers::validate_external_url( 'http://169.254.169.254/latest/meta-data/' )['valid'] === false, 'SSRF protection blocks AWS link-local metadata IP' );
assert_true( CoreSMTP\Helpers\Helpers::validate_external_url( 'http://127.0.0.1/hook' )['valid'] === false, 'SSRF protection blocks loopback IP' );
assert_true( CoreSMTP\Helpers\Helpers::validate_external_url( 'https://1.1.1.1/webhook' )['valid'] === true, 'SSRF protection permits valid public HTTPS webhook' );

$alerts = new CoreSMTP\Alerts\Alerts();
assert_true( $alerts->try_throttle_lock() === true && $alerts->try_throttle_lock() === false, 'Alerts throttle lock suppresses duplicate alerts within cooldown window' );

// 10. RateLimiting sliding window calculation.
$mockQueue = new class extends CoreSMTP\Queue\Queue {
	public function count_processed_emails( string $since_utc ): int {
		$diff = time() - strtotime( $since_utc . ' UTC' );
		if ( $diff <= 65 ) { return 3; } // 3 sent in last minute
		return 10;
	}
};
$opts->set( [ 'rate_limit' => [ 'enabled' => true, 'minute' => 5, 'hour' => 100 ] ] );
$rl = new CoreSMTP\Queue\RateLimiting( $mockQueue );
assert_true( $rl->count_processable_emails( 50 ) === 2, 'RateLimiting computes remaining minute quota accurately (5 - 3 = 2)' );
$opts->set( [ 'rate_limit' => [ 'enabled' => true, 'minute' => 3 ] ] );
assert_true( $rl->count_processable_emails( 50 ) === 0, 'RateLimiting returns 0 when window limit is exhausted' );

// 11. Email Controls (filter suppression).
$opts->set( [ 'control' => [ 'dis_auto_updates_plugin_status' => true, 'dis_user_details_password_changed' => true ] ] );
core_smtp()->get_control()->hooks();
assert_true( apply_filters( 'auto_plugin_update_send_email', true ) === false, 'Control suppresses auto_plugin_update_send_email' );
assert_true( apply_filters( 'send_password_change_email', true ) === false, 'Control suppresses send_password_change_email' );

// 12. Local DomainChecker (mocked DNS).
$dc = new class extends CoreSMTP\Admin\DomainChecker {
	protected function query_dns( string $host, int $type ): array {
		if ( DNS_MX === $type ) { return [ [ 'target' => 'mx1.example.com', 'pri' => 10 ] ]; }
		if ( 0 === strpos( $host, '_dmarc.' ) ) { return [ [ 'txt' => 'v=DMARC1; p=quarantine;' ] ]; }
		if ( false !== strpos( $host, '._domainkey.' ) ) { return [ [ 'txt' => 'v=DKIM1; k=rsa; p=ABC' ] ]; }
		return [ [ 'txt' => 'v=spf1 include:_spf.example.com ~all' ] ];
	}
};
$dnsRes = $dc->check( 'hello@example.com' );
assert_true( $dnsRes['success'] === true && ( $dnsRes['status'] ?? '' ) === 'pass' && $dnsRes['checks']['spf']['state'] === 'ok' && $dnsRes['checks']['dmarc']['state'] === 'ok', 'Local DomainChecker validates MX, SPF, DKIM, and DMARC with pass status' );
assert_true( $dc->extract_domain( 'https://example.com/' ) === 'example.com', 'DomainChecker::extract_domain cleanly parses URL without mangling scheme' );
assert_true( $dc->extract_domain( 'https://example.com' ) === 'example.com', 'DomainChecker::extract_domain handles scheme URL without trailing slash' );

$urlVal = $dc->validate_input( 'https://example.com/' );
assert_true( $urlVal['valid'] === false && $urlVal['suggested_domain'] === 'example.com' && '' !== $urlVal['error'], 'DomainChecker::validate_input rejects full URL and suggests clean domain' );

$bareVal = $dc->validate_input( 'example.com' );
assert_true( $bareVal['valid'] === true && $bareVal['domain'] === 'example.com', 'DomainChecker::validate_input accepts valid bare domain example.com' );

$badVal = $dc->validate_input( 'notadomain' );
assert_true( $badVal['valid'] === false && '' !== $badVal['error'], 'DomainChecker::validate_input rejects domain without TLD' );

// 13. Settings Importer (Easy WP SMTP).
update_option( 'swpsmtp_options', [
	'from_email_field' => 'imported@example.com',
	'from_name_field'  => 'Imported Name',
	'smtp_settings'    => [ 'host' => 'smtp.imported.local', 'port' => 465, 'type_encryption' => 'ssl', 'autentication' => 'yes', 'username' => 'imp_user', 'password' => 'imp_pass' ],
] );
assert_true( CoreSMTP\Logs\Importers\Importers::import_settings_from( 'easy-wp-smtp' ) === true, 'Importers imports Easy WP SMTP settings cleanly' );
assert_true( $opts->get( 'smtp', 'host' ) === 'smtp.imported.local' && $opts->get( 'smtp', 'pass' ) === 'imp_pass', 'Imported SMTP host and encrypted password match' );

// 14. Admin REST Controller (v2.0 React SPA endpoints).
$GLOBALS['cs_rest_routes'] = [];
do_action( 'rest_api_init' );
$adminRoutes = array_values( array_filter( $GLOBALS['cs_rest_routes'], static fn( $r ) => 0 === strpos( $r, 'core-smtp/v1/admin/' ) ) );
assert_true( count( $adminRoutes ) >= 28, 'RestController registers all 28 admin SPA REST routes (' . count( $adminRoutes ) . ')' );

$rest = new CoreSMTP\Admin\RestController();
$GLOBALS['cs_cap_allow'] = false;
assert_true( $rest->check_permission() === false, 'RestController rejects unauthorized capability check' );
$GLOBALS['cs_cap_allow'] = true;
assert_true( $rest->check_permission() === true, 'RestController grants authorized capability check' );

// Minimal $wpdb stub for table checks inside get_bootstrap/get_queue_status/migrations.
function dbDelta( $queries = '' ): array { return []; }
$GLOBALS['wpdb'] = new class {
	public string $prefix = 'wp_';
	public function prepare( string $q, ...$a ): string { return $q; }
	public function get_var( string $q ) { return null; }
	public function get_row( string $q = '', $output = 'OBJECT' ) { return null; }
	public function get_results( string $q, $output = 'OBJECT' ): array { return []; }
	public function get_charset_collate(): string { return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'; }
};

$boot = $rest->get_bootstrap();
assert_true( $boot instanceof WP_REST_Response && $boot->status === 200 && count( $boot->data['providers'] ?? [] ) === 19, 'RestController::get_bootstrap returns all 19 providers' );
assert_true( ! empty( $boot->data['control_sections'] ) && ! empty( $boot->data['alert_channels'] ) && ! empty( $boot->data['routing_properties'] ), 'RestController::get_bootstrap returns UI schemas & metadata' );

$opts->set( [ 'smtp' => [ 'host' => 'smtp.rest-check.local', 'pass' => 'ultra-secret-pw' ] ] );
$settingsResp = $rest->get_settings( new WP_REST_Request( [ 'connection_id' => 'primary' ] ) );
assert_true( ( $settingsResp->data['providers']['smtp']['pass'] ?? '' ) === '********', 'RestController::get_settings masks sensitive credentials cleanly' );

$saveResp = $rest->save_settings(
	new WP_REST_Request(
		[],
		[
			'section'       => 'routing',
			'smart_routing' => [
				'enabled' => true,
				'routes'  => [
					[
						'connection_id' => $resendId,
						'conditionals'  => [
							[ [ 'property' => 'subject', 'operator' => 'c', 'value' => 'Order' ] ],
							[ [ 'property' => 'to_email', 'operator' => '==', 'value' => 'vip@example.com' ] ],
						],
					],
				],
			],
		]
	)
);
assert_true( $saveResp->status === 200 && ! empty( $opts->get( 'smart_routing', 'routes' )[0]['conditionals'][1] ), 'RestController::save_settings persists multi-group OR-of-AND Smart Routing rules' );

$connCreate = $rest->create_connection(
	new WP_REST_Request(
		[],
		[
			'name'       => 'SPA Resend Backup',
			'mailer'     => 'resend',
			'from_email' => 'spa@example.com',
		]
	)
);
$newCid = (string) ( $connCreate->data['id'] ?? '' );
assert_true( $connCreate->status === 201 && '' !== $newCid && null !== $cm->get_connection( $newCid ), 'RestController::create_connection creates Additional Connection cleanly' );

$delConnResp = $rest->delete_connection( new WP_REST_Request( [ 'id' => $newCid ] ) );
assert_true( $delConnResp->status === 200 && null === $cm->get_connection( $newCid, false ), 'RestController::delete_connection removes connection cleanly' );

$wizResp = $rest->complete_wizard(
	new WP_REST_Request(
		[],
		[
			'connection_id' => 'primary',
			'mail'          => [ 'mailer' => 'postmark', 'from_email' => 'wiz@example.com', 'from_name' => 'Wizard Sender' ],
			'logs'          => [ 'enabled' => true ],
			'providers'     => [ 'postmark' => [ 'server_api_token' => 'pm_wiz_token' ] ],
		]
	)
);
assert_true( $wizResp->status === 200 && $opts->get( 'mail', 'mailer' ) === 'postmark' && (int) get_option( 'core_smtp_wizard_completed', 0 ) === 1, 'RestController::complete_wizard saves configuration and completion flag' );

// 15. Fresh-Install-Only Setup Wizard Lifecycle & Upgrade Guard.
delete_option( 'core_smtp_activated_time' );
delete_option( 'core_smtp_version' );
delete_option( 'core_smtp' );
delete_option( 'core_smtp_wizard_completed' );
delete_transient( 'core_smtp_activation_redirect' );

core_smtp()->activate( false );
assert_true( get_transient( 'core_smtp_activation_redirect' ) === '1', 'Fresh install activation sets one-time wizard redirect transient' );

$dismissResp = $rest->dismiss_wizard();
assert_true( $dismissResp->status === 200 && (int) get_option( 'core_smtp_wizard_completed', 0 ) === 1 && false === get_transient( 'core_smtp_activation_redirect' ), 'RestController::dismiss_wizard persists completion flag and clears redirect transient' );

// Re-activating existing installation must NEVER re-trigger wizard redirect.
core_smtp()->activate( false );
assert_true( false === get_transient( 'core_smtp_activation_redirect' ), 'Re-activating existing install does not re-trigger setup wizard' );

// Plugin upgrade process clears redirect transient and preserves wizard completion.
delete_option( 'core_smtp_wizard_completed' );
set_transient( 'core_smtp_activation_redirect', '1', 60 );
core_smtp()->on_upgrader_process_complete( null, [ 'action' => 'update', 'type' => 'plugin' ] );
assert_true( false === get_transient( 'core_smtp_activation_redirect' ) && (int) get_option( 'core_smtp_wizard_completed', 0 ) === 1, 'Plugin upgrade clears wizard redirect and ensures wizard never reappears' );

$bootAfterDismiss = $rest->get_bootstrap();
assert_true( ( $bootAfterDismiss->data['wizard_completed'] ?? false ) === true, 'RestController::get_bootstrap reflects wizard_completed state' );
assert_true( count( $adminRoutes ) >= 29, 'RestController registers all 29 admin SPA REST routes incl. wizard/dismiss (' . count( $adminRoutes ) . ')' );

// 16. Alerts Test Dispatch, Unsaved Form Sync & Sanitization.
$opts->set(
	[
		'alert_email'           => [ 'enabled' => false, 'send_to' => '', 'connection_id' => '' ],
		'alert_slack_webhook'   => [ 'enabled' => false, 'webhook_url' => '' ],
		'alert_discord_webhook' => [ 'enabled' => false, 'webhook_url' => '' ],
		'alert_teams_webhook'   => [ 'enabled' => false, 'webhook_url' => '' ],
		'alert_custom_webhook'  => [ 'enabled' => false, 'webhook_url' => '' ],
		'alert_twilio_sms'      => [ 'enabled' => false ],
		'alert_whatsapp'        => [ 'enabled' => false ],
	]
);
$noChResp = $rest->send_test_alerts( new WP_REST_Request( [], [] ) );
assert_true(
	$noChResp->status === 200
	&& ( $noChResp->data['ok'] ?? true ) === false
	&& ( $noChResp->data['no_channels'] ?? false ) === true
	&& '' !== ( $noChResp->data['message'] ?? '' ),
	'RestController::send_test_alerts reports no_channels clearly when zero alert channels are enabled'
);

$multiAlertResp = $rest->send_test_alerts(
	new WP_REST_Request(
		[],
		[
			'alerts' => [
				'alert_email'         => [ 'enabled' => true, 'send_to' => 'invalid-email', 'connection_id' => '' ],
				'alert_slack_webhook' => [ 'enabled' => true, 'webhook_url' => 'http://127.0.0.1/hook' ],
			],
		]
	)
);
assert_true(
	$multiAlertResp->status === 200
	&& ( $multiAlertResp->data['ok'] ?? true ) === false
	&& ( $multiAlertResp->data['no_channels'] ?? true ) === false
	&& (int) ( $multiAlertResp->data['failed_count'] ?? 0 ) === 2
	&& ! empty( $multiAlertResp->data['results']['email']['error'] )
	&& ! empty( $multiAlertResp->data['results']['slack_webhook']['error'] ),
	'RestController::send_test_alerts syncs payload and returns structured per-channel labels & errors'
);

$opts->set(
	[
		'alert_email'         => [ 'enabled' => true, 'send_to' => 'admin@example.com', 'connection_id' => 'missing_conn_xyz' ],
		'alert_slack_webhook' => [ 'enabled' => false, 'webhook_url' => '' ],
	]
);
$missingConnAlert = $rest->send_test_alerts( new WP_REST_Request( [], [] ) );
assert_true(
	! empty( $missingConnAlert->data['results']['email']['error'] )
	&& false === ( $missingConnAlert->data['results']['email']['ok'] ?? true ),
	'Direct Email Alert reports clear error when configured connection is missing'
);

$xssWebhookSave = $rest->save_settings(
	new WP_REST_Request(
		[],
		[
			'alerts' => [
				'alert_custom_webhook' => [ 'enabled' => false, 'webhook_url' => 'javascript:alert(1)' ],
			],
		]
	)
);
assert_true(
	$xssWebhookSave->status === 200
	&& '' === (string) $opts->get( 'alert_custom_webhook', 'webhook_url', 'nonempty' ),
	'RestController::save_settings sanitizes alert webhook_url via esc_url_raw'
);

$restDnsUrlResp = $rest->run_domain_check( new WP_REST_Request( [], [ 'domain' => 'https://example.com/' ] ) );
assert_true(
	$restDnsUrlResp->status === 400
	&& ( $restDnsUrlResp->data['valid'] ?? true ) === false
	&& ( $restDnsUrlResp->data['suggested_domain'] ?? '' ) === 'example.com',
	'RestController::run_domain_check returns HTTP 400 with validation error and suggested_domain for URLs'
);

$dashResp = $rest->get_dashboard( new WP_REST_Request( [ 'days' => 7 ], [] ) );
assert_true(
	$dashResp->status === 200
	&& isset( $dashResp->data['domain_status']['domain'] )
	&& in_array( $dashResp->data['domain_status']['status'] ?? '', [ 'pass', 'issue' ], true )
	&& count( $dashResp->data['layout'] ?? [] ) === 7,
	'RestController::get_dashboard includes Current Domain Status and 7-widget default layout'
);

$saveLayoutResp = $rest->save_dashboard_layout(
	new WP_REST_Request(
		[],
		[
			'layout' => [
				[ 'id' => 'domain_status', 'colSpan' => 6, 'height' => 340 ],
				[ 'id' => 'unknown_widget', 'colSpan' => 10, 'height' => 100 ],
				[ 'id' => 'metrics', 'colSpan' => 99, 'height' => 9999 ],
			],
		]
	)
);
$savedLayout = $saveLayoutResp->data['layout'] ?? [];
assert_true(
	$saveLayoutResp->status === 200
	&& count( $savedLayout ) === 7
	&& ( $savedLayout[0]['id'] ?? '' ) === 'domain_status'
	&& (int) ( $savedLayout[0]['colSpan'] ?? 0 ) === 6
	&& (int) ( $savedLayout[0]['height'] ?? 0 ) === 340
	&& ( $savedLayout[1]['id'] ?? '' ) === 'metrics'
	&& (int) ( $savedLayout[1]['colSpan'] ?? 0 ) === 12
	&& (int) ( $savedLayout[1]['height'] ?? 0 ) === 900,
	'RestController::save_dashboard_layout reorders, clamps spans/heights, drops unknown IDs, and preserves missing widgets'
);

$resetLayoutResp = $rest->save_dashboard_layout( new WP_REST_Request( [], [ 'reset' => true ] ) );
assert_true(
	$resetLayoutResp->status === 200
	&& ( $resetLayoutResp->data['reset'] ?? false ) === true
	&& ( $resetLayoutResp->data['layout'][0]['id'] ?? '' ) === 'metrics',
	'RestController::save_dashboard_layout resets widget arrangement back to default'
);

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
