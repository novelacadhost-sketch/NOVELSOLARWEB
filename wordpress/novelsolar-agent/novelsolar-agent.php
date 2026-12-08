<?php
/**
 * Plugin Name: NovelSolar Agent Account
 * Description: A scoped role for an AI assistant connecting over the REST API or MCP. Edits pages, posts and product SEO; cannot touch files, plugins, settings or users, and cannot be signed in to.
 * Version: 1.1.0
 * Author: NovelSolar
 * Requires PHP: 7.4
 * Requires at least: 6.0
 *
 * An Application Password held by a user in this role is the whole security
 * boundary, so the boundary is the capability list and nothing else. There is
 * no admin-page allowlist here, unlike novelsolar-fulfilment: an Application
 * Password authenticates REST and XML-RPC only and cannot open wp-admin at
 * all, so there are no admin screens to gate.
 *
 * The role may edit page and post content, upload media, and write SEO meta.
 * It may NOT publish products, because product visibility belongs to the shop
 * owner (the same rule novelsolar-bitrix-sync has followed since day one), and
 * it may not delete anything.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'NSAG_VERSION', '1.1.0' );
define( 'NSAG_ROLE', 'novelsolar_agent' );

/**
 * What the role can do.
 *
 * Deliberately absent, and each absence is load-bearing:
 *   manage_options      - settings, including every plugin's settings page
 *   manage_woocommerce   - store settings, tax, payments, Analytics
 *   install_plugins / activate_plugins / edit_plugins / edit_themes /
 *   edit_files           - arbitrary PHP execution; the whole account is
 *                          compromised the moment any of these is granted
 *   list_users / edit_users / promote_users / create_users
 *   delete_* (anything)  - an agent does not remove the owner's work
 *   publish_products     - visibility is the shop owner's call
 *   unfiltered_html      - an API account that can store raw HTML is a
 *                          stored-XSS vector; wp_kses filtering stays on
 */
function nsag_capabilities() {
	return array(
		'read'                    => true,

		// Pages: full authoring, including publishing.
		'edit_pages'              => true,
		'edit_others_pages'       => true,
		'edit_published_pages'    => true,
		'publish_pages'           => true,

		// Posts: same, for blog SEO work.
		'edit_posts'              => true,
		'edit_others_posts'       => true,
		'edit_published_posts'    => true,
		'publish_posts'           => true,

		// Media, so a page being built can carry images.
		'upload_files'            => true,

		// Products: edit only. No publishing, no deleting.
		'edit_products'           => true,
		'edit_others_products'    => true,
		'edit_published_products' => true,
		'read_product'            => true,
	);
}

/**
 * Capabilities this role must never hold, whatever else happens.
 *
 * remove_role() on deactivation would strip the role from the user holding it
 * and WordPress would not give it back on reactivation, so the role persists
 * (same reasoning as novelsolar-fulfilment). That makes it long-lived, and a
 * long-lived role can be edited by any user-role plugin, or by a well-meaning
 * admin resolving a "permission denied" with a broad grant. This filter is the
 * second layer: the dangerous capabilities are denied at runtime even if
 * something writes them into the role in the database.
 */
function nsag_forbidden_capabilities() {
	return array(
		'manage_options',
		'manage_woocommerce',
		'install_plugins',
		'activate_plugins',
		'update_plugins',
		'delete_plugins',
		'edit_plugins',
		'install_themes',
		'switch_themes',
		'edit_themes',
		'edit_theme_options',
		'edit_files',
		'unfiltered_upload',
		'list_users',
		'create_users',
		'edit_users',
		'delete_users',
		'promote_users',
		'remove_users',
		'export',
		'import',
	);
}

function nsag_add_role() {
	remove_role( NSAG_ROLE );
	add_role( NSAG_ROLE, __( 'NovelSolar Agent', 'nsag' ), nsag_capabilities() );
}
register_activation_hook( __FILE__, 'nsag_add_role' );

/**
 * Refresh the role when the capability list changes between versions, without
 * needing a deactivate/reactivate cycle that would strip the role from its user.
 */
function nsag_maybe_upgrade() {
	if ( get_option( 'nsag_version' ) === NSAG_VERSION && get_role( NSAG_ROLE ) ) {
		return;
	}
	nsag_add_role();
	update_option( 'nsag_version', NSAG_VERSION, false );
}
add_action( 'init', 'nsag_maybe_upgrade' );

/**
 * Strip the forbidden capabilities from anyone holding this role.
 *
 * An administrator who also holds the role is left alone, so a misassignment
 * cannot lock the owner out of their own site.
 */
function nsag_filter_caps( $allcaps, $caps, $args, $user ) {
	if ( ! $user instanceof WP_User || empty( $user->roles ) ) {
		return $allcaps;
	}
	if ( ! in_array( NSAG_ROLE, (array) $user->roles, true ) ) {
		return $allcaps;
	}
	if ( in_array( 'administrator', (array) $user->roles, true ) ) {
		return $allcaps;
	}

	foreach ( nsag_forbidden_capabilities() as $cap ) {
		$allcaps[ $cap ] = false;
	}

	// Deleting is refused wholesale rather than by naming every post type's
	// delete capability, which varies per type and would miss new ones.
	foreach ( array_keys( $allcaps ) as $cap ) {
		if ( 0 === strpos( $cap, 'delete_' ) ) {
			$allcaps[ $cap ] = false;
		}
	}

	return $allcaps;
}
add_filter( 'user_has_cap', 'nsag_filter_caps', 99, 4 );

/**
 * Is this request one an Application Password could legitimately arrive on?
 *
 * Three independent signals, any one of which is enough. Application passwords
 * are validated on `determine_current_user` in some paths and through the
 * `authenticate` filter in others, and REST_REQUEST is not always defined by
 * the time either runs — so the HTTP Basic credentials are checked as well,
 * since that is how an Application Password is always presented. A wp-login.php
 * form POST matches none of the three.
 */
function nsag_is_api_request() {
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return true;
	}
	if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
		return true;
	}
	return ! empty( $_SERVER['PHP_AUTH_USER'] );
}

/**
 * Refuse interactive login for this role.
 *
 * The account exists to hold an Application Password, which cannot open
 * wp-admin. Without this, the account's email address is still a way in: anyone
 * who can read that mailbox could reset the password and log in through the
 * browser as a user that can edit every page on the site. Blocking the form
 * login closes that, and `allow_password_reset` below closes the reset itself.
 *
 * Priority 30 runs after core's own handlers at 20, so $user is already
 * resolved, and before the spam check at 99.
 */
function nsag_block_interactive_login( $user, $username = '', $password = '' ) {
	if ( ! $user instanceof WP_User ) {
		return $user;
	}
	if ( ! in_array( NSAG_ROLE, (array) $user->roles, true ) ) {
		return $user;
	}
	if ( in_array( 'administrator', (array) $user->roles, true ) ) {
		return $user;
	}
	if ( nsag_is_api_request() ) {
		return $user;
	}

	return new WP_Error(
		'nsag_no_interactive_login',
		__( '<strong>Error:</strong> This account is for API access only and cannot be signed in to.', 'nsag' )
	);
}
add_filter( 'authenticate', 'nsag_block_interactive_login', 30, 3 );

/**
 * And refuse the password reset outright, so the email is not a way back in.
 */
function nsag_block_password_reset( $allow, $user_id ) {
	$user = get_userdata( $user_id );
	if ( ! $user || ! in_array( NSAG_ROLE, (array) $user->roles, true ) ) {
		return $allow;
	}
	if ( in_array( 'administrator', (array) $user->roles, true ) ) {
		return $allow;
	}
	return false;
}
add_filter( 'allow_password_reset', 'nsag_block_password_reset', 10, 2 );

/**
 * Show which account is in the role, so it is not forgotten about.
 */
function nsag_users_notice() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || 'users' !== $screen->id || ! current_user_can( 'list_users' ) ) {
		return;
	}

	$users = get_users( array( 'role' => NSAG_ROLE, 'number' => 20, 'fields' => array( 'user_login' ) ) );
	if ( empty( $users ) ) {
		return;
	}

	$logins = implode( ', ', array_map( function ( $u ) {
		return $u->user_login;
	}, $users ) );

	printf(
		'<div class="notice notice-info"><p><strong>%s</strong> %s <code>%s</code>. %s</p></div>',
		esc_html__( 'NovelSolar Agent:', 'nsag' ),
		esc_html__( 'API access is held by', 'nsag' ),
		esc_html( $logins ),
		esc_html__( 'Revoke it by deleting that account\'s Application Passwords.', 'nsag' )
	);
}
add_action( 'admin_notices', 'nsag_users_notice' );
