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
 * 10641 = 5LITRES DISTILLED WATER (unbranded), keg N1,000.
 * 10639 = 25LITRES DISTILLED WATER, keg N7,000 (catalogue price of the 25L
 * EMPTY BLACK KEG, product 11645). Filterable so another product
 * can be added without editing this file: add_filter( 'ns_keg_products', ... ).
 */
function ns_keg_products() {
	return (array) apply_filters( 'ns_keg_products', array( 10641 => 1000, 10639 => 7000 ) );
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
					<?php esc_html_e( 'Keg is not included. Leave this unticked only if you will bring your own keg to collect from a store. Doorstep delivery must include a keg.', 'shopic-child' ); ?>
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

// 3b. Checkout: bringing your own keg only works when you collect in store.
// A delivery order has nobody to hand an empty keg to, so it must include one.
add_action( 'woocommerce_after_checkout_validation', 'ns_keg_validate_checkout', 10, 2 );

function ns_keg_pickup_method_ids() {
	if ( class_exists( 'NSOB_Branches' ) && method_exists( 'NSOB_Branches', 'pickup_method_ids' ) ) {
		return (array) NSOB_Branches::pickup_method_ids();
	}

	return array( 'local_pickup', 'pickup_location' );
}

function ns_keg_validate_checkout( $data, $errors ) {
	if ( ! WC()->cart ) {
		return;
	}

	// Names of the cart lines that offer a keg but were added without one.
	$missing = array();
	foreach ( WC()->cart->get_cart() as $item ) {
		if ( ns_keg_price( $item['product_id'] ) && empty( $item['ns_keg'] ) ) {
			$missing[] = $item['data']->get_name();
		}
	}

	if ( ! $missing ) {
		return;
	}

	// What the customer chose at checkout. Anything that is not a pickup method
	// counts as delivery, including no method at all.
	$chosen = isset( $data['shipping_method'] ) ? (array) $data['shipping_method'] : array();
	foreach ( $chosen as $method ) {
		$id = strtok( (string) $method, ':' );
		if ( in_array( $id, ns_keg_pickup_method_ids(), true ) ) {
			return;
		}
	}

	$errors->add(
		'ns_keg_required',
		sprintf(
			/* translators: %s: product names */
			__( 'Doorstep delivery must include a keg. Please go back to the cart and add a keg to: %s. Bringing your own keg is only possible when you collect from a store.', 'shopic-child' ),
			implode( ', ', array_unique( $missing ) )
		)
	);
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
