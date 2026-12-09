<?php
/**
 * Runs the real package parser over a dump of the live catalogue.
 *
 * Checks it against the 21 hand-written entries it replaces, so a difference
 * is a reviewed decision rather than a surprise, and sweeps every published
 * candidate to confirm nothing absurd gets through.
 *
 * php tests/test-calc-packages.php [--list]
 */

define( 'ABSPATH', __DIR__ );
require_once __DIR__ . '/../inc/ns-calc-catalog.php';

$passed = 0;
$failed = 0;

function check( $label, $got, $want ) {
	global $passed, $failed;
	$ok = is_float( $want ) ? ( null !== $got && abs( (float) $got - $want ) < 0.011 ) : ( $got === $want );
	if ( $ok ) {
		$passed++;
		return;
	}
	$failed++;
	echo "FAIL  $label\n      got:  " . var_export( $got, true ) . "\n      want: " . var_export( $want, true ) . "\n";
}

/* ---------------------------------------------------------------- watts --- */

$watt_cases = array(
	array( '1.1kVA Complete Solar System',                       880.0 ),
	array( '2kva Complete solar system',                        1600.0 ),
	array( 'Novelsolar 2.4KVA Complete Solar System (2.5KWH LFP)', 1920.0 ),
	array( 'Novelsolar 10.2KVA Complete Solar System',          8160.0 ),
	array( '1.5KW Complete Solar System (200Ah/12V LFP)',       1500.0 ),
	array( 'Novelsolar 12KW Complete Solar System (15KWH LFP)', 12000.0 ),
	array( 'Itel 3600W/8000Wh all in one solar generator',       3600.0 ),
	array( 'KD Bundle - 500W Complete Solar System',              500.0 ),
);
foreach ( $watt_cases as $case ) {
	check( "package watts: {$case[0]}", ns_calc_package_watts( $case[0] ), $case[1] );
}

/* ------------------------------------------------------------------ kwh --- */

// Name first: a lithium bundle and an all-in-one both state their pack.
check( 'kwh from name (KWH)', ns_calc_package_kwh( 'Novelsolar 3.2KW Complete Solar System (5KWH LFP)', '' ), 5.0 );
check( 'kwh from name (Wh)', ns_calc_package_kwh( 'Itel 3600W/8000Wh all in one solar generator', '' ), 8.0 );
check( 'kwh from name (decimal)', ns_calc_package_kwh( 'Novelsolar 12KW Complete Solar System (17.5KWH LFP)', '' ), 17.5 );
// "3.2KW" must not be read as a kWh figure.
check( 'kw in name is not kwh', ns_calc_package_kwh( '3.2KW Complete Solar System', '' ), null );

// Components table: the only place a tubular bundle's storage is written.
$tubular = 'Components: Product Quantity 4.2KVA Hybrid Inverter 1 230Ah NovelSolar Tubular Battery 2 430W Mono Solar Panel 6 Solar Panel Rack 3 Technical Features: 4.2KVA Hybrid Inverter';
check( 'kwh from table (Ah x qty)', ns_calc_package_kwh( '4.2kva Complete Solar System', $tubular ), 5.52 );

$four = 'Components: Product Quantity 6.2KVA Hybrid Inverter 1 230Ah NovelSolar Tubular Battery 4 430W Mono Solar Panel 8 Technical Features:';
check( 'kwh from table (4 batteries)', ns_calc_package_kwh( 'Novelsolar 6.2KVA Complete Solar System', $four ), 11.04 );

$lfp_table = 'Components: Product Quantity 1.5KW Hybrid Inverter 1 200Ah/12V Lithium Battery 1 225W Mono Solar Panel 4 Technical Features:';
check( 'kwh from table (Ah/V stated)', ns_calc_package_kwh( 'Complete Solar System', $lfp_table ), 2.4 );

$dry = 'Components: Product Quantity 500W Power Inverter 1 65Ah Dry Cell Battery 1 100W Mono Solar Panel 2 Technical Features:';
check( 'kwh from table (dry cell)', ns_calc_package_kwh( 'KD Bundle - Complete Solar System', $dry ), 0.78 );

// A power station is its own battery, so the figure is in the prose.
$station = 'Components: Product Quantity 2000W Power Station 1 500W Mono Solar Panel 2 Technical Features: 2.2KWh LiFePO4 Battery High-efficiency storage';
check( 'kwh from prose', ns_calc_package_kwh( 'Power Station 2000W Solar Generator', $station ), 2.2 );

// Nothing anywhere stays null rather than becoming a guess.
check( 'kwh unstated stays null', ns_calc_package_kwh( '2KW HITHIUM SOLAR GENERATOR', 'Silent, zero-emission portable solar generator with a built-in battery bank.' ), null );

/* ------------------------------------------------------------ discovery --- */

$is_package = array(
	'1.1kVA Complete Solar System'                  => true,
	'Novelsolar 12KW Complete Solar System'         => true,
	'2KW HITHIUM SOLAR GENERATOR'                   => true,
	'Itel 3600W/8000Wh all in one solar generator'  => true,
	'Power Station 2000W Solar Generator'           => true,
	'CAFINI 1108 SOLAR KIT'                         => true,
	// Not packages, though the words appear.
	'5KWH LIVOLTEK EXTRA LITHIUM BATTERY (FOR 5KW+5KWH/48V LIVOLTEK ALL-IN-ONE)' => false,
	'400W YUXI ALL-IN-ONE STREETLIGHT'              => false,
	'60W FELICITY ALL IN ONE STREETLIGHT'           => false,
	'BLUETTI B300 expansion battery'                => false,
	'3.5KVA/24V FELICITY INVERTER IVPS'             => false,
	'220AH/12V NOVELSOLAR TUBULAR BATTERY'          => false,
);
foreach ( $is_package as $name => $want ) {
	check( "looks like package: $name", ns_calc_looks_like_package( $name ), $want );
}

/* ----------------------------------------------------------------- type --- */

check( 'type tubular', ns_calc_package_type( '4.2kva Complete Solar System', $tubular ), 'Complete Solar System (Tubular)' );
check( 'type lithium', ns_calc_package_type( 'Novelsolar 3.2KW Complete Solar System (5KWH LFP)', '' ), 'Complete Solar System (Lithium)' );
check( 'type dry cell', ns_calc_package_type( 'KD Bundle - 500W Complete Solar System', $dry ), 'Complete Solar System (Dry Cell)' );
check( 'type station', ns_calc_package_type( 'Power Station 2000W Solar Generator', $station ), 'Portable Power Station' );

/* -------------------------------------------------- live catalogue sweep --- */

$fixture = __DIR__ . '/packages-fixture.tsv';
if ( ! file_exists( $fixture ) ) {
	echo "\n(no packages-fixture.tsv; skipping the live sweep)\n";
} else {
	// What the hand-written ladder claimed, for comparison. Differences are
	// listed, not asserted: several are corrections, recorded in the changelog.
	$ladder = array(
		8595 => array( 900, 2.4 ),   8627 => array( 1500, 2.5 ),  11386 => array( 2000, 1.0 ),
		8605 => array( 1600, 4.8 ),  8637 => array( 2000, 2.5 ),  8607 => array( 2200, 4.8 ),
		8639 => array( 3200, 5.0 ),  8642 => array( 3200, 7.5 ),  9451 => array( 3600, 8.0 ),
		8609 => array( 3600, 9.6 ),  8611 => array( 4200, 9.6 ),  8645 => array( 4200, 10.0 ),
		8617 => array( 5200, 14.4 ), 8647 => array( 7200, 15.0 ), 8613 => array( 6500, 19.2 ),
		8615 => array( 8500, 19.2 ), 8651 => array( 12000, 15.0 ), 8649 => array( 12000, 17.5 ),
	);

	$parsed = array();
	$lines  = file( $fixture, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
	foreach ( $lines as $line ) {
		$cols = explode( "\t", $line );
		if ( count( $cols ) < 6 ) {
			continue;
		}
		list( $id, $status, $stock, $price, $name, $desc ) = $cols;
		if ( 'publish' !== $status ) {
			continue;
		}
		$spec = ns_calc_parse_package( $name, $desc );
		if ( ! $spec ) {
			continue;
		}
		$parsed[ (int) $id ] = array( $spec, $name );

		check( "sane package watts #$id", $spec['max_w'] >= 100 && $spec['max_w'] <= 30000, true );
		check( "sane package kwh #$id", $spec['kwh'] >= 0.3 && $spec['kwh'] <= 60, true );
		check( "package has a type #$id", '' !== $spec['type'], true );
	}

	echo "\n--- live sweep ---\n";
	echo 'packages parsed: ' . count( $parsed ) . ' (hand-written ladder held ' . count( $ladder ) . ")\n";

	$lost = array_diff( array_keys( $ladder ), array_keys( $parsed ) );
	echo 'ladder entries no longer produced: ' . ( $lost ? implode( ', ', $lost ) : 'none' ) . "\n";
	$new = array_diff( array_keys( $parsed ), array_keys( $ladder ) );
	echo 'packages the ladder never had: ' . count( $new ) . "\n";

	$overstated = array();
	foreach ( $ladder as $id => $was ) {
		if ( ! isset( $parsed[ $id ] ) ) {
			continue;
		}
		if ( $parsed[ $id ][0]['kwh'] < $was[1] - 0.25 ) {
			$overstated[] = $id . ' (' . $was[1] . ' -> ' . $parsed[ $id ][0]['kwh'] . ' kWh)';
		}
	}
	echo 'ladder overstated storage on: ' . ( $overstated ? implode( ', ', $overstated ) : 'none' ) . "\n";

	if ( in_array( '--list', $argv, true ) ) {
		echo "\n";
		foreach ( $parsed as $id => $row ) {
			printf( "  %-6d %6dW %6.2fkWh  %-34s %s\n", $id, $row[0]['max_w'], $row[0]['kwh'], $row[0]['type'], substr( $row[1], 0, 46 ) );
		}
	}
}

echo "\n$passed passed, $failed failed\n";
exit( $failed > 0 ? 1 : 0 );
