<?php
/**
 * Smoke-test the generated Lite main file: include it with minimal WordPress
 * stubs and assert it loads without fatals, runs as the 'lite' edition, keeps
 * the core classes, and does NOT carry the stripped (Free/Paid) modules.
 *
 * Usage:  php build-tools/lite-loadtest.php <path-to-lite>/emblem-studio.php
 *
 * This proves the cap-gated requires correctly skip the removed files (a static
 * grep can't tell a guarded require from a dangling one).
 */
error_reporting( E_ALL );

$main = $argv[1] ?? '';
if ( ! is_file( $main ) ) {
	fwrite( STDERR, "main file not found: $main\n" );
	exit( 2 );
}

// Minimal WP surface touched while INCLUDING the plugin (classes only define at
// load; their constructors — which need more of WP — run later, not here).
define( 'ABSPATH', dirname( $main ) . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
function plugin_dir_path( $f ) { return rtrim( str_replace( '\\', '/', dirname( $f ) ), '/' ) . '/'; }
function plugin_dir_url( $f ) { return 'http://example.test/'; }
function is_admin() { return false; }                 // front-end load → skip admin requires
function register_activation_hook( $f, $cb ) {}
function register_deactivation_hook( $f, $cb ) {}
function add_action( ...$a ) {}
function add_filter( ...$a ) {}
function apply_filters( $t, $v ) { return $v; }
function wp_next_scheduled( $h ) { return time() + 3600; }
function wp_schedule_event( ...$a ) {}

// A site that sets the edition to 'full' itself (wp-config) must
// still get Lite, not a fatal error from requiring files Lite does not ship.
define( 'EMBLEM_STUDIO_EDITION', 'full' );

require $main;

// A second copy (Full next to Lite) must step aside, not redeclare
// every class. Loading the same main file again stands in for that.
function current_user_can( $c ) { return true; }
function esc_html__( $t, $d = null ) { return $t; }
require $main;

$errors = 0;
$fail = function ( string $msg ) use ( &$errors ) {
	fwrite( STDERR, "  FAIL: $msg\n" );
	$errors++;
};

if ( ! class_exists( 'Emblem_Studio_Caps' ) || Emblem_Studio_Caps::edition() !== 'lite' ) {
	$fail( 'edition is not "lite"' );
}

$must_have = [ 'Emblem_Studio_Caps', 'Emblem_Studio_Form_Repo', 'Emblem_Studio_Shortcode', 'Emblem_Studio_Leads', 'Emblem_Studio_Reports', 'Emblem_Studio_Display_Rules', 'Emblem_Studio_Event_Recorder', 'Emblem_Studio_FunnelKit', 'Emblem_Studio_Commerce', 'Emblem_Studio_Live_Values', 'Emblem_Studio_Hll', 'Emblem_Studio_Stats_Summary' ];
foreach ( $must_have as $c ) {
	if ( ! class_exists( $c ) ) {
		$fail( "core class missing: $c" );
	}
}

// Emblem_Studio_Design_System is here for the same reason the others are: Lite ships
// without the file, so the class appearing means a strip silently stopped
// working.
$must_not_have = [ 'Emblem_Studio_AB', 'Emblem_Studio_Webhooks', 'Emblem_Studio_Connections', 'Emblem_Studio_Auto_Shells', 'Emblem_Studio_Design_System', 'Emblem_Studio_Form_Revisions', 'Emblem_Studio_Form_Schedule', 'Emblem_Studio_Form_Scheduled_Revisions' ];
foreach ( $must_not_have as $c ) {
	if ( class_exists( $c ) ) {
		$fail( "stripped class present: $c" );
	}
}

if ( $errors ) {
	fwrite( STDERR, "Lite load-test FAILED ($errors).\n" );
	exit( 1 );
}
echo "  Lite load-test OK (edition=lite, core present, stripped modules absent)\n";
