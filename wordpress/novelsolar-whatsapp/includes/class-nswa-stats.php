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

	// The option above only knows "today" and "all time". The dashboard needs to
	// answer "last 7 days" or "March", which means one row per click.
	const DB_OPTION  = 'nswa_db_version';
	const DB_VERSION = '1';
	const SINCE_OPTION = 'nswa_history_since';
	const PRUNE_HOOK = 'nswa_prune_clicks';
	const KEEP_DAYS  = 400;

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function register_hooks() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_action( self::PRUNE_HOOK, array( __CLASS__, 'prune' ) );

		// An updated zip does not fire the activation hook, so the table is
		// created the first time the new code runs instead.
		self::maybe_install();

		if ( ! wp_next_scheduled( self::PRUNE_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::PRUNE_HOOK );
		}
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'nswa_clicks';
	}

	public static function history_ready() {
		return self::DB_VERSION === get_option( self::DB_OPTION );
	}

	public static function maybe_install() {
		if ( self::history_ready() ) {
			return;
		}

		// A failed create must not be retried on every page view.
		if ( get_transient( 'nswa_install_failed' ) ) {
			return;
		}

		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		// day and hour are the SITE-local date and hour, stored at write time, so
		// "per day" and "per hour" are plain GROUP BYs. Converting UTC in SQL would
		// depend on MySQL timezone tables that shared hosting often lacks.
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				agent_id varchar(20) NOT NULL,
				clicked_at datetime NOT NULL,
				day date NOT NULL,
				hour tinyint(3) unsigned NOT NULL,
				page varchar(190) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY day_agent (day,agent_id),
				KEY clicked_at (clicked_at)
			) {$charset};"
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		if ( $exists === $table ) {
			update_option( self::DB_OPTION, self::DB_VERSION, true );
			add_option( self::SINCE_OPTION, time(), '', 'no' );
		} else {
			set_transient( 'nswa_install_failed', 1, HOUR_IN_SECONDS );
		}
	}

	public static function prune() {
		if ( ! self::history_ready() ) {
			return;
		}
		global $wpdb;
		$cut = gmdate( 'Y-m-d H:i:s', time() - self::KEEP_DAYS * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE clicked_at < %s', $cut ) );
	}

	/** Path only: a query string can carry tokens or an email address. */
	public static function clean_page( $raw ) {
		$path = wp_parse_url( (string) $raw, PHP_URL_PATH );
		if ( ! is_string( $path ) || '' === $path || '/' !== $path[0] ) {
			return '';
		}
		return substr( sanitize_text_field( $path ), 0, 190 );
	}

	private static function log_click( $id, $page ) {
		if ( ! self::history_ready() ) {
			return;
		}
		global $wpdb;
		$now = time();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			self::table(),
			array(
				'agent_id'   => $id,
				'clicked_at' => gmdate( 'Y-m-d H:i:s', $now ),
				'day'        => wp_date( 'Y-m-d', $now ),
				'hour'       => (int) wp_date( 'G', $now ),
				'page'       => $page,
			),
			array( '%s', '%s', '%s', '%d', '%s' )
		);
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
		self::log_click( $id, self::clean_page( $request->get_param( 'page' ) ) );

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

	/** Add or subtract whole days from a Y-m-d string, with no timezone in play. */
	public static function shift_day( $day, $n ) {
		$d = new DateTimeImmutable( $day . ' 00:00:00', new DateTimeZone( 'UTC' ) );
		return $d->modify( ( $n >= 0 ? '+' : '' ) . (int) $n . ' days' )->format( 'Y-m-d' );
	}

	private static function valid_day( $s ) {
		if ( ! is_string( $s ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m ) ) {
			return false;
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/**
	 * Turns what was asked for into a concrete window.
	 *
	 * 24 hours is counted in hourly slots (the current hour and the 23 before it);
	 * everything longer is counted in whole site-local days, today included.
	 * A custom range is capped at a year, because the chart gets one bar a day.
	 */
	public static function resolve_range( $preset, $from = '', $to = '' ) {
		$now   = time();
		$today = wp_date( 'Y-m-d', $now );

		if ( '24h' === $preset ) {
			$start = new DateTimeImmutable( wp_date( 'Y-m-d H:00:00', $now - 23 * HOUR_IN_SECONDS ), wp_timezone() );
			return array(
				'key'      => '24h',
				'mode'     => 'hour',
				'label'    => __( 'Last 24 hours', 'nswa' ),
				'start_ts' => $start->getTimestamp(),
				'now'      => $now,
			);
		}

		$presets = array(
			'7d'  => array( 7, __( 'Last 7 days', 'nswa' ) ),
			'30d' => array( 30, __( 'Last month', 'nswa' ) ),
			'90d' => array( 90, __( 'Last 3 months', 'nswa' ) ),
		);

		if ( isset( $presets[ $preset ] ) ) {
			return array(
				'key'   => $preset,
				'mode'  => 'day',
				'label' => $presets[ $preset ][1],
				'start' => self::shift_day( $today, -( $presets[ $preset ][0] - 1 ) ),
				'end'   => $today,
			);
		}

		if ( 'custom' === $preset ) {
			$end   = self::valid_day( $to ) ? $to : $today;
			$start = self::valid_day( $from ) ? $from : self::shift_day( $end, -29 );
			if ( $start > $end ) {
				list( $start, $end ) = array( $end, $start );
			}
			if ( $end > $today ) {
				$end = $today;
			}
			if ( $start > $end ) {
				$start = $end;
			}
			if ( $start < self::shift_day( $end, -365 ) ) {
				$start = self::shift_day( $end, -365 );
			}
			return array(
				'key'   => 'custom',
				'mode'  => 'day',
				'label' => $start . ' → ' . $end,
				'start' => $start,
				'end'   => $end,
			);
		}

		return self::resolve_range( '7d' );
	}

	/**
	 * One range, summarised: clicks per agent, clicks per hour or day (split by
	 * agent, so the chart can stack them), and the pages clicks came from.
	 */
	public static function report( $range ) {
		global $wpdb;

		$out = array(
			'ready'   => self::history_ready(),
			'total'   => 0,
			'agents'  => array(),
			'buckets' => array(),
			'pages'   => array(),
		);
		if ( ! $out['ready'] ) {
			return $out;
		}

		$t = self::table();

		if ( 'hour' === $range['mode'] ) {
			$cut   = gmdate( 'Y-m-d H:i:s', $range['start_ts'] );
			$where = $wpdb->prepare( 'clicked_at >= %s', $cut );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( "SELECT day, hour, agent_id, COUNT(*) AS n FROM {$t} WHERE {$where} GROUP BY day, hour, agent_id", ARRAY_A );

			$slots = array();
			for ( $i = 0; $i < 24; $i++ ) {
				$ts = $range['start_ts'] + $i * HOUR_IN_SECONDS;
				$k  = wp_date( 'Y-m-d', $ts ) . ' ' . wp_date( 'G', $ts );
				$slots[ $k ] = array(
					'key'   => $k,
					'label' => wp_date( 'D ga', $ts ),
					'by'    => array(),
					'total' => 0,
				);
			}
			$keyof = static function ( $r ) {
				return $r['day'] . ' ' . (int) $r['hour'];
			};
		} else {
			$where = $wpdb->prepare( 'day BETWEEN %s AND %s', $range['start'], $range['end'] );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( "SELECT day, agent_id, COUNT(*) AS n FROM {$t} WHERE {$where} GROUP BY day, agent_id", ARRAY_A );

			$slots = array();
			for ( $d = $range['start']; $d <= $range['end']; $d = self::shift_day( $d, 1 ) ) {
				$slots[ $d ] = array(
					'key'   => $d,
					'label' => ( new DateTimeImmutable( $d ) )->format( 'D j M' ),
					'by'    => array(),
					'total' => 0,
				);
			}
			$keyof = static function ( $r ) {
				return $r['day'];
			};
		}

		foreach ( (array) $rows as $r ) {
			$k = $keyof( $r );
			if ( ! isset( $slots[ $k ] ) ) {
				continue;
			}
			$n  = (int) $r['n'];
			$id = (string) $r['agent_id'];

			$slots[ $k ]['by'][ $id ] = $n;
			$slots[ $k ]['total']    += $n;

			$out['agents'][ $id ] = ( isset( $out['agents'][ $id ] ) ? $out['agents'][ $id ] : 0 ) + $n;
			$out['total']        += $n;
		}

		arsort( $out['agents'] );
		$out['buckets'] = array_values( $slots );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out['pages'] = (array) $wpdb->get_results( "SELECT page, COUNT(*) AS n FROM {$t} WHERE {$where} AND page <> '' GROUP BY page ORDER BY n DESC, page ASC LIMIT 10", ARRAY_A );

		return $out;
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

		if ( self::history_ready() ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->query( 'TRUNCATE TABLE ' . self::table() );
			update_option( self::SINCE_OPTION, time(), false );
		}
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
