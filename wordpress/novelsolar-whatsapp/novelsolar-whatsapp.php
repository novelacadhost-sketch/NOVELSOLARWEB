<?php
/**
 * Plugin Name:       NovelSolar WhatsApp Rotator
 * Description:       Shares WhatsApp enquiries across several numbers instead of one, picking an agent per visitor.
 * Version:           1.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            NovelSolar
 * License:           GPL-2.0-or-later
 * Text Domain:       nswa
 */

defined( 'ABSPATH' ) || exit;

define( 'NSWA_VERSION', '1.1.0' );
define( 'NSWA_DIR', plugin_dir_path( __FILE__ ) );
define( 'NSWA_URL', plugin_dir_url( __FILE__ ) );

require_once NSWA_DIR . 'includes/class-nswa-settings.php';
require_once NSWA_DIR . 'includes/class-nswa-stats.php';
require_once NSWA_DIR . 'includes/class-nswa-frontend.php';
require_once NSWA_DIR . 'includes/class-nswa-admin.php';
require_once NSWA_DIR . 'includes/class-nswa-dashboard.php';

function nswa_boot() {
	NSWA_Frontend::instance()->register_hooks();
	NSWA_Stats::instance()->register_hooks();

	if ( is_admin() ) {
		NSWA_Admin::instance()->register_hooks();
		NSWA_Dashboard::instance()->register_hooks();
	}
}
add_action( 'plugins_loaded', 'nswa_boot' );

/**
 * Settings and recorded clicks are deliberately left in place on deactivation.
 * Someone switching the plugin off to test something should not lose the agent
 * list, and an uninstall is the explicit way to clear it.
 */
