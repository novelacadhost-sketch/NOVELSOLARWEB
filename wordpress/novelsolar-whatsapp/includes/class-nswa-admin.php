<?php
defined( 'ABSPATH' ) || exit;

/**
 * Settings → WhatsApp Rotator.
 */
class NSWA_Admin {

	const PAGE  = 'nswa-settings';
	const NONCE = 'nswa_save';

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function register_hooks() {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_post_nswa_save', array( $this, 'handle_save' ) );
		add_action( 'admin_post_nswa_reset_stats', array( $this, 'handle_reset' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( NSWA_DIR . 'novelsolar-whatsapp.php' ), array( $this, 'action_links' ) );
	}

	public function action_links( $links ) {
		$url = admin_url( 'options-general.php?page=' . self::PAGE );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'nswa' ) . '</a>' );
		return $links;
	}

	public function add_page() {
		add_options_page(
			__( 'WhatsApp Rotator', 'nswa' ),
			__( 'WhatsApp Rotator', 'nswa' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render' )
		);
	}

	public function enqueue( $hook ) {
		if ( 'settings_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_script( 'nswa-admin', NSWA_URL . 'assets/nswa-admin.js', array(), NSWA_VERSION, true );
	}

	public function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'nswa' ) );
		}
		check_admin_referer( self::NONCE );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
		$raw = isset( $_POST['nswa'] ) ? wp_unslash( $_POST['nswa'] ) : array();
		NSWA_Settings::save( is_array( $raw ) ? $raw : array() );

		wp_safe_redirect( add_query_arg( 'nswa-saved', '1', admin_url( 'options-general.php?page=' . self::PAGE ) ) );
		exit;
	}

	public function handle_reset() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'nswa' ) );
		}
		check_admin_referer( self::NONCE );

		NSWA_Stats::reset();

		wp_safe_redirect( add_query_arg( 'nswa-reset', '1', admin_url( 'options-general.php?page=' . self::PAGE ) ) );
		exit;
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = NSWA_Settings::all();
		$active   = NSWA_Settings::active_agents();
		$agents   = $settings['agents'];

		// Always offer a blank row, so adding the first agent needs no clicking.
		$rows = $agents;
		$rows[] = NSWA_Settings::agent_defaults();

		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'WhatsApp Rotator', 'nswa' ); ?></h1>
			<p><a class="button" href="<?php echo esc_url( NSWA_Dashboard::url() ); ?>"><?php esc_html_e( 'See click statistics', 'nswa' ); ?></a></p>

			<?php if ( isset( $_GET['nswa-saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Saved.', 'nswa' ); ?></p></div>
			<?php endif; ?>

			<?php if ( isset( $_GET['nswa-reset'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Click counts cleared.', 'nswa' ); ?></p></div>
			<?php endif; ?>

			<?php if ( 'yes' === $settings['enabled'] && empty( $active ) ) : ?>
				<div class="notice notice-warning"><p>
					<?php esc_html_e( 'No usable numbers yet, so nothing is being changed on the site. Add at least one number below.', 'nswa' ); ?>
				</p></div>
			<?php elseif ( 'yes' === $settings['enabled'] && 1 === count( $active ) ) : ?>
				<div class="notice notice-info"><p>
					<?php esc_html_e( 'Only one number is switched on, so every enquiry goes to it. Add more to share them out.', 'nswa' ); ?>
				</p></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="nswa_save" />
				<?php wp_nonce_field( self::NONCE ); ?>

				<h2><?php esc_html_e( 'Numbers', 'nswa' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'Type numbers however you like — 0803 123 4567, +234 803 123 4567 or 2348031234567 all work. The "Sends to" column shows what WhatsApp will actually be given, and appears once you save.', 'nswa' ); ?>
				</p>

				<table class="widefat striped" id="nswa-agents" style="max-width:1000px;margin-top:12px;">
					<thead>
						<tr>
							<th style="width:60px;"><?php esc_html_e( 'On', 'nswa' ); ?></th>
							<th><?php esc_html_e( 'Name', 'nswa' ); ?></th>
							<th><?php esc_html_e( 'WhatsApp number', 'nswa' ); ?></th>
							<th style="width:90px;"><?php esc_html_e( 'Share', 'nswa' ); ?></th>
							<th style="width:170px;"><?php esc_html_e( 'Sends to', 'nswa' ); ?></th>
							<th style="width:150px;"><?php esc_html_e( 'Clicks', 'nswa' ); ?></th>
							<th style="width:70px;"></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $rows as $i => $row ) : ?>
						<?php
						$row    = wp_parse_args( is_array( $row ) ? $row : array(), NSWA_Settings::agent_defaults() );
						$number = NSWA_Settings::normalise_number( $row['number'], $settings['country_code'] );
						$stats  = '' !== $number ? NSWA_Stats::for_agent( $number ) : null;
						// Worth pointing out rather than silently accepting: either
						// it is genuinely a number from another country, or it was
						// typed in a form this could not place.
						$foreign = ( '' !== $number
							&& '' !== $settings['country_code']
							&& 0 !== strpos( $number, $settings['country_code'] ) );
						?>
						<tr>
							<td>
								<input type="checkbox" name="nswa[agents][<?php echo (int) $i; ?>][enabled]" value="1" <?php checked( 'yes', $row['enabled'] ); ?> />
							</td>
							<td>
								<input type="text" class="regular-text" name="nswa[agents][<?php echo (int) $i; ?>][label]"
									value="<?php echo esc_attr( $row['label'] ); ?>" placeholder="<?php esc_attr_e( 'Sales — Tunde', 'nswa' ); ?>" />
							</td>
							<td>
								<input type="text" class="regular-text" name="nswa[agents][<?php echo (int) $i; ?>][number]"
									value="<?php echo esc_attr( $row['number'] ); ?>" placeholder="0803 123 4567" />
							</td>
							<td>
								<input type="number" min="1" max="100" style="width:70px;" name="nswa[agents][<?php echo (int) $i; ?>][weight]"
									value="<?php echo esc_attr( (string) $row['weight'] ); ?>" />
							</td>
							<td>
								<?php if ( '' !== $number ) : ?>
									<code><?php echo esc_html( $number ); ?></code>
									<?php if ( $foreign ) : ?>
										<br /><span style="color:#b26200;">
											<?php
											printf(
												/* translators: %s: the configured country code, e.g. 234 */
												esc_html__( 'Does not start with %s — check this is right', 'nswa' ),
												esc_html( $settings['country_code'] )
											);
											?>
										</span>
									<?php endif; ?>
								<?php else : ?>
									<span class="description">&mdash;</span>
								<?php endif; ?>
							</td>
							<td>
								<?php if ( $stats ) : ?>
									<?php
									printf(
										/* translators: 1: clicks today, 2: clicks all time */
										esc_html__( '%1$d today, %2$d total', 'nswa' ),
										(int) $stats['count'],
										(int) $stats['total']
									);
									?>
								<?php else : ?>
									<span class="description">&mdash;</span>
								<?php endif; ?>
							</td>
							<td>
								<button type="button" class="button-link nswa-remove" style="color:#b32d2e;"><?php esc_html_e( 'Remove', 'nswa' ); ?></button>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>

				<p>
					<button type="button" class="button" id="nswa-add"><?php esc_html_e( '+ Add a number', 'nswa' ); ?></button>
				</p>

				<p class="description" style="max-width:700px;">
					<strong><?php esc_html_e( 'Share', 'nswa' ); ?></strong>
					<?php esc_html_e( 'is how much of the traffic that number takes relative to the others. Leave every row at 1 for an even split; set one to 2 and it gets twice as many as a row set to 1.', 'nswa' ); ?>
				</p>

				<h2><?php esc_html_e( 'Behaviour', 'nswa' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Active', 'nswa' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="nswa[enabled]" value="1" <?php checked( 'yes', $settings['enabled'] ); ?> />
								<?php esc_html_e( 'Share enquiries between the numbers above', 'nswa' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Switch this off and the site goes back to whatever it did before, with nothing removed.', 'nswa' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Where the button comes from', 'nswa' ); ?></th>
						<td>
							<label style="display:block;margin-bottom:6px;">
								<input type="radio" name="nswa[mode]" value="takeover" <?php checked( 'takeover', $settings['mode'] ); ?> />
								<strong><?php esc_html_e( 'Use the buttons already on the site', 'nswa' ); ?></strong>
								&mdash; <?php esc_html_e( 'recommended. Keeps Click to Chat exactly as it looks now and only changes which number it opens. Also covers WhatsApp links in menus, pages and products.', 'nswa' ); ?>
							</label>
							<label style="display:block;margin-bottom:6px;">
								<input type="radio" name="nswa[mode]" value="button" <?php checked( 'button', $settings['mode'] ); ?> />
								<?php esc_html_e( 'Show this plugin\'s own floating button', 'nswa' ); ?>
								&mdash; <?php esc_html_e( 'for when Click to Chat is switched off.', 'nswa' ); ?>
							</label>
							<label style="display:block;">
								<input type="radio" name="nswa[mode]" value="both" <?php checked( 'both', $settings['mode'] ); ?> />
								<?php esc_html_e( 'Both', 'nswa' ); ?>
								&mdash; <?php esc_html_e( 'you will get two buttons if Click to Chat is still active.', 'nswa' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="nswa-sticky"><?php esc_html_e( 'Keep the same agent for', 'nswa' ); ?></label></th>
						<td>
							<input type="number" id="nswa-sticky" min="0" max="365" style="width:80px;" name="nswa[sticky_days]" value="<?php echo esc_attr( (string) $settings['sticky_days'] ); ?>" />
							<?php esc_html_e( 'days', 'nswa' ); ?>
							<p class="description">
								<?php esc_html_e( 'A customer who comes back within this many days reaches the same person, so a conversation already under way is not handed to someone who knows nothing about it. Set 0 to pick fresh every time.', 'nswa' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="nswa-message"><?php esc_html_e( 'Opening message', 'nswa' ); ?></label></th>
						<td>
							<textarea id="nswa-message" name="nswa[message]" rows="2" class="large-text"><?php echo esc_textarea( $settings['message'] ); ?></textarea>
							<p class="description">
								<?php esc_html_e( 'Typed into the customer\'s chat box for them. Use {page_title}, {page_url} or {site_name}. Leave empty to keep whatever message the existing button already sends.', 'nswa' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="nswa-cc"><?php esc_html_e( 'Country code', 'nswa' ); ?></label></th>
						<td>
							<input type="text" id="nswa-cc" style="width:80px;" name="nswa[country_code]" value="<?php echo esc_attr( $settings['country_code'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Added to numbers typed in local form. 234 for Nigeria.', 'nswa' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Count clicks', 'nswa' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="nswa[track_clicks]" value="1" <?php checked( 'yes', $settings['track_clicks'] ); ?> />
								<?php esc_html_e( 'Record how many chats each number was given', 'nswa' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Shown in the Clicks column above. This is the only way to tell whether the split is really happening.', 'nswa' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Own button position', 'nswa' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Only used when this plugin draws the button itself.', 'nswa' ); ?></p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Corner', 'nswa' ); ?></th>
						<td>
							<label><input type="radio" name="nswa[button_side]" value="right" <?php checked( 'right', $settings['button_side'] ); ?> /> <?php esc_html_e( 'Right', 'nswa' ); ?></label>
							&nbsp;&nbsp;
							<label><input type="radio" name="nswa[button_side]" value="left" <?php checked( 'left', $settings['button_side'] ); ?> /> <?php esc_html_e( 'Left', 'nswa' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="nswa-bottom"><?php esc_html_e( 'Distance from the bottom (computers)', 'nswa' ); ?></label></th>
						<td>
							<input type="number" id="nswa-bottom" min="0" max="400" style="width:80px;" name="nswa[button_bottom]" value="<?php echo esc_attr( (string) $settings['button_bottom'] ); ?>" /> px
							<p class="description"><?php esc_html_e( 'Raise this above the phone menu bar so the button does not sit on top of it. 90 clears a typical bar.', 'nswa' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="nswa-bottom-m"><?php esc_html_e( 'Distance from the bottom (phones and tablets)', 'nswa' ); ?></label></th>
						<td>
							<input type="number" id="nswa-bottom-m" min="0" max="400" style="width:80px;" name="nswa[button_bottom_mobile]" value="<?php echo esc_attr( (string) $settings['button_bottom_mobile'] ); ?>" /> px
							<p class="description"><?php esc_html_e( 'Used on screens under 1025px wide, including foldables, where the theme shows a menu bar along the bottom (about 80px tall). 96 clears it, so the button never covers Wishlist or the other menu items.', 'nswa' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="nswa-gap"><?php esc_html_e( 'Distance from the side', 'nswa' ); ?></label></th>
						<td>
							<input type="number" id="nswa-gap" min="0" max="400" style="width:80px;" name="nswa[button_gap]" value="<?php echo esc_attr( (string) $settings['button_gap'] ); ?>" /> px
						</td>
					</tr>
				</table>

				<?php submit_button( __( 'Save changes', 'nswa' ) ); ?>
			</form>

			<hr />

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
				onsubmit="return confirm('<?php echo esc_js( __( 'Clear every recorded click count? This cannot be undone.', 'nswa' ) ); ?>');">
				<input type="hidden" name="action" value="nswa_reset_stats" />
				<?php wp_nonce_field( self::NONCE ); ?>
				<?php submit_button( __( 'Clear click counts', 'nswa' ), 'delete', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}
}
