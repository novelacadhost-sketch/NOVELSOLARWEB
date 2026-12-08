<?php
/**
 * Turns a WooCommerce order into the shape the Novel Solar API expects.
 *
 * The API then creates the Bitrix deal and mirrors the order into Supabase,
 * reusing exactly the code the Nuxt checkout and the mobile app already use -
 * which is why this sends facts about the order rather than anything
 * Bitrix-specific. Deal category, stage, pipeline, staff assignment and the
 * warehouse line are the API's business, and keeping them there means they are
 * decided in one place for all three storefronts.
 *
 * MONEY IS SENT AS WOOCOMMERCE RECORDS IT. This is the one bridge where the
 * server cannot re-derive the price from Bitrix: the customer has already been
 * charged, or has agreed to pay at the branch, and the amount on the order is
 * the amount that was agreed. Re-pricing it against the catalogue would make
 * the deal disagree with what the customer actually paid.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NSOB_Payload {

	/**
	 * The sync plugin stamps this on every product it creates, and it is the
	 * only link between a WooCommerce product and its Bitrix record.
	 *
	 * Products that predate the sync plugin do not carry it. Those are the
	 * ~121 carryover items, and a line referencing one is sent with a null id
	 * and its name, so the deal still lists what was bought.
	 */
	const PRODUCT_META = '_nsbs_bitrix_id';

	/**
	 * @param WC_Order $order
	 * @return array
	 */
	public static function build( $order ) {
		$branch_id = $order->get_meta( NSOB_Branches::META_ID );
		$branch    = $branch_id ? NSOB_Branches::find( $branch_id ) : null;

		return array(
			'source'             => 'woocommerce',
			// Becomes orders.client_order_ref on our side, which is what makes
			// a repeat send update nothing instead of creating a second deal.
			'orderId'            => self::reference( $order ),
			'wooOrderId'         => $order->get_id(),
			'orderNumber'        => $order->get_order_number(),
			'placedAt'           => $order->get_date_created() ? $order->get_date_created()->format( 'c' ) : null,
			'status'             => $order->get_status(),
			'currency'           => $order->get_currency(),
			'customer'           => self::customer( $order ),
			'branch'             => $branch ? array(
				'bitrixId' => (string) $branch['bitrix_id'],
				'name'     => $branch['name'],
			) : null,
			'fulfillment'        => $branch_id ? 'pickup' : 'delivery',
			'paymentMethod'      => $order->get_payment_method(),
			'paymentMethodTitle' => $order->get_payment_method_title(),
			// COD orders reach Processing without money changing hands, so the
			// API must not read "confirmed in WooCommerce" as "paid".
			'paid'               => (bool) $order->get_date_paid(),
			'paidAt'             => $order->get_date_paid() ? $order->get_date_paid()->format( 'c' ) : null,
			'transactionId'      => $order->get_transaction_id() ? $order->get_transaction_id() : null,
			'subtotal'           => self::money( $order->get_subtotal() ),
			'discountTotal'      => self::money( $order->get_total_discount() ),
			'shippingTotal'      => self::money( $order->get_shipping_total() ),
			'total'              => self::money( $order->get_total() ),
			'items'              => self::items( $order ),
			'customerNote'       => $order->get_customer_note() ? $order->get_customer_note() : null,
		);
	}

	/**
	 * The WC- prefix is what keeps WooCommerce orders from colliding with the
	 * ORD- references the Nuxt checkout and the mobile app issue, in a column
	 * all three now write to.
	 */
	public static function reference( $order ) {
		return 'WC-' . $order->get_id();
	}

	private static function customer( $order ) {
		$parts = array_filter(
			array(
				$order->get_shipping_address_1() ? $order->get_shipping_address_1() : $order->get_billing_address_1(),
				$order->get_shipping_address_2() ? $order->get_shipping_address_2() : $order->get_billing_address_2(),
				$order->get_shipping_city() ? $order->get_shipping_city() : $order->get_billing_city(),
				$order->get_shipping_state() ? $order->get_shipping_state() : $order->get_billing_state(),
			)
		);

		return array(
			'firstName' => $order->get_billing_first_name(),
			'lastName'  => $order->get_billing_last_name(),
			'email'     => $order->get_billing_email(),
			'phone'     => $order->get_billing_phone(),
			'address'   => implode( ', ', $parts ),
		);
	}

	private static function items( $order ) {
		$items = array();

		foreach ( $order->get_items() as $item ) {
			if ( ! ( $item instanceof WC_Order_Item_Product ) ) {
				continue;
			}

			$quantity = (int) $item->get_quantity();
			if ( $quantity < 1 ) {
				continue;
			}

			// The unit price as charged, discounts included: get_total() is the
			// line after any coupon, which is what the customer actually owes.
			$line_total = (float) $item->get_total();

			$items[] = array(
				'bitrixProductId' => self::bitrix_id( $item ),
				'name'            => $item->get_name(),
				'quantity'        => $quantity,
				'unitPrice'       => self::money( $line_total / $quantity ),
				'lineTotal'       => self::money( $line_total ),
			);
		}

		return $items;
	}

	/**
	 * A variation carries no Bitrix id of its own - the sync creates simple
	 * products - so fall back to the parent rather than sending null and
	 * losing the link.
	 */
	private static function bitrix_id( $item ) {
		$product_id = $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id();
		if ( ! $product_id ) {
			return null;
		}

		$id = get_post_meta( $product_id, self::PRODUCT_META, true );

		if ( ! $id && $item->get_variation_id() ) {
			$id = get_post_meta( $item->get_product_id(), self::PRODUCT_META, true );
		}

		return $id ? (string) $id : null;
	}

	/** Naira, two places. Keeps the deal total and the mirrored order identical. */
	private static function money( $value ) {
		return round( (float) $value, 2 );
	}
}
