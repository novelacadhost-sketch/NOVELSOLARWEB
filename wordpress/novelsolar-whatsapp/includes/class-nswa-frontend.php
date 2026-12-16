<?php
defined( 'ABSPATH' ) || exit;

/**
 * Puts the agent list in front of the browser and lets the browser choose.
 *
 * THE AGENT IS PICKED IN JAVASCRIPT, NOT IN PHP, AND THAT IS THE WHOLE DESIGN.
 *
 * This site is served by LiteSpeed with full-page caching. A number chosen in
 * PHP is baked into the cached HTML, so the first visitor to warm a page would
 * decide which agent every later visitor gets until that page's cache expires —
 * one agent taking every enquiry on the busiest pages and the rest taking none.
 * It would look like it worked when tested in a logged-in browser (admins skip
 * the cache) and quietly fail for customers, which is the worst failure shape
 * there is.
 *
 * Picking in the browser means the HTML is identical for everybody and stays
 * cacheable, and the choice is made fresh per visitor. The cost is that all the
 * numbers appear in the page source — see the note in class-nswa-settings.php.
 */
class NSWA_Frontend {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function register_hooks() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wp_footer', array( $this, 'render_button' ), 20 );
	}

	/** Nothing to do without at least one usable number. */
	private function active() {
		if ( ! NSWA_Settings::is( 'enabled' ) ) {
			return array();
		}
		return NSWA_Settings::active_agents();
	}

	public function enqueue() {
		if ( is_admin() || is_feed() ) {
			return;
		}

		$agents = $this->active();
		if ( empty( $agents ) ) {
			return;
		}

		$settings = NSWA_Settings::all();
		$mode     = $settings['mode'];

		wp_enqueue_script(
			'nswa',
			NSWA_URL . 'assets/nswa.js',
			array(),
			NSWA_VERSION,
			true
		);

		$config = array(
			'agents'     => $agents,
			'takeover'   => ( 'takeover' === $mode || 'both' === $mode ),
			'message'    => $settings['message'],
			'stickyDays' => (int) $settings['sticky_days'],
			'track'      => ( 'yes' === $settings['track_clicks'] ),
			'endpoint'   => esc_url_raw( rest_url( 'nswa/v1/click' ) ),
			'siteName'   => get_bloginfo( 'name' ),
		);

		wp_add_inline_script(
			'nswa',
			'window.NSWA = ' . wp_json_encode( $config ) . ';',
			'before'
		);

		if ( 'takeover' !== $mode ) {
			wp_enqueue_style( 'nswa', NSWA_URL . 'assets/nswa.css', array(), NSWA_VERSION );
		}
	}

	public function render_button() {
		if ( is_admin() || is_feed() ) {
			return;
		}

		$settings = NSWA_Settings::all();
		if ( 'takeover' === $settings['mode'] ) {
			return;
		}

		$agents = $this->active();
		if ( empty( $agents ) ) {
			return;
		}

		// The href is a real link to the first agent rather than a placeholder,
		// so the button still reaches somebody if the script fails to load. The
		// script replaces it with the chosen agent on load.
		$fallback = 'https://wa.me/' . rawurlencode( $agents[0]['number'] );

		$style = sprintf(
			'--nswa-bottom:%dpx;--nswa-bottom-m:%dpx;%s:%dpx;',
			(int) $settings['button_bottom'],
			(int) $settings['button_bottom_mobile'],
			'left' === $settings['button_side'] ? 'left' : 'right',
			(int) $settings['button_gap']
		);

		printf(
			'<a class="nswa-float" href="%s" target="_blank" rel="noopener nofollow" style="%s" aria-label="%s">%s</a>',
			esc_url( $fallback ),
			esc_attr( $style ),
			esc_attr__( 'Chat with us on WhatsApp', 'nswa' ),
			self::logo_svg()
		);
	}

	private static function logo_svg() {
		return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M17.47 14.38c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.96-.94 1.16-.17.2-.35.22-.65.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.49-1.76-1.66-2.06-.17-.3-.02-.46.13-.61.14-.14.3-.35.45-.53.15-.18.2-.3.3-.5.1-.2.05-.38-.02-.53-.08-.15-.67-1.61-.92-2.21-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.8.38-.27.3-1.04 1.02-1.04 2.48s1.07 2.88 1.22 3.08c.15.2 2.1 3.2 5.08 4.49.71.3 1.26.49 1.69.63.71.22 1.36.19 1.87.12.57-.09 1.76-.72 2.01-1.41.25-.69.25-1.29.17-1.41-.07-.12-.27-.2-.57-.35M12.05 21.8h-.02a9.78 9.78 0 0 1-4.98-1.37l-.36-.21-3.7.97.99-3.61-.23-.37a9.77 9.77 0 0 1-1.5-5.22c0-5.4 4.4-9.8 9.81-9.8 2.62 0 5.08 1.03 6.93 2.88a9.74 9.74 0 0 1 2.87 6.93c0 5.4-4.4 9.8-9.81 9.8M20.5 3.49A11.68 11.68 0 0 0 12.05 0C5.57 0 .3 5.27.3 11.75c0 2.07.54 4.1 1.57 5.88L.2 24l6.53-1.71a11.7 11.7 0 0 0 5.32 1.35h.01c6.48 0 11.75-5.27 11.75-11.75 0-3.14-1.22-6.09-3.44-8.31"/></svg>';
	}
}
