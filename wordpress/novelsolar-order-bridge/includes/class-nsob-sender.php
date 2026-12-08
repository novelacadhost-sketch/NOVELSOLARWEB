<?php
/**
 * Delivers a WooCommerce order to the Novel Solar API.
 *
 * Nothing about this is done inline. The customer is on the thank-you page and
 * must not wait on our API, and an API that is briefly down must not cost the
 * order - so the send is queued through Action Scheduler, which WooCommerce
 * already bundles and which the product sync already relies on.
 *
 * Authentication is an HMAC over the exact bytes posted, the same shape as a
 * Paystack webhook. A bearer token in a header would do as much, but signing
 * the body means a captured request cannot be edited and replayed with a
 * different total.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NSOB_Sender {

	const HOOK = 'nsob_send_order';
	const GROUP = 'novelsolar-order-bridge';

	const META_SENT     = '_nsob_sent_at';
	const META_ATTEMPTS = '_nsob_attempts';
	const META_ERROR    = '_nsob_last_error';

	/** Give up after this many tries and leave it for a human. */
	const MAX_ATTEMPTS = 5;

	/** Seconds to wait before each retry. The last value repeats. */
	private static $backoff = array( 60, 300, 900, 3600 );

	public static function init() {
		// Card payments: the gateway confirms money received.
		add_action( 'woocommerce_payment_complete', array( __CLASS__, 'on_order_ready' ), 20 );

		// Pay-at-branch and bank transfer never fire payment_complete.
		// WooCommerce puts a COD order straight into Processing at checkout,
		// so this is what carries them - and it is also the moment staff
		// confirm a transfer by hand.
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'on_order_ready' ), 20 );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'on_order_ready' ), 20 );

		add_action( self::HOOK, array( __CLASS__, 'deliver' ), 10, 1 );
	}

	/**
	 * Queue the order, once.
	 *
	 * Several of the hooks above fire for the same order - a card order goes
	 * payment_complete then processing - so this is deliberately cheap to call
	 * repeatedly. The API is idempotent on the WC- reference as well, which is
	 * the guarantee that actually matters; this just avoids the round trip.
	 */
	public static function on_order_ready( $order_id ) {
		if ( ! NSOB_Settings::is( 'enabled' ) ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		if ( $order->get_meta( self::META_SENT ) ) {
			return;
		}

		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			// Action Scheduler missing is not a reason to lose the order.
			self::deliver( $order_id );
			return;
		}

		if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( self::HOOK, array( 'order_id' => (int) $order_id ), self::GROUP ) ) {
			return;
		}

		as_schedule_single_action( time() + 10, self::HOOK, array( 'order_id' => (int) $order_id ), self::GROUP );
	}

	public static function deliver( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		if ( $order->get_meta( self::META_SENT ) ) {
			return;
		}

		$endpoint = NSOB_Settings::get( 'api_url' );
		$secret   = NSOB_Settings::get( 'shared_secret' );

		if ( ! $endpoint || ! $secret ) {
			self::fail( $order, __( 'Order bridge is not configured (API URL or shared secret missing).', 'novelsolar-order-bridge' ), false );
			return;
		}

		$body      = wp_json_encode( NSOB_Payload::build( $order ) );
		$signature = hash_hmac( 'sha256', $body, $secret );

		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout'     => 25,
				'redirection' => 0,
				'headers'     => array(
					'Content-Type'           => 'application/json',
					'X-Novelsolar-Signature' => 'sha256=' . $signature,
					'User-Agent'             => 'NovelSolar-Order-Bridge/' . NSOB_VERSION,
				),
				'body'        => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			self::fail( $order, $response->get_error_message(), true );
			return;
		}

		$code   = (int) wp_remote_retrieve_response_code( $response );
		$parsed = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $code && 201 !== $code ) {
			$message = is_array( $parsed ) && ! empty( $parsed['message'] ) ? $parsed['message'] : 'HTTP ' . $code;

			// A refusal the API will give again no matter how often we ask -
			// a bad signature, or an order it will not accept - is not worth
			// retrying. Anything else might be transient.
			$retry = ! in_array( $code, array( 400, 401, 403, 422 ), true );
			self::fail( $order, $message, $retry );
			return;
		}

		$order->update_meta_data( self::META_SENT, current_time( 'mysql', true ) );
		$order->delete_meta_data( self::META_ERROR );
		$order->save();

		$deal = is_array( $parsed ) && ! empty( $parsed['dealId'] ) ? $parsed['dealId'] : null;
		$note = $deal
			/* translators: %s: Bitrix deal id */
			? sprintf( __( 'Sent to Bitrix. Deal %s created.', 'novelsolar-order-bridge' ), $deal )
			: __( 'Sent to Bitrix.', 'novelsolar-order-bridge' );

		if ( is_array( $parsed ) && ! empty( $parsed['duplicate'] ) ) {
			$note = __( 'Already recorded in Bitrix; nothing further was created.', 'novelsolar-order-bridge' );
		}

		$order->add_order_note( $note );
	}

	private static function fail( $order, $message, $retry ) {
		$attempts = (int) $order->get_meta( self::META_ATTEMPTS ) + 1;
		$order->update_meta_data( self::META_ATTEMPTS, $attempts );
		$order->update_meta_data( self::META_ERROR, $message );
		$order->save();

		if ( ! $retry || $attempts >= self::MAX_ATTEMPTS || ! function_exists( 'as_schedule_single_action' ) ) {
			$order->add_order_note(
				/* translators: 1: attempt count, 2: error message */
				sprintf( __( 'Could not send to Bitrix after %1$d attempt(s) and will not retry: %2$s', 'novelsolar-order-bridge' ), $attempts, $message )
			);
			return;
		}

		$index = min( $attempts - 1, count( self::$backoff ) - 1 );
		$delay = self::$backoff[ $index ];

		as_schedule_single_action( time() + $delay, self::HOOK, array( 'order_id' => (int) $order->get_id() ), self::GROUP );

		$order->add_order_note(
			/* translators: 1: error message, 2: minutes until retry */
			sprintf( __( 'Could not send to Bitrix (%1$s). Retrying in %2$d minute(s).', 'novelsolar-order-bridge' ), $message, max( 1, (int) round( $delay / 60 ) ) )
		);
	}

	/** Used by the admin screen's "Send now" action. */
	public static function resend( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return false;
		}
		$order->delete_meta_data( self::META_SENT );
		$order->update_meta_data( self::META_ATTEMPTS, 0 );
		$order->save();
		self::deliver( $order_id );
		return true;
	}
}
