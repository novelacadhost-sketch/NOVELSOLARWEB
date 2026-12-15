<?php
/**
 * The two endpoints the forms talk to.
 *
 *   GET  /wp-json/novelsolar-forms/v1/token?form=contact   a signed timestamp
 *   POST /wp-json/novelsolar-forms/v1/submit/contact       the submission
 *
 * The site is full-page cached, so nothing per-visitor can sit in the page
 * (no nonce). Spam is handled instead by: a hidden trap field a person never
 * fills, a token signed by the server when the form loads that must be at
 * least 3 seconds old when sent, and a per-address rate limit.
 *
 * @package NovelSolar_Forms
 */

defined( 'ABSPATH' ) || exit;

class NSF_Rest {

	const MIN_AGE    = 3;
	const MAX_AGE    = 86400;
	const RL_WINDOW  = 600;
	const RL_MAX     = 10;
	const RL_DAY_MAX = 40;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		register_rest_route(
			'novelsolar-forms/v1',
			'/token',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'token' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			'novelsolar-forms/v1',
			'/submit/(?P<form>[a-z0-9-]+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'submit' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public static function sign( $form, $t ) {
		return hash_hmac( 'sha256', $form . '|' . (int) $t, wp_salt( 'auth' ) );
	}

	public static function token( WP_REST_Request $req ) {
		$form = (string) $req->get_param( 'form' );
		if ( ! NSF_Forms::get( $form ) ) {
			return new WP_REST_Response( array( 'ok' => false ), 404 );
		}
		$t   = time();
		$res = new WP_REST_Response( array( 't' => $t, 's' => self::sign( $form, $t ) ) );
		self::no_cache( $res );
		return $res;
	}

	/**
	 * LiteSpeed caches REST GETs and ignores Cache-Control: no-store, so it needs
	 * its own header. Cached, every visitor would get one frozen timestamp: the
	 * 3-second check would never work and tokens would expire for everyone at once.
	 */
	private static function no_cache( WP_REST_Response $res ) {
		$res->header( 'Cache-Control', 'no-store, no-cache, max-age=0' );
		$res->header( 'X-LiteSpeed-Cache-Control', 'no-cache' );
		$res->header( 'CF-Edge-Cache', 'no-cache' );
		do_action( 'litespeed_control_set_nocache', 'novelsolar-forms token' );
	}

	private static function reply( $code, array $body ) {
		$res = new WP_REST_Response( $body, $code );
		self::no_cache( $res );
		return $res;
	}

	/** REMOTE_ADDR only: no proxy sits in front of this site, so forwarded headers can only be forged. */
	private static function client_key() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : 'unknown'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		return substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ), 0, 20 );
	}

	/** @return bool True when this address has gone over its allowance. */
	private static function rate_limited( $key ) {
		$short = 'nsf_rl_' . $key;
		$day   = 'nsf_rd_' . $key;
		$a     = (int) get_transient( $short );
		$b     = (int) get_transient( $day );
		if ( $a >= self::RL_MAX || $b >= self::RL_DAY_MAX ) {
			return true;
		}
		set_transient( $short, $a + 1, self::RL_WINDOW );
		set_transient( $day, $b + 1, DAY_IN_SECONDS );
		return false;
	}

	/** Normalise PHP's $_FILES shape for inputs named files_<key>[]. */
	private static function uploads( array $form, array $file_params ) {
		$out = array();
		foreach ( $form['fields'] as $f ) {
			if ( 'file' !== $f['type'] ) {
				continue;
			}
			$k = 'files_' . $f['key'];
			if ( empty( $file_params[ $k ] ) || ! is_array( $file_params[ $k ] ) ) {
				continue;
			}
			$fp = $file_params[ $k ];
			if ( is_array( $fp['name'] ) ) {
				foreach ( $fp['name'] as $i => $n ) {
					$out[ $f['key'] ][] = array(
						'name'     => $n,
						'size'     => $fp['size'][ $i ],
						'tmp_name' => $fp['tmp_name'][ $i ],
						'error'    => $fp['error'][ $i ],
					);
				}
			} else {
				$out[ $f['key'] ][] = $fp;
			}
		}
		return $out;
	}

	public static function submit( WP_REST_Request $req ) {
		$id   = (string) $req['form'];
		$form = NSF_Forms::get( $id );
		if ( ! $form ) {
			return self::reply( 404, array( 'ok' => false, 'message' => 'That form no longer exists.' ) );
		}

		$ckey = self::client_key();
		if ( self::rate_limited( $ckey ) ) {
			return self::reply( 429, array( 'ok' => false, 'message' => 'You have sent a lot of messages in a short time. Please wait a few minutes and try again, or call us on 08122615555.' ) );
		}

		$params = $req->get_body_params();

		// A person never sees this field. A script that fills every input does.
		// Answer as if it worked so the script learns nothing, and keep nothing.
		if ( isset( $params['nsf_website'] ) && '' !== trim( (string) $params['nsf_website'] ) ) {
			return self::reply( 200, array( 'ok' => true, 'message' => $form['success'] ) );
		}

		$t = isset( $params['nsf_t'] ) ? (int) $params['nsf_t'] : 0;
		$s = isset( $params['nsf_s'] ) ? (string) $params['nsf_s'] : '';
		if ( ! $t || ! hash_equals( self::sign( $id, $t ), $s ) ) {
			return self::reply( 400, array( 'ok' => false, 'message' => 'Please reload the page and try again.' ) );
		}
		$age = time() - $t;
		if ( $age < self::MIN_AGE ) {
			return self::reply( 429, array( 'ok' => false, 'message' => 'That was very quick. Please check your answers and press submit again.' ) );
		}
		if ( $age > self::MAX_AGE ) {
			return self::reply( 400, array( 'ok' => false, 'message' => 'This page has been open for a long time. Please reload it and try again.' ) );
		}

		$post   = isset( $params['f'] ) && is_array( $params['f'] ) ? $params['f'] : array(); // WP_REST_Server has already unslashed $_POST.
		$result = NSF_Validator::validate( $form, $post, self::uploads( $form, $req->get_file_params() ) );
		if ( $result['errors'] ) {
			return self::reply( 422, array( 'ok' => false, 'message' => 'Please fix the highlighted fields.', 'errors' => $result['errors'] ) );
		}

		$files = array();
		foreach ( $result['files'] as $accepted ) {
			$stored = NSF_Uploads::store( $accepted );
			if ( false === $stored ) {
				foreach ( $files as $f ) {
					NSF_Uploads::delete( $f );
				}
				error_log( 'NovelSolar Forms: could not store uploads for form ' . $id ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
				return self::reply( 500, array( 'ok' => false, 'message' => 'We could not save your files. Please try again, or call us on 08122615555.' ) );
			}
			$files = array_merge( $files, $stored );
		}

		$entry_id = NSF_Store::insert( $id, $result['items'], $files );
		if ( ! $entry_id ) {
			foreach ( $files as $f ) {
				NSF_Uploads::delete( $f );
			}
			error_log( 'NovelSolar Forms: could not save an entry for form ' . $id ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
			return self::reply( 500, array( 'ok' => false, 'message' => 'We could not save your message. Please try again, or call us on 08122615555.' ) );
		}

		// The entry is saved first; a mail failure costs a notification, never the submission.
		NSF_Store::set_mail( $entry_id, NSF_Mailer::send( $entry_id, $form, $result['items'], $files ) );

		return self::reply( 200, array( 'ok' => true, 'message' => $form['success'] ) );
	}
}
