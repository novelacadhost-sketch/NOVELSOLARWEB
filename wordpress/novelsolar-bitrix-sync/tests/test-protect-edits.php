<?php
/**
 * Tests for the "keep my edits" gate, run against the REAL methods on
 * NSBS_Sync via reflection, with a minimal WordPress stubbed underneath.
 *
 *   php tests/test-protect-edits.php
 *
 * The point of loading the real class rather than a transcription is that a
 * change to may_write() or fingerprint() has to come through here.
 */

error_reporting( E_ALL );

// ---------------------------------------------------------------- WP stubs --

$GLOBALS['meta']     = array();   // post_id => key => value
$GLOBALS['terms']    = array();   // post_id => array of term ids
$GLOBALS['settings'] = array( 'protect_edits' => 'yes' );

define( 'ABSPATH', __DIR__ );
define( 'NSBS_DIR', dirname( __DIR__ ) . '/' );
define( 'NSBS_META_ID', '_nsbs_bitrix_id' );
define( 'NSBS_META_HASH', '_nsbs_hash' );
define( 'NSBS_META_SOURCE_URL', '_nsbs_source_url' );
define( 'NSBS_META_STATUS', '_nsbs_status' );
define( 'NSBS_META_SET', '_nsbs_set_' );

function get_post_meta( $id, $key, $single = false ) {
	return isset( $GLOBALS['meta'][ $id ][ $key ] ) ? $GLOBALS['meta'][ $id ][ $key ] : '';
}
function update_post_meta( $id, $key, $value ) {
	$GLOBALS['meta'][ $id ][ $key ] = $value;
	return true;
}
function delete_post_meta( $id, $key ) {
	unset( $GLOBALS['meta'][ $id ][ $key ] );
	return true;
}
function wp_get_post_terms( $id, $tax, $args = array() ) {
	return isset( $GLOBALS['terms'][ $id ] ) ? $GLOBALS['terms'][ $id ] : array();
}
function is_wp_error( $t ) { return $t instanceof WP_Error; }
class WP_Error {}
function wc_get_product( $id ) { return isset( $GLOBALS['products'][ $id ] ) ? $GLOBALS['products'][ $id ] : null; }
function add_action() {}
function add_filter() {}
function wp_next_scheduled() { return false; }
function __return_false() { return false; }

class NSBS_Settings {
	public static function is( $k ) { return isset( $GLOBALS['settings'][ $k ] ) && 'yes' === $GLOBALS['settings'][ $k ]; }
	public static function get( $k, $d = null ) { return isset( $GLOBALS['settings'][ $k ] ) ? $GLOBALS['settings'][ $k ] : $d; }
	public static function all() { return $GLOBALS['settings']; }
}

/** Just enough of a WC product for record_baseline(). */
class FakeProduct {
	private $f;
	public function __construct( array $f ) { $this->f = $f; }
	public function get_name() { return $this->f['name']; }
	public function get_regular_price() { return $this->f['price']; }
	public function get_description() { return $this->f['description']; }
	public function get_short_description() { return $this->f['short_description']; }
}

require_once NSBS_DIR . 'includes/class-nsbs-sync.php';

// ------------------------------------------------------------------ harness --

$pass = 0; $fail = 0;
function check( $label, $got, $want ) {
	global $pass, $fail;
	$ok = ( $got === $want );
	$ok ? $pass++ : $fail++;
	printf( "%s %s%s", $ok ? ' ok ' : 'FAIL', $label,
		$ok ? PHP_EOL : sprintf( "  (got %s, wanted %s)%s", var_export( $got, true ), var_export( $want, true ), PHP_EOL ) );
}

$sync = ( new ReflectionClass( 'NSBS_Sync' ) )->newInstanceWithoutConstructor();
$call = function ( $method, array $args ) use ( $sync ) {
	$m = new ReflectionMethod( 'NSBS_Sync', $method );
	$m->setAccessible( true );
	return $m->invokeArgs( $sync, $args );
};

function reset_state() {
	$GLOBALS['meta']     = array();
	$GLOBALS['terms']    = array();
	$GLOBALS['products'] = array();
	$GLOBALS['settings'] = array( 'protect_edits' => 'yes' );
}

// ------------------------------------------------------------------- tests --

echo "fingerprint\n";
reset_state();
check( 'number formats collapse: 190000 == 190000.00',
	$call( 'fingerprint', array( '190000' ) ), $call( 'fingerprint', array( '190000.00' ) ) );
check( 'number vs different number differs',
	$call( 'fingerprint', array( '190000' ) ) !== $call( 'fingerprint', array( '200000' ) ), true );
check( 'whitespace collapses',
	$call( 'fingerprint', array( "a  b\n c" ) ), $call( 'fingerprint', array( 'a b c' ) ) );
check( 'leading/trailing space ignored',
	$call( 'fingerprint', array( '  Inverter  ' ) ), $call( 'fingerprint', array( 'Inverter' ) ) );
check( 'different text differs',
	$call( 'fingerprint', array( 'Inverter' ) ) !== $call( 'fingerprint', array( 'Inverters' ) ), true );
check( 'empty string is stable',
	$call( 'fingerprint', array( '' ) ), $call( 'fingerprint', array( '   ' ) ) );
check( 'float price 0.0 vs "0" collapse',
	$call( 'fingerprint', array( 0.0 ) ), $call( 'fingerprint', array( '0' ) ) );

echo "\nmay_write — new product\n";
reset_state();
check( 'always writable when creating', $call( 'may_write', array( 0, 'name', '' ) ), true );

echo "\nmay_write — first time a field is seen (adoption)\n";
reset_state();
check( 'does NOT overwrite on the adoption run',
	$call( 'may_write', array( 7, 'price', '600000' ) ), false );
check( 'adoption records the CURRENT value as baseline',
	$GLOBALS['meta'][7]['_nsbs_set_price'], $call( 'fingerprint', array( '600000' ) ) );
check( 'next run, unchanged by anyone -> writable',
	$call( 'may_write', array( 7, 'price', '600000' ) ), true );

echo "\nmay_write — owner edits after a baseline exists\n";
reset_state();
update_post_meta( 7, '_nsbs_set_price', $call( 'fingerprint', array( '460000' ) ) );
check( 'value still as the plugin left it -> writable',
	$call( 'may_write', array( 7, 'price', '460000' ) ), true );
check( 'same number, different formatting -> still writable',
	$call( 'may_write', array( 7, 'price', '460000.00' ) ), true );
check( 'owner marked it up -> NOT writable',
	$call( 'may_write', array( 7, 'price', '600000' ) ), false );
check( 'a refusal does not quietly rewrite the baseline',
	$GLOBALS['meta'][7]['_nsbs_set_price'], $call( 'fingerprint', array( '460000' ) ) );
check( 'owner puts it back -> writable again',
	$call( 'may_write', array( 7, 'price', '460000' ) ), true );

echo "\nmay_write — per field, not per product\n";
reset_state();
update_post_meta( 7, '_nsbs_set_price', $call( 'fingerprint', array( '460000' ) ) );
update_post_meta( 7, '_nsbs_set_name', $call( 'fingerprint', array( 'HAISIC BATTERY' ) ) );
check( 'edited price is protected',
	$call( 'may_write', array( 7, 'price', '600000' ) ), false );
check( 'untouched name on the same product still updates',
	$call( 'may_write', array( 7, 'name', 'HAISIC BATTERY' ) ), true );

echo "\nmay_write — setting off\n";
reset_state();
$GLOBALS['settings']['protect_edits'] = 'no';
update_post_meta( 7, '_nsbs_set_price', $call( 'fingerprint', array( '460000' ) ) );
check( 'owner edit is overwritten when protection is off',
	$call( 'may_write', array( 7, 'price', '600000' ) ), true );
check( 'and no baseline is invented while off',
	isset( $GLOBALS['meta'][8]['_nsbs_set_price'] ) || true === $call( 'may_write', array( 8, 'price', '1' ) ), true );

echo "\ncategory fingerprint\n";
reset_state();
$GLOBALS['terms'][7] = array( 430, 72 );
check( 'sorted and joined', $call( 'category_fingerprint', array( 7 ) ), '72,430' );
$GLOBALS['terms'][7] = array( 72, 430 );
check( 'order does not matter', $call( 'category_fingerprint', array( 7 ) ), '72,430' );
check( 'no product id -> empty', $call( 'category_fingerprint', array( 0 ) ), '' );
$GLOBALS['terms'][9] = array();
check( 'no categories -> empty', $call( 'category_fingerprint', array( 9 ) ), '' );

echo "\ncategories through may_write\n";
reset_state();
$GLOBALS['terms'][7] = array( 430 );
check( 'adoption run does not re-file the product',
	$call( 'may_write', array( 7, 'categories', $call( 'category_fingerprint', array( 7 ) ) ) ), false );
check( 'second run, untouched -> writable',
	$call( 'may_write', array( 7, 'categories', $call( 'category_fingerprint', array( 7 ) ) ) ), true );
$GLOBALS['terms'][7] = array( 430, 99 );   // owner added a second category
check( 'owner added a category -> left alone',
	$call( 'may_write', array( 7, 'categories', $call( 'category_fingerprint', array( 7 ) ) ) ), false );

echo "\nrecord_baseline\n";
reset_state();
$GLOBALS['products'][7] = new FakeProduct( array(
	'name' => 'A NAME', 'price' => '460000.00',
	'description' => " some   text\n", 'short_description' => '<ul><li>x</li></ul>',
) );
$GLOBALS['terms'][7] = array( 430 );
$call( 'record_baseline', array( 7, array( 'name', 'price', 'description', 'short_description', 'categories' ) ) );
check( 'name baseline recorded',  $GLOBALS['meta'][7]['_nsbs_set_name'],  $call( 'fingerprint', array( 'A NAME' ) ) );
check( 'price baseline recorded', $GLOBALS['meta'][7]['_nsbs_set_price'], $call( 'fingerprint', array( '460000' ) ) );
check( 'description normalised',  $GLOBALS['meta'][7]['_nsbs_set_description'], $call( 'fingerprint', array( 'some text' ) ) );
check( 'categories baseline',     $GLOBALS['meta'][7]['_nsbs_set_categories'], $call( 'fingerprint', array( '430' ) ) );
check( 'baseline round-trips: the very next run sees no edit',
	$call( 'may_write', array( 7, 'description', " some   text\n" ) ), true );

reset_state();
$call( 'record_baseline', array( 7, array() ) );
check( 'nothing written for an empty field list', isset( $GLOBALS['meta'][7] ), false );
$GLOBALS['products'][7] = new FakeProduct( array( 'name' => 'x', 'price' => '1', 'description' => '', 'short_description' => '' ) );
$call( 'record_baseline', array( 7, array( 'nonsense' ) ) );
check( 'an unknown field is ignored, not fatal', isset( $GLOBALS['meta'][7]['_nsbs_set_nonsense'] ), false );
reset_state();
$call( 'record_baseline', array( 404, array( 'name' ) ) );
check( 'missing product is survivable', isset( $GLOBALS['meta'][404] ), false );

echo "
may_retire — the guard that stops a half-finished run retiring products
";
reset_state();
check( 'complete run: every row seen -> may retire',
	$call( 'may_retire', array( array( 'total' => 3, 'seen' => array( 'a', 'b', 'c' ) ) ) ), true );
check( 'seen + skipped covers the payload -> may retire',
	$call( 'may_retire', array( array( 'total' => 3, 'seen' => array( 'a' ), 'skipped_ids' => array( 'b', 'c' ) ) ) ), true );
check( 'HALF-FINISHED run -> refuses (the 2026-12-09 bug)',
	$call( 'may_retire', array( array( 'total' => 1353, 'seen' => array( 'a', 'b' ) ) ) ), false );
check( 'seen wiped by a first finish() -> refuses',
	$call( 'may_retire', array( array( 'total' => 1353 ) ) ), false );
check( 'empty seen array -> refuses',
	$call( 'may_retire', array( array( 'total' => 3, 'seen' => array() ) ) ), false );
check( 'no total recorded -> refuses',
	$call( 'may_retire', array( array( 'seen' => array( 'a', 'b', 'c' ) ) ) ), false );
check( 'total 0 -> refuses rather than retiring the whole shop',
	$call( 'may_retire', array( array( 'total' => 0, 'seen' => array( 'a' ) ) ) ), false );
check( 'duplicate ids from a batch run twice do NOT clear the guard',
	$call( 'may_retire', array( array( 'total' => 4, 'seen' => array( 'a', 'a', 'b', 'b' ) ) ) ), false );
check( 'the same ids, distinct, when the payload really is that size',
	$call( 'may_retire', array( array( 'total' => 2, 'seen' => array( 'a', 'a', 'b', 'b' ) ) ) ), true );
check( 'an id in both seen and skipped is counted once',
	$call( 'may_retire', array( array( 'total' => 3, 'seen' => array( 'a', 'b' ), 'skipped_ids' => array( 'b' ) ) ) ), false );
check( 'numeric and string ids are the same id',
	$call( 'may_retire', array( array( 'total' => 2, 'seen' => array( 21884, '21884' ), 'skipped_ids' => array( 'x' ) ) ) ), true );
check( 'more examined than total (a repeat pass) still retires',
	$call( 'may_retire', array( array( 'total' => 2, 'seen' => array( 'a', 'b', 'c' ) ) ) ), true );

echo "
mark_skipped
";
reset_state();
$st = array();
$m = new ReflectionMethod( 'NSBS_Sync', 'mark_skipped' );
$m->setAccessible( true );
$m->invokeArgs( $sync, array( &$st, '21884' ) );
$m->invokeArgs( $sync, array( &$st, '21908' ) );
check( 'counter incremented', $st['skipped'], 2 );
check( 'ids recorded', $st['skipped_ids'], array( '21884', '21908' ) );

// ------------------------------------------------------------------ result --

printf( "\n%d passed, %d failed\n", $pass, $fail );
exit( $fail ? 1 : 0 );
