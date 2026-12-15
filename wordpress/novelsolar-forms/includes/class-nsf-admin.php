<?php
/**
 * Form entries screen: list, read, delete, export to CSV, download files.
 *
 * Everything here needs manage_options (administrators). Every action that
 * changes or hands over data is a nonce-checked admin-post request, and the
 * file download goes through NSF_Uploads::stream() so nothing private is ever
 * reachable by URL.
 *
 * @package NovelSolar_Forms
 */

defined( 'ABSPATH' ) || exit;

class NSF_Admin {

	const CAP  = 'manage_options';
	const SLUG = 'nsf-entries';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_nsf_delete', array( __CLASS__, 'handle_delete' ) );
		add_action( 'admin_post_nsf_export', array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_post_nsf_download', array( __CLASS__, 'handle_download' ) );
	}

	public static function menu() {
		$unread = NSF_Store::unread_count();
		$badge  = $unread ? ' <span class="awaiting-mod">' . (int) $unread . '</span>' : '';
		add_menu_page( 'Form entries', 'Form entries' . $badge, self::CAP, self::SLUG, array( __CLASS__, 'page' ), 'dashicons-feedback', 56 );
	}

	private static function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	private static function when( $gmt ) {
		$ts = strtotime( $gmt . ' UTC' );
		return $ts ? wp_date( 'j M Y, g:i a', $ts ) : $gmt;
	}

	private static function form_title( $id ) {
		$f = NSF_Forms::get( $id );
		return $f ? $f['title'] : $id . ' (removed form)';
	}

	public static function page() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to see form entries.', 'novelsolar-forms' ), '', array( 'response' => 403 ) );
		}
		echo '<div class="wrap">';
		if ( isset( $_GET['view'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			self::detail( (int) $_GET['view'] ); // phpcs:ignore WordPress.Security.NonceVerification
		} else {
			self::listing();
		}
		echo '</div>';
	}

	private static function listing() {
		$form   = isset( $_GET['form'] ) ? sanitize_key( wp_unslash( $_GET['form'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$status = isset( $_GET['status'] ) && 'new' === $_GET['status'] ? 'new' : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$search = isset( $_GET['s'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$page   = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification
		$per    = 25;

		list( $rows, $total ) = NSF_Store::query( array( 'form' => $form, 'status' => $status, 'search' => $search, 'page' => $page, 'per_page' => $per ) );
		$counts               = NSF_Store::counts_by_form();

		echo '<h1 class="wp-heading-inline">Form entries</h1>';
		if ( isset( $_GET['deleted'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-success is-dismissible"><p>Entry deleted.</p></div>';
		}

		echo '<ul class="subsubsub">';
		$parts   = array();
		$parts[] = '<li><a href="' . esc_url( self::url() ) . '"' . ( '' === $form && '' === $status ? ' class="current"' : '' ) . '>All <span class="count">(' . (int) array_sum( $counts ) . ')</span></a>';
		foreach ( NSF_Forms::all() as $id => $f ) {
			$parts[] = '<li><a href="' . esc_url( self::url( array( 'form' => $id ) ) ) . '"' . ( $form === $id ? ' class="current"' : '' ) . '>' . esc_html( $f['title'] ) . ' <span class="count">(' . (int) ( isset( $counts[ $id ] ) ? $counts[ $id ] : 0 ) . ')</span></a>';
		}
		$parts[] = '<li><a href="' . esc_url( self::url( array( 'status' => 'new' ) ) ) . '"' . ( 'new' === $status ? ' class="current"' : '' ) . '>Unread <span class="count">(' . (int) NSF_Store::unread_count() . ')</span></a>';
		echo implode( ' | </li>', $parts ) . '</li></ul>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped pieces above.

		echo '<form method="get" class="search-box" style="margin:8px 0"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '">';
		if ( $form ) {
			echo '<input type="hidden" name="form" value="' . esc_attr( $form ) . '">';
		}
		echo '<input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="Search name, phone, email, text"> <button class="button">Search</button></form>';

		echo '<table class="widefat striped" style="margin-top:8px"><thead><tr><th>Received</th><th>Form</th><th>Name</th><th>Contact</th><th>Files</th><th>Email sent</th><th></th></tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="7">No entries.</td></tr>';
		}
		foreach ( $rows as $r ) {
			$mail = null === $r['mail_ok'] ? '<span title="Imported or not recorded">&ndash;</span>' : ( (int) $r['mail_ok'] ? 'Yes' : '<strong style="color:#b32d2e">No: check the entry</strong>' );
			echo '<tr><td>' . esc_html( self::when( $r['created_gmt'] ) ) . '</td>'
				. '<td>' . esc_html( self::form_title( $r['form'] ) ) . '</td>'
				. '<td>' . ( 'new' === $r['status'] ? '<strong>' : '' ) . esc_html( $r['name'] ) . ( 'new' === $r['status'] ? '</strong>' : '' ) . '</td>'
				. '<td>' . esc_html( $r['contact'] ) . '</td>'
				. '<td>' . (int) count( $r['files'] ) . '</td>'
				. '<td>' . $mail . '</td>' // phpcs:ignore WordPress.Security.EscapeOutput
				. '<td><a class="button button-small" href="' . esc_url( self::url( array( 'view' => (int) $r['id'] ) ) ) . '">View</a></td></tr>';
		}
		echo '</tbody></table>';

		$pages = (int) ceil( $total / $per );
		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post(
				paginate_links(
					array(
						'base'      => add_query_arg( 'paged', '%#%' ),
						'format'    => '',
						'current'   => $page,
						'total'     => $pages,
						'prev_text' => '&laquo;',
						'next_text' => '&raquo;',
					)
				)
			) . '</div></div>';
		}

		echo '<h2 style="margin-top:28px">Export to CSV</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'nsf_export' );
		echo '<input type="hidden" name="action" value="nsf_export"><select name="form">';
		foreach ( NSF_Forms::all() as $id => $f ) {
			echo '<option value="' . esc_attr( $id ) . '"' . selected( $form, $id, false ) . '>' . esc_html( $f['title'] ) . ' (' . (int) ( isset( $counts[ $id ] ) ? $counts[ $id ] : 0 ) . ')</option>';
		}
		echo '</select> <button class="button">Download CSV</button></form>';
	}

	private static function detail( $id ) {
		$e = NSF_Store::get( $id );
		if ( ! $e ) {
			echo '<h1>Form entries</h1><p>That entry does not exist. <a href="' . esc_url( self::url() ) . '">Back to the list</a>.</p>';
			return;
		}
		if ( 'new' === $e['status'] ) {
			NSF_Store::set_status( $id, 'read' );
		}

		echo '<h1>' . esc_html( self::form_title( $e['form'] ) ) . ' &ndash; entry ' . (int) $e['id'] . '</h1>';
		echo '<p><a href="' . esc_url( self::url( array( 'form' => $e['form'] ) ) ) . '">&larr; Back to the list</a></p>';
		echo '<table class="widefat striped" style="max-width:820px"><tbody>';
		echo '<tr><th style="width:34%">Received</th><td>' . esc_html( self::when( $e['created_gmt'] ) ) . '</td></tr>';
		foreach ( $e['data'] as $it ) {
			echo '<tr><th>' . esc_html( $it['label'] ) . '</th><td>' . nl2br( esc_html( $it['value'] ) ) . '</td></tr>';
		}
		if ( $e['files'] ) {
			echo '<tr><th>Files</th><td>';
			foreach ( $e['files'] as $i => $f ) {
				$url = wp_nonce_url( admin_url( 'admin-post.php?action=nsf_download&id=' . (int) $e['id'] . '&i=' . (int) $i ), 'nsf_download_' . (int) $e['id'] . '_' . (int) $i );
				echo '<a href="' . esc_url( $url ) . '">' . esc_html( $f['orig'] ) . '</a> <span class="description">(' . esc_html( size_format( (int) $f['size'] ) ) . ')</span><br>';
			}
			echo '</td></tr>';
		}
		if ( null !== $e['mail_ok'] && ! (int) $e['mail_ok'] ) {
			echo '<tr><th>Notification</th><td><strong style="color:#b32d2e">The notification email did not send.</strong> Please contact this person yourself.</td></tr>';
		}
		echo '</tbody></table>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:16px" onsubmit="return confirm(\'Delete this entry and its files? This cannot be undone.\');">';
		wp_nonce_field( 'nsf_delete_' . (int) $e['id'] );
		echo '<input type="hidden" name="action" value="nsf_delete"><input type="hidden" name="id" value="' . (int) $e['id'] . '"><button class="button button-link-delete">Delete this entry</button></form>';
	}

	public static function handle_delete() {
		$id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Not allowed.', 'novelsolar-forms' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'nsf_delete_' . $id );
		NSF_Store::delete( $id );
		wp_safe_redirect( self::url( array( 'deleted' => 1 ) ) );
		exit;
	}

	public static function handle_download() {
		$id = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0;
		$i  = isset( $_GET['i'] ) ? (int) $_GET['i'] : 0;
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Not allowed.', 'novelsolar-forms' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'nsf_download_' . $id . '_' . $i );
		$e = NSF_Store::get( $id );
		if ( ! $e || ! isset( $e['files'][ $i ] ) ) {
			wp_die( esc_html__( 'File not found.', 'novelsolar-forms' ), '', array( 'response' => 404 ) );
		}
		NSF_Uploads::stream( $e['files'][ $i ] );
	}

	/** A cell that would be read as a formula by a spreadsheet gets a leading quote. */
	public static function csv_cell( $value ) {
		$value = (string) $value;
		if ( '' !== $value && preg_match( '/^[=+\-@\t\r]/', $value ) ) {
			return "'" . $value;
		}
		return $value;
	}

	public static function handle_export() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Not allowed.', 'novelsolar-forms' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'nsf_export' );
		$form = isset( $_POST['form'] ) ? sanitize_key( wp_unslash( $_POST['form'] ) ) : '';
		if ( ! NSF_Forms::get( $form ) ) {
			wp_die( esc_html__( 'Unknown form.', 'novelsolar-forms' ), '', array( 'response' => 400 ) );
		}
		$entries = NSF_Store::all_for_form( $form );

		// Columns: every label seen, in first-seen order, so imported and new entries line up.
		$cols = array();
		foreach ( $entries as $e ) {
			foreach ( $e['data'] as $it ) {
				if ( ! in_array( $it['label'], $cols, true ) ) {
					$cols[] = $it['label'];
				}
			}
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $form . '-entries-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // UTF-8 BOM so Excel reads names and the naira sign correctly.
		fputcsv( $out, array_merge( array( 'ID', 'Received (UTC)', 'Status' ), $cols, array( 'Files' ) ) );
		foreach ( $entries as $e ) {
			$by = array();
			foreach ( $e['data'] as $it ) {
				$by[ $it['label'] ] = $it['value'];
			}
			$row = array( $e['id'], $e['created_gmt'], $e['status'] );
			foreach ( $cols as $c ) {
				$row[] = self::csv_cell( isset( $by[ $c ] ) ? $by[ $c ] : '' );
			}
			$row[] = implode( '; ', array_map( static function ( $f ) {
				return $f['orig'];
			}, $e['files'] ) );
			fputcsv( $out, $row );
		}
		fclose( $out );
		exit;
	}
}
