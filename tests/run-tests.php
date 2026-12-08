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
define( 'CORE_SMTP_VERSION', '5.2.0' );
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

// Load real WordPress PHPMailer from WP_ROOT env var, host WP installation, or CI fallback path.
$wpRootCandidates = array_filter(
	[
		getenv( 'WP_ROOT' ) ?: '',
		dirname( __DIR__, 4 ),
		sys_get_temp_dir() . '/core-smtp-wp',
	]
);
$phpMailerDir = '';
foreach ( $wpRootCandidates as $candidate ) {
	$candidateDir = rtrim( $candidate, '/\\' ) . '/wp-includes/PHPMailer';
	if ( is_file( $candidateDir . '/PHPMailer.php' ) ) {
		$phpMailerDir = $candidateDir;
		break;
	}
}
if ( '' === $phpMailerDir ) {
	fwrite( STDERR, "Unable to locate WordPress PHPMailer. Set WP_ROOT to a directory containing wp-includes/PHPMailer/.\n" );
	exit( 1 );
}
require_once $phpMailerDir . '/PHPMailer.php';
require_once $phpMailerDir . '/SMTP.php';
require_once $phpMailerDir . '/Exception.php';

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
	public $data;
	public function __construct( string $code = '', string $message = '', $data = '' ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}
	public function get_error_message(): string { return $this->message; }
	public function get_error_data( string $code = '' ) { return $this->data; }
}
function is_wp_error( $thing ): bool { return $thing instanceof WP_Error; }
class WP_REST_Server { const READABLE = 'GET'; const CREATABLE = 'POST'; }
class WP_REST_Request {
	private array $params;
	private array $json;
	private array $headers;
	public function __construct( array $params = [], array $json = [], array $headers = [] ) {
		$this->params  = $params;
		$this->json    = $json;
		$this->headers = array_change_key_case( $headers, CASE_LOWER );
	}
	public function get_param( string $k ) { return $this->params[ $k ] ?? null; }
	public function get_json_params(): array { return $this->json; }
	public function get_body_params(): array { return []; }
	public function get_header( string $k ): ?string { return $this->headers[ strtolower( $k ) ] ?? null; }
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
function esc_html_e( string $text, string $domain = 'default' ): void { echo esc_html( $text ); }
function esc_attr( string $text ): string { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr__( string $text, string $domain = 'default' ): string { return esc_attr( $text ); }
function language_attributes(): void { echo 'lang="en-US"'; }
function bloginfo( string $show = '' ): void { echo 'charset' === $show ? 'UTF-8' : 'Test Site'; }
function wp_kses_post( string $data ): string { return strip_tags( $data, '<p><a><b><strong><i><em><ul><ol><li><table><tr><td><th><pre><code><style><div><span><img><h1><h2><h3><br>' ); }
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
function wp_clear_scheduled_hook( string $hook, array $args = [] ): void {}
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
	'zeptomail'    => [ [ 'api_key' => 'zm_1', 'region' => 'eu' ], 'api.zeptomail.eu', 201, '{"data":[{"message_id":"zm_id"}]}', 'zm_id' ],
	'mailtrap'     => [ [ 'api_key' => 'mt_1', 'sandbox_inbox_id' => '999' ], 'sandbox.api.mailtrap.io/api/send/999', 200, '{"success":true,"message_ids":["mt_id"]}', 'mt_id' ],
	'scaleway'     => [ [ 'secret_key' => 'scw_1', 'project_id' => 'proj_1', 'region' => 'nl-ams' ], 'api.scaleway.com/transactional-email/v1alpha1/regions/nl-ams/emails', 200, '{"emails":[{"id":"scw_id"}]}', 'scw_id' ],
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
	if ( 'mailgun' === $slug ) {
		$mgCt   = $GLOBALS['cs_http_calls'][0]['args']['headers']['Content-Type'] ?? '';
		$mgBody = (string) ( $GLOBALS['cs_http_calls'][0]['args']['body'] ?? '' );
		assert_true(
			0 === strpos( $mgCt, 'multipart/form-data; boundary=' ) && false !== strpos( $mgBody, 'filename="hello.txt"' ),
			'Mailgun sends multipart/form-data Content-Type header alongside multipart attachment body'
		);
	}
	if ( 'mailjet' === $slug ) {
		$pm->addCustomHeader( 'X-Mailer-Type', 'CoreSMTP/Admin/Test' );
		$pm->addCustomHeader( 'Return-Path', 'bounce@example.com' );
		$GLOBALS['cs_http_calls'] = [];
		$mjMailer                 = $conn->get_mailer( $pm );
		$mjOk                     = $mjMailer && $mjMailer->send();
		$mjPayload                = json_decode( (string) ( $GLOBALS['cs_http_calls'][0]['args']['body'] ?? '{}' ), true );
		$mjHeaders                = $mjPayload['Messages'][0]['Headers'] ?? [];
		assert_true(
			$mjOk && ! isset( $mjHeaders['X-Mailer'] ) && ! isset( $mjHeaders['Return-Path'] ) && ( $mjHeaders['X-Mailer-Type'] ?? '' ) === 'CoreSMTP/Admin/Test',
			'Mailjet strips disallowed headers like X-Mailer while preserving allowed custom headers'
		);
	}
}

// 5b. SparkPost (Bird Email) Open Platform API key (bk_*/bm_*) dual-mode routing, payload & preflight.
$birdConnId = $cm->create_additional_connection(
	'Test SparkPost Bird',
	[
		'mail'      => [ 'mailer' => 'sparkpost' ],
		'sparkpost' => [ 'api_key' => 'bk_eu1_testkey123', 'region' => 'US' ],
	]
);
$birdConn = $cm->get_connection( $birdConnId );
$birdPm   = new CoreSMTP\MailCatcher( true );
$birdPm->setFrom( 'from@example.com', 'From Name' );
$birdPm->addAddress( 'to@example.com', 'To Name' );
$birdPm->addCC( 'cc@example.com', 'CC Name' );
$birdPm->addBCC( 'bcc@example.com' );
$birdPm->addReplyTo( 'reply@example.com', 'Reply Name' );
$birdPm->Subject     = 'Bird Test';
$birdPm->Body        = '<p>Hello Bird</p>';
$birdPm->AltBody     = 'Hello Bird';
$birdPm->ContentType = 'text/html';
$birdPm->addStringAttachment( 'hello-bird', 'bird.txt', 'base64', 'text/plain' );

$GLOBALS['cs_http_calls'] = [];
$GLOBALS['cs_http_mock']  = static fn() => [
	'response' => [ 'code' => 202 ],
	'headers'  => [],
	'body'     => '{"id":"em_bird_123"}',
];
$birdMailer  = $birdConn->get_mailer( $birdPm );
$birdOk      = $birdMailer && $birdMailer->send();
$birdUrl     = $GLOBALS['cs_http_calls'][0]['url'] ?? '';
$birdAuth    = $GLOBALS['cs_http_calls'][0]['args']['headers']['Authorization'] ?? '';
$birdPayload = json_decode( (string) ( $GLOBALS['cs_http_calls'][0]['args']['body'] ?? '{}' ), true );
assert_true(
	$birdOk
		&& 'https://eu1.platform.bird.com/v1/email/messages' === $birdUrl
		&& 'Bearer bk_eu1_testkey123' === $birdAuth
		&& 'em_bird_123' === $birdMailer->get_message_id()
		&& ! isset( $birdPayload['content'] )
		&& ! isset( $birdPayload['recipients'] )
		&& ( $birdPayload['from']['email'] ?? '' ) === 'from@example.com'
		&& ( $birdPayload['to'][0]['email'] ?? '' ) === 'to@example.com'
		&& ( $birdPayload['cc'][0]['email'] ?? '' ) === 'cc@example.com'
		&& ( $birdPayload['bcc'][0]['email'] ?? '' ) === 'bcc@example.com'
		&& ( $birdPayload['reply_to'][0]['email'] ?? '' ) === 'reply@example.com'
		&& ( $birdPayload['html'] ?? '' ) === '<p>Hello Bird</p>'
		&& ( $birdPayload['text'] ?? '' ) === 'Hello Bird'
		&& ( $birdPayload['attachments'][0]['filename'] ?? '' ) === 'bird.txt',
	'SparkPost (Bird Email) detects bk_* key, routes to Bird Email API with Bearer auth, and formats top-level payload'
);

$GLOBALS['cs_http_calls'] = [];
$GLOBALS['cs_http_mock']  = static fn() => [
	'response' => [ 'code' => 200 ],
	'headers'  => [],
	'body'     => '{"data":[]}',
];
$birdPreflight = ( new CoreSMTP\Providers\Preflight() )->check( $birdConn );
assert_true(
	! empty( $birdPreflight['ok'] )
		&& 'https://eu1.platform.bird.com/v1/email/messages' === ( $GLOBALS['cs_http_calls'][0]['url'] ?? '' )
		&& 'Bearer bk_eu1_testkey123' === ( $GLOBALS['cs_http_calls'][0]['args']['headers']['Authorization'] ?? '' ),
	'SparkPost (Bird Email) preflight probes Bird Email API with Bearer authorization'
);

$GLOBALS['cs_http_calls'] = [];
$GLOBALS['cs_http_mock']  = static fn() => [
	'response' => [ 'code' => 401 ],
	'headers'  => [],
	'body'     => '{"error":{"message":"InvalidAPIKey"}}',
];
$birdErrMailer = $birdConn->get_mailer( $birdPm );
$birdErrOk     = $birdErrMailer && $birdErrMailer->send();
assert_true(
	! $birdErrOk && 'InvalidAPIKey' === $birdErrMailer->get_last_error(),
	'SparkPost (Bird Email) parses error.message on Bird HTTP error response'
);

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
$zUrl  = $zAuth ? $zAuth->get_auth_url() : '';
parse_str( (string) parse_url( $zUrl, PHP_URL_QUERY ), $zQuery );
assert_true(
	$zAuth && false !== strpos( $zUrl, 'accounts.zohocloud.ca' ) && false !== strpos( (string) ( $zQuery['redirect_uri'] ?? '' ), 'tab=auth' ),
	'Zoho maps Canada region to zohocloud.ca and percent-encodes redirect_uri with tab=auth intact'
);

$areaAdmin = new CoreSMTP\Admin\Area();
$oauthErr  = $areaAdmin->process_oauth_callback( [ 'tab' => 'auth', 'error' => 'access_denied' ] );
assert_true(
	true === $oauthErr['handled'] && false === $oauthErr['ok'] && false !== strpos( $oauthErr['message'], 'access_denied' ),
	'Area::process_oauth_callback surfaces OAuth error rejections clearly'
);

$GLOBALS['cs_http_calls'] = [];
$GLOBALS['cs_http_mock']  = static function ( string $url ) {
	if ( false !== strpos( $url, '/oauth/v2/token' ) ) {
		return [ 'response' => [ 'code' => 200 ], 'body' => '{"access_token":"z_tok_123","refresh_token":"z_ref_123","expires_in":3600}' ];
	}
	return [ 'response' => [ 'code' => 200 ], 'body' => '{"data":[{"accountId":"acc_789","primaryEmailAddress":"mailer@example.in","displayName":"Zoho Tester"}]}' ];
};
$zState    = $zAuth->create_oauth_state();
$oauthDone = $areaAdmin->process_oauth_callback( [ 'tab' => 'auth', 'code' => 'z_code_1', 'state' => $zState ] );
assert_true(
	true === $oauthDone['handled'] && true === $oauthDone['ok'] && $zAuth->is_connected(),
	'Area::process_oauth_callback exchanges Zoho authorization code and saves account details'
);

// 7. DeliveryVerification & Webhooks (incl. Mailgun HMAC).
$dv = new CoreSMTP\Logs\DeliveryVerification\DeliveryVerification();
assert_true( $dv->interpret_status_payload( 'sendlayer', [ 'Events' => [ [ 'Event' => 'delivered' ] ] ] )['status'] === CoreSMTP\Logs\Email::STATUS_DELIVERED, 'DeliveryVerification maps SendLayer delivered' );
assert_true( $dv->interpret_status_payload( 'postmark', [ 'MessageEvents' => [ [ 'Type' => 'Bounced', 'Details' => [ 'Summary' => 'Hard' ] ] ] ] )['status'] === CoreSMTP\Logs\Email::STATUS_UNSENT, 'DeliveryVerification maps Postmark bounce' );
assert_true( $dv->interpret_status_payload( 'sparkpost', [ 'status' => 'delivered', 'delivered_count' => 1 ] )['status'] === CoreSMTP\Logs\Email::STATUS_DELIVERED, 'DeliveryVerification maps Bird delivered status' );
assert_true( $dv->interpret_status_payload( 'sendgrid', [ 'status' => 'delivered' ] )['status'] === CoreSMTP\Logs\Email::STATUS_DELIVERED, 'DeliveryVerification maps SendGrid delivered status' );
assert_true( $dv->interpret_status_payload( 'scaleway', [ 'status' => 'sent' ] )['status'] === CoreSMTP\Logs\Email::STATUS_DELIVERED, 'DeliveryVerification maps Scaleway sent/delivered status' );
assert_true( $dv->interpret_status_payload( 'scaleway', [ 'status' => 'failed', 'status_details' => 'Hard bounce' ] )['status'] === CoreSMTP\Logs\Email::STATUS_UNSENT, 'DeliveryVerification maps Scaleway failed status' );

$origDvWpdb = $GLOBALS['wpdb'];
$GLOBALS['wpdb'] = new class {
	public string $prefix = 'wp_';
	public int $insert_id = 0;
	public array $rows = [];
	public array $events = [];
	public function prepare( string $q, ...$a ): string {
		foreach ( $a as $v ) {
			$rep = is_numeric( $v ) ? (string) $v : "'" . addslashes( (string) $v ) . "'";
			$q   = preg_replace( '/%[dfs]/', $rep, $q, 1 );
		}
		return $q;
	}
	public function get_var( string $q ) { return 0; }
	public function get_row( string $q = '', $output = 'OBJECT' ) {
		if ( preg_match( '/WHERE\s+id\s*=\s*(\d+)/i', $q, $m ) && isset( $this->rows[ (int) $m[1] ] ) ) {
			return $this->rows[ (int) $m[1] ];
		}
		if ( preg_match( "/WHERE\s+message_id\s*=\s*'([^']+)'/i", $q, $m ) ) {
			foreach ( $this->rows as $r ) {
				if ( ( $r['message_id'] ?? '' ) === $m[1] ) {
					return $r;
				}
			}
		}
		return null;
	}
	public function get_results( string $q, $output = 'OBJECT' ): array {
		if ( false !== strpos( $q, 'tracking_events' ) && preg_match( '/email_log_id\s*=\s*(\d+)/i', $q, $m ) ) {
			$logId  = (int) $m[1];
			$counts = [];
			foreach ( $this->events as $ev ) {
				if ( (int) $ev['email_log_id'] === $logId ) {
					$et            = $ev['event_type'];
					$counts[ $et ] = ( $counts[ $et ] ?? 0 ) + 1;
				}
			}
			$out = [];
			foreach ( $counts as $et => $cnt ) {
				$out[] = [ 'event_type' => $et, 'cnt' => $cnt ];
			}
			return $out;
		}
		return [];
	}
	public function insert( string $table, array $data, $format = null ) {
		$this->insert_id++;
		$data['id'] = $this->insert_id;
		if ( false !== strpos( $table, 'tracking_events' ) ) {
			$this->events[] = $data;
		} else {
			$this->rows[ $this->insert_id ] = $data;
		}
		return 1;
	}
	public function update( string $table, array $data, array $where, $format = null, $where_format = null ) {
		$id = (int) ( $where['id'] ?? 0 );
		if ( $id > 0 && isset( $this->rows[ $id ] ) ) {
			$this->rows[ $id ] = array_merge( $this->rows[ $id ], $data );
		}
		return 1;
	}
	public function query( string $q ) { return 0; }
	public function get_charset_collate(): string { return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'; }
};

$dvBirdEmail                = new CoreSMTP\Logs\Email();
$dvBirdEmail->subject       = 'Auto Verify Bird';
$dvBirdEmail->mailer        = 'sparkpost';
$dvBirdEmail->connection_id = $birdConnId;
$dvBirdEmail->message_id    = 'em_auto_verify_1';
$dvBirdEmail->status        = CoreSMTP\Logs\Email::STATUS_WAITING;
$dvBirdEmail->date_sent     = gmdate( 'Y-m-d H:i:s', time() - 30 );
$dvBirdEmail->save();

$dvZohoEmail                = new CoreSMTP\Logs\Email();
$dvZohoEmail->subject       = 'Settle Zoho';
$dvZohoEmail->mailer        = 'zoho';
$dvZohoEmail->message_id    = 'zoho_auto_1';
$dvZohoEmail->status        = CoreSMTP\Logs\Email::STATUS_WAITING;
$dvZohoEmail->date_sent     = gmdate( 'Y-m-d H:i:s', time() - 30 );
$dvZohoEmail->save();

$GLOBALS['cs_http_calls'] = [];
$GLOBALS['cs_http_mock']  = static fn() => [
	'response' => [ 'code' => 200 ],
	'headers'  => [],
	'body'     => '{"status":"delivered","delivered_count":1}',
];
$dvChanged = $dv->verify_pending_for_emails( [ $dvBirdEmail, $dvZohoEmail ] );
assert_true(
	$dvChanged
		&& CoreSMTP\Logs\Email::STATUS_DELIVERED === $dvBirdEmail->status
		&& CoreSMTP\Logs\Email::STATUS_SENT === $dvZohoEmail->status
		&& 'https://eu1.platform.bird.com/v1/email/messages/em_auto_verify_1' === ( $GLOBALS['cs_http_calls'][0]['url'] ?? '' ),
	'DeliveryVerification::verify_pending_for_emails auto-promotes Bird to Delivered and settles non-polled mailers to Sent'
);

$sgConnId = $cm->create_additional_connection( 'SendGrid 403 Test', [ 'mail' => [ 'mailer' => 'sendgrid' ], 'sendgrid' => [ 'api_key' => 'sg_test' ] ] );
$dvSgEmail                = new CoreSMTP\Logs\Email();
$dvSgEmail->subject       = 'SendGrid Fallback';
$dvSgEmail->mailer        = 'sendgrid';
$dvSgEmail->connection_id = $sgConnId;
$dvSgEmail->message_id    = 'sg_msg_403';
$dvSgEmail->status        = CoreSMTP\Logs\Email::STATUS_WAITING;
$dvSgEmail->date_sent     = gmdate( 'Y-m-d H:i:s', time() - 30 );
$dvSgEmail->save();
$GLOBALS['cs_http_mock'] = static fn() => [ 'response' => [ 'code' => 403 ], 'headers' => [], 'body' => '{"errors":[{"message":"authorization required"}]}' ];
$dv->verify_pending_for_emails( [ $dvSgEmail ] );
assert_true(
	CoreSMTP\Logs\Email::STATUS_SENT === $dvSgEmail->status,
	'DeliveryVerification settles SendGrid 403 (no Activity API add-on) cleanly to Sent without error'
);

// Provider open/click engagement sync on recent Delivered email (idempotent across repeated polls).
$GLOBALS['cs_http_mock'] = static fn() => [
	'response' => [ 'code' => 200 ],
	'headers'  => [],
	'body'     => '{"status":"delivered","delivered_count":1,"open_count":2,"click_count":1}',
];
$dv->verify_pending_for_emails( [ $dvBirdEmail ], 3, true );
$dv->verify_pending_for_emails( [ $dvBirdEmail ], 3, true );
$birdCounts = CoreSMTP\Logs\Tracking\Tracking::get_counts_for_email( $dvBirdEmail->id );
assert_true(
	2 === $birdCounts['opens'] && 1 === $birdCounts['clicks'],
	'DeliveryVerification syncs provider open/click telemetry into Email Log tracking idempotently'
);

$mjRes = $dv->interpret_status_payload( 'mailjet', [ 'Data' => [ [ 'Status' => 'clicked' ] ] ] );
$rsRes = $dv->interpret_status_payload( 'resend', [ 'last_event' => 'opened' ] );
assert_true(
	CoreSMTP\Logs\Email::STATUS_DELIVERED === $mjRes['status']
		&& 1 === $mjRes['clicks']
		&& CoreSMTP\Logs\Email::STATUS_DELIVERED === $rsRes['status']
		&& 1 === $rsRes['opens'],
	'DeliveryVerification interprets provider opened/clicked statuses across Mailjet and Resend'
);

$wh = new CoreSMTP\Logs\Webhooks\Webhooks();
$sgEvents = $wh->extract_events( 'sendgrid', [ [ 'event' => 'delivered', 'sg_message_id' => 'Gzcg7mYhSd2LN1DFWG8U4g.filterdrecv-123' ], [ 'event' => 'open', 'sg_message_id' => 'Gzcg7mYhSd2LN1DFWG8U4g.filterdrecv-123' ], [ 'event' => 'click', 'sg_message_id' => 'Gzcg7mYhSd2LN1DFWG8U4g.filterdrecv-123' ] ] );
$birdWhEvents = $wh->extract_events( 'sparkpost', [ 'event' => 'outboundEmail.delivered', 'payload' => [ 'id' => 'em_wh_1', 'status' => 'delivered' ] ] );
assert_true(
	( $sgEvents[0]['message_id'] ?? '' ) === 'Gzcg7mYhSd2LN1DFWG8U4g'
		&& ( $sgEvents[0]['status'] ?? 0 ) === CoreSMTP\Logs\Email::STATUS_DELIVERED
		&& ( $sgEvents[1]['tracking_event'] ?? '' ) === CoreSMTP\Logs\Tracking\Tracking::EVENT_OPEN
		&& ( $sgEvents[2]['tracking_event'] ?? '' ) === CoreSMTP\Logs\Tracking\Tracking::EVENT_CLICK
		&& ( $birdWhEvents[0]['message_id'] ?? '' ) === 'em_wh_1'
		&& ( $birdWhEvents[0]['status'] ?? 0 ) === CoreSMTP\Logs\Email::STATUS_DELIVERED,
	'Webhooks parses SendGrid Event Webhook (delivered/open/click) and Bird events cleanly'
);

// End-to-end Webhook open/click persistence via handle_request().
$whToken = CoreSMTP\Logs\Webhooks\Webhooks::get_webhook_token( 'resend' );
$rsWhEmail                = new CoreSMTP\Logs\Email();
$rsWhEmail->subject       = 'Resend Webhook Open/Click';
$rsWhEmail->mailer        = 'resend';
$rsWhEmail->message_id    = 're_wh_open_1';
$rsWhEmail->status        = CoreSMTP\Logs\Email::STATUS_SENT;
$rsWhEmail->date_sent     = gmdate( 'Y-m-d H:i:s' );
$rsWhEmail->save();
$wh->handle_request( new WP_REST_Request( [ 'mailer' => 'resend', 'token' => $whToken ], [ 'type' => 'email.opened', 'data' => [ 'email_id' => 're_wh_open_1' ] ] ) );
$wh->handle_request( new WP_REST_Request( [ 'mailer' => 'resend', 'token' => $whToken ], [ 'type' => 'email.clicked', 'data' => [ 'email_id' => 're_wh_open_1' ] ] ) );
$rsWhFresh  = CoreSMTP\Logs\Logs::get_email( $rsWhEmail->id );
$rsWhCounts = CoreSMTP\Logs\Tracking\Tracking::get_counts_for_email( $rsWhEmail->id );
assert_true(
	$rsWhFresh && CoreSMTP\Logs\Email::STATUS_DELIVERED === $rsWhFresh->status && 1 === $rsWhCounts['opens'] && 1 === $rsWhCounts['clicks'],
	'Webhooks::handle_request records provider open & click events and promotes Sent email to Delivered'
);
$GLOBALS['wpdb'] = $origDvWpdb;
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
	public int $insert_id = 0;
	public function prepare( string $q, ...$a ): string { return $q; }
	public function get_var( string $q ) { return null; }
	public function get_row( string $q = '', $output = 'OBJECT' ) { return null; }
	public function get_results( string $q, $output = 'OBJECT' ): array { return []; }
	public function insert( string $table, array $data, $format = null ) { $this->insert_id++; return 1; }
	public function update( string $table, array $data, array $where, $format = null, $where_format = null ) { return 1; }
	public function query( string $q ) { return 0; }
	public function get_charset_collate(): string { return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'; }
};

$boot = $rest->get_bootstrap();
assert_true( $boot instanceof WP_REST_Response && $boot->status === 200 && count( $boot->data['providers'] ?? [] ) === 22, 'RestController::get_bootstrap returns all 22 providers' );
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

// Regression test: saving full get_settings() payload with mail.mailer = 'smtp' must not be overwritten by providers['mail'].
$fullPayload = $rest->get_settings( new WP_REST_Request( [ 'connection_id' => 'primary' ] ) )->data;
$fullPayload['mail']['mailer']     = 'smtp';
$fullPayload['mail']['from_email'] = 'smtp-check@example.com';
$fullPayload['providers']['smtp']['host'] = 'smtp.saved.local';
$smtpSaveResp = $rest->save_settings( new WP_REST_Request( [], $fullPayload ) );
assert_true(
	$smtpSaveResp->status === 200
	&& ( $smtpSaveResp->data['mail']['mailer'] ?? '' ) === 'smtp'
	&& $opts->get( 'mail', 'mailer' ) === 'smtp'
	&& $opts->get( 'mail', 'from_email' ) === 'smtp-check@example.com'
	&& $opts->get( 'smtp', 'host' ) === 'smtp.saved.local',
	'RestController::save_settings preserves mail.mailer=smtp when full settings payload (incl. providers.mail) is submitted'
);

$opts->set( [ 'mail' => [ 'mailer' => 'resend', 'from_email' => 'sender@example.com' ], 'resend' => [ 'api_key' => 're_test_key' ] ] );
$GLOBALS['cs_http_mock'] = static fn() => [ 'response' => [ 'code' => 200 ], 'headers' => [], 'body' => '{"id":"re_test_1"}' ];
$GLOBALS['cs_mail_calls'] = [];
$testEmailResp = $rest->send_test_email( new WP_REST_Request( [], [ 'to' => 'verify@example.com', 'connection_id' => 'primary', 'is_html' => true ] ) );
$lastMailBody  = (string) ( end( $GLOBALS['cs_mail_calls'] )['message'] ?? '' );
$lastHttpArgs  = end( $GLOBALS['cs_http_calls'] );
$lastHttpBody  = json_decode( (string) ( $lastHttpArgs['args']['body'] ?? '{}' ), true );
$GLOBALS['cs_http_mock'] = null;
assert_true(
	$testEmailResp->status === 200
	&& ( $testEmailResp->data['ok'] ?? false ) === true
	&& ! array_key_exists( 'dns_check', $testEmailResp->data )
	&& ( $testEmailResp->data['diagnostics']['actual_mailer'] ?? '' ) === 'resend'
	&& '' !== (string) ( $GLOBALS['phpmailer']->AltBody ?? '' ),
	'RestController::send_test_email remains independent, populates AltBody, and returns diagnostics without DNS auto-run'
);
assert_true(
	false !== strpos( $lastMailBody, 'Core SMTP' )
	&& false !== strpos( $lastMailBody, 'Delivery Diagnostics' )
	&& false !== strpos( $lastMailBody, 'Verify Click Tracking' )
	&& false !== strpos( $lastMailBody, 'Open Email Log' )
	&& false !== strpos( $lastMailBody, 'cid:core-smtp-logo' )
	&& false !== strpos( $lastMailBody, 'verify@example.com' )
	&& ( $lastHttpBody['attachments'][0]['content_id'] ?? '' ) === 'core-smtp-logo',
	'HTML TestEmail renders branded template, click-tracking CTA buttons, and embeds Core SMTP plugin logo CID cleanly'
);

$GLOBALS['cs_http_mock'] = static fn() => [ 'response' => [ 'code' => 200 ], 'headers' => [], 'body' => '{"id":"re_test_2"}' ];
$plainTestResp = $rest->send_test_email( new WP_REST_Request( [], [ 'to' => 'plain@example.com', 'connection_id' => 'primary', 'is_html' => false ] ) );
$plainBody     = (string) ( end( $GLOBALS['cs_mail_calls'] )['message'] ?? '' );
$GLOBALS['cs_http_mock'] = null;
assert_true(
	$plainTestResp->status === 200
	&& ( $plainTestResp->data['ok'] ?? false ) === true
	&& false !== strpos( $plainBody, 'Core SMTP Test Email' )
	&& false === strpos( $plainBody, '<html' ),
	'Plain-text TestEmail sends structured text diagnostics without HTML markup'
);

// 17. Email Log Statuses (all 5) & Multipart/HTML Tracking Injection + Display Pixel.
$statusCheckMap = [
	CoreSMTP\Logs\Email::STATUS_UNSENT    => 'Failed',
	CoreSMTP\Logs\Email::STATUS_SENT      => 'Sent',
	CoreSMTP\Logs\Email::STATUS_WAITING   => 'Awaiting Confirmation',
	CoreSMTP\Logs\Email::STATUS_DELIVERED => 'Delivered',
	CoreSMTP\Logs\Email::STATUS_BLOCKED   => 'Blocked',
];
$allLabelsMatch = true;
foreach ( $statusCheckMap as $stCode => $stLabel ) {
	$eObj = new CoreSMTP\Logs\Email();
	$eObj->status = $stCode;
	if ( $eObj->get_status_label() !== $stLabel ) {
		$allLabelsMatch = false;
	}
}
assert_true( $allLabelsMatch, 'Email Log supports all 5 status labels (Delivered, Sent, Awaiting Confirmation, Failed, Blocked)' );

$opts->set( [ 'logs' => [ 'enabled' => true, 'open_email_tracking' => true, 'click_link_tracking' => true ] ] );
add_filter( 'core_smtp_mailcatcher_last_log_id', static fn() => 42 );
$mcTrack = new CoreSMTP\MailCatcher( true );
$mcTrack->ContentType = 'multipart/alternative';
$mcTrack->Body = '<html><body><p>Hello <a href="https://example.com/offer">Click</a></p></body></html>';
$tracking->inject_tracking_code( $mcTrack );
assert_true(
	false !== strpos( $mcTrack->Body, '/core-smtp/v1/e/' )
	&& false === strpos( $mcTrack->Body, 'display:none' )
	&& false !== strpos( $mcTrack->Body, 'opacity:0' ),
	'Tracking::inject_tracking_code injects open pixel (without display:none) and click link for multipart/alternative HTML emails'
);

// Simulate Tracking open event on a STATUS_SENT email log row and confirm promotion to STATUS_DELIVERED (3).
$rowOverride = [
	'id'        => 99,
	'status'    => CoreSMTP\Logs\Email::STATUS_SENT,
	'mailer'    => 'smtp',
	'subject'   => 'Open Promo Test',
	'people'    => '{"to":["u@example.com"]}',
	'headers'   => '[]',
	'date_sent' => gmdate( 'Y-m-d H:i:s' ),
];
$origWpdb = $GLOBALS['wpdb'];
$GLOBALS['wpdb'] = new class( $rowOverride ) {
	private array $rowOverride;
	public string $prefix = 'wp_';
	public int $insert_id = 0;
	public array $updatedStatuses = [];
	public function __construct( array $rowOverride ) { $this->rowOverride = $rowOverride; }
	public function prepare( string $q, ...$a ): string { return $q; }
	public function get_var( string $q ) { return 0; }
	public function get_row( string $q = '', $output = 'OBJECT' ) { return $this->rowOverride; }
	public function get_results( string $q, $output = 'OBJECT' ): array { return []; }
	public function insert( string $table, array $data, $format = null ) { $this->insert_id++; return 1; }
	public function update( string $table, array $data, array $where, $format = null, $where_format = null ) {
		if ( isset( $data['status'] ) ) {
			$this->updatedStatuses[] = (int) $data['status'];
		}
		return 1;
	}
	public function query( string $q ) { return 0; }
	public function get_charset_collate(): string { return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'; }
};
$openHitUrl   = $tracking->build_tracking_url( [ 'email_log_id' => 99, 'event_type' => CoreSMTP\Logs\Tracking\Tracking::EVENT_OPEN ] );
$openHitToken = basename( (string) parse_url( $openHitUrl, PHP_URL_PATH ) );
$openHitResp  = $tracking->handle_tracking_request( new WP_REST_Request( [ 'token' => $openHitToken ] ) );
assert_true(
	$openHitResp->status === 200
	&& in_array( CoreSMTP\Logs\Email::STATUS_DELIVERED, $GLOBALS['wpdb']->updatedStatuses, true ),
	'Tracking::handle_tracking_request promotes Sent email log status to Delivered (3) on open'
);
$GLOBALS['wpdb'] = $origWpdb;

// Test external wp_mail() fallback logging (on_wp_mail_succeeded / on_wp_mail_failed) and deduplication.
$origWpdb2 = $GLOBALS['wpdb'];
$GLOBALS['wpdb'] = new class {
	public string $prefix = 'wp_';
	public int $insert_id = 0;
	public array $insertedLogs = [];
	public function prepare( string $q, ...$a ): string { return $q; }
	public function get_var( string $q ) { return 0; }
	public function get_row( string $q = '', $output = 'OBJECT' ) { return null; }
	public function get_results( string $q, $output = 'OBJECT' ): array { return []; }
	public function insert( string $table, array $data, $format = null ) {
		$this->insert_id++;
		$this->insertedLogs[] = $data;
		return 1;
	}
	public function update( string $table, array $data, array $where, $format = null, $where_format = null ) { return 1; }
	public function query( string $q ) { return 0; }
	public function get_charset_collate(): string { return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'; }
};

$logsSvc = new CoreSMTP\Logs\Logs();
$logsSvc->on_wp_mail_reset( [ 'to' => 'ext@example.com', 'subject' => 'Ext Plugin Mail', 'message' => '<p>Hello Ext</p>', 'headers' => [ 'From: Ext <ext-sender@example.com>' ], 'attachments' => [] ] );
$logsSvc->on_wp_mail_succeeded( [ 'to' => [ 'ext@example.com' ], 'subject' => 'Ext Plugin Mail', 'message' => '<p>Hello Ext</p>', 'headers' => [ 'From: Ext <ext-sender@example.com>' ], 'attachments' => [] ] );
assert_true(
	count( $GLOBALS['wpdb']->insertedLogs ) === 1
	&& ( $GLOBALS['wpdb']->insertedLogs[0]['mailer'] ?? '' ) === 'wp-mail-external'
	&& (int) ( $GLOBALS['wpdb']->insertedLogs[0]['status'] ?? -1 ) === CoreSMTP\Logs\Email::STATUS_SENT,
	'Logs::on_wp_mail_succeeded logs external wp_mail() calls when MailCatcher did not handle send'
);

// Verify no duplicate is written when MailCatcher already handled the send.
$connMock = core_smtp()->get_connections_manager()->get_primary_connection();
$mcDummy  = new CoreSMTP\MailCatcher( true );
$logsSvc->on_wp_mail_reset( [ 'to' => 'dup@example.com', 'subject' => 'Dup Check', 'message' => 'Body', 'headers' => [], 'attachments' => [] ] );
$logsSvc->on_smtp_send_after( $mcDummy, $connMock );
$logsSvc->on_wp_mail_succeeded( [ 'to' => [ 'dup@example.com' ], 'subject' => 'Dup Check', 'message' => 'Body', 'headers' => [], 'attachments' => [] ] );
assert_true(
	count( $GLOBALS['wpdb']->insertedLogs ) === 1,
	'Logs::on_wp_mail_succeeded skips duplicate log when MailCatcher already handled send'
);

// Verify wp_mail_failed fallback captures failed external sends cleanly.
$logsSvc->on_wp_mail_reset( [ 'to' => 'fail@example.com', 'subject' => 'Ext Fail Mail', 'message' => 'Fail body', 'headers' => [], 'attachments' => [] ] );
$logsSvc->on_wp_mail_failed( new WP_Error( 'wp_mail_failed', 'External SMTP refused', [ 'to' => [ 'fail@example.com' ], 'subject' => 'Ext Fail Mail', 'message' => 'Fail body' ] ) );
assert_true(
	count( $GLOBALS['wpdb']->insertedLogs ) === 2
	&& (int) ( $GLOBALS['wpdb']->insertedLogs[1]['status'] ?? -1 ) === CoreSMTP\Logs\Email::STATUS_UNSENT
	&& false !== strpos( (string) ( $GLOBALS['wpdb']->insertedLogs[1]['error_text'] ?? '' ), 'External SMTP refused' ),
	'Logs::on_wp_mail_failed captures failed external wp_mail() calls with error text'
);

// Test pre_wp_mail short-circuit fallback logging (both true and false without duplicating wp_mail_succeeded).
$logsSvc->on_wp_mail_reset( [ 'to' => 'pre@example.com', 'subject' => 'Pre Filter Sent', 'message' => 'Short-circuit body', 'headers' => [], 'attachments' => [] ] );
$preRet = $logsSvc->on_pre_wp_mail( true, [ 'to' => [ 'pre@example.com' ], 'subject' => 'Pre Filter Sent', 'message' => 'Short-circuit body', 'headers' => [], 'attachments' => [] ] );
$logsSvc->on_wp_mail_succeeded( [ 'to' => [ 'pre@example.com' ], 'subject' => 'Pre Filter Sent', 'message' => 'Short-circuit body', 'headers' => [], 'attachments' => [] ] );
assert_true(
	$preRet === true
	&& count( $GLOBALS['wpdb']->insertedLogs ) === 3
	&& ( $GLOBALS['wpdb']->insertedLogs[2]['mailer'] ?? '' ) === 'wp-mail-external'
	&& (int) ( $GLOBALS['wpdb']->insertedLogs[2]['status'] ?? -1 ) === CoreSMTP\Logs\Email::STATUS_SENT,
	'Logs::on_pre_wp_mail logs short-circuited external wp_mail() once without duplicating wp_mail_succeeded'
);

$logsSvc->on_wp_mail_reset( [ 'to' => 'prefail@example.com', 'subject' => 'Pre Filter Blocked', 'message' => 'Blocked body', 'headers' => [], 'attachments' => [] ] );
$preFailRet = $logsSvc->on_pre_wp_mail( false, [ 'to' => [ 'prefail@example.com' ], 'subject' => 'Pre Filter Blocked', 'message' => 'Blocked body', 'headers' => [], 'attachments' => [] ] );
assert_true(
	$preFailRet === false
	&& count( $GLOBALS['wpdb']->insertedLogs ) === 4
	&& (int) ( $GLOBALS['wpdb']->insertedLogs[3]['status'] ?? -1 ) === CoreSMTP\Logs\Email::STATUS_UNSENT,
	'Logs::on_pre_wp_mail logs failed/blocked short-circuited wp_mail() cleanly'
);
$GLOBALS['wpdb'] = $origWpdb2;

// Test Print View sanitization, standalone HTML output, Close button, and @media print CSS.
$dirtyHtml = '<!DOCTYPE html><html><head><style>body { background: #eee; } .btn { color: #fff; }</style></head><body>'
	. '<table class="btn"><tr><td><img src="cid:core-smtp-logo" alt="Logo" onerror="alert(1)">'
	. '<a href="javascript:alert(2)" onclick="steal()">Bad Link</a>'
	. '<a href="https://example.com/ok">Safe Link</a>'
	. '<img src="https://example.com/wp-json/core-smtp/v1/e/abc123" width="1" height="1">'
	. '<script>window.evil=1;</script></td></tr></table></body></html>';
$cleanPrintHtml = CoreSMTP\Logs\Logs::sanitize_print_html( $dirtyHtml );
assert_true(
	false === stripos( $cleanPrintHtml, '<script' )
	&& false === stripos( $cleanPrintHtml, 'onerror' )
	&& false === stripos( $cleanPrintHtml, 'onclick' )
	&& false === stripos( $cleanPrintHtml, 'javascript:alert' )
	&& false === stripos( $cleanPrintHtml, '/core-smtp/v1/e/' )
	&& false !== strpos( $cleanPrintHtml, 'core-smtp-logo.png' )
	&& false !== strpos( $cleanPrintHtml, 'https://example.com/ok' )
	&& false !== strpos( $cleanPrintHtml, '.core-smtp-print-body' ),
	'Logs::sanitize_print_html removes XSS vectors & tracking pixels while preserving email layout and logo'
);

$origWpdb3 = $GLOBALS['wpdb'];
$GLOBALS['wpdb'] = new class {
	public string $prefix = 'wp_';
	public function prepare( string $q, ...$a ): string { return $q; }
	public function get_var( string $q ) { return 0; }
	public function get_row( string $q = '', $output = 'OBJECT' ) { return null; }
	public function get_results( string $q, $output = 'OBJECT' ): array { return []; }
};
$printEmail = new CoreSMTP\Logs\Email();
$printEmail->id             = 42;
$printEmail->subject        = 'Invoice #42 Printable';
$printEmail->status         = CoreSMTP\Logs\Email::STATUS_DELIVERED;
$printEmail->mailer         = 'smtp';
$printEmail->initiator_name = 'WooCommerce';
$printEmail->people         = [ 'from' => 'shop@example.com', 'to' => [ 'buyer@example.com' ], 'cc' => [], 'bcc' => [] ];
$printEmail->headers        = [ 'X-Test: 1' ];
$printEmail->content_html   = $dirtyHtml;
$printEmail->date_sent      = '2026-12-03 05:00:00';

$logsPage  = new CoreSMTP\Admin\LogsPage();
$printDoc  = $logsPage->render_print_html( $printEmail );
assert_true(
	false !== strpos( $printDoc, '<!DOCTYPE html>' )
	&& false !== strpos( $printDoc, 'Invoice #42 Printable' )
	&& false !== strpos( $printDoc, 'core-smtp-print-close' )
	&& false !== strpos( $printDoc, 'window.close()' )
	&& false !== strpos( $printDoc, 'window.print()' )
	&& false !== strpos( $printDoc, '@media print' )
	&& false === strpos( $printDoc, '<iframe' )
	&& false === strpos( $printDoc, '#wpadminbar' )
	&& false === strpos( $printDoc, '<script>window.evil' ),
	'LogsPage::render_print_html renders standalone printable sheet with Close button, Print button, and zero iframe clipping'
);
$GLOBALS['wpdb'] = $origWpdb3;

// 21. Phase 20: Webhook token enforcement, Debug Retention preservation & nullable send_test_alerts.
$resendToken = CoreSMTP\Logs\Webhooks\Webhooks::get_webhook_token( 'resend' );
assert_true(
	false !== strpos( CoreSMTP\Logs\Webhooks\Webhooks::get_webhook_url( 'resend' ), 'token=' . $resendToken )
	&& false === $wh->validate_signature( 'resend', [ 'type' => 'email.delivered' ], new WP_REST_Request( [], [] ) )
	&& 403 === $wh->handle_request( new WP_REST_Request( [ 'mailer' => 'resend' ], [ 'type' => 'email.delivered' ] ) )->status
	&& true === $wh->validate_signature( 'resend', [ 'type' => 'email.delivered' ], new WP_REST_Request( [ 'token' => $resendToken ], [] ) )
	&& true === $wh->validate_signature( 'resend', [ 'type' => 'email.delivered' ], new WP_REST_Request( [], [], [ 'X-Core-SMTP-Webhook-Token' => $resendToken ] ) ),
	'Webhooks fail-closed on missing token (HTTP 403) and authenticate valid query/header token'
);

$rest->save_settings( new WP_REST_Request( [], [ 'debug_events' => [ 'email_debug' => false, 'retention_period' => 604800 ] ] ) );
$dbgPreserve = $rest->save_settings( new WP_REST_Request( [], [ 'debug_events' => [ 'email_debug' => true ] ] ) );
assert_true(
	200 === $dbgPreserve->status
	&& true === ( $dbgPreserve->data['debug_events']['email_debug'] ?? false )
	&& 604800 === (int) ( $dbgPreserve->data['debug_events']['retention_period'] ?? 0 ),
	'RestController::save_settings preserves custom debug_events.retention_period on partial debug toggle update'
);

$nullAlertTest = $rest->send_test_alerts( null );
assert_true(
	200 === $nullAlertTest->status && isset( $nullAlertTest->data['ok'] ),
	'RestController::send_test_alerts(null) executes cleanly with explicit nullable type'
);

$menuIcon = CoreSMTP\Admin\Area::get_menu_icon();
assert_true(
	false !== strpos( $menuIcon, 'assets/images/core-smtp-logo.svg' )
	&& file_exists( dirname( __DIR__ ) . '/assets/images/core-smtp-logo.svg' ),
	'Area::get_menu_icon returns the bundled Core SMTP SVG logo URL cleanly'
);

// 22. Phase 21-25: Suppression List, Queue Retry Backoff, Custom Resend, Multisite & Auto-Webhook.
CoreSMTP\Logs\Suppression\Suppression::flush_cache();
$origWpdb4 = $GLOBALS['wpdb'];
$GLOBALS['cs_supp_rows'] = [];
$GLOBALS['cs_queue_rows'] = [];
$GLOBALS['wpdb'] = new class {
	public string $prefix = 'wp_';
	public int $insert_id = 0;
	public function esc_like( string $t ): string { return addcslashes( $t, '_%\\' ); }
	public function prepare( string $q, ...$a ): string {
		$GLOBALS['cs_last_prep'] = [ $q, $a ];
		return vsprintf( str_replace( [ '%d', '%s' ], [ '%d', "'%s'" ], $q ), $a );
	}
	public function get_var( string $q ) {
		if ( false !== strpos( $q, 'core_smtp_suppressions' ) ) {
			if ( false !== strpos( $q, 'COUNT(*)' ) ) {
				return count( $GLOBALS['cs_supp_rows'] );
			}
			foreach ( $GLOBALS['cs_supp_rows'] as $row ) {
				if ( false !== strpos( $q, "'" . $row['email'] . "'" ) ) {
					return $row['id'];
				}
			}
			return null;
		}
		if ( false !== strpos( $q, 'core_smtp_queue' ) && false !== strpos( $q, 'COUNT(*)' ) ) {
			return count( array_filter( $GLOBALS['cs_queue_rows'], static fn( $r ) => (int) $r['status'] === 0 ) );
		}
		return 0;
	}
	public function get_row( string $q = '', $output = 'OBJECT' ) {
		if ( false !== strpos( $q, 'core_smtp_queue' ) ) {
			foreach ( $GLOBALS['cs_queue_rows'] as $r ) {
				if ( false !== strpos( $q, 'id = ' . (int) $r['id'] ) ) {
					return $r;
				}
			}
		}
		return null;
	}
	public function get_results( string $q, $output = 'OBJECT' ): array {
		if ( false !== strpos( $q, 'core_smtp_suppressions' ) ) {
			return array_values( $GLOBALS['cs_supp_rows'] );
		}
		if ( false !== strpos( $q, 'core_smtp_queue' ) ) {
			return array_values( array_filter( $GLOBALS['cs_queue_rows'], static fn( $r ) => (int) $r['status'] === 0 ) );
		}
		return [];
	}
	public function insert( string $table, array $data, $format = null ) {
		$this->insert_id++;
		if ( false !== strpos( $table, 'core_smtp_suppressions' ) ) {
			$data['id'] = $this->insert_id;
			$GLOBALS['cs_supp_rows'][ $this->insert_id ] = $data;
		} elseif ( false !== strpos( $table, 'core_smtp_queue' ) ) {
			$data['id'] = $this->insert_id;
			$GLOBALS['cs_queue_rows'][ $this->insert_id ] = $data;
		}
		return 1;
	}
	public function update( string $table, array $data, array $where, $format = null, $where_format = null ) {
		$id = (int) ( $where['id'] ?? 0 );
		if ( false !== strpos( $table, 'core_smtp_suppressions' ) && isset( $GLOBALS['cs_supp_rows'][ $id ] ) ) {
			$GLOBALS['cs_supp_rows'][ $id ] = array_merge( $GLOBALS['cs_supp_rows'][ $id ], $data );
		} elseif ( false !== strpos( $table, 'core_smtp_queue' ) && isset( $GLOBALS['cs_queue_rows'][ $id ] ) ) {
			$GLOBALS['cs_queue_rows'][ $id ] = array_merge( $GLOBALS['cs_queue_rows'][ $id ], $data );
		}
		return 1;
	}
	public function delete( string $table, array $where, $where_format = null ) {
		$id = (int) ( $where['id'] ?? 0 );
		if ( false !== strpos( $table, 'core_smtp_suppressions' ) ) {
			unset( $GLOBALS['cs_supp_rows'][ $id ] );
		} elseif ( false !== strpos( $table, 'core_smtp_queue' ) ) {
			unset( $GLOBALS['cs_queue_rows'][ $id ] );
		}
		return 1;
	}
};

$addSupp = $rest->add_suppression( new WP_REST_Request( [], [ 'email' => 'Bounced.User@Example.COM', 'reason' => '550 User unknown' ] ) );
assert_true(
	201 === $addSupp->status
	&& CoreSMTP\Logs\Suppression\Suppression::is_suppressed( 'bounced.user@example.com' )
	&& 1 === (int) ( $addSupp->data['total'] ?? 0 ),
	'Phase 21: RestController & Suppression list normalize and persist bounced recipients'
);

$opts->set( [ 'general' => [ 'do_not_send' => false, 'auto_suppression' => true ] ] );
$suppPm = new CoreSMTP\MailCatcher( true );
$suppPm->setFrom( 'from@example.com' );
$suppPm->addAddress( 'bounced.user@example.com' );
$suppPm->Subject = 'Suppressed test';
$suppPm->Body    = 'Hi';
$suppBlockedOk   = false;
$suppBlockHook   = static function () use ( &$suppBlockedOk ) { $suppBlockedOk = true; };
add_action( 'core_smtp_mailcatcher_send_blocked', $suppBlockHook );
$suppSendRes = $suppPm->send();
remove_action( 'core_smtp_mailcatcher_send_blocked', $suppBlockHook );
assert_true(
	false === $suppSendRes && $suppBlockedOk && false !== strpos( $suppPm->ErrorInfo, 'bounced.user@example.com' ),
	'Phase 21: MailCatcher blocks sends to suppressed recipients and sets clear ErrorInfo'
);

assert_true(
	CoreSMTP\Queue\Queue::is_transient_error( 'SMTP Error 429: Too many requests' )
	&& CoreSMTP\Queue\Queue::is_transient_error( 'Connection timed out' )
	&& ! CoreSMTP\Queue\Queue::is_transient_error( '535 Authentication credentials invalid' ),
	'Phase 22: Queue::is_transient_error distinguishes temporary failures from auth failures'
);

$qEmail                = new CoreSMTP\Queue\Email();
$qEmail->status        = CoreSMTP\Queue\Email::STATUS_QUEUED;
$qEmail->date_enqueued = gmdate( 'Y-m-d H:i:s' );
$qEmail->data          = [
	'wp_mail_args'    => [ 'to' => [ 'queued@example.com' ], 'subject' => 'Queued Subject', 'message' => 'Body', 'headers' => [] ],
	'connection_id'   => 'primary',
	'initiator_state' => [ 'name' => 'WooCommerce' ],
];
$qId    = $qEmail->save();
$qItems = core_smtp()->get_queue()->get_queued_items( 10 );
assert_true(
	1 === count( $qItems ) && 'Queued Subject' === $qItems[0]['subject'] && [ 'queued@example.com' ] === $qItems[0]['recipients'],
	'Phase 22: Queue::get_queued_items returns rich row metadata for Queue Monitor UI'
);
core_smtp()->get_queue()->delete_queued_item( $qId );
assert_true( 0 === count( core_smtp()->get_queue()->get_queued_items( 10 ) ), 'Phase 22: Queue::delete_queued_item cancels queued item cleanly' );

$opts->set( [ 'mail' => [ 'mailer' => 'resend' ], 'resend' => [ 'api_key' => 're_resend_key' ] ] );
$GLOBALS['cs_http_calls'] = [];
$GLOBALS['cs_http_mock']  = static fn() => [ 'response' => [ 'code' => 200 ], 'body' => '{"id":"resend_custom_91"}' ];
$GLOBALS['cs_mail_calls'] = [];
$origGetEmailLog          = null;
$resendRow                = new CoreSMTP\Logs\Email();
$resendRow->id            = 91;
$resendRow->subject       = 'Invoice #91';
$resendRow->people        = [ 'from' => 'shop@example.com', 'to' => [ 'old@example.com' ], 'cc' => [], 'bcc' => [] ];
$resendRow->content_plain = 'Plain body';
$GLOBALS['wpdb']          = new class( $resendRow ) extends stdClass {
	public string $prefix = 'wp_';
	public int $insert_id = 0;
	private $row;
	public function __construct( $row ) { $this->row = $row; }
	public function esc_like( string $t ): string { return addcslashes( $t, '_%\\' ); }
	public function prepare( string $q, ...$a ): string { return $q; }
	public function get_var( string $q ) { return 0; }
	public function insert( string $table, array $data, $format = null ) { $this->insert_id++; return 1; }
	public function update( string $table, array $data, array $where, $format = null, $where_format = null ) { return 1; }
	public function get_row( string $q = '', $output = 'OBJECT' ) {
		return [
			'id'            => $this->row->id,
			'subject'       => $this->row->subject,
			'people'        => json_encode( $this->row->people ),
			'headers'       => json_encode( [] ),
			'content_plain' => $this->row->content_plain,
			'content_html'  => '',
			'status'        => 1,
			'date_sent'     => '2026-12-03 10:00:00',
			'mailer'        => 'mail',
		];
	}
	public function get_results( string $q, $output = 'OBJECT' ): array { return []; }
};
$customResendResp = $rest->resend_log( new WP_REST_Request( [ 'id' => '91' ], [ 'to' => 'corrected@example.com' ] ) );
assert_true(
	200 === $customResendResp->status && [ 'corrected@example.com' ] === ( $GLOBALS['cs_mail_calls'][0]['to'] ?? null ),
	'Phase 23: RestController::resend_log overrides recipient email cleanly when specified'
);

CoreSMTP\Multisite\Multisite::set_selected_site_id( 7 );
assert_true( 7 === CoreSMTP\Multisite\Multisite::get_selected_site_id(), 'Phase 24: Multisite persists selected subsite ID cleanly' );

$GLOBALS['cs_http_calls'] = [];
$GLOBALS['cs_http_mock']  = static fn() => [ 'response' => [ 'code' => 201 ], 'body' => '{"id":"wh_1"}' ];
$resConn                  = $cm->get_connection( $cm->create_additional_connection( 'Resend WH', [ 'mail' => [ 'mailer' => 'resend' ], 'resend' => [ 'api_key' => 're_wh_key' ] ] ) );
$regWh                    = CoreSMTP\Logs\Webhooks\Webhooks::register_provider_webhook( 'resend', $resConn );
assert_true(
	true === ( $regWh['ok'] ?? false ) && false !== strpos( $GLOBALS['cs_http_calls'][0]['url'] ?? '', 'api.resend.com/webhooks' ),
	'Phase 25: Webhooks::register_provider_webhook subscribes callback URL cleanly'
);
$GLOBALS['wpdb'] = $origWpdb4;

// Test Options::reset_mailer and RestController::reset_mailer on Primary & Additional connections.
$opts->set(
	[
		'mail'    => [ 'mailer' => 'brevo', 'from_email' => 'keepme@example.com' ],
		'smtp'    => [ 'host' => 'smtp.example.com', 'port' => 465, 'user' => 'u1', 'pass' => 'secret_pw' ],
		'brevo'   => [ 'api_key' => 'xkeysib-test-123', 'domain' => 'example.com' ],
		'gmail'   => [ 'client_id' => 'cid', 'client_secret' => 'csec', 'access_token' => [ 'access_token' => 'tok' ] ],
		'general' => [ 'theme' => 'dark' ],
	]
);
$resetResp = $rest->reset_mailer( new WP_REST_Request( [], [ 'connection_id' => 'primary' ] ) );
$rawAfter  = $opts->get_all_raw( true );
assert_true(
	200 === $resetResp->status
	&& true === ( $resetResp->data['reset'] ?? false )
	&& 'mail' === ( $resetResp->data['mail']['mailer'] ?? '' )
	&& 'keepme@example.com' === ( $resetResp->data['mail']['from_email'] ?? '' )
	&& 'dark' === ( $resetResp->data['general']['theme'] ?? '' )
	&& '' === (string) ( $opts->get( 'smtp', 'host', '' ) )
	&& '' === (string) ( $opts->get( 'smtp', 'pass', '' ) )
	&& ! isset( $rawAfter['brevo'] )
	&& ! isset( $rawAfter['gmail'] ),
	'RestController::reset_mailer deletes all configured provider credentials & OAuth tokens and sets Default (none)'
);

$extraConnId = $cm->create_additional_connection(
	'Extra Mailer Reset',
	[
		'mail'   => [ 'mailer' => 'resend', 'from_email' => 'extra@example.com' ],
		'resend' => [ 'api_key' => 're_secret_extra' ],
	]
);
$extraResetResp = $rest->reset_mailer( new WP_REST_Request( [], [ 'connection_id' => $extraConnId ] ) );
$extraRawAfter  = $cm->get_connection( $extraConnId, true )->get_options()->get_all_raw( true );
assert_true(
	200 === $extraResetResp->status
	&& 'mail' === ( $extraResetResp->data['mail']['mailer'] ?? '' )
	&& 'extra@example.com' === ( $extraResetResp->data['mail']['from_email'] ?? '' )
	&& ! isset( $extraRawAfter['resend'] ),
	'RestController::reset_mailer resets Additional Connection credentials cleanly while keeping identity'
);

// Export Logs download token matches sanitize_key() & nonce verification without expired-link error.
$origExportWpdb  = $GLOBALS['wpdb'];
$GLOBALS['wpdb'] = new class {
	public string $prefix = 'wp_';
	public function prepare( string $q, ...$a ): string { return $q; }
	public function get_var( string $q ) { return 1; }
	public function get_results( string $q, $output = 'OBJECT' ): array {
		return [
			[
				'id'         => 1,
				'subject'    => 'Export Test Row',
				'people'     => '{"from":"a@example.com","to":["b@example.com"]}',
				'headers'    => '[]',
				'status'     => 3,
				'date_sent'  => '2026-12-07 10:00:00',
				'mailer'     => 'sparkpost',
				'error_text' => '',
			],
		];
	}
	public function get_charset_collate(): string { return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'; }
};
$exportResp = $rest->export_logs( new WP_REST_Request( [], [ 'format' => 'csv', 'fields' => [ 'id', 'subject', 'status' ] ] ) );
$exportUrl  = (string) ( $exportResp->data['download_url'] ?? '' );
parse_str( (string) parse_url( $exportUrl, PHP_URL_QUERY ), $exportQs );
$exportToken = (string) ( $exportQs['core_smtp_download_export'] ?? '' );
$exportNonce = (string) ( $exportQs['_wpnonce'] ?? '' );
$sanitized   = strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', $exportToken ) );
$transient   = get_transient( 'core_smtp_export_' . $sanitized );
assert_true(
	200 === $exportResp->status
		&& '' !== $exportToken
		&& $sanitized === $exportToken
		&& false !== strpos( $exportUrl, '&_wpnonce=' )
		&& $exportNonce === wp_create_nonce( 'core_smtp_download_export_' . $sanitized )
		&& ! empty( $transient['path'] )
		&& is_file( $transient['path'] ),
	'RestController::export_logs issues lowercase download token matching sanitize_key() and valid download nonce'
);
if ( ! empty( $transient['path'] ) && is_file( $transient['path'] ) ) {
	@unlink( $transient['path'] );
}
$GLOBALS['wpdb'] = $origExportWpdb;

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
