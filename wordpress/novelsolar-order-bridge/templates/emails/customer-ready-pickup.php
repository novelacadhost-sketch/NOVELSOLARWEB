<?php
/**
 * "Your order is ready to collect" - HTML.
 *
 * @package NovelSolar\OrderBridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$nsob_branch = NSOB_Pickup::branch( $order );
$nsob_name   = $nsob_branch && $nsob_branch['name'] ? $nsob_branch['name'] : '';

do_action( 'woocommerce_email_header', $email_heading, $email ); ?>

<p><?php
	printf(
		/* translators: %s: customer first name */
		esc_html__( 'Hi %s,', 'novelsolar-order-bridge' ),
		esc_html( $order->get_billing_first_name() )
	);
?></p>

<p><?php
	if ( $nsob_name ) {
		printf(
			/* translators: 1: order number, 2: branch name */
			esc_html__( 'Good news - your order %1$s is ready to collect from %2$s.', 'novelsolar-order-bridge' ),
			esc_html( $order->get_order_number() ),
			'<strong>' . esc_html( $nsob_name ) . '</strong>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		);
	} else {
		printf(
			/* translators: %s: order number */
			esc_html__( 'Good news - your order %s is ready to collect from the branch you chose.', 'novelsolar-order-bridge' ),
			esc_html( $order->get_order_number() )
		);
	}
?></p>

<?php if ( $nsob_branch && $nsob_branch['address'] ) : ?>
	<p style="padding:12px 16px;background:#f6f7f7;border-left:4px solid #002888;">
		<strong><?php echo esc_html( $nsob_name ); ?></strong><br>
		<?php echo esc_html( $nsob_branch['address'] ); ?>
	</p>
<?php endif; ?>

<p><?php
	printf(
		/* translators: %s: order number */
		esc_html__( 'Please bring your order number (%s) and some form of identification.', 'novelsolar-order-bridge' ),
		esc_html( $order->get_order_number() )
	);
?></p>

<?php if ( NSOB_Pickup::pays_on_collection( $order ) ) : ?>
	<p><?php esc_html_e( 'Payment is due when you collect.', 'novelsolar-order-bridge' ); ?></p>
<?php endif; ?>

<?php
do_action( 'woocommerce_email_order_details', $order, false, false, $email );
do_action( 'woocommerce_email_order_meta', $order, false, false, $email );
do_action( 'woocommerce_email_customer_details', $order, false, false, $email );

if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email );
