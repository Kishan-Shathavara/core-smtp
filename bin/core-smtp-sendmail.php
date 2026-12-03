<?php
/**
 * Standalone CLI sendmail relay for capturing raw PHP `mail()` calls into Core SMTP logs.
 *
 * Configure in php.ini:
 *   sendmail_path = "<php-cli> <plugin-dir>/bin/core-smtp-sendmail.php --relay-b64=<base64-downstream-cmd>"
 *
 * @package CoreSMTP
 */

declare(strict_types=1);

if ( PHP_SAPI !== 'cli' ) {
	if ( function_exists( 'http_response_code' ) ) {
		http_response_code( 403 );
	}
	exit( 1 );
}

$raw_message = stream_get_contents( STDIN );
if ( false === $raw_message ) {
	$raw_message = '';
}

$wp_load_path = '';
$relay_cmd    = '';
$http_host    = '';
$extra_args   = [];

$argc = count( $argv );
for ( $i = 1; $i < $argc; $i++ ) {
	$arg = (string) $argv[ $i ];
	if ( '--wp-load' === $arg && isset( $argv[ $i + 1 ] ) ) {
		$wp_load_path = (string) $argv[ ++$i ];
	} elseif ( 0 === strpos( $arg, '--wp-load=' ) ) {
		$wp_load_path = substr( $arg, 10 );
	} elseif ( '--relay' === $arg && isset( $argv[ $i + 1 ] ) ) {
		$relay_cmd = (string) $argv[ ++$i ];
	} elseif ( 0 === strpos( $arg, '--relay=' ) ) {
		$relay_cmd = substr( $arg, 8 );
	} elseif ( '--relay-b64' === $arg && isset( $argv[ $i + 1 ] ) ) {
		$tok     = strtr( (string) $argv[ ++$i ], '-_', '+/' );
		$decoded = base64_decode( $tok, true );
		if ( false !== $decoded ) {
			$relay_cmd = $decoded;
		}
	} elseif ( 0 === strpos( $arg, '--relay-b64=' ) ) {
		$tok     = strtr( substr( $arg, 12 ), '-_', '+/' );
		$decoded = base64_decode( $tok, true );
		if ( false !== $decoded ) {
			$relay_cmd = $decoded;
		}
	} elseif ( '--host' === $arg && isset( $argv[ $i + 1 ] ) ) {
		$http_host = (string) $argv[ ++$i ];
	} elseif ( 0 === strpos( $arg, '--host=' ) ) {
		$http_host = substr( $arg, 7 );
	} else {
		$extra_args[] = $arg;
	}
}

if ( '' === $relay_cmd ) {
	$env_relay = getenv( 'CORE_SMTP_SENDMAIL_RELAY' );
	if ( is_string( $env_relay ) && '' !== trim( $env_relay ) ) {
		$relay_cmd = trim( $env_relay );
	} elseif ( DIRECTORY_SEPARATOR === '/' && is_executable( '/usr/sbin/sendmail' ) ) {
		$relay_cmd = '/usr/sbin/sendmail -t -i';
	}
}

$relay_ok    = true;
$relay_error = '';
$exit_code   = 0;

// Forward raw message cleanly to the downstream sendmail binary if one is configured.
if ( '' !== $relay_cmd && 'none' !== strtolower( $relay_cmd ) && '' !== $raw_message ) {
	$full_cmd = $relay_cmd;
	if ( ! empty( $extra_args ) ) {
		$escaped = array_map(
			static fn( string $a ): string => escapeshellarg( $a ),
			$extra_args
		);
		$full_cmd .= ' ' . implode( ' ', $escaped );
	}

	$descriptors = [
		0 => [ 'pipe', 'r' ],
		1 => [ 'pipe', 'w' ],
		2 => [ 'pipe', 'w' ],
	];

	$process = @proc_open( $full_cmd, $descriptors, $pipes );
	if ( is_resource( $process ) ) {
		fwrite( $pipes[0], $raw_message );
		fclose( $pipes[0] );

		$stdout    = stream_get_contents( $pipes[1] );
		$stderr    = stream_get_contents( $pipes[2] );
		fclose( $pipes[1] );
		fclose( $pipes[2] );

		$exit_code = proc_close( $process );
		if ( 0 !== $exit_code ) {
			$relay_ok    = false;
			$relay_error = trim( (string) $stderr . ' ' . (string) $stdout );
			if ( '' === $relay_error ) {
				$relay_error = sprintf( 'Sendmail relay exited with code %d.', $exit_code );
			}
		}
	} else {
		$relay_ok    = false;
		$relay_error = sprintf( 'Unable to execute downstream sendmail command: %s', $relay_cmd );
		$exit_code   = 1;
	}
}

// Locate wp-load.php relative to plugin installation when --wp-load is omitted.
if ( '' === $wp_load_path ) {
	$dir = __DIR__;
	for ( $depth = 0; $depth < 6; $depth++ ) {
		$candidate = $dir . DIRECTORY_SEPARATOR . 'wp-load.php';
		if ( is_readable( $candidate ) ) {
			$wp_load_path = $candidate;
			break;
		}
		$parent = dirname( $dir );
		if ( $parent === $dir ) {
			break;
		}
		$dir = $parent;
	}
}

if ( '' !== $wp_load_path && is_readable( $wp_load_path ) && '' !== trim( $raw_message ) ) {
	define( 'WP_USE_THEMES', false );
	if ( ! defined( 'CORE_SMTP_RAW_MAIL_RELAY' ) ) {
		define( 'CORE_SMTP_RAW_MAIL_RELAY', true );
	}
	$_SERVER['HTTP_HOST']      = '' !== $http_host ? $http_host : ( $_SERVER['HTTP_HOST'] ?? 'localhost' );
	$_SERVER['REQUEST_URI']    = $_SERVER['REQUEST_URI'] ?? '/';
	$_SERVER['REQUEST_METHOD'] = $_SERVER['REQUEST_METHOD'] ?? 'GET';
	$_SERVER['REMOTE_ADDR']    = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
	$_SERVER['SERVER_PORT']    = $_SERVER['SERVER_PORT'] ?? '80';
	$_SERVER['REQUEST_SCHEME'] = $_SERVER['REQUEST_SCHEME'] ?? 'http';

	try {
		ob_start();
		require_once $wp_load_path;
		ob_end_clean();

		if ( class_exists( '\\CoreSMTP\\Logs\\RawMailParser' ) ) {
			\CoreSMTP\Logs\RawMailParser::record( $raw_message, $relay_ok, $relay_error );
		}
	} catch ( \Throwable $e ) {
		if ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		fwrite( STDERR, 'Core SMTP relay logging error: ' . $e->getMessage() . "\n" );
	}
}

exit( $exit_code );
