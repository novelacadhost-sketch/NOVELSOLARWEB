<?php
/**
 * Plugin Name: Novel Solar Order Bridge
 * Description: Sends paid and confirmed WooCommerce orders to Novel Solar, which files them in Bitrix as deals. Also asks pickup customers which branch they are collecting from, and tells them when the order is ready to collect.
 * Version:     1.1.0
 * Author:      Novel Solar
 * License:     GPL-2.0-or-later
 * Requires PHP: 7.4
 * Requires at least: 6.0
 *
 * WooCommerce orders have never reached Bitrix. Only the Nuxt storefront and
 * the mobile app create deals, which was tolerable while WordPress was the
 * legacy site - and stopped being tolerable when it became the main shop.
 *
 * Two jobs, in order:
 *
 *   1. Ask a pickup customer which branch they will collect from, because
 *      WooCommerce does not record it and Bitrix needs it to pick a warehouse
 *      and message a branch manager.
 *   2. Hand the finished order to the Novel Solar API, which owns everything
 *      about how an order becomes a deal.
 *   3. Tell a collecting customer when their order is ready, which nothing
 *      did - see class-nsob-pickup.php for why the one Yoast Local SEO ships
 *      never fires.
 *
 * @package NovelSolar\OrderBridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'NSOB_VERSION', '1.1.0' );
define( 'NSOB_PATH', plugin_dir_path( __FILE__ ) );
define( 'NSOB_FILE', __FILE__ );

require_once NSOB_PATH . 'includes/class-nsob-settings.php';
require_once NSOB_PATH . 'includes/class-nsob-branches.php';
require_once NSOB_PATH . 'includes/class-nsob-payload.php';
require_once NSOB_PATH . 'includes/class-nsob-sender.php';
require_once NSOB_PATH . 'includes/class-nsob-pickup.php';

/**
 * WooCommerce may not be active, and must not be assumed. Everything here
 * calls WC_Order, Action Scheduler or the checkout hooks, none of which exist
 * without it, so a missing WooCommerce is a notice rather than a fatal.
 */
add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-error"><p>';
					esc_html_e( 'Novel Solar Order Bridge needs WooCommerce to be active.', 'novelsolar-order-bridge' );
					echo '</p></div>';
				}
			);
			return;
		}

		NSOB_Settings::init();
		NSOB_Branches::init();
		NSOB_Sender::init();
		NSOB_Pickup::init();
	}
);

/**
 * Tell delivery customers that the cost is arranged, not calculated.
 *
 * The shipping rate shows no price because none is known at checkout - the
 * distance, the load and the vehicle decide it - so without a word of
 * explanation a zero-cost line reads as free delivery. That is the same
 * mistake the Nuxt storefront's "Free Shipping Included" badge made before it
 * was removed, and it is worth not repeating.
 */
add_action(
	'woocommerce_after_shipping_rate',
	function ( $rate ) {
		if ( ! class_exists( 'NSOB_Settings' ) || ! NSOB_Settings::is( 'notice' ) ) {
			return;
		}

		if ( ! $rate instanceof WC_Shipping_Rate || 'flat_rate' !== $rate->get_method_id() ) {
			return;
		}

		echo '<p class="nsob-delivery-note" style="margin:4px 0 0;font-size:.85em;line-height:1.5;opacity:.85">';
		esc_html_e( 'An agent will call you to confirm delivery and the cost before we dispatch. Nothing extra is charged now.', 'novelsolar-order-bridge' );
		echo '</p>';
	},
	10,
	1
);

/**
 * "Send to Bitrix" on the order screen.
 *
 * The bridge retries by itself and parks an order after five attempts, so this
 * is for the order that was placed while the bridge was switched off, or one
 * parked after a long outage.
 */
add_filter(
	'woocommerce_order_actions',
	function ( $actions ) {
		$actions['nsob_send'] = __( 'Send to Bitrix', 'novelsolar-order-bridge' );
		return $actions;
	}
);

add_action(
	'woocommerce_order_action_nsob_send',
	function ( $order ) {
		NSOB_Sender::resend( $order->get_id() );
	}
);

/**
 * Orders live in their own table or in wp_posts depending on a setting, and
 * this plugin reads them only through WC_Order, so it works with either.
 * Declaring it stops WooCommerce warning the shop owner otherwise.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', NSOB_FILE, true );
		}
	}
);
