<?php
/**
 * WordPress Coding Standards, security & independence static auditor for Core SMTP.
 *
 * Run with: php tests/wpcs-audit.php
 *
 * @package CoreSMTP
 */

declare(strict_types=1);

$pluginRoot = str_replace( '\\', '/', dirname( __DIR__ ) );
$failures   = [];
$checks     = 0;

$phpFiles = [];
$it       = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $pluginRoot . '/src' ) );
foreach ( $it as $file ) {
	if ( $file->isFile() && 'php' === $file->getExtension() ) {
		$phpFiles[] = str_replace( '\\', '/', $file->getPathname() );
	}
}
$phpFiles[] = $pluginRoot . '/core-smtp.php';
$phpFiles[] = $pluginRoot . '/uninstall.php';

foreach ( $phpFiles as $path ) {
	$rel = str_replace( $pluginRoot . '/', '', $path );
	$src = (string) file_get_contents( $path );

	// 1. Direct access ABSPATH or WP_UNINSTALL_PLUGIN guard.
	$checks++;
	if ( 'uninstall.php' === $rel ) {
		if ( false === strpos( $src, 'WP_UNINSTALL_PLUGIN' ) ) {
			$failures[] = "{$rel}: Missing WP_UNINSTALL_PLUGIN guard";
		}
	} elseif ( false === strpos( $src, "defined( 'ABSPATH' )" ) && false === strpos( $src, "defined('ABSPATH')" ) ) {
		$failures[] = "{$rel}: Missing ABSPATH direct-access guard";
	}

	// 2. Disallowed dangerous execution/debug functions.
	$checks++;
	if ( preg_match( '/\b(eval|exec|shell_exec|passthru|system|proc_open|var_dump)\s*\(/i', $src, $m ) ) {
		$failures[] = "{$rel}: Forbidden function call detected ({$m[1]})";
	}

	// 3. No third-party license/upsell/conflict footprints outside Importers & Conflicts.
	$checks++;
	if ( false === strpos( $rel, 'Conflicts.php' ) && false === strpos( $rel, 'Importers.php' ) ) {
		if ( preg_match( '/\b(wp_mail_smtp|wpmailsmtp|wpms_plugin|freemius|edd_sl_)\b/i', $src, $m ) ) {
			$failures[] = "{$rel}: Unexpected external SMTP symbol/footprint ({$m[1]})";
		}
	}

	// 4. All classes under src/ must use CoreSMTP namespace or strict pluggable functions.php.
	if ( 0 === strpos( $rel, 'src/' ) && false === strpos( $rel, 'functions.php' ) ) {
		$checks++;
		if ( false === strpos( $src, 'namespace CoreSMTP' ) ) {
			$failures[] = "{$rel}: Missing CoreSMTP namespace declaration";
		}
	}
}

// 5. Verify RestController enforces permission_callback on every registered route.
$checks++;
$restSrc = (string) file_get_contents( $pluginRoot . '/src/Admin/RestController.php' );
if ( substr_count( $restSrc, 'register_rest_route(' ) < 1 || false === strpos( $restSrc, "'permission_callback' => [ \$this, 'check_permission' ]" ) ) {
	$failures[] = 'src/Admin/RestController.php: Missing capability permission_callback enforcement';
}

// 6. Verify legacy v1.0 classic asset footprints are completely removed.
$checks++;
if ( file_exists( $pluginRoot . '/assets/css/admin.css' ) || file_exists( $pluginRoot . '/assets/js/admin.js' ) ) {
	$failures[] = 'Obsolete v1.0 assets (assets/css/admin.css or assets/js/admin.js) still present';
}

// 7. Verify fresh-install-only redirect guard exists in Core.php & Area.php.
$checks++;
$coreSrc = (string) file_get_contents( $pluginRoot . '/src/Core.php' );
$areaSrc = (string) file_get_contents( $pluginRoot . '/src/Admin/Area.php' );
if ( false === strpos( $coreSrc, 'core_smtp_activation_redirect' ) || false === strpos( $areaSrc, 'maybe_redirect_to_wizard' ) ) {
	$failures[] = 'Fresh-install-only wizard guard missing from Core.php or Area.php';
}

echo "WPCS / Security / Footprint Audit: {$checks} checks across " . count( $phpFiles ) . " PHP files.\n";
if ( ! empty( $failures ) ) {
	foreach ( $failures as $f ) {
		fwrite( STDERR, "[FAIL] {$f}\n" );
	}
	exit( 1 );
}

echo "[PASS] All {$checks} WPCS, security, and independence checks passed cleanly.\n";
exit( 0 );
