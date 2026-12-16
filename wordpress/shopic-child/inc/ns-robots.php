<?php
/**
 * Extra robots.txt rules.
 *
 * WordPress builds robots.txt on the fly (there is no file in the web root), and
 * WooCommerce and Yoast both add their own lines. This adds one more group of
 * rules: keep crawlers off the one-click action links that plugins put on the
 * shop pages. Search Console showed Google crawling about 40 of them
 * (?action=yith-woocompare-add-product&id=..., ?add_to_wishlist=...). They are
 * buttons, not pages, so there is nothing for Google to index.
 *
 * Priority 20 puts these lines inside the first "User-agent: *" group, after
 * WooCommerce's rules and before Yoast appends its own block at the end.
 *
 * To add another rule, add a line to $rules.
 *
 * @package shopic-child
 */

defined( 'ABSPATH' ) || exit;

function novelsolar_robots_txt( $output ) {
	$rules = array(
		'Disallow: /*?*action=yith-woocompare',
		'Disallow: /*?*add_to_wishlist=',
	);

	return rtrim( $output ) . "\n" . implode( "\n", $rules ) . "\n";
}
add_filter( 'robots_txt', 'novelsolar_robots_txt', 20 );
