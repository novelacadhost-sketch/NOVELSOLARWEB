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
