<?php
/**
 * "Your order is ready to collect."
 *
 * Fires whenever an order ENTERS the Ready for pickup status, from whichever
 * status it was in - which is the whole point, since the one Yoast Local SEO
 * ships listens for a single transition staff never make.
 *
 * @package NovelSolar\OrderBridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WC_Email' ) ) {
	return;
}

class NSOB_Email_Ready_Pickup extends WC_Email {

	public function __construct() {
		$this->id             = 'nsob_ready_pickup';
		$this->customer_email = true;
		$this->title          = __( 'Order ready to collect', 'novelsolar-order-bridge' );
		$this->description    = __( 'Sent to a collecting customer when their order is marked Ready for pickup. Not sent for deliveries.', 'novelsolar-order-bridge' );

		$this->template_html  = 'emails/customer-ready-pickup.php';
		$this->template_plain = 'emails/plain/customer-ready-pickup.php';
		$this->template_base  = NSOB_PATH . 'templates/';

		$this->placeholders = array(
			'{order_number}' => '',
			'{branch}'       => '',
		);

		add_action( 'woocommerce_order_status_ready-for-pickup_notification', array( $this, 'trigger' ), 10, 2 );

		parent::__construct();
	}

	public function get_default_subject() {
		return __( 'Your order {order_number} is ready to collect', 'novelsolar-order-bridge' );
	}

	public function get_default_heading() {
		return __( 'Your order is ready to collect', 'novelsolar-order-bridge' );
	}

	/**
	 * A delivery order marked ready for pickup is a mistake, not an instruction
	 * to send someone to a branch - so nothing is sent, and the order says so.
	 * A silent no-send would be read as a broken email.
	 */
	public function trigger( $order_id, $order = false ) {
		$this->setup_locale();

		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}

		if ( ! $order instanceof WC_Order ) {
			$this->restore_locale();
			return;
		}

		if ( ! NSOB_Pickup::is_pickup( $order ) ) {
			$order->add_order_note( __( 'Ready-for-pickup email not sent: this order is a delivery, not a collection.', 'novelsolar-order-bridge' ) );
			$this->restore_locale();
			return;
		}

		$this->object    = $order;
		$this->recipient = $order->get_billing_email();

		$branch = NSOB_Pickup::branch( $order );

		$this->placeholders['{order_number}'] = $order->get_order_number();
		$this->placeholders['{branch}']       = $branch && $branch['name'] ? $branch['name'] : '';

		if ( ! $this->is_enabled() || ! $this->get_recipient() ) {
			$order->add_order_note( __( 'Ready-for-pickup email not sent: the notification is switched off, or the order has no email address.', 'novelsolar-order-bridge' ) );
			$this->restore_locale();
			return;
		}

		$sent = $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );

		if ( $sent ) {
			$order->update_meta_data( NSOB_Pickup::META_NOTIFIED, current_time( 'mysql' ) );
			$order->save();
			$order->add_order_note(
				sprintf(
					/* translators: %s: customer email address */
					__( 'Ready-for-pickup email sent to %s.', 'novelsolar-order-bridge' ),
					$this->get_recipient()
				)
			);
		} else {
			$order->add_order_note( __( 'Ready-for-pickup email could not be sent. Check the site mail settings.', 'novelsolar-order-bridge' ) );
		}

		$this->restore_locale();
	}

	public function get_content_html() {
		return wc_get_template_html(
			$this->template_html,
			array(
				'order'              => $this->object,
				'email_heading'      => $this->get_heading(),
				'additional_content' => $this->get_additional_content(),
				'sent_to_admin'      => false,
				'plain_text'         => false,
				'email'              => $this,
			),
			'',
			$this->template_base
		);
	}

	public function get_content_plain() {
		return wc_get_template_html(
			$this->template_plain,
			array(
				'order'              => $this->object,
				'email_heading'      => $this->get_heading(),
				'additional_content' => $this->get_additional_content(),
				'sent_to_admin'      => false,
				'plain_text'         => true,
				'email'              => $this,
			),
			'',
			$this->template_base
		);
	}
}
