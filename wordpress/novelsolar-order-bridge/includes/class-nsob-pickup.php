<?php
/**
 * Telling a pickup customer when their order is ready to collect.
 *
 * Yoast Local SEO already registers the "Ready for pickup" order status, and
 * ships an email for it. Neither is usable as it stands:
 *
 *   1. Its email fires ONLY on the transition transporting -> ready-for-pickup.
 *      Staff move an order Processing -> Ready for pickup, which is no
 *      transition at all as far as that hook is concerned, so the customer is
 *      told nothing and the screen gives no hint that nothing happened.
 *   2. Its get_content_html() calls wc_get_template_html() without passing its
 *      own template_base, so WooCommerce looks for the template in the theme
 *      and in WooCommerce's own templates folder - neither of which holds it.
 *      Even when triggered it renders an empty body.
 *
 * So the STATUS is reused - it is a plain registered status and the label is
 * right - and the email is ours. Yoast's two order emails are taken out of the
 * mailer, because an email that appears in WooCommerce > Emails, says it is
 * enabled, and sends an empty message to a customer is worse than no email.
 *
 * @package NovelSolar\OrderBridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NSOB_Pickup {

	/** The order status staff move an order into. Yoast registers it; we fall back if it is ever gone. */
	const STATUS = 'ready-for-pickup';

	/** Recorded so the admin can see the customer was told, and when. */
	const META_NOTIFIED = '_nsob_pickup_notified_at';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_status_fallback' ), 20 );
		add_filter( 'wc_order_statuses', array( __CLASS__, 'ensure_status_listed' ), 20 );

		// Make WooCommerce fire the _notification hook our email listens on.
		add_filter( 'woocommerce_email_actions', array( __CLASS__, 'register_email_action' ) );
		// Priority 99: Yoast adds its two at the default 10, and this plugin
		// loads first, so removing them at 10 would run before they existed.
		add_filter( 'woocommerce_email_classes', array( __CLASS__, 'register_email_class' ), 99 );

		// Tell a pickup customer at checkout what happens next.
		add_action( 'woocommerce_email_before_order_table', array( __CLASS__, 'processing_email_note' ), 15, 4 );

		// An order waiting to be collected is no less paid than one still being prepared.
		add_filter( 'woocommerce_order_is_paid_statuses', array( __CLASS__, 'count_as_paid' ) );

		// Fulfilment staff work from the list screen, not one order at a time.
		foreach ( array( 'edit-shop_order', 'woocommerce_page_wc-orders' ) as $screen ) {
			add_filter( "bulk_actions-{$screen}", array( __CLASS__, 'bulk_action' ) );
			add_filter( "handle_bulk_actions-{$screen}", array( __CLASS__, 'handle_bulk_action' ), 10, 3 );
		}
		add_action( 'admin_notices', array( __CLASS__, 'bulk_notice' ) );
		add_action( 'admin_head', array( __CLASS__, 'status_colour' ) );
	}

	/**
	 * Yoast Local SEO owns this status today. If it is ever deactivated the
	 * status would vanish from the dropdown and every order already sitting in
	 * it would render as an unknown status, so register our own copy when it is
	 * absent. Registering it twice would simply overwrite, which is why this
	 * checks first rather than racing.
	 */
	public static function register_status_fallback() {
		if ( get_post_status_object( 'wc-' . self::STATUS ) ) {
			return;
		}

		register_post_status(
			'wc-' . self::STATUS,
			array(
				'label'                     => _x( 'Ready for pickup', 'Order status', 'novelsolar-order-bridge' ),
				'public'                    => false,
				'exclude_from_search'       => false,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s: order count */
				'label_count'               => _n_noop( 'Ready for pickup <span class="count">(%s)</span>', 'Ready for pickup <span class="count">(%s)</span>', 'novelsolar-order-bridge' ),
			)
		);
	}

	/** Put it straight after Processing, which is the step it follows. */
	public static function ensure_status_listed( $statuses ) {
		if ( isset( $statuses[ 'wc-' . self::STATUS ] ) ) {
			return $statuses;
		}

		$out = array();
		foreach ( $statuses as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'wc-processing' === $key ) {
				$out[ 'wc-' . self::STATUS ] = _x( 'Ready for pickup', 'Order status', 'novelsolar-order-bridge' );
			}
		}

		return $out;
	}

	public static function register_email_action( $actions ) {
		$actions[] = 'woocommerce_order_status_' . self::STATUS;
		return $actions;
	}

	/**
	 * Our email in, Yoast's two out. See the file header for why theirs go.
	 */
	public static function register_email_class( $emails ) {
		require_once NSOB_PATH . 'includes/class-nsob-email-ready-pickup.php';

		if ( ! class_exists( 'NSOB_Email_Ready_Pickup' ) ) {
			// The class file bows out when WC_Email is absent. Leave Yoast's
			// emails alone rather than removing them and offering nothing.
			return $emails;
		}

		unset( $emails['WC_Email_ReadyForPickup_Order'], $emails['WC_Email_Transporting_Order'] );

		$emails['NSOB_Email_Ready_Pickup'] = new NSOB_Email_Ready_Pickup();

		return $emails;
	}

	public static function count_as_paid( $statuses ) {
		$statuses[] = self::STATUS;
		return $statuses;
	}

	/**
	 * Is this order being collected?
	 *
	 * Read from the order's own shipping line rather than the session, which by
	 * the time an email goes out belongs to whoever is browsing - very possibly
	 * the member of staff who just changed the status.
	 */
	public static function is_pickup( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return false;
		}

		$pickup_ids = class_exists( 'NSOB_Branches' ) ? NSOB_Branches::pickup_method_ids() : array( 'local_pickup', 'pickup_location' );

		foreach ( $order->get_items( 'shipping' ) as $item ) {
			if ( in_array( $item->get_method_id(), $pickup_ids, true ) ) {
				return true;
			}
		}

		// An order carrying a branch was a pickup when it was placed, whatever
		// has happened to the shipping line since.
		return '' !== (string) $order->get_meta( NSOB_Branches::META_ID );
	}

	/**
	 * The branch, as name plus address, or null.
	 *
	 * The name is stored on the order at checkout; the address is looked up
	 * from the branch registry, which is the one copy of it. A branch that has
	 * since been removed from the registry still has its stored name, so the
	 * customer is told where to go even then.
	 */
	public static function branch( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return null;
		}

		$name = (string) $order->get_meta( NSOB_Branches::META_NAME );
		$id   = (string) $order->get_meta( NSOB_Branches::META_ID );

		if ( '' === $name && '' === $id ) {
			return null;
		}

		$record = $id && class_exists( 'NSOB_Branches' ) ? NSOB_Branches::find( $id ) : null;

		return array(
			'name'    => $name ? $name : ( $record ? $record['name'] : '' ),
			'address' => $record && ! empty( $record['address'] ) ? $record['address'] : '',
		);
	}

	/** Paying on collection, rather than having paid already. */
	public static function pays_on_collection( $order ) {
		return $order instanceof WC_Order && ! $order->get_date_paid();
	}

	/**
	 * "We will let you know when it is ready."
	 *
	 * Added to the Processing email only, and only for collections. Without it
	 * the receipt tells a pickup customer their order is "being processed" and
	 * nothing about what happens next or where they are going - the branch they
	 * chose does not appear in any customer email, because WooCommerce renders
	 * emails from a different template than the order page the branch is hooked
	 * onto.
	 */
	public static function processing_email_note( $order, $sent_to_admin, $plain_text, $email = null ) {
		if ( $sent_to_admin || ! $email || 'customer_processing_order' !== $email->id ) {
			return;
		}

		if ( ! self::is_pickup( $order ) ) {
			return;
		}

		$branch = self::branch( $order );
		$where  = $branch && $branch['name'] ? $branch['name'] : '';

		$lines = array();

		$lines[] = $where
			/* translators: %s: branch name */
			? sprintf( __( 'We are getting your order ready. We will email you as soon as it is ready to collect from %s.', 'novelsolar-order-bridge' ), $where )
			: __( 'We are getting your order ready. We will email you as soon as it is ready to collect.', 'novelsolar-order-bridge' );

		$lines[] = __( 'Please wait for that email before travelling to the branch.', 'novelsolar-order-bridge' );

		if ( self::pays_on_collection( $order ) ) {
			$lines[] = __( 'You will pay for your order when you collect it.', 'novelsolar-order-bridge' );
		}

		if ( $branch && $branch['address'] ) {
			/* translators: %s: branch street address */
			$lines[] = sprintf( __( 'Address: %s', 'novelsolar-order-bridge' ), $branch['address'] );
		}

		self::render( $lines, $plain_text );
	}

	/** One writer for both halves of every WooCommerce email. */
	public static function render( array $lines, $plain_text ) {
		if ( $plain_text ) {
			foreach ( $lines as $line ) {
				echo esc_html( $line ) . "\n\n";
			}
			return;
		}

		foreach ( $lines as $line ) {
			echo '<p>' . esc_html( $line ) . '</p>';
		}
	}

	public static function bulk_action( $actions ) {
		$actions['nsob_ready_pickup'] = __( 'Mark ready for pickup', 'novelsolar-order-bridge' );
		return $actions;
	}

	/**
	 * Named nsob_ready_pickup rather than mark_ready-for-pickup on purpose:
	 * WooCommerce claims every bulk action beginning "mark_" and would handle
	 * it as well, changing each order twice.
	 */
	public static function handle_bulk_action( $redirect, $action, $ids ) {
		if ( 'nsob_ready_pickup' !== $action ) {
			return $redirect;
		}

		$changed = 0;
		foreach ( (array) $ids as $id ) {
			$order = wc_get_order( $id );
			if ( ! $order || self::STATUS === $order->get_status() ) {
				continue;
			}
			$order->update_status( self::STATUS, __( 'Marked ready for pickup.', 'novelsolar-order-bridge' ) );
			++$changed;
		}

		return add_query_arg( 'nsob_ready_pickup', $changed, $redirect );
	}

	public static function bulk_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['nsob_ready_pickup'] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$count = absint( $_GET['nsob_ready_pickup'] );

		echo '<div class="notice notice-success is-dismissible"><p>';
		printf(
			/* translators: %d: number of orders */
			esc_html( _n( '%d order marked ready for pickup.', '%d orders marked ready for pickup.', $count, 'novelsolar-order-bridge' ) ),
			absint( $count )
		);
		echo '</p></div>';
	}

	/** A custom status otherwise renders in the same grey as Cancelled. */
	public static function status_colour() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || false === strpos( (string) $screen->id, 'order' ) ) {
			return;
		}

		echo '<style>.order-status.status-ready-for-pickup{background:#d7f0db;color:#1c4b24}</style>';
	}
}
