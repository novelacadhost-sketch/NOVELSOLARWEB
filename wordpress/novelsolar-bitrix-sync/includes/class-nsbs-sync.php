<?php
defined( 'ABSPATH' ) || exit;

/**
 * Pulls the Supabase mirror into WooCommerce in chained batches.
 *
 * The governing rule of this class: it owns product data, the shop owner owns
 * product visibility. A product the sync has never seen is created hidden. A
 * product that already exists has its name, price, category and image
 * refreshed and its post_status left exactly as the owner set it. There is no
 * setting to turn that off, because the catalogue is ~1150 rows and an
 * accidental publish-everything is not something you can undo by hand.
 */
class NSBS_Sync {

	const CRON_HOOK   = 'nsbs_cron_sync';
	/** Twelve hours, anchored to 06:00 local by next_run_timestamp(). */
	const CRON_SCHEDULE = 'nsbs_twice_daily';
	const BATCH_HOOK  = 'nsbs_sync_batch';
	const FINISH_HOOK = 'nsbs_sync_finish';
	const AS_GROUP    = 'nsbs';

	const PAYLOAD_OPTION = 'nsbs_payload';
	const STATE_OPTION   = 'nsbs_state';
	const LOCK_TRANSIENT = 'nsbs_running';

	private static $instance = null;
	private $term_cache = array();

	/** Brand tag name => term id, for this run. */
	private $tag_cache = array();

	/** Brand list, loaded from includes/brands.php once. */
	private $brands = null;

	/** Lazily loaded from includes/category-map.php; null until first use. */
	private $category_map = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * The next 06:00 or 18:00 in the site's own timezone, as a UTC timestamp.
	 *
	 * WP-Cron stores UTC, but "six in the morning" means six where the shop is,
	 * so the hour is chosen in local time and converted. WP-Cron also only fires
	 * when somebody visits the site, so these are the earliest times a run will
	 * happen, not guaranteed ones.
	 */
	public static function next_run_timestamp() {
		$tz   = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
		$now  = new DateTime( 'now', $tz );
		$best = null;

		foreach ( array( 6, 18 ) as $hour ) {
			$candidate = clone $now;
			$candidate->setTime( $hour, 0, 0 );
			if ( $candidate <= $now ) {
				$candidate->modify( '+1 day' );
			}
			if ( null === $best || $candidate < $best ) {
				$best = $candidate;
			}
		}

		return $best->getTimestamp();
	}

	/**
	 * Put the schedule where the settings say it should be.
	 *
	 * Called on every load because it also repairs installs left on the old
	 * hourly schedule, and because unticking "run automatically" has to clear
	 * the event rather than merely be ignored when it fires.
	 */
	public static function ensure_schedule() {
		$next = wp_next_scheduled( self::CRON_HOOK );

		if ( ! NSBS_Settings::is( 'enabled' ) ) {
			if ( $next ) {
				wp_clear_scheduled_hook( self::CRON_HOOK );
			}
			return;
		}

		$current = $next ? wp_get_schedule( self::CRON_HOOK ) : '';
		if ( self::CRON_SCHEDULE === $current ) {
			return;
		}

		wp_clear_scheduled_hook( self::CRON_HOOK );
		wp_schedule_event( self::next_run_timestamp(), self::CRON_SCHEDULE, self::CRON_HOOK );
	}

	public function register_hooks() {
		add_action( self::CRON_HOOK, array( $this, 'cron_sync' ) );
		add_action( self::BATCH_HOOK, array( $this, 'run_batch' ), 10, 1 );
		add_action( self::FINISH_HOOK, array( $this, 'finish' ) );
	}

	// -- state ---------------------------------------------------------------

	public function state() {
		$state = get_option( self::STATE_OPTION, array() );
		return is_array( $state ) ? $state : array();
	}

	private function set_state( array $state ) {
		update_option( self::STATE_OPTION, $state, false );
	}

	public function is_running() {
		return (bool) get_transient( self::LOCK_TRANSIENT );
	}

	// -- entry points --------------------------------------------------------

	public function cron_sync() {
		if ( ! NSBS_Settings::is( 'enabled' ) ) {
			return;
		}
		$this->start();
	}

	/**
	 * Fetch the whole catalogue, stash it, and queue the first batch.
	 *
	 * @return true|WP_Error
	 */
	public function start( $force = false ) {
		if ( ! NSBS_Settings::configured() ) {
			return new WP_Error( 'nsbs_unconfigured', 'Supabase URL and anon key are not set.' );
		}
		if ( $this->is_running() && ! $force ) {
			return new WP_Error( 'nsbs_running', 'A sync is already in progress.' );
		}

		$client = new NSBS_Client();
		$rows   = $client->fetch_all_products();

		if ( is_wp_error( $rows ) ) {
			$this->set_state( array(
				'status'      => 'error',
				'message'     => $rows->get_error_message(),
				'finished_at' => time(),
			) );
			return $rows;
		}

		update_option( self::PAYLOAD_OPTION, $rows, false );

		// Two hours is well past the longest plausible chain; it exists so a
		// fatal mid-run cannot wedge the plugin permanently.
		set_transient( self::LOCK_TRANSIENT, time(), 2 * HOUR_IN_SECONDS );

		$this->set_state( array(
			'status'     => 'running',
			'started_at' => time(),
			'total'      => count( $rows ),
			'processed'  => 0,
			'created'    => 0,
			'updated'    => 0,
			'unchanged'  => 0,
			'skipped'    => 0,
			'images'      => 0,
			'published'   => 0,
			'unpublished' => 0,
			'removed'    => 0,
			'errors'     => array(),
			'seen'        => array(),
			'skipped_ids' => array(),
		) );

		$this->schedule_batch( 0 );

		return true;
	}

	private function schedule_batch( $offset ) {
		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time(), self::BATCH_HOOK, array( $offset ), self::AS_GROUP );
			return;
		}
		wp_schedule_single_event( time() + 5, self::BATCH_HOOK, array( $offset ) );
	}

	private function schedule_finish() {
		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time(), self::FINISH_HOOK, array(), self::AS_GROUP );
			return;
		}
		wp_schedule_single_event( time() + 5, self::FINISH_HOOK );
	}

	// -- the batch -----------------------------------------------------------

	public function run_batch( $offset = 0 ) {
		$offset = (int) $offset;
		$rows   = get_option( self::PAYLOAD_OPTION, array() );

		if ( ! is_array( $rows ) || empty( $rows ) ) {
			$this->finish();
			return;
		}

		$size  = (int) NSBS_Settings::get( 'batch_size', 40 );
		$slice = array_slice( $rows, $offset, $size );

		if ( empty( $slice ) ) {
			$this->schedule_finish();
			return;
		}

		$map   = $this->existing_map();
		$state = $this->state();

		foreach ( $slice as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			try {
				$this->upsert( $row, $map, $state );
			} catch ( Exception $e ) {
				$state['errors'][] = sprintf(
					'%s (%s): %s',
					isset( $row['name'] ) ? $row['name'] : 'unknown',
					isset( $row['id'] ) ? $row['id'] : '?',
					$e->getMessage()
				);
				// Keep only the tail; a systemic failure would otherwise write a
				// multi-megabyte option row.
				$state['errors'] = array_slice( $state['errors'], -50 );
			}
			$state['processed'] = ( isset( $state['processed'] ) ? $state['processed'] : 0 ) + 1;
		}

		$this->set_state( $state );

		$next = $offset + $size;
		if ( $next < count( $rows ) ) {
			$this->schedule_batch( $next );
		} else {
			$this->schedule_finish();
		}
	}

	/**
	 * bitrix id => post id, in one query.
	 *
	 * A per-product meta_query would be ~1150 round trips; this is one.
	 */
	private function existing_map() {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT pm.meta_value AS bitrix_id, pm.post_id
				 FROM {$wpdb->postmeta} pm
				 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				 WHERE pm.meta_key = %s AND p.post_type = 'product'",
				NSBS_META_ID
			)
		);

		$map = array();
		foreach ( $rows as $row ) {
			$map[ (string) $row->bitrix_id ] = (int) $row->post_id;
		}
		return $map;
	}

	private function upsert( array $row, array $map, array &$state ) {
		$bitrix_id = isset( $row['id'] ) ? (string) $row['id'] : '';
		if ( '' === $bitrix_id ) {
			return;
		}

		$name  = trim( (string) ( isset( $row['name'] ) ? $row['name'] : '' ) );
		$price = isset( $row['price'] ) ? (float) $row['price'] : 0.0;

		// `skipped` records that a row was LOOKED AT, which is not the same as
		// `seen` ("exists, keep it"). finish() needs the difference: a skipped
		// service must still be retired, but a row nobody looked at must not be.
		// Ids rather than a count, because a batch can be run more than once.
		if ( '' === $name ) {
			$this->mark_skipped( $state, $bitrix_id );
			return;
		}

		// Services are jobs quoted by a person, not things with a cart button.
		$section = (string) ( isset( $row['section_name'] ) ? $row['section_name'] : '' );
		if ( NSBS_Settings::is( 'skip_services' ) && 0 === strcasecmp( $section, 'SERVICES' ) ) {
			$this->mark_skipped( $state, $bitrix_id );
			return; // deliberately not marked seen, so the removal pass retires it
		}

		if ( $price <= 0 && 'skip' === NSBS_Settings::get( 'zero_price' ) ) {
			$this->mark_skipped( $state, $bitrix_id );
			return;
		}

		$state['seen'][] = $bitrix_id;

		$existing_id = isset( $map[ $bitrix_id ] ) ? $map[ $bitrix_id ] : 0;

		// Publishing a product with no picture would put an empty grey card in
		// front of a customer, so the picture is the whole condition. It also
		// requires image importing to be on: without it the catalogue has the
		// photo but WooCommerce does not, which is the same empty card.
		$publishable = NSBS_Settings::is( 'auto_publish' )
			&& NSBS_Settings::is( 'import_images' )
			&& ! empty( $row['image_url'] );

		// $publishable is part of the hash on purpose. An unchanged product is
		// skipped by hash before anything else runs, so without this, switching
		// the setting on would publish nothing until each product happened to
		// change for some other reason. Including it means flipping the switch
		// re-saves exactly the products the switch affects, once.
		$hash = md5( wp_json_encode( array(
			$name,
			$price,
			$section,
			isset( $row['image_url'] ) ? $row['image_url'] : '',
			isset( $row['quantity'] ) ? $row['quantity'] : null,
			isset( $row['description'] ) ? $row['description'] : '',
			isset( $row['gallery_urls'] ) ? $row['gallery_urls'] : array(),
			$publishable,
			// Same reason as $publishable above: the category a product lands in
			// changes with this setting, and a product skipped by hash never
			// reaches resolve_term(). Without this, switching grouping on would
			// leave all 1,400-odd products on their old terms indefinitely.
			NSBS_Settings::is( 'group_categories' ),
			// And again: a product skipped by hash never reaches the brand
			// tagging below, so without this, switching tagging on would tag
			// nothing until each product changed for some other reason.
			NSBS_Settings::is( 'brand_tags' ),
		) ) );

		if ( $existing_id && get_post_meta( $existing_id, NSBS_META_HASH, true ) === $hash ) {
			$state['unchanged'] = ( isset( $state['unchanged'] ) ? $state['unchanged'] : 0 ) + 1;
			return;
		}

		$product = $existing_id ? wc_get_product( $existing_id ) : null;
		$is_new  = ! $product;

		$set_status = null;

		if ( $is_new ) {
			$product = new WC_Product_Simple();
			// Always hidden at creation, even when it will be published a moment
			// later: publishing waits until the picture is actually on the
			// product, further down.
			$set_status = NSBS_Settings::get( 'new_status', 'draft' );
			$product->set_status( $set_status );
			$product->set_catalog_visibility( 'visible' );
		}
		// Existing products: post_status is untouched here, on purpose. Whatever
		// the shop owner chose in wp-admin is the final word.

		// Which fields this run is allowed to write. A field the shop owner has
		// edited in wp-admin is left alone; see may_write(). $wrote records the
		// ones we did set, so the baseline can be re-read after save.
		$wrote = array();

		if ( $this->may_write( $existing_id, 'name', $product->get_name() ) ) {
			$product->set_name( $name );
			$wrote[] = 'name';
		}

		if ( $price > 0 && $this->may_write( $existing_id, 'price', $product->get_regular_price() ) ) {
			$product->set_regular_price( (string) $price );
			$product->set_price( (string) $price );
			$wrote[] = 'price';
		}

		$description = trim( (string) ( isset( $row['description'] ) ? $row['description'] : '' ) );
		if ( '' !== $description && $this->may_write( $existing_id, 'description', $product->get_description() ) ) {
			$product->set_description( wp_kses_post( $description ) );
			$wrote[] = 'description';
		}

		$specs_html = $this->specs_to_html( isset( $row['specs'] ) ? $row['specs'] : null );
		if ( '' !== $specs_html && $this->may_write( $existing_id, 'short_description', $product->get_short_description() ) ) {
			$product->set_short_description( $specs_html );
			$wrote[] = 'short_description';
		}

		$this->apply_stock( $product, $row );

		$term_id = $this->resolve_term( $row );
		if ( $term_id && $this->may_write( $existing_id, 'categories', $this->category_fingerprint( $existing_id ) ) ) {
			$product->set_category_ids( array( $term_id ) );
			$wrote[] = 'categories';
		}

		$this->apply_brand_tags( $product, $name );

		if ( $is_new && NSBS_Settings::is( 'set_sku' ) ) {
			$sku = 'BX-' . $bitrix_id;
			if ( ! wc_get_product_id_by_sku( $sku ) ) {
				try {
					$product->set_sku( $sku );
				} catch ( WC_Data_Exception $e ) {
					// A duplicate SKU is not worth failing an import over.
					unset( $e );
				}
			}
		}

		$post_id = $product->save();
		if ( ! $post_id ) {
			throw new Exception( 'WooCommerce refused to save the product.' );
		}

		update_post_meta( $post_id, NSBS_META_ID, $bitrix_id );

		// Record what is actually stored, re-read from WooCommerce rather than
		// from what we passed in: WooCommerce normalises a price, and kses may
		// alter a description, so fingerprinting our input would make the very
		// next run read its own write as somebody's edit.
		$this->record_baseline( $post_id, $wrote );

		// Only recorded when the plugin itself set the status. Recording it on
		// every run would absorb the owner's own changes and make them
		// undetectable, which is exactly what may_publish() must notice.
		if ( null !== $set_status ) {
			update_post_meta( $post_id, NSBS_META_STATUS, $set_status );
		}

		if ( $is_new ) {
			update_post_meta( $post_id, '_nsbs_imported_at', time() );
			$state['created'] = ( isset( $state['created'] ) ? $state['created'] : 0 ) + 1;
		} else {
			$state['updated'] = ( isset( $state['updated'] ) ? $state['updated'] : 0 ) + 1;
		}

		if ( NSBS_Settings::is( 'import_images' ) && $this->apply_images( $post_id, $row ) ) {
			$state['images'] = ( isset( $state['images'] ) ? $state['images'] : 0 ) + 1;
		}

		// The hash is written HERE, not next to the save, and the difference
		// matters: it certifies "this product is fully up to date", and until
		// the picture has actually landed that is not true. Written early, a
		// failed or interrupted image download leaves the product marked done,
		// so the next run skips it by hash and it never gets a picture — and
		// with auto_publish on it can then never go live either. Which is
		// exactly what happened to #11557 on 2026-12-09.
		update_post_meta( $post_id, NSBS_META_HASH, $hash );

		// Visibility is decided LAST, and publishing only once the picture is
		// really on the product. Deciding earlier would publish a product whose
		// image download then failed — the empty grey card this setting exists
		// to avoid — and because the hash would not change, nothing would ever
		// retry it. get_post_thumbnail_id() rather than the return of
		// apply_images(), which is false for an image that was already correct.
		//
		// Both directions go through the product object rather than
		// wp_update_post(), so WooCommerce clears its own caches and lookup
		// tables with them.
		if ( ! NSBS_Settings::is( 'auto_publish' ) ) {
			return;
		}

		if ( $this->out_of_stock( $row ) ) {
			// Sold out: take it back down. Stock returning puts it back, because
			// the status the plugin last set still matches, so this is a cycle
			// rather than a one-way trip.
			if ( $this->may_unpublish( $post_id ) ) {
				$product->set_status( 'draft' );
				$product->save();
				update_post_meta( $post_id, NSBS_META_STATUS, 'draft' );
				$state['unpublished'] = ( isset( $state['unpublished'] ) ? $state['unpublished'] : 0 ) + 1;
			}
			return;
		}

		if ( $publishable && $this->may_publish( $post_id ) && get_post_thumbnail_id( $post_id ) ) {
			$product->set_status( 'publish' );
			$product->save();
			update_post_meta( $post_id, NSBS_META_STATUS, 'publish' );
			$state['published'] = ( isset( $state['published'] ) ? $state['published'] : 0 ) + 1;
		}
	}

	/**
	 * Genuinely sold out, as opposed to simply not counted.
	 *
	 * A null quantity means Bitrix has no catalogue record for it — services,
	 * and products the warehouse does not track — and must NOT read as zero, or
	 * every service would be pulled off the shop.
	 */
	private function out_of_stock( array $row ) {
		$qty = isset( $row['quantity'] ) ? $row['quantity'] : null;

		return null !== $qty && '' !== $qty && (int) $qty <= 0;
	}

	/**
	 * Has the shop owner made a decision about this product's visibility?
	 *
	 * Detected by comparing the current status with the one the plugin last
	 * set: if they differ, a human changed it in wp-admin, and that is final.
	 * A product the plugin has never set a status for — every product imported
	 * before auto-publishing existed — counts as undecided.
	 */
	private function owner_decided( $post_id, $status ) {
		$ours = get_post_meta( $post_id, NSBS_META_STATUS, true );

		return '' !== $ours && $ours !== $status;
	}

	/**
	 * May the sync write $field, or has the shop owner edited it by hand?
	 *
	 * The same test as owner_decided() uses for status, applied to content: the
	 * plugin records what it last wrote, so anything that no longer matches was
	 * changed by a person, and a person's change is the final word.
	 *
	 * A product with no baseline for this field has never been through a sync
	 * that tracked it — which on upgrade is every product that exists. Its
	 * current value is adopted as the baseline and left alone for one run, so an
	 * edit made before this feature existed is not lost on the way in. From the
	 * next run on it behaves normally.
	 *
	 * @param int    $post_id Existing product, or 0 when creating one.
	 * @param string $field   Field name, used as the meta suffix.
	 * @param mixed  $current What WooCommerce holds right now.
	 */
	private function may_write( $post_id, $field, $current ) {
		if ( ! $post_id ) {
			return true;
		}
		if ( ! NSBS_Settings::is( 'protect_edits' ) ) {
			return true;
		}

		$ours = get_post_meta( $post_id, NSBS_META_SET . $field, true );
		if ( '' === $ours ) {
			update_post_meta( $post_id, NSBS_META_SET . $field, $this->fingerprint( $current ) );
			return false;
		}

		return $ours === $this->fingerprint( $current );
	}

	/** Store what is now in WooCommerce as the baseline for the fields we set. */
	private function record_baseline( $post_id, array $fields ) {
		if ( ! $fields ) {
			return;
		}

		$product = wc_get_product( $post_id );
		if ( ! $product ) {
			return;
		}

		foreach ( $fields as $field ) {
			switch ( $field ) {
				case 'name':
					$value = $product->get_name();
					break;
				case 'price':
					$value = $product->get_regular_price();
					break;
				case 'description':
					$value = $product->get_description();
					break;
				case 'short_description':
					$value = $product->get_short_description();
					break;
				case 'categories':
					$value = $this->category_fingerprint( $post_id );
					break;
				default:
					continue 2;
			}
			update_post_meta( $post_id, NSBS_META_SET . $field, $this->fingerprint( $value ) );
		}
	}

	/**
	 * A short, stable stand-in for a field value.
	 *
	 * Whitespace is collapsed because WooCommerce and the editor disagree about
	 * trailing newlines, and a price is compared as a number so "190000" and
	 * "190000.00" are not read as somebody's edit.
	 */
	private function fingerprint( $value ) {
		if ( is_numeric( $value ) ) {
			return 'n:' . rtrim( rtrim( number_format( (float) $value, 4, '.', '' ), '0' ), '.' );
		}

		return 'h:' . md5( preg_replace( '/\s+/', ' ', trim( (string) $value ) ) );
	}

	/** Category ids, sorted, as one string. */
	private function category_fingerprint( $post_id ) {
		if ( ! $post_id ) {
			return '';
		}

		$ids = wp_get_post_terms( $post_id, 'product_cat', array( 'fields' => 'ids' ) );
		if ( is_wp_error( $ids ) ) {
			return '';
		}

		$ids = array_map( 'intval', $ids );
		sort( $ids );

		return implode( ',', $ids );
	}

	/** May the sync put this hidden product in front of customers? */
	private function may_publish( $post_id ) {
		$status = get_post_status( $post_id );
		if ( 'draft' !== $status && 'pending' !== $status ) {
			return false;
		}

		return ! $this->owner_decided( $post_id, $status );
	}

	/** May the sync take this published product back down? */
	private function may_unpublish( $post_id ) {
		$status = get_post_status( $post_id );
		if ( 'publish' !== $status ) {
			return false;
		}

		return ! $this->owner_decided( $post_id, $status );
	}

	/**
	 * The mirror's quantity column is null for every product today, because the
	 * upstream sync reads crm.product.list, which does not return QUANTITY.
	 * Rather than assert a stock level the data cannot support, leave stock
	 * management off until a real number arrives.
	 */
	private function apply_stock( $product, array $row ) {
		$qty = isset( $row['quantity'] ) ? $row['quantity'] : null;

		if ( null === $qty || '' === $qty ) {
			$product->set_manage_stock( false );
			$product->set_stock_status( 'instock' );
			return;
		}

		$qty = (int) $qty;
		$product->set_manage_stock( true );
		$product->set_stock_quantity( $qty );
		$product->set_stock_status( $qty > 0 ? 'instock' : 'outofstock' );
	}

	private function specs_to_html( $specs ) {
		if ( empty( $specs ) || ! is_array( $specs ) ) {
			return '';
		}

		$items = array();
		foreach ( $specs as $key => $value ) {
			if ( is_array( $value ) ) {
				$value = implode( ', ', array_map( 'strval', $value ) );
			}
			$value = trim( (string) $value );
			if ( '' === $value ) {
				continue;
			}
			$items[] = is_string( $key )
				? '<li><strong>' . esc_html( $key ) . ':</strong> ' . esc_html( $value ) . '</li>'
				: '<li>' . esc_html( $value ) . '</li>';
		}

		return $items ? '<ul>' . implode( '', $items ) . '</ul>' : '';
	}

	// -- categories ----------------------------------------------------------

	/**
	 * The shop category a Bitrix section belongs to.
	 *
	 * WooCommerce was being given section names raw, which is why the store has
	 * "Inverter", "Inverters", "Hybrid Inverter" and "Power Inverter" as four
	 * categories splitting one search term between them. The website has always
	 * collapsed them; this applies the same map so both shops read the same.
	 *
	 * An unlisted section falls to Accessories exactly as it does on the
	 * website, so a newly added Bitrix section is never category-less. Excluded
	 * sections (services) keep their own name instead, since sweeping jobs-to-
	 * quote into a merchandise category would be worse than leaving them apart.
	 */
	private function group_name_for_section( $section ) {
		if ( null === $this->category_map ) {
			$file = NSBS_DIR . 'includes/category-map.php';
			$map  = file_exists( $file ) ? require $file : array();
			$this->category_map = is_array( $map ) ? $map : array();
		}
		if ( empty( $this->category_map['sections'] ) ) {
			return $section;
		}

		$key = strtolower( trim( (string) $section ) );
		if ( '' === $key ) {
			return $section;
		}
		if ( ! empty( $this->category_map['excluded'] ) && in_array( $key, (array) $this->category_map['excluded'], true ) ) {
			return $section;
		}
		if ( isset( $this->category_map['sections'][ $key ] ) ) {
			return $this->category_map['sections'][ $key ];
		}

		return isset( $this->category_map['fallback'] ) ? $this->category_map['fallback'] : $section;
	}

	/** The brand list, loaded once. */
	private function brands() {
		if ( null === $this->brands ) {
			// No brands rather than a fatal: this runs inside a sync, and a
			// missing file or constant must cost tags, not the whole run.
			$this->brands = array();
			if ( defined( 'NSBS_DIR' ) ) {
				$file = NSBS_DIR . 'includes/brands.php';
				$list = file_exists( $file ) ? include $file : array();
				if ( is_array( $list ) ) {
					$this->brands = $list;
				}
			}
		}

		return $this->brands;
	}

	/**
	 * Which brand a product name states, or '' for none.
	 *
	 * Word boundaries matter: without them "itel" matches inside unrelated
	 * words. A space in an alias also matches a hyphen, because the same brand
	 * is written both ways. When a name matches more than one alias the longest
	 * wins, so a specific spelling beats a short one that happens to be inside
	 * it.
	 */
	public function brand_for_name( $name ) {
		$name = (string) $name;
		if ( '' === trim( $name ) ) {
			return '';
		}

		$best     = '';
		$best_len = 0;
		foreach ( $this->brands() as $brand => $aliases ) {
			foreach ( (array) $aliases as $alias ) {
				$alias = trim( (string) $alias );
				if ( '' === $alias ) {
					continue;
				}
				// preg_quote leaves a space alone, so this replaces the real
				// space, not an escaped one.
				$pattern = '/\\b' . str_replace( ' ', '[\s-]+', preg_quote( $alias, '/' ) ) . '\\b/iu';
				if ( preg_match( $pattern, $name ) && strlen( $alias ) > $best_len ) {
					$best     = $brand;
					$best_len = strlen( $alias );
				}
			}
		}

		return $best;
	}

	/**
	 * Put the brand stated in the name on the product as a tag.
	 *
	 * Tags, not categories, and that is the whole point: the sync SETS a
	 * product's categories, so anything else filed there is wiped on the next
	 * run - which is exactly how the partner pages emptied themselves. Nothing
	 * here touches a tag that is not a brand in the list, so a tag somebody
	 * added by hand survives.
	 */
	private function apply_brand_tags( $product, $name ) {
		if ( ! NSBS_Settings::is( 'brand_tags' ) || ! $this->brands() ) {
			return;
		}

		$wanted = $this->brand_for_name( $name );
		$keep   = array();
		$known  = array();
		foreach ( array_keys( $this->brands() ) as $brand ) {
			$known[ strtolower( $brand ) ] = true;
		}

		foreach ( (array) $product->get_tag_ids() as $tag_id ) {
			$term = get_term( (int) $tag_id, 'product_tag' );
			if ( ! $term || is_wp_error( $term ) ) {
				continue;
			}
			// Drop only OUR brand tags, so a rename re-files the product and a
			// tag nobody here manages is left where it is.
			if ( isset( $known[ strtolower( $term->name ) ] ) ) {
				continue;
			}
			$keep[] = (int) $tag_id;
		}

		if ( '' !== $wanted ) {
			$tag_id = $this->resolve_tag( $wanted );
			if ( $tag_id ) {
				$keep[] = $tag_id;
			}
		}

		$product->set_tag_ids( array_values( array_unique( $keep ) ) );
	}

	/** Find or create a brand tag, cached for the run. */
	private function resolve_tag( $name ) {
		if ( isset( $this->tag_cache[ $name ] ) ) {
			return $this->tag_cache[ $name ];
		}

		$existing = get_term_by( 'name', $name, 'product_tag' );
		if ( $existing && ! is_wp_error( $existing ) ) {
			$this->tag_cache[ $name ] = (int) $existing->term_id;
			return $this->tag_cache[ $name ];
		}

		$created = wp_insert_term( $name, 'product_tag' );
		if ( is_wp_error( $created ) ) {
			// A concurrent run may have created it between the read and write.
			$retry = get_term_by( 'name', $name, 'product_tag' );
			$this->tag_cache[ $name ] = ( $retry && ! is_wp_error( $retry ) ) ? (int) $retry->term_id : 0;
			return $this->tag_cache[ $name ];
		}

		$this->tag_cache[ $name ] = (int) $created['term_id'];
		return $this->tag_cache[ $name ];
	}

	private function resolve_term( array $row ) {
		$name = trim( (string) ( isset( $row['section_name'] ) ? $row['section_name'] : '' ) );
		if ( '' === $name ) {
			return 0;
		}

		if ( NSBS_Settings::is( 'group_categories' ) ) {
			$name = $this->group_name_for_section( $name );
		}

		if ( isset( $this->term_cache[ $name ] ) ) {
			return $this->term_cache[ $name ];
		}

		$existing = get_term_by( 'name', $name, 'product_cat' );
		if ( $existing && ! is_wp_error( $existing ) ) {
			$this->term_cache[ $name ] = (int) $existing->term_id;
			return $this->term_cache[ $name ];
		}

		$created = wp_insert_term( $name, 'product_cat' );
		if ( is_wp_error( $created ) ) {
			// A concurrent run may have created it between the read and write.
			$retry = get_term_by( 'name', $name, 'product_cat' );
			$id    = ( $retry && ! is_wp_error( $retry ) ) ? (int) $retry->term_id : 0;
			$this->term_cache[ $name ] = $id;
			return $id;
		}

		$id = (int) $created['term_id'];
		// Only meaningful when the term IS the section. A grouped term covers
		// several sections, so stamping it with whichever one happened to
		// create it would be a lie that outlives the run.
		if ( ! empty( $row['section_id'] ) && ! NSBS_Settings::is( 'group_categories' ) ) {
			update_term_meta( $id, '_nsbs_section_id', (string) $row['section_id'] );
		}
		$this->term_cache[ $name ] = $id;

		return $id;
	}

	// -- images --------------------------------------------------------------

	private function apply_images( $post_id, array $row ) {
		$source = $this->absolute_url( (string) ( isset( $row['image_url'] ) ? $row['image_url'] : '' ) );
		if ( '' === $source ) {
			return false;
		}

		$recorded  = get_post_meta( $post_id, NSBS_META_SOURCE_URL, true );
		$has_thumb = (bool) get_post_thumbnail_id( $post_id );

		// Unchanged source, or an image the shop owner set themselves: leave it.
		if ( $recorded === $source && $has_thumb ) {
			return false;
		}
		if ( $has_thumb && '' === $recorded ) {
			return false;
		}

		$attachment_id = $this->sideload( $source, $post_id );
		if ( ! $attachment_id ) {
			return false;
		}

		set_post_thumbnail( $post_id, $attachment_id );
		update_post_meta( $post_id, NSBS_META_SOURCE_URL, $source );

		$gallery = array();
		$urls    = isset( $row['gallery_urls'] ) ? $row['gallery_urls'] : array();
		if ( is_array( $urls ) ) {
			foreach ( array_slice( $urls, 0, 8 ) as $url ) {
				$abs = $this->absolute_url( (string) $url );
				if ( '' === $abs || $abs === $source ) {
					continue;
				}
				$id = $this->sideload( $abs, $post_id );
				if ( $id ) {
					$gallery[] = $id;
				}
			}
		}

		if ( $gallery ) {
			$product = wc_get_product( $post_id );
			if ( $product ) {
				$product->set_gallery_image_ids( $gallery );
				$product->save();
			}
		}

		return true;
	}

	/**
	 * The mirror stores absolute Cloudinary URLs for products uploaded through
	 * the admin console, but the upstream normalizer can also emit a relative
	 * /api/bitrix-image proxy path for legacy Bitrix images. Those only resolve
	 * against the NovelSolar site.
	 */
	private function absolute_url( $url ) {
		$url = trim( $url );
		if ( '' === $url ) {
			return '';
		}
		if ( preg_match( '#^https?://#i', $url ) ) {
			return $url;
		}
		if ( 0 === strpos( $url, '/' ) ) {
			$base = NSBS_Settings::get( 'site_base_url' );
			return $base ? untrailingslashit( $base ) . $url : '';
		}
		return '';
	}

	/** Reuse an attachment already downloaded from this exact URL. */
	private function sideload( $url, $post_id ) {
		global $wpdb;

		$existing = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s LIMIT 1",
				'_nsbs_attachment_source',
				$url
			)
		);
		if ( $existing ) {
			return (int) $existing;
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$attachment_id = media_sideload_image( $url, $post_id, null, 'id' );
		if ( is_wp_error( $attachment_id ) ) {
			return 0;
		}

		update_post_meta( $attachment_id, '_nsbs_attachment_source', $url );

		return (int) $attachment_id;
	}

	// -- removals ------------------------------------------------------------

	/**
	 * Retire products that are no longer in the Bitrix catalogue.
	 *
	 * This is the only place the sync changes the status of a product it did
	 * not just create, and only downwards - a product gone from Bitrix cannot
	 * stay on sale. Products are drafted rather than deleted by default so
	 * order history keeps resolving.
	 */
	public function finish() {
		$state  = $this->state();
		$policy = NSBS_Settings::get( 'on_removed', 'draft' );

		// Retiring is the one destructive thing a sync does, and it is driven by
		// absence — so it must only ever run against a COMPLETE view of the
		// catalogue. A partial `seen` means "I did not look", not "it is gone".
		//
		// This is not hypothetical. `wp nsbs sync` runs the batch chain inline
		// while Action Scheduler runs its scheduled copy of the same chain; the
		// batches themselves are idempotent, but whichever finish() lands second
		// finds `seen` already unset by the first and rebuilt only as far as its
		// own passes got. On 2026-12-09 that took 20 published, in-stock
		// products off the live shop.
		if ( 'leave' !== $policy && $this->may_retire( $state ) ) {
			$seen = array_flip( array_map( 'strval', $state['seen'] ) );

			foreach ( $this->existing_map() as $bitrix_id => $post_id ) {
				if ( isset( $seen[ (string) $bitrix_id ] ) ) {
					continue;
				}
				if ( 'publish' !== get_post_status( $post_id ) ) {
					continue; // already hidden; nothing to retire
				}

				if ( 'trash' === $policy ) {
					wp_trash_post( $post_id );
				} else {
					wp_update_post( array( 'ID' => $post_id, 'post_status' => 'draft' ) );
					update_post_meta( $post_id, NSBS_META_STATUS, 'draft' );
				}
				$state['removed'] = ( isset( $state['removed'] ) ? $state['removed'] : 0 ) + 1;
			}
		}

		$state['status']      = 'complete';
		$state['finished_at'] = time();
		unset( $state['seen'], $state['skipped_ids'] ); // 1000+ ids do not need to live in the options table

		$this->set_state( $state );

		delete_option( self::PAYLOAD_OPTION );
		delete_transient( self::LOCK_TRANSIENT );
	}

	/**
	 * Is this run's view of the catalogue complete enough to retire anything?
	 *
	 * Every row in the payload must have been accounted for: either kept
	 * (`seen`) or deliberately passed over (`skipped_ids`). Counted distinctly,
	 * because the same batch can run more than once and a plain total would then
	 * clear the guard on a half-finished run.
	 */
	private function may_retire( array $state ) {
		$total = isset( $state['total'] ) ? (int) $state['total'] : 0;
		if ( $total < 1 ) {
			return false;
		}

		$seen    = ( ! empty( $state['seen'] ) && is_array( $state['seen'] ) ) ? $state['seen'] : array();
		$skipped = ( ! empty( $state['skipped_ids'] ) && is_array( $state['skipped_ids'] ) ) ? $state['skipped_ids'] : array();

		if ( ! $seen ) {
			return false;
		}

		$examined = array_unique( array_merge(
			array_map( 'strval', $seen ),
			array_map( 'strval', $skipped )
		) );

		return count( $examined ) >= $total;
	}

	/** A row that was looked at and deliberately not imported. */
	private function mark_skipped( &$state, $bitrix_id ) {
		$state['skipped']       = ( isset( $state['skipped'] ) ? $state['skipped'] : 0 ) + 1;
		$state['skipped_ids'][] = $bitrix_id;
	}

	/** Products imported by this plugin that the owner has not published yet. */
	public static function awaiting_review_count() {
		global $wpdb;

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*)
				 FROM {$wpdb->postmeta} pm
				 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				 WHERE pm.meta_key = %s
				   AND p.post_type = 'product'
				   AND p.post_status IN ( 'draft', 'pending' )",
				NSBS_META_ID
			)
		);
	}
}
