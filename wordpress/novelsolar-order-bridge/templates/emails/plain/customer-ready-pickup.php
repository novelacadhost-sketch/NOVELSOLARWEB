<?php
/**
 * "Your order is ready to collect" - plain text.
 *
 * @package NovelSolar\OrderBridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$nsob_branch = NSOB_Pickup::branch( $order );
$nsob_name   = $nsob_branch && $nsob_branch['name'] ? $nsob_branch['name'] : '';

echo "= " . esc_html( wp_strip_all_tags( $email_heading ) ) . " =\n\n";

/* translators: %s: customer first name */
echo esc_html( sprintf( __( 'Hi %s,', 'novelsolar-order-bridge' ), $order->get_billing_first_name() ) ) . "\n\n";

if ( $nsob_name ) {
	/* translators: 1: order number, 2: branch name */
	echo esc_html( sprintf( __( 'Good news - your order %1$s is ready to collect from %2$s.', 'novelsolar-order-bridge' ), $order->get_order_number(), $nsob_name ) ) . "\n\n";
} else {
	/* translators: %s: order number */
	echo esc_html( sprintf( __( 'Good news - your order %s is ready to collect from the branch you chose.', 'novelsolar-order-bridge' ), $order->get_order_number() ) ) . "\n\n";
}

if ( $nsob_branch && $nsob_branch['address'] ) {
	echo esc_html( $nsob_branch['address'] ) . "\n\n";
}

/* translators: %s: order number */
echo esc_html( sprintf( __( 'Please bring your order number (%s) and some form of identification.', 'novelsolar-order-bridge' ), $order->get_order_number() ) ) . "\n\n";

if ( NSOB_Pickup::pays_on_collection( $order ) ) {
	echo esc_html__( 'Payment is due when you collect.', 'novelsolar-order-bridge' ) . "\n\n";
}

echo "----------------------------------------\n\n";

do_action( 'woocommerce_email_order_details', $order, false, true, $email );

echo "\n----------------------------------------\n\n";

do_action( 'woocommerce_email_order_meta', $order, false, true, $email );
do_action( 'woocommerce_email_customer_details', $order, false, true, $email );

if ( $additional_content ) {
	echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . "\n\n";
}

echo esc_html( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) );
