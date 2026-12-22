<?php
/**
 * Header search suggestions: best matches first.
 *
 * The parent theme's live search (shopic_ajax_search_products) asks WordPress
 * for products matching the words in the title OR the description, newest
 * first. A search for "inverter" therefore opened with cables and accessories
 * whose descriptions mention an inverter, ahead of the inverters themselves.
 * The full results page (Enter) already ranks by relevance; this makes the
 * dropdown agree with it: products with the words in the TITLE first, ranked by
 * relevance, then description matches to fill the list.
 *
 * Runs at priority 1 on the same ajax hooks and ends the request, so the
 * theme's own handler never runs. Output shape is unchanged (what the
 * ajax-live-search-template in the theme reads).
 *
 * @package shopic-child
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_ajax_shopic_ajax_search_products', 'ns_ajax_search_products', 1 );
add_action( 'wp_ajax_nopriv_shopic_ajax_search_products', 'ns_ajax_search_products', 1 );

/**
 * Product ids for a suggestion search: title matches, then the rest.
 *
 * @param string $keyword Raw search text.
 * @param int    $limit   Number of suggestions wanted.
 * @return int[]
 */
function ns_search_product_ids( $keyword, $limit ) {
	$base = array(
		'post_type'           => 'product',
		'post_status'         => 'publish',
		'ignore_sticky_posts' => true,
		'fields'              => 'ids',
		'no_found_rows'       => true,
		'posts_per_page'      => $limit,
		'orderby'             => 'relevance',
		'order'               => 'DESC',
	);

	// Products hidden from the catalogue stay out of the suggestions too.
	if ( function_exists( 'wc_get_product_visibility_term_ids' ) ) {
		$hidden = wc_get_product_visibility_term_ids();
		if ( ! empty( $hidden['exclude-from-search'] ) ) {
			$base['tax_query'] = array(
				array(
					'taxonomy' => 'product_visibility',
					'field'    => 'term_taxonomy_id',
					'terms'    => array( (int) $hidden['exclude-from-search'] ),
					'operator' => 'NOT IN',
				),
			);
		}
	}

	$ids = get_posts(
		array_merge(
			$base,
			array(
				's'              => $keyword,
				'search_columns' => array( 'post_title' ),
			)
		)
	);

	if ( count( $ids ) < $limit ) {
		$more = get_posts(
			array_merge(
				$base,
				array(
					's'              => $keyword,
					'post__not_in'   => $ids,
					'posts_per_page' => $limit - count( $ids ),
				)
			)
		);
		$ids  = array_merge( $ids, $more );
	}

	return array_map( 'intval', $ids );
}

function ns_ajax_search_products() {
	$keyword = isset( $_REQUEST['query'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['query'] ) ) : '';
	$limit   = (int) apply_filters( 'shopic_ajax_search_products_posts_per_page', 8 );

	$suggestions = array();

	if ( '' !== $keyword ) {
		$keyword = apply_filters( 'shopic_ajax_search_products_search_query', $keyword );

		foreach ( ns_search_product_ids( $keyword, $limit ) as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product ) {
				continue;
			}

			$image = wp_get_attachment_image_src( get_post_thumbnail_id( $id ) );

			$suggestions[] = apply_filters(
				'shopic_suggestion',
				array(
					'id'    => $id,
					'value' => wp_strip_all_tags( $product->get_title() ),
					'url'   => $product->get_permalink(),
					'img'   => $image ? esc_url( $image[0] ) : '',
					'price' => $product->get_price_html(),
				),
				$product
			);
		}
	}

	if ( empty( $suggestions ) ) {
		$suggestions[] = array(
			'id'    => -1,
			'value' => esc_html__( 'No results', 'shopic' ),
			'url'   => '',
		);
	}

	wp_send_json( $suggestions );
}
