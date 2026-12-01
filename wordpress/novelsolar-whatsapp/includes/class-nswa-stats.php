<?php
defined( 'ABSPATH' ) || exit;

/**
 * Counts which agent each click went to.
 *
 * This exists to answer one question that is otherwise unanswerable: is the
 * rotation actually spreading enquiries, or is one person getting all of them?
 * Without it, an agent list that silently collapsed to a single number would
 * look exactly like one that worked.
 *
 * The endpoint is public, because the pages that call it are served from cache
 * and cannot carry a nonce — a cached nonce is either stale or shared, so it
 * proves nothing. Nothing here is worth forging: the only thing a flood could
 * do is inflate a counter, so the writes are throttled per IP, the agent id is
 * checked against the configured list, and the whole thing stores one option
 * row that cannot grow beyond the number of agents.
 */
class NSWA_Stats {

	const OPTION = 'nswa_click_stats';

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function register_hooks() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes() {
		register_rest_route(
			'nswa/v1',
			'/click',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'record' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'id' => array(
						'required' => true,
						'type'     => 'string',
					),
				),
			)
		);
	}

	public function record( $request ) {
		if ( ! NSWA_Settings::is( 'track_clicks' ) ) {
			return rest_ensure_response( array( 'ok' => true ) );
		}

		$id = preg_replace( '/\D+/', '', (string) $request->get_param( 'id' ) );
		if ( '' === $id ) {
			return rest_ensure_response( array( 'ok' => true ) );
		}

		// Only ids that are currently configured, so the option cannot be filled
		// with junk keys by anyone posting made-up numbers.
		$known = wp_list_pluck( NSWA_Settings::active_agents(), 'id' );
		if ( ! in_array( $id, $known, true ) ) {
			return rest_ensure_response( array( 'ok' => true ) );
		}

		$throttle = 'nswa_t_' . md5( self::client_ip() );
		if ( get_transient( $throttle ) ) {
			return rest_ensure_response( array( 'ok' => true ) );
		}
		set_transient( $throttle, 1, 3 );

		self::increment( $id );

		return rest_ensure_response( array( 'ok' => true ) );
	}

	public static function increment( $id ) {
		$stats = get_option( self::OPTION, array() );
		if ( ! is_array( $stats ) ) {
			$stats = array();
		}

		$today = wp_date( 'Y-m-d' );
		$row   = isset( $stats[ $id ] ) && is_array( $stats[ $id ] )
			? $stats[ $id ]
			: array(
				'total' => 0,
				'day'   => $today,
				'count' => 0,
				'last'  => 0,
			);

		if ( ! isset( $row['day'] ) || $row['day'] !== $today ) {
			$row['day']   = $today;
			$row['count'] = 0;
		}

		$row['total'] = (int) $row['total'] + 1;
		$row['count'] = (int) $row['count'] + 1;
		$row['last']  = time();

		$stats[ $id ] = $row;

		update_option( self::OPTION, $stats, false );
	}

	public static function all() {
		$stats = get_option( self::OPTION, array() );
		return is_array( $stats ) ? $stats : array();
	}

	public static function for_agent( $id ) {
		$stats = self::all();
		if ( ! isset( $stats[ $id ] ) || ! is_array( $stats[ $id ] ) ) {
			return array(
				'total' => 0,
				'count' => 0,
				'last'  => 0,
				'day'   => '',
			);
		}

		$row   = $stats[ $id ];
		$today = wp_date( 'Y-m-d' );

		return array(
			'total' => isset( $row['total'] ) ? (int) $row['total'] : 0,
			// Yesterday's figure is not today's, however recently it was written.
			'count' => ( isset( $row['day'] ) && $row['day'] === $today ) ? (int) $row['count'] : 0,
			'last'  => isset( $row['last'] ) ? (int) $row['last'] : 0,
			'day'   => isset( $row['day'] ) ? $row['day'] : '',
		);
	}

	public static function reset() {
		delete_option( self::OPTION );
	}

	/**
	 * No proxy headers are trusted here. This value only keys a 3-second write
	 * throttle, so the cost of being wrong is one extra counter increment, and
	 * trusting X-Forwarded-For would let anyone defeat the throttle outright by
	 * sending a different value each time.
	 */
	private static function client_ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : 'unknown';
	}
}
