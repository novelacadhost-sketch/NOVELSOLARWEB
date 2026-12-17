<?php
/**
 * Keep the Klaviyo sign-up popup off the cart and checkout.
 *
 * The "Hear about solar deals" popup opens after a few seconds over a full-
 * screen overlay, which on the cart and checkout pages (including the order-received
 * page) covers the very thing someone is paying with. Everywhere else it is
 * left exactly as Klaviyo shows it. Where it appears is set
 * inside Klaviyo, which this site cannot change from WordPress, so it is hidden
 * here instead.
 *
 * The Klaviyo scripts are deliberately NOT dequeued: they also carry the
 * tracking (active on site, started checkout, identify), and removing them
 * would silently break abandoned-cart flows. Only the popup's overlay is hidden.
 *
 * Klaviyo locks page scrolling when a popup opens (the classes
 * klaviyo-prevent-body-scrolling on the body and has-modal-open on html, the
 * first with !important, hence the specific selector below), and hiding the overlay alone would leave the
 * page unscrollable, so the normal overflow is restored on those pages.
 *
 * Side effect: Klaviyo still counts the hidden popup as shown, so a visitor
 * whose first page is the cart will not be shown it again later (frequency cap).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'wp_head',
	static function () {
		if ( ! function_exists( 'is_cart' ) ) {
			return;
		}
		if ( ! ( is_cart() || is_checkout() ) ) {
			return;
		}
		echo "<style id=\"ns-klaviyo-off\">\n";
		echo "div[role=\"dialog\"][class*=\"kl-private-reset-css\"]{display:none !important;}\n";
		// The "Get solar deals" tab pinned bottom-left is a separate element
		// (the popup's teaser) that reopens the popup, so it goes too.
		echo "div[class*=\"kl-teaser-\"]{display:none !important;}\n";
		echo "html.has-modal-open,html body.klaviyo-prevent-body-scrolling{overflow-y:auto !important;}\n";
		echo "</style>\n";
	},
	99
);
