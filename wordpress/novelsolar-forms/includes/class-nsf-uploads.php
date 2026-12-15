<?php
/**
 * Where uploaded files live, and how they are fetched back.
 *
 * Files go in wp-content/uploads/nsf-private/YYYY/MM/<random>.<ext>, in a
 * folder the web server is told never to serve. They are reached only through
 * the admin download link (which checks who is asking), or as email
 * attachments. The old WPForms folder was publicly downloadable by URL.
 *
 * @package NovelSolar_Forms
 */

defined( 'ABSPATH' ) || exit;

class NSF_Uploads {

	public static function base_dir() {
		$up = wp_upload_dir();
		return rtrim( $up['basedir'], '/\\' ) . '/nsf-private';
	}

	/** Create the folder and the rules that keep it private. Safe to run repeatedly. */
	public static function ensure_dir() {
		$dir = self::base_dir();
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		$ht = $dir . '/.htaccess';
		if ( ! file_exists( $ht ) ) {
			file_put_contents(
				$ht,
				"# Private form uploads: never served directly.\n" .
				"<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n" .
				"<IfModule !mod_authz_core.c>\n\tOrder allow,deny\n\tDeny from all\n</IfModule>\n" .
				"<IfModule litespeed>\n\tRewriteEngine On\n\tRewriteRule .* - [F,L]\n</IfModule>\n"
			);
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php\n// Silence.\n" );
		}
		return is_dir( $dir ) && is_writable( $dir );
	}

	/**
	 * Move validated uploads into private storage.
	 *
	 * @param array $accepted Records from NSF_Validator (orig, ext, size, mime, tmp_name).
	 * @return array|false Stored records (orig, path, ext, size, mime), false on failure.
	 */
	public static function store( array $accepted ) {
		if ( ! self::ensure_dir() ) {
			return false;
		}
		$sub = gmdate( 'Y/m' );
		$dir = self::base_dir() . '/' . $sub;
		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		$stored = array();
		foreach ( $accepted as $a ) {
			$rel  = $sub . '/' . bin2hex( random_bytes( 16 ) ) . '.' . $a['ext'];
			$dest = self::base_dir() . '/' . $rel;
			$moved = is_uploaded_file( $a['tmp_name'] ) ? move_uploaded_file( $a['tmp_name'], $dest ) : copy( $a['tmp_name'], $dest );
			if ( ! $moved ) {
				foreach ( $stored as $s ) {
					self::delete( $s );
				}
				return false;
			}
			@chmod( $dest, 0640 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			$stored[] = array(
				'orig' => $a['orig'],
				'path' => $rel,
				'ext'  => $a['ext'],
				'size' => (int) $a['size'],
				'mime' => $a['mime'],
			);
		}
		return $stored;
	}

	/** Absolute path for a stored record, or '' if it would escape the private folder. */
	public static function abs_path( array $file ) {
		if ( empty( $file['path'] ) || ! is_string( $file['path'] ) ) {
			return '';
		}
		if ( ! preg_match( '#^\d{4}/\d{2}/[a-f0-9]{32}\.[a-z0-9]{2,5}$#', $file['path'] ) ) {
			return '';
		}
		return self::base_dir() . '/' . $file['path'];
	}

	public static function delete( array $file ) {
		$p = self::abs_path( $file );
		if ( $p && is_file( $p ) ) {
			@unlink( $p ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
	}

	/** Send a stored file to an admin's browser as a download. */
	public static function stream( array $file ) {
		$p = self::abs_path( $file );
		if ( ! $p || ! is_file( $p ) ) {
			wp_die( esc_html__( 'That file is no longer on the server.', 'novelsolar-forms' ), '', array( 'response' => 404 ) );
		}
		$name = preg_replace( '/[^A-Za-z0-9._ -]+/', '_', (string) $file['orig'] );
		nocache_headers();
		header( 'Content-Type: ' . ( ! empty( $file['mime'] ) ? $file['mime'] : 'application/octet-stream' ) );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Length: ' . filesize( $p ) );
		readfile( $p ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}
}
