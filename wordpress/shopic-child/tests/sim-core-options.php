<?php
/**
 * Simulation: what the "inverter + battery only" block would offer, across the
 * load range, using the live catalogue fixture. Mirrors the JS matcher.
 *
 * Run: php tests/sim-core-options.php
 */

define( 'ABSPATH', __DIR__ );
require_once __DIR__ . '/../inc/ns-calc-catalog.php';

$inverters = array();
$batteries = array();
foreach ( file( __DIR__ . '/catalog-fixture.tsv', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) as $line ) {
	list( $kind, $id, $price, $name ) = explode( "\t", $line );
	if ( 'INV' === $kind ) {
		$s = ns_calc_parse_inverter( $name );
		if ( $s ) {
			$inverters[] = array( 'id' => $id, 'title' => $name, 'price' => (float) $price ) + $s;
		}
	} else {
		$s = ns_calc_parse_battery( $name );
		if ( $s ) {
			$batteries[] = array( 'id' => $id, 'title' => $name, 'price' => (float) $price ) + $s;
		}
	}
}

function system_voltage( $va ) {
	if ( $va <= 1600 ) { return 12; }
	if ( $va <= 3800 ) { return 24; }
	return 48;
}

function pick_inverters( $list, $need_va, $sys_v ) {
	$fit = array_values( array_filter( $list, function ( $p ) use ( $need_va, $sys_v ) {
		return $p['volts'] === $sys_v && $p['va'] >= $need_va;
	} ) );
	if ( ! $fit ) { return array(); }
	$min = min( array_column( $fit, 'va' ) );
	$fit = array_values( array_filter( $fit, function ( $p ) use ( $min ) {
		return $p['va'] <= $min * 1.6;
	} ) );
	usort( $fit, function ( $a, $b ) { return $a['price'] <=> $b['price']; } );
	return array_slice( $fit, 0, 3 );
}

function pick_batteries( $list, $need_kwh, $sys_v, $want_kind ) {
	$out = array();
	foreach ( $list as $b ) {
		if ( $b['kind'] !== $want_kind ) { continue; }
		if ( 'lithium' === $b['kind'] ) {
			if ( $b['volts'] !== $sys_v ) { continue; }
			$series = 1;
		} else {
			if ( $sys_v % $b['volts'] !== 0 ) { continue; }
			$series = intdiv( $sys_v, $b['volts'] );
		}
		$per_string = $b['kwh'] * $series;
		$strings    = (int) max( 1, ceil( $need_kwh / $per_string ) );
		$qty        = $series * $strings;
		if ( $qty > 16 ) { continue; }
		$out[] = $b + array(
			'qty'      => $qty,
			'bankKwh'  => round( $qty * $b['kwh'], 2 ),
			'total'    => $qty * $b['price'],
		);
	}
	usort( $out, function ( $a, $b ) { return $a['total'] <=> $b['total']; } );
	return array_slice( $out, 0, 3 );
}

$scenarios = array(
	array( 'A few bulbs + fan',        150 ),
	array( 'Small flat',               450 ),
	array( 'TV, fridge, lights',       900 ),
	array( 'Family home',             2000 ),
	array( 'Large home',              4000 ),
	array( 'Big home + AC',           7000 ),
);

$kind = in_array( '--tubular', $argv, true ) ? 'tubular' : 'lithium';
echo "chemistry: {$kind}
";

foreach ( $scenarios as $s ) {
	list( $label, $total_w ) = $s;
	$daily_wh  = $total_w * 6;                 // 6 hours average use
	$dod       = ( 'lithium' === $kind ) ? 0.80 : 0.50;
	$batt_kwh  = ( $daily_wh / ( $dod * 0.9 ) ) / 1000;
	$inv_va    = round( $total_w * 1.2 );
	$sys_v     = system_voltage( $inv_va );

	printf( "\n=== %s — %dW load, %sVA inverter, %.1f kWh battery, %dV ===\n", $label, $total_w, number_format( $inv_va ), $batt_kwh, $sys_v );

	$inv = pick_inverters( $inverters, $inv_va, $sys_v );
	if ( ! $inv ) {
		echo "  INVERTER: none\n";
	}
	foreach ( $inv as $p ) {
		printf( "  INV  %-56s %6dVA  N%s
", substr( $p['title'], 0, 56 ), $p['va'], number_format( $p['price'] ) );
	}

	$bat = pick_batteries( $batteries, $batt_kwh, $sys_v, $kind );
	if ( ! $bat ) {
		echo "  BATTERY: none\n";
	}
	foreach ( $bat as $p ) {
		printf( "  BAT  %2dx %-54s %5.1fkWh  N%s\n", $p['qty'], substr( $p['title'], 0, 54 ), $p['bankKwh'], number_format( $p['total'] ) );
	}
}
