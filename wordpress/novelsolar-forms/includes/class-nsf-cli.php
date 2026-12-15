<?php
/**
 * WP-CLI: wp nsf stats | wp nsf import-wpforms [--dry-run] [--no-files]
 *
 * @package NovelSolar_Forms
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

class NSF_CLI {

	/** Entries per form, unread count, and whether the private upload folder is writable. */
	public function stats() {
		foreach ( NSF_Store::counts_by_form() as $form => $n ) {
			WP_CLI::log( sprintf( '%-10s %d', $form, $n ) );
		}
		WP_CLI::log( 'unread: ' . NSF_Store::unread_count() );
		WP_CLI::log( 'uploads folder writable: ' . ( NSF_Uploads::ensure_dir() ? 'yes' : 'NO' ) );
	}

	/**
	 * Copy every WPForms entry into this plugin. Safe to run twice: an entry
	 * already imported is skipped. WPForms' own tables and files are not touched.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Report what would happen and write nothing.
	 *
	 * [--no-files]
	 * : Import the answers but do not copy uploaded files.
	 *
	 * @subcommand import-wpforms
	 */
	public function import_wpforms( $args, $assoc ) {
		global $wpdb;
		$dry      = ! empty( $assoc['dry-run'] );
		$no_files = ! empty( $assoc['no-files'] );
		$up       = wp_upload_dir();
		$legacy   = rtrim( $up['basedir'], '/\\' ) . '/wpforms/';
		// Past submissions include a few customer videos the old form allowed; keep them. The live forms still refuse them.
		$allowed  = array_merge( array_keys( NSF_Validator::MIME_BY_EXT ), array( 'mp4', 'mov', 'm4v', '3gp' ) );

		$rows = $wpdb->get_results( 'SELECT * FROM ' . $wpdb->prefix . 'wpforms_entries ORDER BY entry_id ASC', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		$n    = array( 'seen' => 0, 'imported' => 0, 'skipped' => 0, 'unmapped' => 0, 'files' => 0, 'files_missing' => 0 );

		foreach ( $rows as $row ) {
			++$n['seen'];
			$ref = 'wpforms:' . (int) $row['entry_id'];
			if ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . NSF_Store::table() . ' WHERE legacy_ref = %s', $ref ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL
				++$n['skipped'];
				continue;
			}
			$form = NSF_Forms::by_legacy_id( $row['form_id'] );
			if ( ! $form ) {
				++$n['unmapped'];
				WP_CLI::warning( 'No form for WPForms form ' . $row['form_id'] . ' (entry ' . $row['entry_id'] . '); skipped.' );
				continue;
			}

			$fields = json_decode( (string) $row['fields'], true );
			$items  = array();
			$files  = array();
			foreach ( (array) $fields as $fid => $f ) {
				$type = isset( $f['type'] ) ? $f['type'] : 'text';
				if ( in_array( $type, array( 'divider', 'content', 'html', 'pagebreak', 'hidden' ), true ) ) {
					continue;
				}
				if ( 'file-upload' === $type ) {
					foreach ( ( isset( $f['value_raw'] ) && is_array( $f['value_raw'] ) ? $f['value_raw'] : array() ) as $rec ) {
						$res = $this->import_file( $rec, $legacy, $up, $dry || $no_files, $allowed );
						if ( 'missing' === $res ) {
							++$n['files_missing'];
						} elseif ( is_array( $res ) ) {
							$files[] = $res;
							++$n['files'];
						}
					}
					continue;
				}
				$value = isset( $f['value'] ) ? trim( preg_replace( '/\s*\R\s*/', ', ', NSF_Validator::clean_block( $f['value'] ) ) ) : '';
				if ( '' === $value ) {
					continue;
				}
				$map_type = 'name' === $type ? 'name' : ( 'email' === $type ? 'email' : ( in_array( $type, array( 'number', 'phone' ), true ) && preg_match( '/phone|tel/i', isset( $f['name'] ) ? $f['name'] : '' ) ? 'tel' : $type ) );
				$items[]  = array(
					'k'     => 'w' . $fid,
					'label' => trim( NSF_Validator::clean_line( isset( $f['name'] ) ? $f['name'] : 'Field ' . $fid ) ),
					'type'  => $map_type,
					'value' => $value,
				);
			}

			if ( ! $dry ) {
				$id = NSF_Store::insert( $form, $items, $files, array( 'created_gmt' => $row['date'], 'status' => 'read', 'legacy_ref' => $ref ) );
				if ( ! $id ) {
					WP_CLI::warning( 'Could not insert entry ' . $row['entry_id'] );
					continue;
				}
			}
			++$n['imported'];
		}

		WP_CLI::success( ( $dry ? '[dry run] ' : '' ) . json_encode( $n ) );
	}

	/** @return array|string|null Stored record, 'missing', or null when skipped. */
	private function import_file( array $rec, $legacy_dir, array $up, $skip, array $allowed ) {
		$url  = isset( $rec['value'] ) ? (string) $rec['value'] : '';
		$base = trailingslashit( $up['baseurl'] ) . 'wpforms/';
		if ( 0 !== strpos( $url, $base ) ) {
			return 'missing';
		}
		$rel = substr( $url, strlen( $base ) );
		$rel = rawurldecode( strtok( $rel, '?' ) );
		if ( false !== strpos( $rel, '..' ) ) {
			return 'missing';
		}
		$src = $legacy_dir . $rel;
		if ( ! is_file( $src ) ) {
			return 'missing';
		}
		$ext = strtolower( pathinfo( $src, PATHINFO_EXTENSION ) );
		$ext = 'jpeg' === $ext ? 'jpg' : $ext;
		if ( ! in_array( $ext, $allowed, true ) ) {
			return 'missing';
		}
		if ( $skip ) {
			return null;
		}
		$orig   = NSF_Validator::clean_line( isset( $rec['file_user_name'] ) && '' !== $rec['file_user_name'] ? $rec['file_user_name'] : basename( $src ) );
		$stored = NSF_Uploads::store(
			array(
				array(
					'orig'     => $orig,
					'ext'      => $ext,
					'size'     => filesize( $src ),
					'mime'     => NSF_Validator::sniff( $src ) ? NSF_Validator::sniff( $src ) : ( 'mov' === $ext ? 'video/quicktime' : ( '3gp' === $ext ? 'video/3gpp' : 'video/mp4' ) ),
					'tmp_name' => $src,
				),
			)
		);
		return $stored ? $stored[0] : 'missing';
	}
}

WP_CLI::add_command( 'nsf', 'NSF_CLI' );
