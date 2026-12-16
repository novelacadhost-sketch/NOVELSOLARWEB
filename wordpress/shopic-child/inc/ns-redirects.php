<?php
/**
 * Permanent redirects and "gone" responses for old URLs.
 *
 * These 119 rules were exported from Yoast SEO Premium's redirect manager on
 * 2026-12-15, when that plugin's subscription lapsed and it could no longer be
 * updated. They live here so they are in git, need no licence and no plugin.
 *
 * To add one: append a line to $redirects (origin => destination), both as
 * paths with no leading or trailing slash. Test it with curl -I before relying
 * on it. Origins are matched case-insensitively, with or without a trailing
 * slash, and any query string is carried to the destination.
 *
 * Not carried over: Yoast Premium also created a redirect by itself whenever a
 * post's slug changed. That no longer happens; if you rename a live product or
 * page URL, add the old one here.
 *
 * One rule goes through a second hop on purpose, as it did before:
 * category/battery-maintenance -> category/maintenance -> category/blog/maintenance.
 *
 * @package shopic-child
 */

defined( 'ABSPATH' ) || exit;

/**
 * @return array{redirects: array<string,string>, gone: string[]}
 */
function novelsolar_redirect_rules() {
	$redirects = array(
		'service-cat/plantation' => 'service-cat/novel-solar',
		'service/solar-plants' => 'service/solar-panel',
		'service/solar-water-heater' => 'service/inverter-sales',
		'service/solar-wind' => 'service/battery-sales',
		'service/solar-wind-2' => 'service/inverter-repair',
		'service/solar-wind-3' => 'service/solar-energy-training',
		'service/solar-wind-4' => 'service/complete-solar-power',
		'service/solar-wind-5' => 'service/shs',
		'product-category/sunrays' => 'product-category/novelsolar',
		'product-category/solarpowereddevice/solarkit' => 'product-category/shs/solarkit',
		'pv-industry' => 'novelsolar-projects',
		'category/battery-maintenance' => 'category/maintenance',
		'the-importance-of-maintenance-and-cleaning-for-solar-panels-to-ensure-optimal-performance' => 'best-way-to-maintain-your-solar-panel-during-the-dry-rusty-season',
		'product/novel-solar-extreme-lithium-sg1260w' => 'product/lithium-sg1260w-novel-solar-generator',
		'product/3-5kw-24v-novel-hybrid-inverter' => 'product/3-2kw-24v-novel-hybrid-inverter',
		'product-category/solar-solutiions' => 'product-category/solar-solutions',
		'product/hisense-chest-freezer-198l' => 'product/hisense-chest-freezer-205l',
		'product/hithium-1kwh-solar-generator' => 'product/hthium-1kwh-solar-generator',
		'category/cctv-camera' => 'category/blog/cctv-camera',
		'category/general-topic' => 'category/blog/general-topic',
		'category/maintenance' => 'category/blog/maintenance',
		'category/pay-as-you-use' => 'category/blog/pay-as-you-use',
		'category/products' => 'category/blog/products',
		'category/protections' => 'category/blog/protections',
		'category/quote' => 'category/blog/quote',
		'category/seasons' => 'category/blog/seasons',
		'category/solar-panel' => 'category/blog/solar-panel',
		'category/solutions' => 'category/blog/solutions',
		'livoltek-shop' => 'livoltekshop',
		'product/189l-hisense-freezer' => 'product/hisense-189l-chest-freezer',
		'product/240l-hisense-freezer' => 'product/hisense-240l-chest-freezer',
		'product/12ah-12v-novelsolar-smf-battery' => 'product/12v-12ah-novelsolar-battery',
		'product/7ah-12v-novelsolar-dry-cell-battery' => 'product/12v-7ah-novelsolar-battery',
		'product/100ah-12v-itel-lithium-battery-1280wh' => 'product/itel-100ah-12v-lithium-battery',
		'product/100ah-12v-livoltek-lithium-battery' => 'product/livoltek-12-v-100ah-lithium-battery',
		'product/10kwh-48v-itel-lithium-battery-51-2v-200ah-10240wh-48v-standing' => 'product/itel-10-24kwh-48v-lifepo4-battery',
		'product/2-5kwh-24v-itel-lithium-battery-25-6v-100ah-2560wh-24v-wall' => 'product/itel-24v-2-56kwh-lifepo4-battery',
		'product/200ah-12v-livoltek-lithium-battery' => 'product/livoltek-12-v-200ah-li-ion-battery-model-blf-12200',
		'product/5kwh-24v-itel-lithium-battery-51-2v-100ah-5120wh-24v-standing' => 'product/itel-5-12kwh-24v-lifepo4-battery',
		'product/5kwh-48v-itel-lithium-battery-ist-51-2v-100ah-5120wh-48v-standing' => 'product/itel-5-12kwh-48v-lifepo4-battery',
		'product/5kwh-48v-livoltek-lithium-batterystandalone' => 'product/livoltek-5-kw-li-ion-battery-storage-system',
		'product/220ah-12v-novelsolar-tubular-battery' => 'product/220ah-novel-tubular-battery',
		'product/230ah-12v-novelsolar-tubular-battery' => 'product/novel-solar-tubular-batteries',
		'product/manual-distilled-water-pump-2' => 'product/manual-distilled-water-pump',
		'product/automatic-distilled-water-pump' => 'product/auto-distilled-water-pump',
		'product/30a-12-24v-livoltek-mppt-scc' => 'product/livoltek-30a-12-24v-mppt-solar-charge-controller',
		'product/60a-12v-24v-livoltek-mppt-scc' => 'product/livoltek-60a-12-24v-mppt-solar-charge-controller',
		'product/tv-ecko-socket' => 'product/tv-socket',
		'product/2-gang-switch-2' => 'product/2-gang-switch',
		'product/5kw-5kwh-48v-livoltek-all-in-one-solar-system-5kw-inverter5kwh-lithium-batteryacessories' => 'product/livoltek-ipower-hes5kw-hybrid-all-in-one-solar-generator',
		'product/10kva-96v-novelsolar-indian-hybrid-inverter' => 'product/10kva-96v-novel-indian-series-inverter',
		'product/12kw-48v-itel-hybrid-inverter-1-phase-ip54-16kw-pv-mppt-x2' => 'product/itel-12-kw-48v-hybrid-solar-inverter',
		'product/1kva-12v-novelsolar-hybrid-inverter-yellow-series' => 'product/novel-solar-1kva-inverter',
		'product/3-2kw-24v-novelsolar-hybrid-inverter' => 'product/3-2kw-24v-novel-hybrid-inverter',
		'product/3-5kw-24v-500vdc-livoltek-hybrid-inverter' => 'product/livoltek-3-5kw-24v-500vdc-hybrid-inverter',
		'product/3-6kw-24v-yinergy-hybrid-inverter' => 'product/yinergy-3-6kw-24v-hybrid-inverter',
		'product/3kw-24v-itel-hybrid-inverter' => 'product/itel3kwhybridinverter',
		'product/4-2kw-24v-novelsolar-hybrid-inverter' => 'product/4-2kw-24v-novel-hybrid-inverter',
		'product/4kw-24v-itel-hybrid-inverter-1-phase-ip54' => 'product/itel-4kw-24v-hybrid-solar-inverter',
		'product/5kva-48v-novelsolar-indian-hybrid-inverter' => 'product/5kva-48v-novel-indian-series-inverter',
		'product/6-2kw-48v-livoltek-hybrid-inverter' => 'product/livoltek-6-2kw-hybrid-inverter-48v-500vdc',
		'product/6kw-48v-itel-hybrid-inverter-ip54-8kw-pv-mppt-x1' => 'product/itel-6kw-48v-hybrid-solar-inverter',
		'product/8kw-48v-itel-hybrid-inverter' => 'product/itel-8kw-48v-solar-hybrid-inverter',
		'product/1kva-12v-novelsolar-indian-inverter' => 'product/1kva-novelsolar-inverter',
		'product/1000w-novelsolar-power-inverter-without-charger' => 'product/1000w-power-inverter',
		'product/200w-novelsolar-floodlight-new' => 'product/200w-novelsolar-floodlight',
		'product/double-panel-floodlight-hanger-galvanize' => 'product/double-panel-floodlight-hanger',
		'product/single-panel-solar-floodlight-hanger-galvanized' => 'product/single-panel-floodlight-hanger',
		'product/16a-single-pole-ac-breaker-2' => 'product/16a-single-pole-ac-breaker',
		'product/40a-ac-output-protector' => 'product/40a-ac-output-protection',
		'product/40a-ac-input-protector' => 'product/40a-ac-input-protection',
		'product/100a-knife-switch-with-indicator-2' => 'product/100a-knife-switch-with-indicator',
		'product/100a-knife-switch-without-indicator-2' => 'product/100a-knife-switch-without-indicator',
		'product/200a-knife-switch-with-indicator-2' => 'product/200a-knife-switch-with-indicator',
		'product/32a-ac-breaker-single-pole-2' => 'product/32a-ac-breaker-single-pole',
		'product/32a-dc-breaker-single-pole' => 'product/32a-single-pole-dc-breaker',
		'product/63a-single-pole-ac-breaker-2' => 'product/63a-single-pole-ac-breaker',
		'product/63a-single-pole-dc-breaker-2' => 'product/63a-single-pole-dc-breaker',
		'product/timer-2' => 'product/timer',
		'product/ac-surge-protection-2-pole-2' => 'product/ac-surge-protection-2-pole',
		'product/dc-surge-protection-3-pole-2' => 'product/dc-surge-protection-3-pole',
		'product/bluetti-ac180-solar-generator' => 'product/bluetti-ac180-portable-power-station',
		'product/bluetti-eb3a-solar-generator' => 'product/bluetti-eb3a-portable-power-station',
		'product/1250w-novelsolar-generator' => 'product/sg1250-solar-generator',
		'product/1260w-novelsolar-generator' => 'product/lithium-sg1260w-novel-solar-generator',
		'product/1kw-hithium-solar-generator' => 'product/hthium-1kwh-solar-generator',
		'product/2kw-hithium-solar-generator' => 'product/hithium-heroee-2-solar-generator',
		'product/2-5mm-3-core-ac-cable' => 'product/2-5mm-3core-ac-cable',
		'product/2-5mm-4-core-ac-cable' => 'product/2-5mm-4core-ac-cable',
		'product/4mm-4-core-ac-cable-2' => 'product/4mm-4-core-ac-cable',
		'product/6mm-4-core-ac-cable-2' => 'product/6mm-4-core-ac-cable',
		'product/10mm-2-core-dc-cable-2' => 'product/10mm-2-core-dc-cable',
		'product/16mm-2-core-dc-cable-2' => 'product/16mm-2-core-dc-cable',
		'product/16mm-single-core-dc-cable-2' => 'product/16mm-single-core-dc-cable',
		'product/25mm-single-core-dc-cable-2' => 'product/25mm-single-core-dc-cable',
		'product/4mm-2-core-dc-cable-2' => 'product/4mm-2-core-dc-cable',
		'product/6mm-2-core-dc-cable-2' => 'product/6mm-2-core-dc-cable',
		'product/2-5mm-2-core-dc-cable' => 'product/2-5mm-2core-dc-cable',
		'product/1-5kw-12v-haisic-hybrid-inverter' => 'product/haisic-hs-pv1000-12-1-5kw-12v-hybrid-solar-inverter-mppt',
		'product/30a-12v-24v-novelsolar-mppt-scc' => 'product/30a-12-24v-mppt-solar-charge-controller',
		'product/60a-12v-48v-novelsolar-heatsink-rohs-mppt-scc' => 'product/60a-mppt-novelsolar-charge-controllerrohs',
		'about-us-3' => 'about-us',
		'cart-2' => 'cart',
		'checkout-3' => 'checkout',
		'my-account-2' => 'my-account',
		'product/novel-solar-20000mah-power-bank-2' => 'product/novel-solar-20000mah-solar-power-bank-4-cables',
		'product-category/streetlight-2' => 'product-category/streetlight',
		'product-category/solarpowereddevice/streetlight' => 'product-category/streetlight',
		'product-category/specialisedsolarproduct/streetlight' => 'product-category/streetlight',
		'product/livoltek-blf51-5-51-2-v-100-ah-lifepo%e2%82%84-battery-system' => 'product/livoltek-blf51-5-51-2-v-100-ah-lifepo4-battery-system',
		'abeg-who-dey-use-%e2%82%a692k-every-30-days-to-power-sleep-i-get-gist-%f0%9f%98%ad' => 'abeg-who-dey-use-92k-every-30-days-to-power-sleep-i-get-gist',
		'2025/04/24/how-to-choose-the-right-freezer-for-your-home-95l-vs-144l-vs-205l' => 'how-to-choose-the-right-solar-freezer-for-your-home-189l-vs-205l-vs-240l-comparison',
		'2025/02/25/how-a-barber-went-from-losing-customers-to-doubling-his-profits-without-fuel-or-nepa-worries' => 'how-many-times-has-nepa-taken-light-in-the-last-7-days',
		'2025/02/25/how-many-times-has-nepa-taken-light-in-the-last-7-days' => 'how-many-times-has-nepa-taken-light-in-the-last-7-days',
		'2025/07/01/abeg-who-dey-use-%e2%82%a692k-every-30-days-to-power-sleep-i-get-gist-%f0%9f%98%ad' => 'abeg-who-dey-use-92k-every-30-days-to-power-sleep-i-get-gist',
		// Added 2026-12-16 from Search Console 404s: old Novel inverter URLs.
		'product/novel-solar-5kva-hybrid-inverter' => 'product/5kva-48v-novel-indian-series-inverter',
		'product/7-2kw-48v-novel-hybrid-inverter' => 'product/8kw-48v-2c-novelsolar-hybrid-inverter-2027-model',
	);

	// Answered with 410 Gone: these URLs are deliberately dead, not moved.
	$gone = array(
		'hhjhjhkh',
		'cdabcnbcnb',
		'vxvvvxvxvvxvxv',
		'about-us-2-2/services-2/material-engineering',
	);

	return array( 'redirects' => $redirects, 'gone' => $gone );
}

/**
 * Work out the request path, lower-cased, trimmed of slashes. Returns an array
 * of the raw and the percent-decoded forms, since a few origins were stored
 * encoded (the naira sign, an emoji).
 *
 * @return string[]
 */
function novelsolar_redirect_request_paths() {
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
	$home = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	$path = trim( strtolower( $path ), '/' );
	if ( '' !== $home && 0 === strpos( $path, $home . '/' ) ) {
		$path = substr( $path, strlen( $home ) + 1 );
	}
	return array_unique( array( $path, strtolower( rawurldecode( $path ) ) ) );
}

function novelsolar_maybe_redirect() {
	if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : 'GET';
	if ( 'GET' !== $method && 'HEAD' !== $method ) {
		return;
	}

	$paths = novelsolar_redirect_request_paths();
	if ( '' === $paths[0] ) {
		return;
	}

	$rules  = novelsolar_redirect_rules();
	$target = null;
	foreach ( $paths as $path ) {
		if ( in_array( $path, $rules['gone'], true ) ) {
			status_header( 410 );
			nocache_headers();
			header( 'Content-Type: text/html; charset=utf-8' );
			header( 'X-Robots-Tag: noindex' );
			echo '<!doctype html><meta charset="utf-8"><title>Gone</title><p>This page has been removed. <a href="' . esc_url( home_url( '/' ) ) . '">Go to the home page</a>.</p>';
			exit;
		}
		if ( isset( $rules['redirects'][ $path ] ) ) {
			$target = $rules['redirects'][ $path ];
			break;
		}
	}

	// Old dated blog URLs (/2025/04/24/post-name/) lost their date; send them to /post-name/.
	// Checked after the exact rules so the two hand-written dated ones above win.
	if ( null === $target && preg_match( '#^20[0-9]{2}/(?:0[1-9]|1[0-2])/(?:0[1-9]|[12][0-9]|3[01])/([^/?]+)$#', $paths[0], $m ) ) {
		$target = $m[1];
	}

	if ( null === $target ) {
		return;
	}

	$dest  = home_url( '/' . $target . '/' );
	$query = isset( $_SERVER['QUERY_STRING'] ) ? (string) wp_unslash( $_SERVER['QUERY_STRING'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	if ( '' !== $query ) {
		$dest .= '?' . $query;
	}
	// Our own list, so the destination is trusted: wp_redirect, not wp_safe_redirect.
	wp_redirect( $dest, 301, 'NovelSolar' ); // phpcs:ignore WordPress.Security.SafeRedirect
	exit;
}
add_action( 'init', 'novelsolar_maybe_redirect', 1 );
