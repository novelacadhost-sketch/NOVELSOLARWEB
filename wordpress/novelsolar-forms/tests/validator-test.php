<?php
/**
 * Runs the validator against every form definition and a set of hostile and
 * awkward inputs. No WordPress needed:  php tests/validator-test.php
 */
define( 'NSF_TESTING', true );
define( 'ABSPATH', __DIR__ . '/' ); // forms.php checks it.
require __DIR__ . '/../includes/class-nsf-validator.php';
$forms = require __DIR__ . '/../includes/forms.php';

$pass = 0;
$fail = 0;
function ok( $cond, $label ) {
	global $pass, $fail;
	if ( $cond ) {
		$pass++;
	} else {
		$fail++;
		echo "FAIL: $label\n";
	}
}

$tmp = sys_get_temp_dir() . '/nsf-test-' . getmypid();
@mkdir( $tmp );
$png = $tmp . '/real.png';
file_put_contents( $png, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==' ) );
$pdf = $tmp . '/real.pdf';
file_put_contents( $pdf, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n" );
$evil = $tmp . '/evil.jpg';
file_put_contents( $evil, "<?php system(\$_GET['c']); ?>" );
$big = $tmp . '/big.png';
file_put_contents( $big, str_repeat( 'A', 9 * 1024 * 1024 ) );

function f( $path, $name, $err = 0 ) {
	return array( 'name' => $name, 'size' => is_file( $path ) ? filesize( $path ) : 0, 'tmp_name' => $path, 'error' => $err );
}

// ---- every form definition is internally sound -----------------------------------
foreach ( $forms as $id => $form ) {
	$keys = array();
	foreach ( $form['fields'] as $fld ) {
		ok( ! isset( $keys[ $fld['key'] ] ), "$id: duplicate field key {$fld['key']}" );
		$keys[ $fld['key'] ] = true;
		ok( in_array( $fld['type'], array( 'name', 'text', 'textarea', 'email', 'tel', 'radio', 'address', 'file', 'heading', 'note' ), true ), "$id: unknown type {$fld['type']}" );
		if ( 'radio' === $fld['type'] ) {
			ok( ! empty( $fld['choices'] ), "$id: radio {$fld['key']} has no choices" );
		}
	}
	ok( ! empty( $form['notify'] ), "$id: has recipients" );
	foreach ( $form['notify'] as $to ) {
		ok( (bool) preg_match( '/^[^@\s]+@novelsolar\.com$/i', $to ), "$id: recipient $to is a novelsolar.com address" );
	}
	ok( (bool) preg_match( '/<[^@\s>]+@novelsolar\.com>$/', $form['from'] ), "$id: from address" );
}

// ---- contact form ----------------------------------------------------------------
$c = $forms['contact'];
$r = NSF_Validator::validate( $c, array( 'name' => array( 'first' => ' Ada ', 'last' => 'Obi' ), 'telephone' => '0812 261 5555', 'email' => 'ada@example.com', 'message' => "Hello\r\nthere" ), array() );
ok( ! $r['errors'], 'contact: good submission has no errors' );
ok( 'Ada Obi' === $r['items'][0]['value'], 'contact: name joined and trimmed' );
ok( "Hello\nthere" === $r['items'][3]['value'], 'contact: CRLF normalised' );

$r = NSF_Validator::validate( $c, array(), array() );
ok( isset( $r['errors']['name'], $r['errors']['telephone'], $r['errors']['email'] ) && ! isset( $r['errors']['message'] ), 'contact: empty -> 3 required errors, message optional' );

$r = NSF_Validator::validate( $c, array( 'name' => array( 'first' => 'Ada', 'last' => '' ), 'telephone' => '0812', 'email' => 'not-an-email' ), array() );
ok( isset( $r['errors']['name'] ), 'contact: first name only is refused' );
ok( isset( $r['errors']['telephone'] ), 'contact: 4-digit phone refused' );
ok( isset( $r['errors']['email'] ), 'contact: bad email refused' );

foreach ( array( '+234 812 261 5555', '08122615555', '(0812) 261-5555', '+2348122615555' ) as $p ) {
	$r = NSF_Validator::validate( $c, array( 'name' => array( 'first' => 'A', 'last' => 'B' ), 'telephone' => $p, 'email' => 'a@b.co' ), array() );
	ok( ! isset( $r['errors']['telephone'] ), "contact: phone accepted: $p" );
}
foreach ( array( 'abc', '12345', '0812-abc-5555', str_repeat( '1', 30 ) ) as $p ) {
	$r = NSF_Validator::validate( $c, array( 'name' => array( 'first' => 'A', 'last' => 'B' ), 'telephone' => $p, 'email' => 'a@b.co' ), array() );
	ok( isset( $r['errors']['telephone'] ), "contact: phone refused: $p" );
}
foreach ( array( 'a@b', 'a b@c.com', '@c.com', 'a@.com', "a@b.com\nBcc: x@y.com", 'a@b.com, c@d.com', '' ) as $e ) {
	$r = NSF_Validator::validate( $c, array( 'name' => array( 'first' => 'A', 'last' => 'B' ), 'telephone' => '08122615555', 'email' => $e ), array() );
	ok( isset( $r['errors']['email'] ), 'contact: email refused: ' . str_replace( "\n", '\\n', $e ) );
}

// ---- hostile text ----------------------------------------------------------------
$r = NSF_Validator::validate( $c, array( 'name' => array( 'first' => '<script>alert(1)</script>Ada', 'last' => "Obi\x00\x07" ), 'telephone' => '08122615555', 'email' => 'a@b.co', 'message' => '<img src=x onerror=alert(1)>hi' ), array() );
$all = json_encode( $r['items'] );
ok( false === strpos( $all, '<script' ) && false === strpos( $all, '<img' ), 'text: tags stripped' );
ok( false === strpos( $r['items'][0]['value'], "\x00" ), 'text: NUL removed' );
$r = NSF_Validator::validate( $c, array( 'name' => array( 'first' => 'A', 'last' => 'B' ), 'telephone' => '08122615555', 'email' => 'a@b.co', 'message' => str_repeat( 'x', 5001 ) ), array() );
ok( isset( $r['errors']['message'] ), 'text: 5001 chars refused' );
$r = NSF_Validator::validate( $c, array( 'name' => array( 'first' => 'A', 'last' => 'B' ), 'telephone' => '08122615555', 'email' => 'a@b.co', 'message' => 'see http://a.com http://b.com https://c.com' ), array() );
ok( isset( $r['errors']['message'] ), 'text: 3 links refused (limit 2)' );
$r = NSF_Validator::validate( $c, array( 'name' => array( 'first' => 'A', 'last' => 'B' ), 'telephone' => '08122615555', 'email' => 'a@b.co', 'message' => 'see https://novelsolar.com/shop/ and www.x.com' ), array() );
ok( ! isset( $r['errors']['message'] ), 'text: 2 links allowed' );
$r = NSF_Validator::validate( $c, array( 'name' => 'Ada Obi', 'telephone' => array( '1' ), 'email' => array( 'a@b.co' ) ), array() );
ok( isset( $r['errors']['name'], $r['errors']['telephone'], $r['errors']['email'] ), 'text: arrays where strings are expected are refused, not crashed on' );
$r = NSF_Validator::validate( $c, array( 'name' => array( 'first' => 'Chinedu', 'last' => 'Okonkwo-Ñwosu' ), 'telephone' => '08122615555', 'email' => 'a@b.co', 'message' => 'Ọ̀ṣun, Ìbàdàn, ₦92,000' ), array() );
ok( ! $r['errors'] && 'Ọ̀ṣun, Ìbàdàn, ₦92,000' === $r['items'][3]['value'], 'text: unicode survives' );

// ---- quote form: radio, address, optional files -----------------------------------
$q    = $forms['quote'];
$base = array(
	'name'           => array( 'first' => 'Ada', 'last' => 'Obi' ),
	'address'        => array( 'line1' => '12 Ring Road', 'city' => 'Ibadan', 'state' => 'Oyo' ),
	'quotation_type' => 'Complete Solar Installation',
	'load_list'      => '3 fans, 6 bulbs, a fridge',
);
$r = NSF_Validator::validate( $q, $base, array() );
ok( ! $r['errors'], 'quote: minimal valid (phone/email optional, no files)' );
$addr = $r['items'][1]['value'];
ok( '12 Ring Road, Ibadan, Oyo' === $addr, 'quote: address formatted (' . $addr . ')' );
$b2 = $base;
$b2['quotation_type'] = 'Something else';
$r = NSF_Validator::validate( $q, $b2, array() );
ok( isset( $r['errors']['quotation_type'] ), 'quote: radio value outside the choices refused' );
$b3 = $base;
$b3['address'] = array( 'line1' => '12 Ring Road' );
$r = NSF_Validator::validate( $q, $b3, array() );
ok( isset( $r['errors']['address'] ), 'quote: address missing city/state refused' );
$b4 = $base;
unset( $b4['address'] );
$r = NSF_Validator::validate( $q, $b4, array() );
ok( isset( $r['errors']['address'] ), 'quote: address required' );

$r = NSF_Validator::validate( $q, $base, array( 'building_images' => array( f( $png, 'house.PNG' ), f( $pdf, 'plan.pdf' ) ) ) );
ok( ! $r['errors'] && 2 === count( $r['files']['building_images'] ), 'quote: a PNG (upper-case ext) and a PDF accepted' );
ok( 'png' === $r['files']['building_images'][0]['ext'] && 'image/png' === $r['files']['building_images'][0]['mime'], 'quote: ext and sniffed mime recorded' );
$r = NSF_Validator::validate( $q, $base, array( 'building_images' => array( f( $evil, 'shell.jpg' ) ) ) );
ok( isset( $r['errors']['building_images'] ), 'quote: PHP code renamed .jpg refused by content sniffing' );
$r = NSF_Validator::validate( $q, $base, array( 'building_images' => array( f( $png, 'x.php' ) ) ) );
ok( isset( $r['errors']['building_images'] ), 'quote: .php extension refused' );
$r = NSF_Validator::validate( $q, $base, array( 'building_images' => array( f( $png, 'x.php.png' ) ) ) );
ok( ! isset( $r['errors']['building_images'] ), 'quote: x.php.png is a real PNG and the last extension rules, stored under a random name' );
$r = NSF_Validator::validate( $q, $base, array( 'building_images' => array( f( $png, 'x.svg' ) ) ) );
ok( isset( $r['errors']['building_images'] ), 'quote: .svg refused' );
$r = NSF_Validator::validate( $q, $base, array( 'building_images' => array( f( $big, 'big.png' ) ) ) );
ok( isset( $r['errors']['building_images'] ), 'quote: 9 MB file refused' );
$many = array();
for ( $i = 0; $i < 10; $i++ ) {
	$many[] = f( $png, "a$i.png" );
}
$r = NSF_Validator::validate( $q, $base, array( 'building_images' => $many ) );
ok( isset( $r['errors']['building_images'] ), 'quote: 10 files refused (limit 9)' );
$r = NSF_Validator::validate( $q, $base, array( 'building_images' => array( f( $png, 'a.png', UPLOAD_ERR_PARTIAL ) ) ) );
ok( isset( $r['errors']['building_images'] ), 'quote: upload error refused' );
$r = NSF_Validator::validate( $q, $base, array( 'building_images' => array( array( 'name' => '', 'size' => 0, 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE ) ) ) );
ok( ! $r['errors'] && empty( $r['files'] ), 'quote: an empty file slot is not an error when the field is optional' );
$r = NSF_Validator::validate( $q, $base, array( 'building_images' => array( f( $png, '../../etc/passwd.png' ) ) ) );
ok( ! $r['errors'] && 'passwd.png' === $r['files']['building_images'][0]['orig'], 'quote: path parts in the file name are dropped' );

// ---- partner form: required file, many required fields ----------------------------
$p  = $forms['partner'];
$pb = array(
	'name' => array( 'first' => 'Ada', 'last' => 'Obi' ), 'telephone' => '08122615555', 'email' => 'a@b.co',
	'place_of_birth' => 'Ibadan', 'state_of_origin' => 'Oyo',
	'address' => array( 'line1' => '1 A St', 'city' => 'Ibadan', 'state' => 'Oyo' ),
	'partnership_type' => 'Dealer', 'company_name' => 'Acme', 'registration' => '2020 / RC123',
	'popular_products' => 'Inverters', 'products_of_interest' => 'Batteries',
);
$r = NSF_Validator::validate( $p, $pb, array() );
ok( isset( $r['errors']['receipts'] ) && 1 === count( $r['errors'] ), 'partner: only the required receipt upload is missing' );
$r = NSF_Validator::validate( $p, $pb, array( 'receipts' => array( f( $png, 'r1.png' ) ) ) );
ok( ! $r['errors'], 'partner: complete submission passes' );
$keys = array_column( $r['items'], 'k' );
ok( ! in_array( 'h_business', $keys, true ) && ! in_array( 'company_address', $keys, true ), 'partner: headings and empty optional fields are not stored' );
$r = NSF_Validator::validate( $p, $pb, array( 'receipts' => array( f( $png, '1.png' ), f( $png, '2.png' ), f( $png, '3.png' ), f( $png, '4.png' ), f( $png, '5.png' ) ) ) );
ok( isset( $r['errors']['receipts'] ), 'partner: 5 receipts refused (limit 4)' );

// ---- vip + itel -----------------------------------------------------------------
$v = $forms['vip'];
$r = NSF_Validator::validate( $v, array( 'name' => 'Ada Obi', 'telephone' => '08122615555', 'email' => 'a@b.co' ), array() );
ok( ! $r['errors'] && 'Ada Obi' === $r['items'][0]['value'], 'vip: single-box name accepted as sent' );
$r = NSF_Validator::validate( $v, array(), array() );
ok( 3 === count( $r['errors'] ), 'vip: three required fields' );
$i = $forms['itel'];
$r = NSF_Validator::validate( $i, array(), array() );
ok( count( $r['errors'] ) >= 9, 'itel: many required fields reported at once (' . count( $r['errors'] ) . ')' );

echo "\n$pass passed, $fail failed\n";
array_map( 'unlink', glob( $tmp . '/*' ) );
@rmdir( $tmp );
exit( $fail ? 1 : 0 );
