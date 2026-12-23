<?php
/**
 * Theme functions and definitions.
 */

/**
 * SEO: Semantic heading hierarchy (H1/p) & fallback image alt attributes.
 */
add_filter( 'elementor/widget/render_content', 'ns_seo_fix_elementor_headings', 20, 2 );
function ns_seo_fix_elementor_headings( $content, $widget ) {
    if ( is_admin() || ! is_object( $widget ) || ! method_exists( $widget, 'get_name' ) ) {
        return $content;
    }
    $name = $widget->get_name();

    if ( $name === 'shopic-site-logo' && strpos( $content, 'site-title' ) !== false ) {
        $content = preg_replace(
            '/<h1(\s+class="site-title"[^>]*)>(.*?)<\/h1>/is',
            '<p$1>$2</p>',
            $content
        );
    }

    $is_wc_archive = ( function_exists( 'is_shop' ) && is_shop() )
        || ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() );

    if ( $name === 'shopic-breadcrumb' && ! is_front_page() && ! is_singular() && ( $is_wc_archive || is_home() || is_archive() || is_search() ) ) {
        $content = preg_replace(
            '/<div(\s+class="shopic-woocommerce-title"[^>]*)>(.*?)<\/div>/is',
            '<h1$1>$2</h1>',
            $content,
            1
        );
    }

    return $content;
}

add_action( 'template_redirect', 'ns_seo_single_post_h1_buffer' );
function ns_seo_single_post_h1_buffer() {
    if ( is_admin() || ! is_singular( 'post' ) ) {
        return;
    }
    ob_start( function( $html ) {
        return preg_replace(
            '/<h2(\s+class="[^"]*\bentry-title\b[^"]*")>(.*?)<\/h2>/is',
            '<h1$1>$2</h1>',
            $html,
            1
        );
    } );
}

add_filter( 'wp_get_attachment_image_attributes', 'ns_seo_fallback_image_alt', 20, 3 );
function ns_seo_fallback_image_alt( $attr, $attachment, $size ) {
    if ( ! empty( $attr['alt'] ) ) {
        return $attr;
    }
    global $product, $post;
    $fallback = '';
    if ( isset( $product ) && is_a( $product, 'WC_Product' ) ) {
        $fallback = $product->get_name();
    } elseif ( isset( $post ) && is_a( $post, 'WP_Post' ) && in_array( $post->post_type, array( 'product', 'post' ), true ) ) {
        $fallback = get_the_title( $post->ID );
    } elseif ( is_object( $attachment ) && ! empty( $attachment->post_parent ) && get_post_type( $attachment->post_parent ) === 'product' ) {
        $fallback = get_the_title( $attachment->post_parent );
    } elseif ( is_object( $attachment ) && ! empty( $attachment->post_title ) ) {
        $title = $attachment->post_title;
        if ( ! preg_match( '/^(IMG[_-]|WhatsApp|ChatGPT|Gemini_Generated|Untitled|\d+$)/i', $title ) ) {
            $fallback = $title;
        }
    }
    if ( $fallback !== '' ) {
        $attr['alt'] = trim( wp_strip_all_tags( $fallback ) );
    }
    return $attr;
}

// 5. Suppress WooCommerce duplicate BreadcrumbList JSON-LD (Yoast outputs canonical BreadcrumbList)
add_filter( 'woocommerce_structured_data_breadcrumblist', '__return_empty_array' );

// 6. Performance: prevent plugins (e.g. novelsolar-fulfilment) from exposing the admin bar to guests
add_filter( 'show_admin_bar', function( $show ) {
    return is_user_logged_in() ? $show : false;
}, 999 );

// 7. Performance: disable lazy-loading on site logo & primary product hero image (LCP)
add_filter( 'wp_get_attachment_image_attributes', function( $attr, $attachment, $size ) {
    if ( is_admin() ) {
        return $attr;
    }
    $cls = isset( $attr['class'] ) ? $attr['class'] : '';
    $is_logo = ( strpos( $cls, 'custom-logo' ) !== false );
    $is_product_hero = ( function_exists( 'is_product' ) && is_product()
        && is_object( $attachment ) && (int) get_post_thumbnail_id() === (int) $attachment->ID
        && strpos( $cls, 'wp-post-image' ) !== false );
    if ( $is_logo || $is_product_hero ) {
        if ( strpos( $cls, 'no-lazyload' ) === false ) {
            $attr['class'] = trim( $cls . ' no-lazyload skip-lazy' );
        }
        unset( $attr['loading'] );
        if ( $is_product_hero ) {
            $attr['fetchpriority'] = 'high';
        }
    }
    return $attr;
}, 30, 3 );

/**
 * Shop sidebar: list the merchandising categories only.
 *
 * product_cat holds 40+ terms and most are legacy — duplicates that differ by
 * a single letter ("Charge Controller" beside "Charge Controllers"), brand
 * folders, and catch-alls like "All Solar Product". Listing all of them makes
 * the sidebar unreadable and splits one search across two URLs.
 *
 * These are the twelve the Nuxt shop used. shared/productCategories.ts in the
 * NovelSolar repo is the merchandising decision; keep this list in step with
 * it. Solar Solutions is the thirteenth and has no Nuxt equivalent: it is the
 * parent of the complete-system bundles (tubular, lithium, Indian series,
 * generator, sachet), which the Nuxt shop never sold.
 *
 * Matched on NAME, not id, for the reason recorded in that same file: these
 * sections were once deleted from Bitrix and re-added, which gave every one of
 * them a new id. Names survived that; ids did not. A name that stops resolving
 * drops out of the list rather than breaking it.
 */
/**
 * The merchandising categories, in the order they are shown.
 *
 * Shared by the sidebar widget filter and the preview's product cards so the
 * two cannot drift. Matched on NAME, not id: these sections were once deleted
 * from Bitrix and re-added, which gave every one of them a new id.
 *
 * @return string[] Category names.
 */
function novelsolar_merchandising_category_names() {
	return array(
		'Solar Panels',
		'Inverters',
		'Batteries',
		'Charge Controllers',
		'Lighting',
		'Appliances',
		'Electrical Accessories',
		'CCTV & Security',
		'Solar Kits',
		'Solar Pumps',
		'Electric Mobility',
		'Accessories',
		'Solar Solutions',
	);
}

/**
 * The same list as term ids, in merchandising order.
 *
 * A name that no longer resolves drops out rather than breaking the list.
 * Resolved once per request: get_term_by() is cached by WordPress, but the
 * htmlentities() retry is not free and this runs per product card.
 *
 * @return int[] Term ids, possibly empty.
 */
function novelsolar_merchandising_term_ids() {
	static $ids = null;

	if ( null !== $ids ) {
		return $ids;
	}

	$ids = array();
	foreach ( novelsolar_merchandising_category_names() as $name ) {
		$term = get_term_by( 'name', $name, 'product_cat' );
		if ( ! $term ) {
			$term = get_term_by( 'name', htmlentities( $name, ENT_QUOTES, 'UTF-8' ), 'product_cat' );
		}
		if ( $term ) {
			$ids[] = (int) $term->term_id;
		}
	}

	return $ids;
}

function novelsolar_shop_category_widget_args( $args ) {
	$ids = novelsolar_merchandising_term_ids();

	// Never hand back an empty include: that would list every category again,
	// which is the opposite of the failure you want from a curation filter.
	if ( empty( $ids ) ) {
		return $args;
	}

	$args['include']      = $ids;
	$args['orderby']      = 'include';
	$args['hierarchical'] = 0;
	$args['depth']        = 1;

	return $args;
}
add_filter( 'woocommerce_product_categories_widget_args', 'novelsolar_shop_category_widget_args' );

/**
 * Keep the checkout Order Notes field hidden.
 *
 * It was hidden by the Checkout Field Editor plugin, which also carried a
 * second, hand-typed pickup-branch dropdown. That list had gone stale - it
 * still offered Ikeja, Sangotedo and Kano, all closed, and was missing six
 * branches that are open - and it asked the customer for a branch a second
 * time, in free text with no Bitrix id, so the answer could not resolve a
 * warehouse or reach a branch manager. The plugin was deactivated; the
 * branch question is now asked once, by novelsolar-order-bridge, whose list
 * is generated from app/utils/locations.ts and sends the iblock 28 id.
 * Hiding order notes was the only other thing that plugin did.
 */
add_filter( 'woocommerce_enable_order_notes_field', '__return_false' );

/**
 * Homepage promo slider behaviour.
 *
 * The slides and their styling live in the Elementor template; only the script
 * is here. Loaded site-wide on purpose rather than on is_front_page(): the
 * slider sits in a HEADER template, so where it renders is a display condition
 * someone can change in Elementor, and a conditional enqueue would then fail
 * silently. The script does nothing when the markup is absent.
 */
function novelsolar_enqueue_promo_slider() {
	$rel = '/assets/ns-slider.js';
	$abs = get_stylesheet_directory() . $rel;
	if ( ! file_exists( $abs ) ) {
		return;
	}
	wp_enqueue_script(
		'novelsolar-promo-slider',
		get_stylesheet_directory_uri() . $rel,
		array(),
		filemtime( $abs ),
		true
	);

	$css_rel = '/assets/ns-slider.css';
	$css_abs = get_stylesheet_directory() . $css_rel;
	if ( file_exists( $css_abs ) ) {
		wp_enqueue_style(
			'novelsolar-promo-slider',
			get_stylesheet_directory_uri() . $css_rel,
			array(),
			filemtime( $css_abs )
		);
	}
}
add_action( 'wp_enqueue_scripts', 'novelsolar_enqueue_promo_slider' );

/**
 * Partner intro pages — /powerchina/, /hithium/, /itel/, /livoltek/,
 * /yinergy/, /haisic/ rendered from inc/ns-partner-data.php instead of their
 * Elementor content. Remove this block to put the Elementor pages back.
 */
require_once __DIR__ . '/inc/ns-partners.php';

/**
 * Stock wording — In stock / Low stock / Out of stock, never a number.
 */
require_once __DIR__ . '/inc/ns-stock-wording.php';

/**
 * Redirects for old URLs (moved here from Yoast SEO Premium, 2026-12-15).
 */
require_once __DIR__ . '/inc/ns-redirects.php';

/**
 * /llms.txt for AI assistants (replaces Yoast's auto-generated one).
 */
require_once __DIR__ . '/inc/ns-llms.php';

/**
 * Extra robots.txt rules (compare and wishlist action links).
 */
require_once __DIR__ . '/inc/ns-robots.php';

// [ns_year] shortcode for the footer copyright line.
require_once __DIR__ . '/inc/ns-year.php';

// Hide the Klaviyo sign-up popup on the cart and checkout.
require_once __DIR__ . '/inc/ns-klaviyo.php';

// novelsolar.com/raffledraw sends people to the party raffle form on the app.
require_once __DIR__ . '/inc/ns-raffle.php';

// Header search suggestions: title matches first, then description matches.
require_once __DIR__ . '/inc/ns-search.php';

// Optional keg add-on (checkbox) on the 5 litre distilled water.
require_once __DIR__ . '/inc/ns-keg.php';

// Bitrix24 call tracker snippet (public pages, not staff).
require_once __DIR__ . '/inc/ns-bitrix-tracker.php';

/**
 * Storefront preview — in-progress styling for opted-in staff only.
 * See preview/README.md. Delete this block to remove it entirely.
 */
if ( file_exists( __DIR__ . "/preview/preview.php" ) ) {
    require_once __DIR__ . "/preview/preview.php";
}
