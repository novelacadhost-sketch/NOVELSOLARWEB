<?php
/**
 * /llms.txt - a short, plain description of the site for AI assistants.
 *
 * Replaces the one Yoast generates, which picked a few random products, pasted
 * raw HTML into their descriptions and left out the shop, branches and contact
 * details. Yoast writes its own copy as a real file in the web root, which the web
 * server serves before WordPress runs, so its llms.txt setting must stay OFF (it
 * is, as of 2026-12-15); with it off this handler answers the request. It
 * would not win against that file if the setting were switched back on.
 *
 * Only facts that are true of the site as it stands: nothing here quotes a
 * price, a stock level or a delivery time, because those change and an
 * assistant repeating a stale one does harm. The branch list is read from the
 * order-bridge plugin's registry, so a new branch appears here by itself; if
 * that plugin is inactive the section is simply left out.
 *
 * @package shopic-child
 */

defined( 'ABSPATH' ) || exit;

function novelsolar_llms_category_lines() {
	$names = array(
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
		'Accessories',
		'Solar Solutions',
	);
	$lines = array();
	foreach ( $names as $name ) {
		$term = get_term_by( 'name', $name, 'product_cat' );
		$link = $term ? get_term_link( $term ) : '';
		if ( $term && ! is_wp_error( $link ) && $term->count > 0 ) {
			$lines[] = '- [' . $name . '](' . $link . ')';
		}
	}
	return $lines;
}

function novelsolar_llms_branch_lines() {
	if ( ! class_exists( 'NSOB_Branches' ) ) {
		return array();
	}
	$lines = array();
	foreach ( (array) NSOB_Branches::all() as $b ) {
		if ( empty( $b['name'] ) ) {
			continue;
		}
		$lines[] = '- ' . $b['name'] . ( ! empty( $b['address'] ) ? ': ' . rtrim( (string) $b['address'], '. ' ) . '.' : '' );
	}
	return $lines;
}

function novelsolar_llms_body() {
	$u = static function ( $path ) {
		return home_url( $path );
	};

	$out   = array();
	$out[] = '# Novel Solar';
	$out[] = '';
	$out[] = '> Novel Solar is a Nigerian solar energy company, headquartered in Ibadan, with over 30 branch outlets nationwide. It sells inverters, solar batteries, solar panels, charge controllers and complete solar systems for homes, offices and businesses, and installs, maintains and repairs them. Prices are in Nigerian naira (NGN).';
	$out[] = '';
	$out[] = 'This file is a short guide for AI assistants. For current prices and stock, always read the live product page: they change, and this file deliberately quotes none.';
	$out[] = '';

	$out[] = '## What Novel Solar does';
	$out[] = '- Sells solar panels, inverters, batteries (lithium, tubular and dry cell / SMF), charge controllers, lighting, appliances, electrical accessories, CCTV and complete solar systems.';
	$out[] = '- Installation and maintenance of panels, inverters and batteries.';
	$out[] = '- Inverter repair and servicing.';
	$out[] = '- Solar energy training.';
	$out[] = '- Sells its own NovelSolar-branded inverters, batteries and accessories, and is a partner of PowerChina, Hithium, Itel, Livoltek, Yinergy and Haisic.';
	$out[] = '';

	$out[] = '## Shop';
	$out[] = '- [Shop all products](' . $u( '/shop/' ) . ')';
	$cats = novelsolar_llms_category_lines();
	if ( $cats ) {
		$out = array_merge( $out, $cats );
	}
	$out[] = '- Each product page states the product name, price, specifications and whether it is in stock. Stock is shown as In stock, Low stock or Out of stock.';
	$out[] = '- Online orders are paid by card through Paystack, for collection at a branch or for delivery.';
	$out[] = '';

	$out[] = '## Tools and help';
	$out[] = '- [Solar load calculator](' . $u( '/calculator/' ) . '): enter appliances and hours of use to get the inverter size, battery storage and panel count a home needs, with matching products from the shop.';
	$out[] = '- [Request a quotation](' . $u( '/quotation-request/' ) . '): for a custom system or a larger project.';
	$out[] = '- [Frequently asked questions](' . $u( '/faq/' ) . '): cost of a solar system, dry cell versus tubular batteries, how long panels last, and more.';
	$out[] = '- [Blog](' . $u( '/blog-page/' ) . '): guides on choosing and maintaining solar equipment for Nigerian homes.';
	$out[] = '';

	$out[] = '## Brands';
	$out[] = '- [PowerChina](' . $u( '/powerchina/' ) . ')';
	$out[] = '- [Hithium](' . $u( '/hithium/' ) . ')';
	$out[] = '- [Itel](' . $u( '/itel/' ) . ')';
	$out[] = '- [Livoltek](' . $u( '/livoltek/' ) . ')';
	$out[] = '- [Yinergy](' . $u( '/yinergy/' ) . ')';
	$out[] = '- [Haisic](' . $u( '/haisic/' ) . ')';
	$out[] = '- [NovelSolar CCTV](' . $u( '/novelcctv/' ) . ')';
	$out[] = '';

	$out[] = '## Company';
	$out[] = '- [About Novel Solar](' . $u( '/about-us/' ) . ')';
	$out[] = '- [Branch outlets](' . $u( '/branch-outlet/' ) . '): the full list of branches, with addresses.';
	$out[] = '- [Become a partner](' . $u( '/become-a-partner/' ) . ')';
	$out[] = '- [Contact](' . $u( '/contact/' ) . ')';
	$out[] = '';

	$out[] = '## Contact';
	$out[] = '- Head office: Akinjide Plaza, No. 76, Adekunle Fajuyi Road, Ekotedo, Ibadan, Oyo State, Nigeria.';
	$out[] = '- Telephone: 08122615555 (support also on 08022119908).';
	$out[] = '- Email: sales@novelsolar.com and info@novelsolar.com.';
	$out[] = '- Business hours: Monday to Friday 08:00 to 17:30, Saturday 10:00 to 17:30 (Nigeria time).';
	$out[] = '';

	$branches = novelsolar_llms_branch_lines();
	if ( $branches ) {
		$out[] = '## Branches';
		$out   = array_merge( $out, $branches );
		$out[] = '';
	}

	$out[] = '## Optional';
	$out[] = '- [Sitemap](' . $u( '/sitemap_index.xml' ) . ')';
	$out[] = '';

	return implode( "\n", $out );
}

function novelsolar_maybe_serve_llms() {
	if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
		return;
	}
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$path = strtolower( trim( (string) wp_parse_url( $uri, PHP_URL_PATH ), '/' ) );
	if ( 'llms.txt' !== $path ) {
		return;
	}
	status_header( 200 );
	header( 'Content-Type: text/plain; charset=utf-8' );
	header( 'Cache-Control: public, max-age=3600' );
	header( 'X-Robots-Tag: noindex' );
	echo novelsolar_llms_body(); // phpcs:ignore WordPress.Security.EscapeOutput
	exit;
}
// Priority 20, not 1: the category links need WooCommerce's taxonomies, registered on init at 5.
add_action( 'init', 'novelsolar_maybe_serve_llms', 20 );
