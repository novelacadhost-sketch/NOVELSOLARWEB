<?php
/**
 * Bitrix section name -> WooCommerce product category.
 *
 * GENERATED FILE - do not edit by hand.
 * Source:    shared/productCategories.ts
 * Regenerate: node scripts/generate-wp-category-map.mjs
 *
 * Keys are section names trimmed and lowercased; compare the same way.
 * This is the same grouping the Nuxt storefront shows, so both shops present
 * one taxonomy and no two categories compete for the same search term.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'fallback' => 'Accessories',
	// Not merchandise: these keep their own section name rather than
	// being swept into the fallback category.
	'excluded' => array(
		'services',
	),
	'sections' => array(
		'solar panel' => 'Solar Panels',
		'inverter' => 'Inverters',
		'hybrid inverter' => 'Inverters',
		'power inverter' => 'Inverters',
		'solar generator' => 'Inverters',
		'battery' => 'Batteries',
		'batteries' => 'Batteries',
		'battery charger' => 'Batteries',
		'charge controller' => 'Charge Controllers',
		'bulb & lamp' => 'Lighting',
		'floodlight' => 'Lighting',
		'streetlight' => 'Lighting',
		'appliances' => 'Appliances',
		'fan' => 'Appliances',
		'electrical accessories' => 'Electrical Accessories',
		'protective device' => 'Electrical Accessories',
		'cctv & security' => 'CCTV & Security',
		'solar kit' => 'Solar Kits',
		'solar pump' => 'Solar Pumps',
		'electric mobility' => 'Electric Mobility',
		'wire & cable' => 'Accessories',
		'rack & mounting' => 'Accessories',
		'voltage stabilizer' => 'Accessories',
		'power bank' => 'Accessories',
		'distilled water' => 'Accessories',
	),
);
