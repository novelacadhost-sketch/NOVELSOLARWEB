<?php
/**
 * Bitrix24 call tracker.
 *
 * The snippet Bitrix24 gives for this portal (CRM > Call tracking), printed at the end of the body of
 * public pages (as Bitrix asks: before the closing body tag) so Bitrix can attribute calls and swap numbers.
 * Not printed in wp-admin, the login screen, feeds, or for logged-in staff,
 * so staff browsing the site do not count as visitors.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_footer', function () {
	if ( is_admin() || is_feed() || is_user_logged_in() ) {
		return;
	}
	?>
<script>
	(function(w,d,u){
		var s=d.createElement('script');s.async=true;s.src=u+'?'+(Date.now()/60000|0);
		var h=d.getElementsByTagName('script')[0];h.parentNode.insertBefore(s,h);
	})(window,document,'https://cdn.bitrix24.com/b36218653/crm/tag/call.tracker.js');
</script>
	<?php
}, 99 );
