<?php
/**
 * Tests for brand tagging, run against the REAL methods on NSBS_Sync via
 * reflection, with a minimal WordPress stubbed underneath.
 *
 *   php tests/test-brand-tags.php
 *
 * The case that matters most is not the matching, it is that tagging leaves a
 * tag it does not own alone. Setting a product's CATEGORIES wholesale is what
 * emptied the partner pages in the first place; if this ever starts setting
 * tags the same way, somebody's hand-made tag disappears and these fail.
 */

error_reporting( E_ALL );

// ---------------------------------------------------------------- WP stubs --

$GLOBALS['settings']  = array( 'brand_tags' => 'yes' );
$GLOBALS['tag_terms'] = array();  // term_id => name
$GLOBALS['next_term'] = 100;

define( 'ABSPATH', __DIR__ );
define( 'NSBS_DIR', dirname( __DIR__ ) . '/' );
define( 'NSBS_META_ID', '_nsbs_bitrix_id' );
define( 'NSBS_META_HASH', '_nsbs_hash' );
define( 'NSBS_META_SOURCE_URL', '_nsbs_source_url' );
define( 'NSBS_META_STATUS', '_nsbs_status' );
define( 'NSBS_META_SET', '_nsbs_set_' );

class NSBS_Settings {
	public static function is( $key ) {
		return isset( $GLOBALS['settings'][ $key ] ) && 'yes' === $GLOBALS['settings'][ $key ];
	}
}

function is_wp_error( $t ) { return $t instanceof WP_Error_Stub; }
class WP_Error_Stub {}

function term_obj( $id, $name ) { return (object) array( 'term_id' => $id, 'name' => $name, 'slug' => strtolower( $name ) ); }

function get_term( $id, $tax ) {
	return isset( $GLOBALS['tag_terms'][ $id ] ) ? term_obj( $id, $GLOBALS['tag_terms'][ $id ] ) : null;
}
function get_term_by( $field, $value, $tax ) {
	foreach ( $GLOBALS['tag_terms'] as $id => $name ) {
		if ( strtolower( $name ) === strtolower( $value ) ) { return term_obj( $id, $name ); }
	}
	return false;
}
function wp_insert_term( $name, $tax ) {
	$id = $GLOBALS['next_term']++;
	$GLOBALS['tag_terms'][ $id ] = $name;
	return array( 'term_id' => $id );
}

/** Just enough of WC_Product for the tag path. */
class Fake_Product {
	public $tags = array();
	public function __construct( array $tags ) { $this->tags = $tags; }
	public function get_tag_ids() { return $this->tags; }
	public function set_tag_ids( $ids ) { $this->tags = array_values( $ids ); }
}

require_once NSBS_DIR . 'includes/class-nsbs-sync.php';

$pass = 0;
$fail = 0;
function check( $label, $got, $want ) {
	global $pass, $fail;
	$ok = ( $got === $want );
	$ok ? $pass++ : $fail++;
	printf( "%s  %s\n", $ok ? 'ok  ' : 'FAIL', $label );
	if ( ! $ok ) {
		echo "       want: " . var_export( $want, true ) . "\n       got:  " . var_export( $got, true ) . "\n";
	}
}

$sync   = ( new ReflectionClass( 'NSBS_Sync' ) )->newInstanceWithoutConstructor();
$apply  = new ReflectionMethod( 'NSBS_Sync', 'apply_brand_tags' );
$apply->setAccessible( true );

// ------------------------------------------------------- name -> brand ------

$cases = array(
	array( 'ITEL 5KVA Hybrid Inverter',               'Itel' ),
	array( 'Itel-500W Power Tank',                    'Itel' ),
	array( 'Hthium 1kWh Solar Generator',             'Hithium' ),    // real misspelling in the catalogue
	array( 'livlotek charge controller',              'Livoltek' ),   // real misspelling
	array( 'POWER CHINA 5KW Inverter',                'PowerChina' ), // spaced
	array( 'Power-China Hybrid Inverter',             'PowerChina' ), // hyphenated
	array( '10KWH/48V POWERCHINA LITHIUM BATTERY',    'PowerChina' ),
	array( 'LIVOLTEK BLF51-5 51.2 V 100 Ah Battery',  'Livoltek' ),
	array( 'YINERGY 5KW/48V Off-Grid Inverter',       'Yinergy' ),
	array( 'Haisic HS-LD4000W Lithium-ion Battery',   'Haisic' ),
	// must not match
	array( 'MITEL Office Phone',                      '' ),           // "itel" inside another word
	array( 'Whitelabel Solar Panel',                  '' ),
	array( 'NOVELSOLAR 5KVA Hybrid Inverter',         '' ),           // brand not listed
	array( '',                                        '' ),
	array( '    ',                                    '' ),
);
foreach ( $cases as $c ) {
	check( 'brand of "' . substr( $c[0], 0, 40 ) . '"', $sync->brand_for_name( $c[0] ), $c[1] );
}

// -------------------------------------------------- tags are not clobbered --

$GLOBALS['tag_terms'] = array( 1 => 'Sale', 2 => 'Itel', 3 => 'Livoltek' );

// A tag nobody here manages survives.
$p = new Fake_Product( array( 1, 2 ) );
$apply->invoke( $sync, $p, 'ITEL 3KW Inverter' );
check( 'keeps a non-brand tag and its own brand', $p->tags, array( 1, 2 ) );

// A renamed product moves brand, and still keeps the unrelated tag.
$p = new Fake_Product( array( 1, 2 ) );
$apply->invoke( $sync, $p, 'LIVOLTEK 3KW Inverter' );
check( 'moves brand on rename, keeps other tags', $p->tags, array( 1, 3 ) );

// No brand in the name: our stale brand tag goes, the rest stays.
$p = new Fake_Product( array( 1, 2 ) );
$apply->invoke( $sync, $p, 'GENERIC 3KW Inverter' );
check( 'drops a stale brand tag, keeps the rest', $p->tags, array( 1 ) );

// Nothing to do at all.
$p = new Fake_Product( array( 1 ) );
$apply->invoke( $sync, $p, 'GENERIC 3KW Inverter' );
check( 'leaves an unbranded product alone', $p->tags, array( 1 ) );

// A brand with no term yet gets one created.
$GLOBALS['tag_terms'] = array( 1 => 'Sale' );
$p = new Fake_Product( array( 1 ) );
$apply->invoke( $sync, $p, 'Haisic HS-LD4000W Battery' );
check( 'creates a missing brand tag', count( $p->tags ), 2 );
check( 'and it is the right brand', $GLOBALS['tag_terms'][ max( array_keys( $GLOBALS['tag_terms'] ) ) ], 'Haisic' );

// Switched off, it must not touch a thing - including a stale brand tag.
$GLOBALS['settings']['brand_tags'] = 'no';
$GLOBALS['tag_terms'] = array( 1 => 'Sale', 2 => 'Itel' );
$p = new Fake_Product( array( 1, 2 ) );
$apply->invoke( $sync, $p, 'LIVOLTEK 3KW Inverter' );
check( 'off: changes nothing', $p->tags, array( 1, 2 ) );
$GLOBALS['settings']['brand_tags'] = 'yes';

// A duplicate id must not be written twice.
$GLOBALS['tag_terms'] = array( 1 => 'Sale', 2 => 'Itel' );
$p = new Fake_Product( array( 1, 1, 2 ) );
$apply->invoke( $sync, $p, 'ITEL 3KW Inverter' );
check( 'de-duplicates tag ids', $p->tags, array( 1, 2 ) );

printf( "\n%d passed, %d failed\n", $pass, $fail );
exit( $fail ? 1 : 0 );
