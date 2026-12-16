<?php
defined( 'ABSPATH' ) || exit;

/**
 * Stored configuration.
 *
 * Every number configured here is printed into the page HTML, because the agent
 * is chosen in the browser rather than on the server — see class-nswa-frontend.php
 * for why. These are public business numbers that already appear on the site, so
 * that is not a leak, but it does mean a scraper can collect all of them at once
 * rather than one at a time. If that ever matters, the fix is a server-side
 * redirect endpoint, not a change here.
 */
class NSWA_Settings {

	const OPTION = 'nswa_settings';

	public static function defaults() {
		return array(
			'enabled'      => 'yes',
			// takeover — rewrite WhatsApp links the site already renders (keeps
			//            Click to Chat, menu links and any shortcode working).
			// button   — render our own floating button.
			// both     — do both. Only useful once Click to Chat is gone.
			'mode'         => 'takeover',
			'country_code' => '234',
			'message'      => 'Hello NovelSolar, I have a question about {page_title}',
			// 0 = a fresh agent on every page view. Above 0, a returning visitor
			// keeps the same agent for that many days, so a conversation already
			// under way is not handed to a stranger.
			'sticky_days'  => 7,
			'track_clicks' => 'yes',
			'button_side'  => 'right',
			'button_bottom' => 90,
			// Below 1025px the theme shows a bottom menu bar about 80px tall, which a
			// desktop-sized offset leaves the button sitting on top of.
			'button_bottom_mobile' => 96,
			'button_gap'   => 20,
			'agents'       => array(),
		);
	}

	public static function agent_defaults() {
		return array(
			'label'   => '',
			'number'  => '',
			'weight'  => 1,
			'enabled' => 'yes',
		);
	}

	public static function all() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$merged = wp_parse_args( $saved, self::defaults() );

		if ( ! is_array( $merged['agents'] ) ) {
			$merged['agents'] = array();
		}

		return $merged;
	}

	public static function get( $key, $fallback = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	public static function is( $key ) {
		return 'yes' === self::get( $key );
	}

	/**
	 * Digits only, with a country code, which is the only form wa.me accepts.
	 *
	 * Getting this wrong is the single most likely setup mistake — WhatsApp
	 * answers a malformed number with a generic "phone number shared via url is
	 * invalid" page rather than an error anyone can act on — so the admin screen
	 * shows the result of this function next to every row.
	 */
	public static function normalise_number( $raw, $country_code = '' ) {
		$digits = preg_replace( '/\D+/', '', (string) $raw );
		if ( '' === $digits ) {
			return '';
		}

		$cc = preg_replace( '/\D+/', '', (string) $country_code );
		if ( '' === $cc ) {
			return $digits;
		}

		if ( 0 === strpos( $digits, '00' . $cc ) ) {
			// 00234803… — an international prefix typed out in full.
			$digits = substr( $digits, 2 );
		} elseif ( '0' === $digits[0] ) {
			// 0803… — the local form almost everyone types.
			$digits = $cc . ltrim( $digits, '0' );
		} elseif ( 0 !== strpos( $digits, $cc ) && strlen( $digits ) <= 10 ) {
			// 803… — local form with the trunk zero already dropped.
			//
			// 10 is the length of a Nigerian number without its trunk zero, and
			// the limit matters: at 11 this branch also swallowed a complete US
			// (14155550123) or South African (27821234567) number and prepended
			// 234 to it, which WhatsApp answers with a generic "invalid number"
			// page rather than anything anyone could diagnose. A number already
			// long enough to carry its own country code is left exactly as typed.
			$digits = $cc . $digits;
		}

		return $digits;
	}

	/**
	 * The agents actually in play: switched on, with a usable number, deduped.
	 *
	 * The id is the normalised number itself. It is stable across edits to the
	 * label or the weight, which is what sticky assignment and the click counts
	 * both need, and changing the number genuinely is a different agent.
	 */
	public static function active_agents() {
		$all   = self::all();
		$cc    = $all['country_code'];
		$out   = array();
		$seen  = array();

		foreach ( $all['agents'] as $agent ) {
			$agent = wp_parse_args( is_array( $agent ) ? $agent : array(), self::agent_defaults() );

			if ( 'yes' !== $agent['enabled'] ) {
				continue;
			}

			$number = self::normalise_number( $agent['number'], $cc );
			if ( strlen( $number ) < 8 || isset( $seen[ $number ] ) ) {
				continue;
			}
			$seen[ $number ] = true;

			$weight = (int) $agent['weight'];
			if ( $weight < 1 ) {
				$weight = 1;
			}

			$out[] = array(
				'id'     => $number,
				'label'  => $agent['label'],
				'number' => $number,
				'weight' => $weight,
			);
		}

		return $out;
	}

	public static function save( $raw ) {
		$defaults = self::defaults();
		$clean    = array();

		$clean['enabled']      = isset( $raw['enabled'] ) ? 'yes' : 'no';
		$clean['track_clicks'] = isset( $raw['track_clicks'] ) ? 'yes' : 'no';

		$mode = isset( $raw['mode'] ) ? sanitize_text_field( $raw['mode'] ) : '';
		$clean['mode'] = in_array( $mode, array( 'takeover', 'button', 'both' ), true ) ? $mode : $defaults['mode'];

		$clean['country_code'] = preg_replace( '/\D+/', '', isset( $raw['country_code'] ) ? (string) $raw['country_code'] : '' );
		$clean['message']      = isset( $raw['message'] ) ? sanitize_textarea_field( $raw['message'] ) : '';

		$sticky = isset( $raw['sticky_days'] ) ? (int) $raw['sticky_days'] : 0;
		$clean['sticky_days'] = max( 0, min( 365, $sticky ) );

		$side = isset( $raw['button_side'] ) ? sanitize_text_field( $raw['button_side'] ) : '';
		$clean['button_side'] = in_array( $side, array( 'right', 'left' ), true ) ? $side : 'right';

		$clean['button_bottom'] = max( 0, min( 400, isset( $raw['button_bottom'] ) ? (int) $raw['button_bottom'] : 0 ) );
		$clean['button_bottom_mobile'] = max( 0, min( 400, isset( $raw['button_bottom_mobile'] ) ? (int) $raw['button_bottom_mobile'] : 96 ) );
		$clean['button_gap']    = max( 0, min( 400, isset( $raw['button_gap'] ) ? (int) $raw['button_gap'] : 0 ) );

		$agents = array();
		if ( isset( $raw['agents'] ) && is_array( $raw['agents'] ) ) {
			foreach ( $raw['agents'] as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$number = isset( $row['number'] ) ? trim( (string) $row['number'] ) : '';
				$label  = isset( $row['label'] ) ? trim( (string) $row['label'] ) : '';

				// A row with neither a number nor a name is one of the blanks
				// the form always renders; drop it rather than storing noise.
				if ( '' === $number && '' === $label ) {
					continue;
				}

				$weight = isset( $row['weight'] ) ? (int) $row['weight'] : 1;

				$agents[] = array(
					'label'   => sanitize_text_field( $label ),
					'number'  => sanitize_text_field( $number ),
					'weight'  => max( 1, min( 100, $weight ) ),
					'enabled' => ! empty( $row['enabled'] ) ? 'yes' : 'no',
				);
			}
		}
		$clean['agents'] = $agents;

		update_option( self::OPTION, $clean, false );

		return $clean;
	}
}
