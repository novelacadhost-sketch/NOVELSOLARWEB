<?php
/**
 * Solar Load Calculator — live component catalogue.
 *
 * Builds the inverter and battery lists the calculator offers as a
 * "core components only" alternative to a complete package.
 *
 * Sizes are read from the product NAME, which on this catalogue is a
 * reliable convention ("3.5KVA/24V ... INVERTER", "5KWH/48V ... BATTERY",
 * "220AH/12V ... TUBULAR BATTERY"). A product whose name does not state
 * both a capacity and a system voltage is left out rather than guessed at:
 * an undersized inverter or a half-size battery bank is worse than no
 * suggestion at all.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Nominal kWh below which a battery is a standby cell, not storage. */
if ( ! defined( 'NS_CALC_MIN_BATTERY_KWH' ) ) {
	define( 'NS_CALC_MIN_BATTERY_KWH', 0.6 );
}

/**
 * Upper-case a product name and normalise the separators the size patterns rely on.
 *
 * @param string $name Raw product name.
 * @return string
 */
function ns_calc_normalise_name( $name ) {
	$text = html_entity_decode( (string) $name, ENT_QUOTES, 'UTF-8' );
	$text = strtoupper( $text );
	$text = str_replace( array( '–', '—' ), '-', $text );
	$text = preg_replace( '/(\d),(\d)/', '$1$2', $text );
	$text = preg_replace( '/\s+/', ' ', $text );

	return trim( $text );
}

/**
 * Apparent power an inverter can carry, and the battery voltage it runs on.
 *
 * Measured in VA so it can be compared with the VA figure the calculator shows
 * the customer. A kW-rated hybrid is read as that many VA, which understates it
 * slightly and so errs towards a larger inverter.
 *
 * @param string $name Product name.
 * @return array|null { va, volts, rating } or null when the name does not say.
 */
function ns_calc_parse_inverter( $name ) {
	$text = ns_calc_normalise_name( $name );

	if ( false === strpos( $text, 'INVERTER' ) ) {
		return null;
	}
	foreach ( array( 'SOLAR GENERATOR', 'POWER STATION', 'POWER GO', 'ALL IN ONE', 'ALL-IN-ONE', 'PORTABLE' ) as $excluded ) {
		if ( false !== strpos( $text, $excluded ) ) {
			return null;
		}
	}
	if ( ! preg_match( '/(\d+(?:\.\d+)?)\s*(KVA|KW|VA|W)\s*[\/\-]\s*(\d+(?:\.\d+)?)\s*V\b/', $text, $m ) ) {
		return null;
	}

	$value = (float) $m[1];
	$unit  = $m[2];
	$volts = (int) round( (float) $m[3] );

	if ( $value <= 0 || $volts <= 0 ) {
		return null;
	}

	$va = ( 'KVA' === $unit || 'KW' === $unit ) ? $value * 1000 : $value;

	return array(
		'va'     => (int) round( $va ),
		'volts'  => $volts,
		'rating' => $m[1] . $unit . '/' . $volts . 'V',
	);
}

/**
 * Nominal storage, voltage and chemistry of a storage battery.
 *
 * Only deep-cycle batteries qualify. A dry-cell or SMF battery is a standby
 * cell: it carries a size in its name like any other, but daily cycling ruins
 * it, so it must never be offered as solar storage.
 *
 * Chemistry also has to match the depth-of-discharge the customer chose, since
 * the kWh the calculator asks for is already sized for it — a tubular bank
 * sized against an 80% figure would hold barely half the backup promised.
 *
 * Lithium packs carry their own BMS and are paralleled, never series-wired to
 * reach a higher bank voltage; tubular strings are. `series_ok` carries that.
 *
 * @param string $name Product name.
 * @return array|null { kwh, volts, kind, series_ok, rating } or null.
 */
function ns_calc_parse_battery( $name ) {
	$text = ns_calc_normalise_name( $name );

	foreach ( array( 'CHARGER', 'GAUGE', 'EQUALIZER', 'PUMP', 'RACK', 'TROLLEY', 'CABLE', 'INVERTER' ) as $excluded ) {
		if ( false !== strpos( $text, $excluded ) ) {
			return null;
		}
	}
	if ( ! preg_match( '/(\d+(?:\.\d+)?)\s*(KWH|AH)\s*[\/\-]\s*(\d+(?:\.\d+)?)\s*V\b/', $text, $m ) ) {
		return null;
	}

	$value = (float) $m[1];
	$unit  = $m[2];
	$volts = (int) round( (float) $m[3] );

	if ( $value <= 0 || $volts <= 0 ) {
		return null;
	}

	$kwh = ( 'KWH' === $unit ) ? $value : ( $value * $volts / 1000 );

	if ( $kwh < NS_CALC_MIN_BATTERY_KWH ) {
		return null;
	}

	$lithium = ( false !== strpos( $text, 'LITHIUM' ) || false !== strpos( $text, 'LIFEPO' ) || false !== strpos( $text, 'LFP' ) );
	$tubular = ( false !== strpos( $text, 'TUBULAR' ) || false !== strpos( $text, 'GEL' ) );

	if ( ! $lithium && ! $tubular ) {
		return null;
	}

	return array(
		'kwh'       => round( $kwh, 3 ),
		'volts'     => $volts,
		'kind'      => $lithium ? 'lithium' : 'tubular',
		'series_ok' => ! $lithium,
		'rating'    => $m[1] . ( 'KWH' === $unit ? 'kWh' : 'Ah' ) . '/' . $volts . 'V',
	);
}

/**
 * Published, in-stock products of a shop category.
 *
 * Takes the grouped category name first, then falls back to every category
 * whose name contains $keyword. The Bitrix sync's "group categories" setting
 * decides which exists: with it on there is one "Inverters" term, with it off
 * the old per-section terms ("Inverter", "Hybrid Inverter", "Power Inverter"
 * and so on) hold the products instead. Without the fallback, turning that
 * setting off would empty this block with no other sign.
 *
 * @param string $category_name Grouped category name.
 * @param string $keyword       Lowercase substring identifying the ungrouped terms.
 * @return WC_Product[]
 */
function ns_calc_products_in_category( $category_name, $keyword ) {
	if ( ! function_exists( 'wc_get_products' ) ) {
		return array();
	}

	$slugs = array();
	$term  = get_term_by( 'name', $category_name, 'product_cat' );
	if ( $term && ! is_wp_error( $term ) && $term->count > 0 ) {
		$slugs[] = $term->slug;
	} else {
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'name__like' => $keyword,
				'hide_empty' => true,
			)
		);
		if ( is_array( $terms ) ) {
			foreach ( $terms as $found ) {
				$slugs[] = $found->slug;
			}
		}
	}

	if ( ! $slugs ) {
		return array();
	}

	$products = wc_get_products(
		array(
			'status'       => 'publish',
			'stock_status' => 'instock',
			'limit'        => -1,
			'category'     => $slugs,
		)
	);

	return is_array( $products ) ? $products : array();
}

/**
 * Inverters and batteries the calculator can size a core system from.
 *
 * @return array { inverters: array, batteries: array }
 */
function ns_calc_component_catalog() {
	$inverters = array();
	$batteries = array();

	foreach ( ns_calc_products_in_category( 'Inverters', 'invert' ) as $product ) {
		$spec = ns_calc_parse_inverter( $product->get_name() );
		if ( ! $spec ) {
			continue;
		}
		$inverters[] = array(
			'id'     => $product->get_id(),
			'title'  => $product->get_name(),
			'url'    => get_permalink( $product->get_id() ),
			'price'  => (float) $product->get_price(),
			'va'     => $spec['va'],
			'volts'  => $spec['volts'],
			'rating' => $spec['rating'],
		);
	}

	foreach ( ns_calc_products_in_category( 'Batteries', 'batter' ) as $product ) {
		$spec = ns_calc_parse_battery( $product->get_name() );
		if ( ! $spec ) {
			continue;
		}
		$batteries[] = array(
			'id'       => $product->get_id(),
			'title'    => $product->get_name(),
			'url'      => get_permalink( $product->get_id() ),
			'price'    => (float) $product->get_price(),
			'kwh'      => $spec['kwh'],
			'volts'    => $spec['volts'],
			'kind'     => $spec['kind'],
			'seriesOk' => $spec['series_ok'],
			'rating'   => $spec['rating'],
		);
	}

	usort(
		$inverters,
		static function ( $a, $b ) {
			return ( $a['va'] === $b['va'] ) ? ( $a['price'] <=> $b['price'] ) : ( $a['va'] <=> $b['va'] );
		}
	);
	usort(
		$batteries,
		static function ( $a, $b ) {
			return ( $a['kwh'] === $b['kwh'] ) ? ( $a['price'] <=> $b['price'] ) : ( $a['kwh'] <=> $b['kwh'] );
		}
	);

	return array(
		'inverters' => $inverters,
		'batteries' => $batteries,
	);
}

/* -------------------------------------------------------------------------
 * Complete packages.
 *
 * These were 21 WooCommerce post ids written by hand, which is how three of
 * them came to point at deleted products and how the storage figures drifted
 * away from what the bundles actually contain. They are read from the
 * catalogue instead.
 *
 * Two sources, in order of trust:
 *   1. the product NAME, which states the inverter rating on every bundle and
 *      the pack size on the lithium ones ("3.2KW ... (5KWH LFP)");
 *   2. the "Components:" table in the description, which lists the battery and
 *      its quantity ("230Ah NovelSolar Tubular Battery 4") -- the only place a
 *      tubular bundle's storage is written down.
 *
 * A bundle that yields neither is left out rather than guessed at.
 * ---------------------------------------------------------------------- */

define( 'NS_CALC_MIN_PACKAGE_KWH', 0.3 );
define( 'NS_CALC_MIN_PACKAGE_W', 100 );

/**
 * Titles that look like a package. Checked against the NAME only, so a passing
 * mention in a description cannot pull an accessory in.
 */
function ns_calc_package_name_patterns() {
	return array( 'COMPLETE SOLAR', 'SOLAR GENERATOR', 'ALL IN ONE', 'ALL-IN-ONE', 'POWER STATION', 'SOLAR KIT', 'POWER TANK' );
}

/**
 * Names that match a pattern above but are not a package: spare packs sold for
 * an all-in-one, and streetlights, which are "all in one" in a different sense.
 */
function ns_calc_package_name_excludes() {
	return array( 'BATTERY', 'STREETLIGHT', 'EXPANSION', 'EXTRA' );
}

/**
 * Whether a product name looks like a complete package.
 *
 * @param string $name Product name.
 * @return bool
 */
function ns_calc_looks_like_package( $name ) {
	$text = ns_calc_normalise_name( $name );

	foreach ( ns_calc_package_name_excludes() as $bad ) {
		if ( false !== strpos( $text, $bad ) ) {
			return false;
		}
	}
	foreach ( ns_calc_package_name_patterns() as $pattern ) {
		if ( false !== strpos( $text, $pattern ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Continuous watts a package supports, from its leading rating.
 *
 * KVA is apparent power and is derated at 0.8 power factor; kW already states
 * real power. The old table used roughly 0.85, so these figures are slightly
 * lower, which moves a given load onto the next bundle up rather than down.
 *
 * @param string $name Product name.
 * @return float|null
 */
function ns_calc_package_watts( $name ) {
	if ( ! preg_match( '/(\d+(?:\.\d+)?)\s*(KVA|KW|VA|W)\b/', ns_calc_normalise_name( $name ), $m ) ) {
		return null;
	}
	$value = (float) $m[1];

	if ( 'KVA' === $m[2] ) {
		return $value * 1000 * 0.8;
	}
	if ( 'VA' === $m[2] ) {
		return $value * 0.8;
	}
	if ( 'KW' === $m[2] ) {
		return $value * 1000;
	}
	return $value;
}

/**
 * Usable-capacity figure of a package, in kWh.
 *
 * @param string $name        Product name.
 * @param string $description Product description, tags already stripped.
 * @return float|null
 */
function ns_calc_package_kwh( $name, $description ) {
	// 1. The name, where the lithium bundles and the all-in-ones state the pack.
	if ( preg_match( '/(\d+(?:\.\d+)?)\s*(KWH|WH)\b/', ns_calc_normalise_name( $name ), $m ) ) {
		$value = (float) $m[1];
		return ( 'KWH' === $m[2] ) ? $value : $value / 1000;
	}

	$text = ns_calc_normalise_name( $description );

	// 2. The components table, which is where a tubular bundle's batteries are.
	$start = strpos( $text, 'COMPONENTS:' );
	if ( false !== $start ) {
		$end   = strpos( $text, 'TECHNICAL FEATURES', $start );
		$table = ( false === $end ) ? substr( $text, $start ) : substr( $text, $start, $end - $start );

		if ( preg_match( '/(\d+(?:\.\d+)?)\s*KWH\b[A-Z \/()+.-]*?BATTERY\s+(\d+)\b/', $table, $m ) ) {
			return (float) $m[1] * (int) $m[2];
		}
		if ( preg_match( '/(\d+(?:\.\d+)?)\s*AH\s*(?:\/\s*(\d+(?:\.\d+)?)\s*V)?[A-Z \/()+.-]*?BATTERY\s+(\d+)\b/', $table, $m ) ) {
			$volts = ( '' !== $m[2] ) ? (float) $m[2] : 12.0;
			return (float) $m[1] * $volts * (int) $m[3] / 1000;
		}
	}

	// 3. A power station is its own battery, so its size sits in the prose.
	if ( preg_match( '/(\d+(?:\.\d+)?)\s*KWH\b[A-Z0-9 \/()+.-]{0,24}?BATTERY/', $text, $m ) ) {
		return (float) $m[1];
	}
	return null;
}

/**
 * How the package is described in the recommendation list.
 *
 * @param string $name        Product name.
 * @param string $description Product description.
 * @return string
 */
function ns_calc_package_type( $name, $description ) {
	$title = ns_calc_normalise_name( $name );
	$text  = $title . ' ' . substr( ns_calc_normalise_name( $description ), 0, 900 );

	$chemistry = '';
	if ( false !== strpos( $text, 'TUBULAR' ) ) {
		$chemistry = 'Tubular';
	} elseif ( false !== strpos( $text, 'LFP' ) || false !== strpos( $text, 'LIFEPO' ) || false !== strpos( $text, 'LITHIUM' ) ) {
		$chemistry = 'Lithium';
	} elseif ( false !== strpos( $text, 'DRY CELL' ) ) {
		$chemistry = 'Dry Cell';
	}

	if ( false !== strpos( $title, 'COMPLETE SOLAR' ) ) {
		return $chemistry ? 'Complete Solar System (' . $chemistry . ')' : 'Complete Solar System';
	}
	if ( false !== strpos( $title, 'POWER STATION' ) ) {
		return 'Portable Power Station';
	}
	if ( false !== strpos( $title, 'SOLAR KIT' ) ) {
		return 'Solar Kit';
	}
	return $chemistry ? 'Solar Generator (' . $chemistry . ')' : 'Solar Generator';
}

/**
 * Load rating and storage of one package.
 *
 * @param string $name        Product name.
 * @param string $description Product description, tags already stripped.
 * @return array|null { max_w, kwh, type } or null when the product does not say.
 */
function ns_calc_parse_package( $name, $description ) {
	if ( ! ns_calc_looks_like_package( $name ) ) {
		return null;
	}

	$watts = ns_calc_package_watts( $name );
	$kwh   = ns_calc_package_kwh( $name, $description );
	if ( null === $watts || null === $kwh ) {
		return null;
	}
	if ( $watts < NS_CALC_MIN_PACKAGE_W || $kwh < NS_CALC_MIN_PACKAGE_KWH ) {
		return null;
	}

	return array(
		'max_w' => (int) round( $watts ),
		'kwh'   => round( $kwh, 2 ),
		'type'  => ns_calc_package_type( $name, $description ),
	);
}

/**
 * Published, in-stock products whose title looks like a package.
 *
 * Matched on post_title in one query rather than by category: the bundles sit
 * across several categories and at least one ("12KW Complete Solar System") is
 * not in the lithium bundle category at all, while the categories themselves
 * hold plenty of products that are not packages.
 *
 * @return WC_Product[]
 */
function ns_calc_package_products() {
	global $wpdb;

	if ( ! function_exists( 'wc_get_product' ) || ! isset( $wpdb ) ) {
		return array();
	}

	$clauses = array();
	$values  = array();
	foreach ( ns_calc_package_name_patterns() as $pattern ) {
		$clauses[] = 'post_title LIKE %s';
		$values[]  = '%' . $wpdb->esc_like( $pattern ) . '%';
	}

	$sql = "SELECT ID FROM {$wpdb->posts}
		WHERE post_type = 'product' AND post_status = 'publish'
		AND ( " . implode( ' OR ', $clauses ) . ' )
		ORDER BY ID ASC';

	$ids = $wpdb->get_col( $wpdb->prepare( $sql, $values ) ); // phpcs:ignore WordPress.DB
	if ( ! $ids ) {
		return array();
	}

	$products = array();
	foreach ( $ids as $id ) {
		$product = wc_get_product( (int) $id );
		if ( $product && 'publish' === $product->get_status() && $product->is_in_stock() ) {
			$products[] = $product;
		}
	}
	return $products;
}

/**
 * Complete packages the calculator can recommend, smallest first.
 *
 * @return array
 */
function ns_calc_package_catalog() {
	$packages = array();

	foreach ( ns_calc_package_products() as $product ) {
		$description = wp_strip_all_tags( $product->get_description() );
		$spec        = ns_calc_parse_package( $product->get_name(), $description );
		if ( ! $spec ) {
			continue;
		}
		$packages[] = array(
			'id'    => $product->get_id(),
			'title' => $product->get_name(),
			'url'   => get_permalink( $product->get_id() ),
			'price' => (float) $product->get_price(),
			'maxW'  => $spec['max_w'],
			'kwh'   => $spec['kwh'],
			'type'  => $spec['type'],
		);
	}

	usort(
		$packages,
		function ( $a, $b ) {
			if ( $a['maxW'] === $b['maxW'] ) {
				return ( $a['kwh'] === $b['kwh'] ) ? ( $a['price'] <=> $b['price'] ) : ( $a['kwh'] <=> $b['kwh'] );
			}
			return $a['maxW'] <=> $b['maxW'];
		}
	);

	return $packages;
}
