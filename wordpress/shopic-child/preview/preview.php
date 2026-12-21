<?php
/**
 * Novel Solar — storefront preview gate.
 *
 * Serves in-progress storefront styling and WooCommerce template overrides to
 * opted-in staff only. Every other visitor gets the live site, unchanged.
 *
 * Deliberately NOT a second child theme. shopic-child's functions.php carries
 * real work (the Yoast/H1 fixes, image-alt fallbacks, LCP
 * tweaks) and its theme mods hold the customizer logo and shopic's options; a
 * separate theme would start without any of it. Gating inside the one child
 * theme keeps all of that and makes going live a file move.
 *
 * Install: drop this folder in as wp-content/themes/shopic-child/preview/ and
 * add one line to the end of shopic-child/functions.php:
 *
 *     require_once __DIR__ . '/preview/preview.php';
 *
 * Turn on:  /shop/?novel_preview=1      Turn off: /shop/?novel_preview=0
 * Remove entirely: delete that require line. The folder then does nothing.
 *
 * @package shopic-child
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'NSP_PREVIEW_LOADED' ) ) {
	return;
}
define( 'NSP_PREVIEW_LOADED', true );

define( 'NSP_PREVIEW_COOKIE', 'novel_storefront_preview' );
define( 'NSP_PREVIEW_PARAM', 'novel_preview' );
define( 'NSP_PREVIEW_DIR', __DIR__ );

/**
 * May this viewer turn the preview on at all?
 *
 * The capability is the boundary, not the cookie: anyone could set a cookie.
 * `edit_pages` is held by Editors and Administrators and deliberately NOT by
 * the novelsolar_agent or Order Fulfilment roles.
 */
function nsp_preview_allowed() {
	return is_user_logged_in() && current_user_can( 'edit_pages' );
}

/**
 * Is the preview on for this request?
 *
 * Capability AND an explicit opt-in, so staff see the live site by default and
 * cannot mistake in-progress work for what customers are getting. Front end
 * only — wp-admin keeps the real theme so the Themes screen stays honest.
 */
function nsp_preview_active() {
	static $active = null;

	if ( null !== $active ) {
		return $active;
	}

	if ( is_admin() || ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) ) {
		$active = false;
		return $active;
	}

	$active = nsp_preview_public() || nsp_preview_staff();

	return $active;
}

/**
 * Has the storefront been switched on for everyone?
 *
 * One autoloaded option, `nsp_public`:
 *   off     (default) staff-only preview, as before
 *   on      every front-end visitor gets the new storefront
 *   canary  only a request carrying ?nsp_canary=1 gets it, so the public
 *           path can be tested as a logged-out visitor before anyone else
 *           can see it
 *
 * Switch:  wp option update nsp_public on  && wp litespeed-purge all
 * Back:    wp option update nsp_public off && wp litespeed-purge all
 * The purge matters: pages already cached for guests keep the look they were
 * built with (public cache TTL here is a week) until it is purged.
 */
function nsp_preview_public() {
	static $public = null;

	if ( null !== $public ) {
		return $public;
	}

	$mode = get_option( 'nsp_public', 'off' );

	if ( 'on' === $mode ) {
		$public = true;
	} elseif ( 'canary' === $mode ) {
		$public = isset( $_GET['nsp_canary'] );
	} else {
		$public = false;
	}

	return $public;
}

/**
 * A staff member who opted in with the cookie. Distinct from public mode: this
 * is the only case that needs the badge and the no-cache headers.
 */
function nsp_preview_staff() {
	return nsp_preview_allowed() && ! empty( $_COOKIE[ NSP_PREVIEW_COOKIE ] );
}

/**
 * Handle ?novel_preview=1 / =0.
 *
 * On `init`, which is before any output, so setcookie() is safe. The $_COOKIE
 * superglobal is updated too, because the browser's cookie does not exist on
 * the request that sets it and the rest of THIS page must already see it.
 */
add_action( 'init', 'nsp_preview_handle_toggle' );
function nsp_preview_handle_toggle() {
	if ( ! isset( $_GET[ NSP_PREVIEW_PARAM ] ) || ! nsp_preview_allowed() ) {
		return;
	}

	$on = '1' === sanitize_text_field( wp_unslash( $_GET[ NSP_PREVIEW_PARAM ] ) );

	setcookie(
		NSP_PREVIEW_COOKIE,
		$on ? '1' : '',
		$on ? time() + DAY_IN_SECONDS : time() - 3600,
		COOKIEPATH ? COOKIEPATH : '/',
		COOKIE_DOMAIN,
		is_ssl(),
		true
	);

	if ( $on ) {
		$_COOKIE[ NSP_PREVIEW_COOKIE ] = '1';
	} else {
		unset( $_COOKIE[ NSP_PREVIEW_COOKIE ] );
	}
}

/**
 * A preview response must never be cached — publicly or privately.
 *
 * LiteSpeed on this site has cache-priv = 1, so it caches logged-in users
 * privately, per user. Without this the preview would be served from a stale
 * private copy and a CSS change would look like it did nothing. The public
 * cache is built from logged-out requests, which never see the preview, so a
 * visitor cannot be served preview HTML either way.
 */
add_action( 'template_redirect', 'nsp_preview_no_cache', 0 );
function nsp_preview_no_cache() {
	// Public mode is the normal site and must stay cacheable.
	if ( ! nsp_preview_active() || nsp_preview_public() ) {
		return;
	}

	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}

	do_action( 'litespeed_control_set_nocache', 'novel storefront preview' );
	nocache_headers();
}

/**
 * Load the preview stylesheet after everything else.
 *
 * Priority 999 so it wins over shopic, shopic-child and Elementor without
 * needing !important on every rule. Version is the file's mtime, so an edit is
 * picked up without a manual cache bust.
 */
add_action( 'wp_enqueue_scripts', 'nsp_preview_enqueue', 999 );
function nsp_preview_enqueue() {
	if ( ! nsp_preview_active() ) {
		return;
	}

	$file = NSP_PREVIEW_DIR . '/style.css';
	if ( ! file_exists( $file ) ) {
		return;
	}

	wp_enqueue_style(
		'novel-storefront-preview',
		get_stylesheet_directory_uri() . '/preview/style.css',
		array(),
		(string) filemtime( $file )
	);
}

/**
 * Serve WooCommerce templates from preview/woocommerce/ when they exist.
 *
 * Checked before the theme's own copy and before WooCommerce's, so a template
 * can be reworked without touching the live one. A template not present here
 * falls through to normal resolution, which is what makes this incremental.
 */
add_filter( 'woocommerce_locate_template', 'nsp_preview_locate_template', 10, 3 );
function nsp_preview_locate_template( $template, $template_name, $template_path ) {
	if ( ! nsp_preview_active() ) {
		return $template;
	}

	$candidate = NSP_PREVIEW_DIR . '/woocommerce/' . ltrim( $template_name, '/' );

	return file_exists( $candidate ) ? $candidate : $template;
}

/**
 * Shop archive: products a page, sidebar composition, one category a card.
 */
require_once NSP_PREVIEW_DIR . '/shop.php';

/**
 * Blog index: excerpts, not four complete articles.
 */
require_once NSP_PREVIEW_DIR . '/blog.php';

/**
 * body.novel-preview, so preview CSS can scope itself and nothing leaks if a
 * rule is ever copied into the live stylesheet by accident.
 */
add_filter( 'body_class', 'nsp_preview_body_class' );
function nsp_preview_body_class( $classes ) {
	if ( nsp_preview_active() ) {
		$classes[] = 'novel-preview';
	}

	return $classes;
}

/**
 * A corner badge, because the whole hazard of a preview mode is forgetting it
 * is on and reporting a bug that no customer can see. Only the previewer gets
 * it; it is never in a cached page.
 */
add_action( 'wp_footer', 'nsp_preview_badge', 999 );
function nsp_preview_badge() {
	// Once the storefront is public there is nothing to warn staff about.
	if ( ! nsp_preview_active() || nsp_preview_public() ) {
		return;
	}

	$off = esc_url( add_query_arg( NSP_PREVIEW_PARAM, '0' ) );
	?>
	<style>
		/* Kept here rather than in preview/style.css so the badge still looks
		   like itself if that stylesheet ever fails to load - forgetting the
		   preview is on is the hazard this badge exists to prevent. A style
		   block rather than a style attribute because it needs a media query:
		   the phone layout has a 76px fixed bottom bar, and at bottom:16px the
		   badge sat on top of it, covering a menu item. */
		#nsp-preview-badge {
			position: fixed;
			left: 16px;
			bottom: 16px;
			z-index: 99999;
			display: flex;
			align-items: center;
			gap: 10px;
			padding: 8px 12px;
			border-radius: 9999px;
			background: #002888;
			color: #fff;
			font: 600 12px/1 system-ui, sans-serif;
			box-shadow: 0 6px 20px rgba(0, 0, 0, .25);
		}

		#nsp-preview-badge a {
			color: #fff;
			text-decoration: underline;
		}

		@media (max-width: 1024px) {
			#nsp-preview-badge { bottom: 88px; }
		}
	</style>
	<div id="nsp-preview-badge">
		<span>Storefront preview — only you can see this</span>
		<a href="<?php echo $off; ?>">turn off</a>
	</div>
	<?php
}
