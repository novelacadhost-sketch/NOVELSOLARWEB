<?php
/**
 * [ns_year] - the current year, for the footer's copyright line.
 *
 * The footer is Elementor content (template 6326), which cannot run PHP, so
 * the line carries this shortcode instead of a typed year. The year is the
 * site's own timezone, so it turns over at midnight Lagos time.
 *
 * Page caching can hold the old year until the cache is purged or expires;
 * after 1 January, purge LiteSpeed once if the line still shows the old year.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_shortcode(
	'ns_year',
	static function () {
		return esc_html( wp_date( 'Y' ) );
	}
);
