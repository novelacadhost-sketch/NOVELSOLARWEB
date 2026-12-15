<?php
/**
 * Plugin Name:       NovelSolar Forms
 * Description:       The website's contact, quotation, partner, VIP and Itel forms. Saves every submission, emails staff, and keeps uploaded files private. Replaces WPForms.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Novel Solar
 * Text Domain:       novelsolar-forms
 *
 * Draw a form with [novelsolar_form id="contact"]. The forms themselves are in
 * includes/forms.php. See README.md.
 *
 * @package NovelSolar_Forms
 */

defined( 'ABSPATH' ) || exit;

define( 'NSFORMS_VERSION', '1.0.0' );
define( 'NSFORMS_PATH', plugin_dir_path( __FILE__ ) );
define( 'NSFORMS_URL', plugin_dir_url( __FILE__ ) );

require_once NSFORMS_PATH . 'includes/class-nsf-validator.php';
require_once NSFORMS_PATH . 'includes/class-nsf-forms.php';
require_once NSFORMS_PATH . 'includes/class-nsf-store.php';
require_once NSFORMS_PATH . 'includes/class-nsf-uploads.php';
require_once NSFORMS_PATH . 'includes/class-nsf-mailer.php';
require_once NSFORMS_PATH . 'includes/class-nsf-rest.php';
require_once NSFORMS_PATH . 'includes/class-nsf-render.php';
require_once NSFORMS_PATH . 'includes/class-nsf-admin.php';
require_once NSFORMS_PATH . 'includes/class-nsf-cli.php';

register_activation_hook(
	__FILE__,
	static function () {
		NSF_Store::install();
		NSF_Uploads::ensure_dir();
	}
);

add_action(
	'plugins_loaded',
	static function () {
		// Cover an upload without an activation (a file copy over FTP, a new table version).
		if ( get_option( 'nsf_db_version' ) !== NSF_Store::DB_VERSION ) {
			NSF_Store::install();
		}
		NSF_Render::init();
		NSF_Rest::init();
		if ( is_admin() ) {
			NSF_Admin::init();
		}
	}
);
