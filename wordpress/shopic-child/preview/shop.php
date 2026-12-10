<?php
/**
 * Novel Solar — storefront preview: the shop archive.
 *
 * The product cards were styled in an earlier slice; this is the furniture
 * around them. Measured on the live shop page at 1280px before any of it was
 * written, because the problems here turned out to be structural rather than
 * cosmetic:
 *
 *   - The sidebar was 2718px tall against 1178px of products, 2.3 times the
 *     thing it sits beside. The Cart widget held the top 406px and the
 *     Product tags cloud another 928px, so the two widgets that actually help
 *     someone browse - categories and price - began 743px down the page.
 *   - 12 products a page across 597 products is 50 pages.
 *
 * Every filter no-ops unless the preview is on for this request, so a
 * customer sees the live shop until this folder goes live.
 *
 * @package shopic-child
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * 24 products a page instead of 12.
 *
 * At 12 the shop is 50 pages deep and the pagination carries an ellipsis on
 * the first screen. This does not change how many fit a row - that is the
 * grid - only how far you get before paging.
 *
 * @param int $per_page Current value.
 * @return int
 */
add_filter( 'loop_shop_per_page', 'nsp_shop_per_page', 999 );
function nsp_shop_per_page( $per_page ) {
	return nsp_preview_active() ? 24 : $per_page;
}

/**
 * Widgets the shop sidebar is better off without.
 *
 * The cart is already in the header and in the slide-out drawer, so a third
 * copy spends the most valuable space on the page restating what is two
 * clicks away. The tag cloud is 928px of legacy tags.
 *
 * Removal happens at render time through widget_display_callback rather than
 * by reordering sidebars_widgets, which runs before the main query is set up
 * and so cannot ask whether this is a shop page.
 *
 * @param array     $instance Widget settings.
 * @param WP_Widget $widget   Widget instance.
 * @return array|false
 */
add_filter( 'widget_display_callback', 'nsp_shop_hide_widgets', 10, 2 );
function nsp_shop_hide_widgets( $instance, $widget ) {
	if ( ! nsp_preview_active() || ! function_exists( 'is_shop' ) ) {
		return $instance;
	}

	if ( ! is_shop() && ! is_product_taxonomy() ) {
		return $instance;
	}

	$drop = array( 'woocommerce_widget_cart', 'woocommerce_product_tag_cloud' );

	// id_base is the widget TYPE ('woocommerce_widget_cart'); id carries the
	// instance number ('woocommerce_widget_cart-2'). Matching the type means a
	// second copy of the same widget is caught too.
	if ( isset( $widget->id_base ) && in_array( $widget->id_base, $drop, true ) ) {
		return false;
	}

	return $instance;
}

/**
 * One category under a product card, not every category it sits in.
 *
 * Cards were reading "All Solar Product, Complete Solar Bundle Package with
 * Tubula..." - up to four links, comma separated, truncated mid-word. Most of
 * that is the legacy taxonomy the sync does not use.
 *
 * Scoped to the card by a flag set between WooCommerce's own loop-item
 * actions, so it applies wherever cards appear (shop, category, related,
 * upsells) and never to the category list on a single product page.
 */
add_action( 'woocommerce_before_shop_loop_item', 'nsp_shop_loop_open', 1 );
function nsp_shop_loop_open() {
	$GLOBALS['nsp_in_product_card'] = true;
}

add_action( 'woocommerce_after_shop_loop_item', 'nsp_shop_loop_close', 999 );
function nsp_shop_loop_close() {
	unset( $GLOBALS['nsp_in_product_card'] );
}

/**
 * Keep the merchandising category if the product is in one, else the first.
 *
 * Works on the rendered links rather than on get_the_terms, deliberately: the
 * term list is also what gives the <li> its product_cat-* classes and feeds
 * structured data, and narrowing it there would change more than the label.
 * The links are permalinks, so the slug is reliably in the href.
 *
 * @param string[] $links Category links as HTML.
 * @return string[]
 */
add_filter( 'term_links-product_cat', 'nsp_shop_one_category' );
function nsp_shop_one_category( $links ) {
	if ( empty( $GLOBALS['nsp_in_product_card'] ) || ! nsp_preview_active() ) {
		return $links;
	}

	if ( ! is_array( $links ) || count( $links ) < 2 ) {
		return $links;
	}

	foreach ( nsp_shop_merchandising_slugs() as $slug ) {
		foreach ( $links as $link ) {
			if ( false !== strpos( $link, '/product-category/' ) && preg_match( '~/' . preg_quote( $slug, '~' ) . '/~', $link ) ) {
				return array( $link );
			}
		}
	}

	return array( reset( $links ) );
}

/**
 * Slugs of the merchandising categories, in the order they are preferred.
 *
 * Derived from the same names the sidebar widget is curated with, so the two
 * cannot drift. Falls back to an empty list if the child theme's helper is
 * absent, which makes the filter above keep the first category rather than
 * fail.
 *
 * @return string[]
 */
function nsp_shop_merchandising_slugs() {
	static $slugs = null;

	if ( null !== $slugs ) {
		return $slugs;
	}

	$slugs = array();

	if ( ! function_exists( 'novelsolar_merchandising_term_ids' ) ) {
		return $slugs;
	}

	foreach ( novelsolar_merchandising_term_ids() as $id ) {
		$term = get_term( $id, 'product_cat' );
		if ( $term && ! is_wp_error( $term ) ) {
			$slugs[] = $term->slug;
		}
	}

	return $slugs;
}
