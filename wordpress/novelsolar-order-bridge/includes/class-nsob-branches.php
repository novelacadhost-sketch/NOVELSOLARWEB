<?php
/**
 * Branch capture at checkout.
 *
 * WooCommerce has no concept of which shop a pickup order is collected from.
 * "Pickup at a Branch (Select location)" is a shipping-method label and nothing
 * more: the local_pickup instance behind it is a shipping zone covering eleven
 * states, so every pickup order looks identical no matter which of the 37
 * branches the customer meant.
 *
 * Bitrix needs that answer. The Deal "Branch" field drives which warehouse the
 * stock comes off and which branch manager is messaged, so an order without one
 * reaches the CRM as "not matched automatically" and nobody is told to prepare
 * it.
 *
 * So ask at checkout, from the same branch registry the Nuxt site uses -
 * generated from app/utils/locations.ts by scripts/generate-wp-branches.mjs,
 * never typed out again by hand.
 *
 * Delivery orders deliberately do NOT get this field. Which branch fulfils a
 * delivery is decided when the agent calls to arrange it, not by the customer.
 *
 * @package NovelSolar\OrderBridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NSOB_Branches {

	/** Order meta: the iblock-28 element id. This is what Bitrix wants. */
	const META_ID = '_nsob_branch_bitrix_id';

	/** Order meta: the name as shown, kept so the order screen reads sensibly. */
	const META_NAME = '_nsob_branch_name';

	const FIELD = 'nsob_branch';

	/** @var array|null Lazily loaded, so the file is not read on every request. */
	private static $cache = null;

	public static function init() {
		add_action( 'woocommerce_after_order_notes', array( __CLASS__, 'render_field' ) );
		add_action( 'woocommerce_checkout_process', array( __CLASS__, 'validate' ) );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'woocommerce_admin_order_data_after_shipping_address', array( __CLASS__, 'show_on_admin' ) );
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'show_on_receipt' ) );
	}

	/**
	 * @return array List of array{bitrix_id,name,city,state,address}.
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$file        = NSOB_PATH . 'includes/branches.php';
			$list        = is_readable( $file ) ? include $file : array();
			self::$cache = is_array( $list ) ? $list : array();
		}
		return self::$cache;
	}

	public static function find( $bitrix_id ) {
		foreach ( self::all() as $branch ) {
			if ( (string) $branch['bitrix_id'] === (string) $bitrix_id ) {
				return $branch;
			}
		}
		return null;
	}

	/**
	 * The pickup shipping METHOD ids, as WooCommerce itself resolves them.
	 *
	 * Matched on the method rather than the instance, so adding a second pickup
	 * zone later does not quietly disable the branch question for it. A store
	 * can register its own pickup methods, which is why this asks WooCommerce
	 * rather than hardcoding 'local_pickup'.
	 */
	public static function pickup_method_ids() {
		$ids = array( 'local_pickup', 'pickup_location' );

		if ( class_exists( 'Automattic\WooCommerce\Utilities\LocalPickupUtils' ) ) {
			$known = \Automattic\WooCommerce\Utilities\LocalPickupUtils::get_local_pickup_method_ids();
			if ( ! empty( $known ) ) {
				$ids = $known;
			}
		}

		return $ids;
	}

	/** Is the customer collecting? Read from the session, which is what the order is built from. */
	public static function is_pickup() {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return false;
		}

		$chosen = (array) WC()->session->get( 'chosen_shipping_methods', array() );
		if ( empty( $chosen ) ) {
			return false;
		}

		$pickup_ids = self::pickup_method_ids();

		foreach ( $chosen as $rate_id ) {
			$method_id = current( explode( ':', (string) $rate_id ) );
			if ( in_array( $method_id, $pickup_ids, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * ALWAYS rendered, and hidden by script when the customer is not collecting.
	 *
	 * Changing shipping method on the checkout page is an AJAX call that
	 * refreshes the order review, NOT the form fields - so a field rendered
	 * only for pickup is simply absent for anyone who arrives on delivery and
	 * then changes their mind, with no way back short of a reload. Rendering it
	 * once and toggling it is the only arrangement that survives that.
	 *
	 * This is the shortcode checkout's hook. The block checkout does not fire
	 * it; if the store ever switches, this needs a block equivalent.
	 */
	public static function render_field( $checkout ) {
		$options = array( '' => __( 'Select the branch you will collect from', 'novelsolar-order-bridge' ) );
		foreach ( self::all() as $branch ) {
			$label = $branch['name'];
			if ( ! empty( $branch['city'] ) && false === stripos( $label, $branch['city'] ) ) {
				$label .= ' - ' . $branch['city'];
			}
			$options[ $branch['bitrix_id'] ] = $label;
		}

		echo '<div id="nsob_branch_field"' . ( self::is_pickup() ? '' : ' style="display:none"' ) . '>';
		woocommerce_form_field(
			self::FIELD,
			array(
				'type'        => 'select',
				'required'    => true,
				'class'       => array( 'form-row-wide' ),
				'label'       => __( 'Collect from', 'novelsolar-order-bridge' ),
				'description' => __( 'We will have your order ready at this branch.', 'novelsolar-order-bridge' ),
				'options'     => $options,
			),
			$checkout->get_value( self::FIELD )
		);
		echo '</div>';

		self::render_toggle_script();
	}

	/**
	 * Show the branch question exactly when a pickup rate is selected.
	 *
	 * Inline rather than an enqueued file because it is a few lines and has to
	 * run on a page WooCommerce re-renders underneath it; `updated_checkout` is
	 * the event that fires after every shipping-method change.
	 */
	private static function render_toggle_script() {
		$ids = wp_json_encode( array_values( self::pickup_method_ids() ) );
		?>
		<script>
		( function ( $ ) {
			if ( ! $ ) { return; }
			var pickup = <?php echo $ids; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>;
			function sync() {
				var chosen = $( 'input[name^="shipping_method"]:checked, input[name^="shipping_method"][type="hidden"]' )
					.map( function () { return String( $( this ).val() || '' ).split( ':' )[0]; } )
					.get();
				var isPickup = false;
				for ( var i = 0; i < chosen.length; i++ ) {
					if ( pickup.indexOf( chosen[ i ] ) !== -1 ) { isPickup = true; }
				}
				$( '#nsob_branch_field' ).toggle( isPickup );
				$( '#<?php echo esc_js( self::FIELD ); ?>' ).prop( 'required', isPickup );
			}
			$( document.body ).on( 'updated_checkout', sync );
			$( document ).on( 'change', 'input[name^="shipping_method"]', sync );
			$( sync );
		} )( window.jQuery );
		</script>
		<?php
	}

	/**
	 * A branch that is not on the list is refused rather than stored.
	 *
	 * The value arrives from a form the customer can edit, and an unknown id
	 * would travel all the way to Bitrix before failing - where it would show
	 * as a deal pointing at a branch element that does not exist.
	 *
	 * Gated on the SESSION, not on what was posted, so hiding the field in the
	 * browser cannot skip the question.
	 */
	public static function validate() {
		if ( ! self::is_pickup() ) {
			return;
		}

		// WooCommerce verifies the checkout nonce before this hook runs.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$value = isset( $_POST[ self::FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::FIELD ] ) ) : '';

		if ( '' === $value ) {
			wc_add_notice( __( 'Please choose the branch you will collect your order from.', 'novelsolar-order-bridge' ), 'error' );
			return;
		}

		if ( ! self::find( $value ) ) {
			wc_add_notice( __( 'That branch is not available. Please choose another.', 'novelsolar-order-bridge' ), 'error' );
		}
	}

	public static function save( $order, $data ) {
		if ( ! self::is_pickup() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$value  = isset( $_POST[ self::FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::FIELD ] ) ) : '';
		$branch = self::find( $value );

		if ( ! $branch ) {
			return;
		}

		$order->update_meta_data( self::META_ID, $branch['bitrix_id'] );
		$order->update_meta_data( self::META_NAME, $branch['name'] );
	}

	public static function show_on_admin( $order ) {
		$name = $order->get_meta( self::META_NAME );
		if ( ! $name ) {
			return;
		}
		echo '<p><strong>' . esc_html__( 'Collect from:', 'novelsolar-order-bridge' ) . '</strong> ' . esc_html( $name ) . '</p>';
	}

	public static function show_on_receipt( $order ) {
		$name = $order->get_meta( self::META_NAME );
		if ( ! $name ) {
			return;
		}
		$branch  = self::find( $order->get_meta( self::META_ID ) );
		$address = $branch && ! empty( $branch['address'] ) ? $branch['address'] : '';

		echo '<h2>' . esc_html__( 'Collection branch', 'novelsolar-order-bridge' ) . '</h2>';
		echo '<p>' . esc_html( $name );
		if ( $address ) {
			echo '<br><span class="nsob-branch-address">' . esc_html( $address ) . '</span>';
		}
		echo '</p>';
	}
}
