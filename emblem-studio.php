<?php
/**
 * Plugin Name:       Emblem Studio Lite
 * Description:       On-site forms, popups and ribbons that convert — hand-authored HTML/CSS, with FunnelKit Automations integration.
 * Version:           1.4.42-beta
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Plugin URI:        https://emblemstudio.ai/
 * Author:            Serenichron
 * Author URI:        https://serenichron.com/
 * License:           GPL-2.0-or-later
 * Text Domain:       emblem-studio-lite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'EMBLEM_STUDIO_VERSION' ) ) {
	add_action(
		'admin_notices',
		static function (): void {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Emblem Studio and Emblem Studio Lite cannot run at the same time. Only the first one is working. Deactivate the one you do not use.', 'emblem-studio-lite' ) . '</p></div>';
		}
	);
	return;
}

define( 'EMBLEM_STUDIO_VERSION', '1.4.42-beta' );
define( 'EMBLEM_STUDIO_DB_VERSION', '56' );
define( 'EMBLEM_STUDIO_FILE', __FILE__ );
define( 'EMBLEM_STUDIO_PATH', plugin_dir_path( __FILE__ ) );
define( 'EMBLEM_STUDIO_URL', plugin_dir_url( __FILE__ ) );

define( 'EMBLEM_STUDIO_LITE_BUILD', true ); require_once EMBLEM_STUDIO_PATH . 'includes/class-es-caps.php';
if ( ! defined( 'EMBLEM_STUDIO_EDITION' ) ) {
	define( 'EMBLEM_STUDIO_EDITION', 'lite' );
}

require_once EMBLEM_STUDIO_PATH . 'includes/class-es-install.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-locks.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-logger.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-form-repo.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-preset-repo.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-preset-ajax.php';
if ( Emblem_Studio_Caps::has( 'revisions' ) ) {
	require_once EMBLEM_STUDIO_PATH . 'includes/class-es-form-revisions.php';
}
if ( Emblem_Studio_Caps::has( 'revisions' ) ) {
	require_once EMBLEM_STUDIO_PATH . 'includes/class-es-form-scheduled-revisions.php';
}
if ( Emblem_Studio_Caps::has( 'schedule_window' ) ) {
	require_once EMBLEM_STUDIO_PATH . 'includes/class-es-form-schedule.php';
}
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-consent-log.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-templates.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-visit-source.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-event-recorder.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-event-receipt.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-consent-check.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-rate-limit.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-form-stamp.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-funnelkit-upsert.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-funnelkit.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-funnelkit-form-feed.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-funnelkit-delivery.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-field-matcher.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-ajax.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-reports.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-hll.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-stats-summary.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-leads.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-form-parser.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-html-sanitizer.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-measurement-transaction.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-measurement.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-privacy.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-display-rules.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-commerce.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-live-values.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-click-tag.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-purchases.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-recent-orders.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-rest.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-no-delay.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-shortcode.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-preview.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-plugin.php';

if ( Emblem_Studio_Caps::is_lite() && file_exists( EMBLEM_STUDIO_PATH . 'includes/connector.php' ) ) {
	require_once EMBLEM_STUDIO_PATH . 'includes/connector.php';
}

require_once EMBLEM_STUDIO_PATH . 'includes/class-es-webhooks.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-klaviyo.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-klaviyo-delivery.php';
require_once EMBLEM_STUDIO_PATH . 'includes/class-es-klaviyo-admin.php';
add_action( 'init', [ 'Emblem_Studio_Klaviyo_Delivery', 'init' ] );
Emblem_Studio_Klaviyo_Admin::init();

if ( Emblem_Studio_Caps::has( 'ab' ) ) {
	require_once EMBLEM_STUDIO_PATH . 'includes/class-es-ab.php';
}
if ( Emblem_Studio_Caps::has( 'linked_forms' ) ) {
	require_once EMBLEM_STUDIO_PATH . 'includes/class-es-connections.php';
}
if ( Emblem_Studio_Caps::has( 'auto_shells' ) ) {
	require_once EMBLEM_STUDIO_PATH . 'includes/class-es-auto-shells.php';
}
if ( Emblem_Studio_Caps::has( 'design_system' ) ) {
	require_once EMBLEM_STUDIO_PATH . 'includes/class-es-design-system-revisions.php';
	require_once EMBLEM_STUDIO_PATH . 'includes/class-es-design-system.php';
}

if ( is_admin() ) {
	require_once EMBLEM_STUDIO_PATH . 'admin/class-es-admin.php';
	require_once EMBLEM_STUDIO_PATH . 'includes/class-es-authoring.php';
	require_once EMBLEM_STUDIO_PATH . 'includes/class-es-asset-checks.php';
}


register_activation_hook( __FILE__, [ 'Emblem_Studio_Install', 'activate' ] );
register_deactivation_hook( __FILE__, [ 'Emblem_Studio_Install', 'deactivate' ] );

add_action( 'plugins_loaded', [ 'Emblem_Studio_Install', 'maybe_migrate' ], 5 );
add_action( 'admin_notices', [ 'Emblem_Studio_Install', 'migration_notice' ] );
add_action( 'plugins_loaded', static function () { Emblem_Studio_Plugin::instance(); } );
