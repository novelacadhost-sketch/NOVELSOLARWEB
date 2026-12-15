<?php
/**
 * Entries table. One row per submission, with the answers kept as an ordered
 * list (label + value as they were when sent), so an entry still reads
 * correctly after a form is edited or removed.
 *
 * @package NovelSolar_Forms
 */

defined( 'ABSPATH' ) || exit;

class NSF_Store {

	const DB_VERSION = '1';

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'nsf_entries';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				form varchar(40) NOT NULL,
				created_gmt datetime NOT NULL,
				status varchar(10) NOT NULL DEFAULT 'new',
				name varchar(190) NOT NULL DEFAULT '',
				contact varchar(190) NOT NULL DEFAULT '',
				data longtext NOT NULL,
				files longtext NULL,
				mail_ok tinyint(1) NULL,
				legacy_ref varchar(40) NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY legacy_ref (legacy_ref),
				KEY form_created (form, created_gmt),
				KEY status (status)
			) {$charset};"
		);
		update_option( 'nsf_db_version', self::DB_VERSION );
	}

	/**
	 * @param string $form  Form id.
	 * @param array  $items Ordered list of array( k, label, type, value ).
	 * @param array  $files List of stored file records.
	 * @param array  $extra Optional: created_gmt, status, legacy_ref.
	 * @return int|false New entry id.
	 */
	public static function insert( $form, array $items, array $files, array $extra = array() ) {
		global $wpdb;
		$name    = '';
		$contact = '';
		foreach ( $items as $it ) {
			if ( '' === $name && 'name' === $it['type'] ) {
				$name = $it['value'];
			}
			if ( '' === $contact && in_array( $it['type'], array( 'email', 'tel' ), true ) ) {
				$contact = $it['value'];
			}
		}
		$row = array(
			'form'        => $form,
			'created_gmt' => isset( $extra['created_gmt'] ) ? $extra['created_gmt'] : gmdate( 'Y-m-d H:i:s' ),
			'status'      => isset( $extra['status'] ) ? $extra['status'] : 'new',
			'name'        => mb_substr( $name, 0, 190 ),
			'contact'     => mb_substr( $contact, 0, 190 ),
			'data'        => wp_json_encode( $items, JSON_UNESCAPED_UNICODE ),
			'files'       => $files ? wp_json_encode( $files, JSON_UNESCAPED_UNICODE ) : null,
			'legacy_ref'  => isset( $extra['legacy_ref'] ) ? $extra['legacy_ref'] : null,
		);
		$ok = $wpdb->insert( self::table(), $row );
		return $ok ? (int) $wpdb->insert_id : false;
	}

	public static function get( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		return $row ? self::hydrate( $row ) : null;
	}

	private static function hydrate( array $row ) {
		$row['data']  = json_decode( (string) $row['data'], true );
		$row['data']  = is_array( $row['data'] ) ? $row['data'] : array();
		$row['files'] = json_decode( (string) $row['files'], true );
		$row['files'] = is_array( $row['files'] ) ? $row['files'] : array();
		return $row;
	}

	/**
	 * @param array $args form, status, search, page, per_page.
	 * @return array array( rows, total ).
	 */
	public static function query( array $args ) {
		global $wpdb;
		$where  = array( '1=1' );
		$params = array();
		if ( ! empty( $args['form'] ) ) {
			$where[]  = 'form = %s';
			$params[] = $args['form'];
		}
		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'status = %s';
			$params[] = $args['status'];
		}
		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[]  = '(name LIKE %s OR contact LIKE %s OR data LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}
		$per    = max( 1, min( 200, isset( $args['per_page'] ) ? (int) $args['per_page'] : 25 ) );
		$page   = max( 1, isset( $args['page'] ) ? (int) $args['page'] : 1 );
		$offset = ( $page - 1 ) * $per;
		$sql    = ' FROM ' . self::table() . ' WHERE ' . implode( ' AND ', $where );

		$count_sql = 'SELECT COUNT(*)' . $sql;
		$total     = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) : $wpdb->get_var( $count_sql ) ); // phpcs:ignore WordPress.DB.PreparedSQL

		$list_sql = 'SELECT id, form, created_gmt, status, name, contact, files, mail_ok' . $sql . ' ORDER BY created_gmt DESC, id DESC LIMIT %d OFFSET %d';
		$rows     = $wpdb->get_results( $wpdb->prepare( $list_sql, array_merge( $params, array( $per, $offset ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		foreach ( $rows as &$r ) {
			$f          = json_decode( (string) $r['files'], true );
			$r['files'] = is_array( $f ) ? $f : array();
		}
		return array( $rows, $total );
	}

	/** Every entry of one form, oldest first, for the CSV export. */
	public static function all_for_form( $form ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE form = %s ORDER BY created_gmt ASC, id ASC', $form ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		return array_map( array( __CLASS__, 'hydrate' ), (array) $rows );
	}

	public static function set_status( $id, $status ) {
		global $wpdb;
		$wpdb->update( self::table(), array( 'status' => $status ), array( 'id' => (int) $id ) );
	}

	public static function set_mail( $id, $ok ) {
		global $wpdb;
		$wpdb->update( self::table(), array( 'mail_ok' => $ok ? 1 : 0 ), array( 'id' => (int) $id ) );
	}

	public static function delete( $id ) {
		global $wpdb;
		$entry = self::get( $id );
		if ( ! $entry ) {
			return false;
		}
		foreach ( $entry['files'] as $f ) {
			NSF_Uploads::delete( $f );
		}
		return (bool) $wpdb->delete( self::table(), array( 'id' => (int) $id ) );
	}

	public static function unread_count() {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM " . self::table() . " WHERE status = 'new'" ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	public static function counts_by_form() {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( 'SELECT form, COUNT(*) c FROM ' . self::table() . ' GROUP BY form', ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL
			$out[ $r['form'] ] = (int) $r['c'];
		}
		return $out;
	}
}
