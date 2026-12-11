<?php
/**
 * Novel Solar — partner intro pages, redesigned.
 *
 * Rebuilds the six brand pages (/powerchina/, /hithium/, /itel/, /livoltek/,
 * /yinergy/, /haisic/) in the layout the Nuxt storefront used for its partner
 * pages: a deep brand hero, alternating feature blocks, a live product row off
 * the brand tag, and one closing call to action.
 *
 * Preview only, for now. The page's own Elementor content is untouched and is
 * still what every customer sees; this template is swapped in by
 * `template_include` for a previewer, so the redesign can be judged against the
 * real header, footer, menus and product cards before anything goes live.
 *
 * Going live, when Davies says so, is two steps and no rewrite:
 *   1. move partner-page.php, partner-data.php, partner.css up into the theme
 *      (partner.css enqueued from functions.php on these pages only),
 *   2. assign the template to each page, or keep resolving it by slug.
 *
 * @package shopic-child
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/partner-data.php';

/**
 * The brand this request is for, or '' if this is not a partner page.
 *
 * Matched on the page SLUG, not the id: the ids are database values that would
 * not survive a rebuild, and the slug is the URL customers already have.
 *
 * @return string
 */
function nspp_partner_slug() {
	static $slug = null;

	if ( null !== $slug ) {
		return $slug;
	}

	$slug = '';

	if ( ! is_page() ) {
		return $slug;
	}

	$post = get_queried_object();
	if ( ! $post instanceof WP_Post ) {
		return $slug;
	}

	$data = nspp_partner_data();
	if ( isset( $data[ $post->post_name ] ) ) {
		$slug = $post->post_name;
	}

	return $slug;
}

/**
 * Content for the current partner page, or null.
 *
 * @return array<string,mixed>|null
 */
function nspp_partner() {
	$slug = nspp_partner_slug();
	if ( '' === $slug ) {
		return null;
	}

	$data = nspp_partner_data();

	return $data[ $slug ];
}

/**
 * Is the redesigned partner template in play on this request?
 *
 * @return bool
 */
function nspp_partner_active() {
	return function_exists( 'nsp_preview_active' ) && nsp_preview_active() && '' !== nspp_partner_slug();
}

/**
 * Swap in the partner template.
 *
 * Priority 99 so it runs after Elementor, which takes over template_include
 * only for its own canvas/full-width page templates — these six pages use the
 * theme default, so it does not, but a later edit in Elementor could change
 * that and this should still win in the preview.
 */
add_filter( 'template_include', 'nspp_partner_template', 99 );
function nspp_partner_template( $template ) {
	if ( ! nspp_partner_active() ) {
		return $template;
	}

	$candidate = __DIR__ . '/partner-page.php';

	return file_exists( $candidate ) ? $candidate : $template;
}

/**
 * The partner stylesheet, on partner pages only.
 *
 * Priority 1000, one past the preview sheet, so a partner rule beats a generic
 * preview rule without needing !important.
 */
add_action( 'wp_enqueue_scripts', 'nspp_partner_enqueue', 1000 );
function nspp_partner_enqueue() {
	if ( ! nspp_partner_active() ) {
		return;
	}

	$file = __DIR__ . '/partner.css';
	if ( ! file_exists( $file ) ) {
		return;
	}

	wp_enqueue_style(
		'novel-partner-page',
		get_stylesheet_directory_uri() . '/preview/partner.css',
		array( 'novel-storefront-preview' ),
		(string) filemtime( $file )
	);
}

/**
 * body.novel-partner, for anything that has to reach outside the template —
 * the theme's own page padding, mainly.
 */
add_filter( 'body_class', 'nspp_partner_body_class' );
function nspp_partner_body_class( $classes ) {
	if ( nspp_partner_active() ) {
		$classes[] = 'novel-partner';
	}

	return $classes;
}

/**
 * Inline SVG icons.
 *
 * Drawn here rather than pulled from an icon font because the live site loads
 * none: the Nuxt pages used Material Symbols, which this theme does not have,
 * and adding a font for nine glyphs would cost a render-blocking request.
 *
 * @param string $name Icon key.
 * @return string SVG markup, or '' for an unknown key.
 */
function nspp_icon( $name ) {
	$p = array(
		'handshake' => '<path d="M12 7 9.5 9.5a2 2 0 0 0 0 2.8l.2.2a2 2 0 0 0 2.8 0L15 9.8M3 8l4-3 5 2 5-2 4 3M3 8v7l4 3 5-3 5 3 4-3V8"/>',
		'factory'   => '<path d="M3 20h18M4 20V9l5 3V9l5 3V9l5 3v8"/><path d="M4 9 5 4h3l1 5"/>',
		'building'  => '<path d="M4 21V5a1 1 0 0 1 1-1h8a1 1 0 0 1 1 1v16M14 11h5a1 1 0 0 1 1 1v9M3 21h18M8 8h2M8 12h2M8 16h2M17 15h1M17 18h1"/>',
		'bolt'      => '<path d="M13 2 4 14h7l-1 8 9-12h-7l1-8z"/>',
		'battery'   => '<rect x="2" y="7" width="16" height="10" rx="2"/><path d="M20 10v4M8 10v4M12 10v4"/>',
		'shield'    => '<path d="M12 3 5 6v5c0 4.5 3 8 7 10 4-2 7-5.5 7-10V6l-7-3z"/><path d="m9 12 2 2 4-4"/>',
		'clock'     => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
		'check'     => '<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
		'leaf'      => '<path d="M5 19c0-8 5-13 14-13 0 9-5 13-11 13H5z"/><path d="M5 19c2-5 5-8 9-10"/>',
		'box'       => '<path d="M12 3 3 7.5v9L12 21l9-4.5v-9L12 3z"/><path d="M3 7.5 12 12l9-4.5M12 12v9"/>',
		'arrow'     => '<path d="M5 12h14M13 6l6 6-6 6"/>',
		'down'      => '<path d="M12 5v14M6 13l6 6 6-6"/>',
		'external'  => '<path d="M14 4h6v6M20 4l-9 9M19 14v5a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>',
		'calc'      => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M8 7h8M8 12h.01M12 12h.01M16 12h.01M8 16h.01M12 16h.01M16 16h.01"/>',
		'chat'      => '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 21l1.9-5.4A8 8 0 1 1 21 12z"/>',
	);

	if ( ! isset( $p[ $name ] ) ) {
		return '';
	}

	return '<svg class="nspp-i" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $p[ $name ] . '</svg>';
}

/**
 * The sun that follows the Pidgin line, as on the PowerChina page.
 *
 * @return string
 */
function nspp_sun() {
	return '<svg class="nspp-sun" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="5" fill="currentColor"/><g stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 1.5v2.5M12 20v2.5M1.5 12h2.5M20 12h2.5M4.6 4.6l1.8 1.8M17.6 17.6l1.8 1.8M4.6 19.4l1.8-1.8M17.6 6.4l1.8-1.8"/></g></svg>';
}

/**
 * One call-to-action link.
 *
 * @param array<string,string> $btn   label, url, style, icon.
 * @param string               $extra Extra class.
 */
function nspp_button( $btn, $extra = '' ) {
	if ( empty( $btn['label'] ) || empty( $btn['url'] ) ) {
		return;
	}

	$style  = isset( $btn['style'] ) ? $btn['style'] : 'solid';
	$url    = $btn['url'];
	$anchor = ( '' !== $url && '#' === $url[0] );
	/* An off-site link opens in a new tab; an anchor or our own page does not. */
	$blank = ( ! $anchor && false === strpos( $url, 'novelsolar.com' ) );

	printf(
		'<a class="nspp-btn nspp-btn--%1$s %2$s" href="%3$s"%4$s>%5$s%6$s</a>',
		esc_attr( $style ),
		esc_attr( $extra ),
		esc_url( $url ),
		$blank ? ' target="_blank" rel="noopener"' : '',
		esc_html( $btn['label'] ),
		isset( $btn['icon'] ) ? nspp_icon( $btn['icon'] ) : ''
	);
}

/**
 * How many published products carry this brand tag.
 *
 * Asked before rendering the row so an empty brand gets the sentence written
 * for it rather than WooCommerce's "No products were found matching your
 * selection", which reads like a broken filter.
 *
 * @param string $tag product_tag slug.
 * @return int
 */
function nspp_partner_product_count( $tag ) {
	$q = new WP_Query(
		array(
			'post_type'              => 'product',
			'post_status'            => 'publish',
			'posts_per_page'         => 1,
			'fields'                 => 'ids',
			'ignore_sticky_posts'    => true,
			'no_found_rows'          => false,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'tax_query'              => array(
				array(
					'taxonomy' => 'product_tag',
					'field'    => 'slug',
					'terms'    => $tag,
				),
			),
		)
	);

	return (int) $q->found_posts;
}

/**
 * The brand's live product row.
 *
 * Goes through WooCommerce's own [products] shortcode, so the cards are the
 * same cards as the shop and stay in step with it. The brand tag is what the
 * sync writes (see novelsolar-bitrix-sync), so a new product reaches this row
 * on its own.
 *
 * @param string $tag   product_tag slug.
 * @param int    $limit Maximum cards.
 * @return string
 */
function nspp_partner_products( $tag, $limit = 8 ) {
	return do_shortcode(
		sprintf(
			'[products tag="%s" columns="4" limit="%d" orderby="date" order="DESC"]',
			esc_attr( $tag ),
			(int) $limit
		)
	);
}
