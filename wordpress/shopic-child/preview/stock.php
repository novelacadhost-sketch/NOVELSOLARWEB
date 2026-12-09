<?php
/**
 * Novel Solar — storefront preview: stock wording.
 *
 * Three states only — In stock, Low stock, Out of stock — never a number.
 * WooCommerce's default for a stock-managed product is "3 in stock", which
 * publishes the exact inventory of every line to anyone who opens the page.
 *
 * Every filter here no-ops unless the preview is on for this request, so a
 * customer still gets the live wording until this folder goes live.
 *
 * @package shopic-child
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Which of the three states a product is in.
 *
 * A product that does not manage stock has no quantity to be low, so it is
 * simply in stock. That covers services and the products with no Bitrix
 * catalog record, which is why this asks managing_stock() rather than
 * treating a null quantity as zero.
 *
 * @param WC_Product $product Product.
 * @return string in|low|out
 */
function nsp_stock_state( $product ) {
	if ( ! $product instanceof WC_Product || ! $product->is_in_stock() ) {
		return 'out';
	}

	if ( ! $product->managing_stock() ) {
		return 'in';
	}

	$qty = $product->get_stock_quantity();
	if ( null === $qty ) {
		return 'in';
	}

	$low = function_exists( 'wc_get_low_stock_amount' ) ? (int) wc_get_low_stock_amount( $product ) : 2;

	return ( $qty <= $low ) ? 'low' : 'in';
}

/**
 * Replace the availability line on the single product page.
 *
 * Returns the class as well as the text: the stylesheet colours the badge
 * from it, so the wording and the colour cannot drift apart.
 */
add_filter( 'woocommerce_get_availability', 'nsp_stock_availability', 10, 2 );
function nsp_stock_availability( $availability, $product ) {
	if ( ! nsp_preview_active() ) {
		return $availability;
	}

	switch ( nsp_stock_state( $product ) ) {
		case 'out':
			$availability['availability'] = __( 'Out of stock', 'shopic-child' );
			$availability['class']        = 'out-of-stock';
			break;
		case 'low':
			$availability['availability'] = __( 'Low stock', 'shopic-child' );
			$availability['class']        = 'low-stock';
			break;
		default:
			$availability['availability'] = __( 'In stock', 'shopic-child' );
			$availability['class']        = 'in-stock';
	}

	return $availability;
}

/**
 * Mark low stock on shop cards.
 *
 * The card badge is drawn in CSS from the classes WooCommerce already puts on
 * the <li> (instock / outofstock). Those two cannot express "low", because
 * the quantity is not in the markup, so the class is added here.
 */
add_filter( 'woocommerce_post_class', 'nsp_stock_post_class', 10, 2 );
function nsp_stock_post_class( $classes, $product ) {
	if ( ! nsp_preview_active() ) {
		return $classes;
	}

	if ( 'low' === nsp_stock_state( $product ) ) {
		$classes[] = 'novel-low-stock';
	}

	return $classes;
}
