<?php
/**
 * Settings for the order bridge.
 *
 * Deliberately small: where to send, what to sign with, and whether it is on.
 * Everything about how the order becomes a deal lives in the API, so that all
 * three storefronts file orders the same way.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NSOB_Settings {

	const OPTION = 'nsob_settings';

	private static $defaults = array(
		'enabled'       => 'no',
		'api_url'       => '',
		'shared_secret' => '',
		'notice'        => 'yes',
	);

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_nsob_save_settings', array( __CLASS__, 'save' ) );
	}

	public static function all() {
		$stored = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $stored ) ? $stored : array(), self::$defaults );
	}

	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	public static function is( $flag ) {
		return 'yes' === self::get( $flag );
	}

	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Order Bridge', 'novelsolar-order-bridge' ),
			__( 'Order Bridge', 'novelsolar-order-bridge' ),
			'manage_woocommerce',
			'nsob-settings',
			array( __CLASS__, 'render' )
		);
	}

	public static function save() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'novelsolar-order-bridge' ) );
		}

		check_admin_referer( 'nsob_save_settings' );

		$current = self::all();

		$secret = isset( $_POST['shared_secret'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['shared_secret'] ) ) ) : '';

		$settings = array(
			'enabled'       => isset( $_POST['enabled'] ) ? 'yes' : 'no',
			'notice'        => isset( $_POST['notice'] ) ? 'yes' : 'no',
			'api_url'       => isset( $_POST['api_url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['api_url'] ) ) ) : '',
			// An empty box means "leave it alone", so the secret is never
			// echoed back into the page and cannot be wiped by someone saving
			// an unrelated change.
			'shared_secret' => '' !== $secret ? $secret : $current['shared_secret'],
		);

		update_option( self::OPTION, $settings );

		wp_safe_redirect( add_query_arg( array( 'page' => 'nsob-settings', 'saved' => '1' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function render() {
		$s         = self::all();
		$has_secret = ! empty( $s['shared_secret'] );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Novel Solar Order Bridge', 'novelsolar-order-bridge' ); ?></h1>

			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag from our own redirect. ?>
			<?php if ( isset( $_GET['saved'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'novelsolar-order-bridge' ); ?></p></div>
			<?php endif; ?>

			<p class="description" style="max-width:40em">
				<?php esc_html_e( 'Sends each paid or confirmed WooCommerce order to Novel Solar, which files it in Bitrix as a deal. Without this, shop orders never reach the CRM.', 'novelsolar-order-bridge' ); ?>
			</p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="nsob_save_settings">
				<?php wp_nonce_field( 'nsob_save_settings' ); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Send orders', 'novelsolar-order-bridge' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="enabled" value="1" <?php checked( $s['enabled'], 'yes' ); ?>>
								<?php esc_html_e( 'Send orders to Bitrix', 'novelsolar-order-bridge' ); ?>
							</label>
							<p class="description">
								<?php esc_html_e( 'Off by default. Orders placed while this is off are not queued and will not be sent later; use Send now on the order if you need one of them.', 'novelsolar-order-bridge' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="nsob_api_url"><?php esc_html_e( 'API endpoint', 'novelsolar-order-bridge' ); ?></label></th>
						<td>
							<input type="url" id="nsob_api_url" name="api_url" class="regular-text code" value="<?php echo esc_attr( $s['api_url'] ); ?>" placeholder="https://example.com/api/woocommerce/order">
							<p class="description">
								<?php esc_html_e( 'The exact address, https, with no trailing slash. Redirects are not followed, so a near-miss fails rather than quietly working.', 'novelsolar-order-bridge' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="nsob_secret"><?php esc_html_e( 'Shared secret', 'novelsolar-order-bridge' ); ?></label></th>
						<td>
							<input type="password" id="nsob_secret" name="shared_secret" class="regular-text code" value="" autocomplete="new-password">
							<p class="description">
								<?php
								echo $has_secret
									? esc_html__( 'A secret is set. Leave blank to keep it; type a new one to replace it.', 'novelsolar-order-bridge' )
									: esc_html__( 'Not set yet. This must match WOO_BRIDGE_SECRET on the Novel Solar side.', 'novelsolar-order-bridge' );
								?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Delivery message', 'novelsolar-order-bridge' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="notice" value="1" <?php checked( $s['notice'], 'yes' ); ?>>
								<?php esc_html_e( 'Tell customers choosing delivery that an agent will call', 'novelsolar-order-bridge' ); ?>
							</label>
							<p class="description">
								<?php esc_html_e( 'Shows a short note under the delivery option at checkout, because the delivery cost is not known until it is arranged.', 'novelsolar-order-bridge' ); ?>
							</p>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
