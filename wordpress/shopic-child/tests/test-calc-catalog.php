<?php
/**
 * Parser tests for the calculator's component catalogue.
 *
 * Runs the REAL ns_calc_parse_inverter() / ns_calc_parse_battery() over the
 * live catalogue fixture (tests/catalog-fixture.tsv) plus named expectations,
 * so a parsing change is checked against the names the shop actually carries.
 *
 * Run: php tests/test-calc-catalog.php [--list]
 */

define( 'ABSPATH', __DIR__ );
require_once __DIR__ . '/../inc/ns-calc-catalog.php';

$pass = 0;
$fail = 0;

function check( $label, $got, $want ) {
	global $pass, $fail;
	if ( $got === $want ) {
		$pass++;
		return;
	}
	$fail++;
	echo "FAIL: {$label}\n  got:  " . var_export( $got, true ) . "\n  want: " . var_export( $want, true ) . "\n";
}

// ---------------------------------------------------------------- inverters

$inverter_cases = array(
	// name                                                 VA  volts
	array( '3.5KVA/24V FELICITY INVERTER IVPS',           3500,  24 ),
	array( '6.2KW/48V NOVELSOLAR HYBRID INVERTER',        6200,  48 ),
	array( '1100VA/12V NOVELSOLAR INVERTER',              1100,  12 ),
	array( 'SUKAM 900VA/12V INVERTER',                     900,  12 ),
	array( '2KVA/12V 500VDC NOVELSOLAR HYBRID INVERTER',  2000,  12 ),
	array( '10KVA/180V SPECTRA INVERTER',                10000, 180 ),
	array( '10KVA/96V NOVELSOLAR INDIAN HYBRID INVERTER', 10000, 96 ),
	array( 'Haisic-HS-PV6000w-48V-Hybrid-Inverter-LCD-Screen', 6000, 48 ),
	array( '6KW/48V ITEL HYBRID INVERTER (IP54, 8KW PV, MPPT x1)', 6000, 48 ),
	array( '3.5KW/24V 500VDC LIVOLTEK HYBRID INVERTER',   3500,  24 ),
	array( '2KW/12V Novel Hybrid Inverter',               2000,  12 ),
);
foreach ( $inverter_cases as $case ) {
	$got = ns_calc_parse_inverter( $case[0] );
	check( "inverter VA: {$case[0]}",    $got ? $got['va'] : null,    $case[1] );
	check( "inverter volts: {$case[0]}", $got ? $got['volts'] : null, $case[2] );
}

// Must NOT be offered as a standalone inverter.
$inverter_rejects = array(
	'2KW HITHIUM SOLAR GENERATOR',
	'BLUETTI AC500 Inverter',
	'5KW/5KWH/48V LIVOLTEK ALL IN ONE SOLAR SYSTEM (5KW INVERTER+5KWH LITHIUM BATTERY+ACESSORIES)',
	'300WH ITEL POWER GO PRO',
	'1000W SUOER POWER INVERTER WITH CHARGER',   // no stated system voltage
	'500W GS POWER INVERTER WITHOUT CHARGER',    // no stated system voltage
	'220AH/12V NOVELSOLAR TUBULAR BATTERY',
	'30A SUOER BATTERY CHARGER',
);
foreach ( $inverter_rejects as $name ) {
	check( "inverter rejected: {$name}", ns_calc_parse_inverter( $name ), null );
}

// ---------------------------------------------------------------- batteries

$battery_cases = array(
	// name                                           kwh    volts  kind        series_ok
	array( '5KWH/48V FELICITY LITHIUM BATTERY',        5.0,    48,  'lithium',  false ),
	array( '220AH/12V NOVELSOLAR TUBULAR BATTERY',     2.64,   12,  'tubular',  true  ),
	array( '230AH/12V NOVELSOLAR TUBULAR BATTERY',     2.76,   12,  'tubular',  true  ),
	array( '100AH/12V ITEL LITHIUM BATTERY (1280WH)',  1.2,    12,  'lithium',  false ),
	array( '2.5KWH/24V ITEL LITHIUM BATTERY (25.6V + 100AH + 2560WH + 24V + WALL)', 2.5, 24, 'lithium', false ),
	array( '60AH/12V HZ SOLAR LITHIUM BATTERY (0.8KWH/12V)', 0.72, 12, 'lithium', false ),
	array( '17.5KWH/48V NOVELSOLAR LITHIUM BATTERY',  17.5,    48,  'lithium',  false ),
	array( '200AH/12V FIVESTAR LITHIUM BATTERY',       2.4,    12,  'lithium',  false ),
);
foreach ( $battery_cases as $case ) {
	$got = ns_calc_parse_battery( $case[0] );
	check( "battery kwh: {$case[0]}",    $got ? $got['kwh'] : null,       $case[1] );
	check( "battery volts: {$case[0]}",  $got ? $got['volts'] : null,     $case[2] );
	check( "battery kind: {$case[0]}",   $got ? $got['kind'] : null,      $case[3] );
	check( "battery series: {$case[0]}", $got ? $got['series_ok'] : null, $case[4] );
}

$battery_rejects = array(
	'BATTERY GAUGE',
	'30A SUOER BATTERY CHARGER',
	'BATTERY EQUALIZER 48V',
	'AUTOMATIC DISTILLED WATER PUMP',
	'7AH/6V PRUDENT BATTERY',          // standby cell, under the storage floor
	'26AH/12V CROCS BATTERY',          // 0.31 kWh, under the floor
	'4.5AH/12V QASA BATTERY',
	'200AH/12V QUANTA BATTERY',        // big enough, but not a stated deep-cycle type
	'100AH/12V CROCS BATTERY',         // standby cell
	'65AH/12V VINTAGE BATTERY',
	'Haisic HS-LD4000W Lithium-ion Battery',   // no stated capacity/voltage pair
	'LIVOLTEK BLF51-5 51.2 V 100 Ah LiFePO₄ Battery System',
	'3.5KVA/24V FELICITY INVERTER IVPS',
);
foreach ( $battery_rejects as $name ) {
	check( "battery rejected: {$name}", ns_calc_parse_battery( $name ), null );
}

// ------------------------------------------------- sweep the live fixture

$fixture = __DIR__ . '/catalog-fixture.tsv';
$stats   = array( 'INV' => array( 0, 0 ), 'BAT' => array( 0, 0 ) );
$unparsed = array();

if ( file_exists( $fixture ) ) {
	foreach ( file( $fixture, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) as $line ) {
		$cols = explode( "\t", $line );
		if ( count( $cols ) < 4 ) {
			continue;
		}
		list( $kind, $id, $price, $name ) = $cols;
		$spec = ( 'INV' === $kind ) ? ns_calc_parse_inverter( $name ) : ns_calc_parse_battery( $name );
		if ( $spec ) {
			$stats[ $kind ][0]++;
			// Nothing absurd may escape the parser.
			if ( 'INV' === $kind ) {
				check( "sane inverter VA #{$id}",    $spec['va'] >= 100 && $spec['va'] <= 60000, true );
				check( "sane inverter volts #{$id}", in_array( $spec['volts'], array( 12, 24, 48, 96, 180, 192, 240 ), true ), true );
			} else {
				check( "sane battery kwh #{$id}",   $spec['kwh'] >= 0.6 && $spec['kwh'] <= 40, true );
				check( "sane battery volts #{$id}", in_array( $spec['volts'], array( 12, 24, 48 ), true ), true );
				check( "deep cycle only #{$id}",    in_array( $spec['kind'], array( 'lithium', 'tubular' ), true ), true );
			}
		} else {
			$stats[ $kind ][1]++;
			$unparsed[] = "{$kind} {$id} {$name}";
		}
	}
} else {
	echo "NOTE: fixture missing, live sweep skipped\n";
}

echo "\n--- live fixture ---\n";
echo "inverters parsed {$stats['INV'][0]}, left out {$stats['INV'][1]}\n";
echo "batteries parsed {$stats['BAT'][0]}, left out {$stats['BAT'][1]}\n";

if ( in_array( '--list', $argv, true ) ) {
	echo "\n--- left out ---\n" . implode( "\n", $unparsed ) . "\n";
}

echo "\n{$pass} passed, {$fail} failed\n";
exit( $fail > 0 ? 1 : 0 );
