<?php
/**
 * novelsolar.com/raffledraw: the party raffle sign-up.
 *
 * The form itself runs on the Novel Solar app (tickets are kept in its
 * database), so this page sends visitors there. It is a TEMPORARY (302)
 * redirect on purpose: a permanent one is cached by browsers for a long time,
 * and the destination may move. To point it somewhere else, change
 * NOVELSOLAR_RAFFLE_URL below; to remove it, delete the require line in
 * functions.php.
 *
 * @package shopic-child
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'NOVELSOLAR_RAFFLE_URL' ) ) {
	define( 'NOVELSOLAR_RAFFLE_URL', 'https://staging.novelsolar.com/raffle' );
}

function novelsolar_raffle_redirect() {
	if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : 'GET';
	if ( 'GET' !== $method && 'HEAD' !== $method ) {
		return;
	}
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$path = trim( strtolower( (string) wp_parse_url( $uri, PHP_URL_PATH ) ), '/' );
	if ( 'raffledraw' !== $path ) {
		return;
	}
	// Never cache this answer: the destination is allowed to change.
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	nocache_headers();
	header( 'X-Robots-Tag: noindex' );
	// Our own constant, so the destination is trusted: wp_redirect, not wp_safe_redirect.
	wp_redirect( NOVELSOLAR_RAFFLE_URL, 302, 'NovelSolar' ); // phpcs:ignore WordPress.Security.SafeRedirect
	exit;
}
add_action( 'init', 'novelsolar_raffle_redirect', 1 );
