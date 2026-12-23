<?php
/**
 * Optional keg add-on for bulk liquids sold by volume (distilled water).
 *
 * A checkbox on the product page, "Add a keg (+N1,000 per unit)". Ticked, every
 * unit on that cart line costs 1,000 more; unticked, the customer brings their
 * own keg. Keg and no-keg are separate cart lines, so a customer can buy some
 * of each.
 *
 * The price is recomputed from the product's own current price on every cart
 * calculation, never from a figure the browser sent: the form only says "keg:
 * yes", the amount comes from KEG_PRODUCTS below.
 *
 * The line item name gets " (with keg)" so the order email, the admin order
 * screen and the Bitrix deal (which carries the name and the unit price as
 * charged) all explain why the unit price is 1,000 above the shelf price.
 *
 * @package shopic-child
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Products that offer a keg: product id => keg price in naira.
 * 10641 = 5LITRES DISTILLED WATER (unbranded). Filterable so another product
 * can be added without editing this file: add_filter( 'ns_keg_products', ... ).
 */
function ns_keg_products() {
	return (array) apply_filters( 'ns_keg_products', array( 10641 => 1000 ) );
}

/** Keg price for a product id, or 0 when the product does not offer one. */
function ns_keg_price( $product_id ) {
	$products = ns_keg_products();
	$id       = (int) $product_id;

	return isset( $products[ $id ] ) ? (float) $products[ $id ] : 0.0;
}

// 1. The checkbox, just above the quantity / Add to cart row.
add_action( 'woocommerce_before_add_to_cart_button', 'ns_keg_render_checkbox' );

function ns_keg_render_checkbox() {
	global $product;

	if ( ! $product || ! ns_keg_price( $product->get_id() ) ) {
		return;
	}

	$price = ns_keg_price( $product->get_id() );
	?>
	<div class="ns-keg" style="margin:0 0 16px;padding:12px 14px;border:1px solid #e5e7eb;border-radius:12px;background:#f8fafc;">
		<label style="display:flex;align-items:flex-start;gap:10px;margin:0;cursor:pointer;font-weight:600;color:#0f172a;">
			<input type="checkbox" name="ns_keg" value="1" style="margin-top:4px;flex:0 0 auto;">
			<span>
				<?php
				printf(
					/* translators: %s: formatted keg price */
					esc_html__( 'Add a keg (+%s per unit)', 'shopic-child' ),
					wp_kses_post( wc_price( $price ) )
				);
				?>
				<span style="display:block;margin-top:2px;font-weight:400;font-size:13px;color:#64748b;">
					<?php esc_html_e( 'Keg is not included. Leave this unticked if you will bring your own keg.', 'shopic-child' ); ?>
				</span>
			</span>
		</label>
	</div>
	<?php
}

// 2. Remember the choice on the cart line (and keep keg / no-keg lines apart).
add_filter( 'woocommerce_add_cart_item_data', 'ns_keg_add_cart_item_data', 10, 2 );

function ns_keg_add_cart_item_data( $cart_item_data, $product_id ) {
	if ( ns_keg_price( $product_id ) && ! empty( $_POST['ns_keg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		$cart_item_data['ns_keg'] = 1;
	}

	return $cart_item_data;
}

// 3. Price: shelf price + keg, recomputed from the product every time.
add_action( 'woocommerce_before_calculate_totals', 'ns_keg_apply_price', 20 );

function ns_keg_apply_price( $cart ) {
	if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
		return;
	}

	foreach ( $cart->get_cart() as $item ) {
		if ( empty( $item['ns_keg'] ) ) {
			continue;
		}

		$keg = ns_keg_price( $item['product_id'] );
		if ( ! $keg ) {
			continue;
		}

		// A fresh product object, so repeated calculations in one request
		// never stack the keg price on top of itself.
		$base = wc_get_product( $item['product_id'] );
		if ( ! $base ) {
			continue;
		}

		$item['data']->set_price( (float) $base->get_price() + $keg );
	}
}

// 4. Show it in the cart, mini cart and checkout.
add_filter( 'woocommerce_get_item_data', 'ns_keg_show_in_cart', 10, 2 );

function ns_keg_show_in_cart( $item_data, $cart_item ) {
	if ( ! empty( $cart_item['ns_keg'] ) && ns_keg_price( $cart_item['product_id'] ) ) {
		$item_data[] = array(
			'key'   => __( 'Keg', 'shopic-child' ),
			'value' => __( 'Included', 'shopic-child' ),
		);
	}

	return $item_data;
}

// 5. Carry it onto the order line so staff, emails and Bitrix can see it.
add_action( 'woocommerce_checkout_create_order_line_item', 'ns_keg_save_to_order', 10, 4 );

function ns_keg_save_to_order( $item, $cart_item_key, $values, $order ) {
	if ( empty( $values['ns_keg'] ) || ! ns_keg_price( $values['product_id'] ) ) {
		return;
	}

	$item->set_name( $item->get_name() . ' (with keg)' );
	$item->add_meta_data( '_ns_keg', 'yes', true );
}
