<?php
/**
 * Turns a raw submission into clean, ordered entry data, or a list of errors.
 *
 * Deliberately free of WordPress calls so it can be tested on its own: it
 * trims, strips tags and control characters itself rather than leaning on
 * sanitize_text_field(), and checks email and phone shapes with plain regexes.
 *
 * @package NovelSolar_Forms
 */

defined( 'ABSPATH' ) || defined( 'NSF_TESTING' ) || exit;

class NSF_Validator {

	const MAX_TEXT     = 200;
	const MAX_TEXTAREA = 5000;
	const MAX_FILE     = 8388608;  // 8 MB each.
	const MAX_TOTAL    = 26214400; // 25 MB per submission.

	/** Real content types each allowed extension may carry. */
	const MIME_BY_EXT = array(
		'jpg'  => array( 'image/jpeg' ),
		'jpeg' => array( 'image/jpeg' ),
		'png'  => array( 'image/png' ),
		'webp' => array( 'image/webp' ),
		'gif'  => array( 'image/gif' ),
		'pdf'  => array( 'application/pdf' ),
	);

	/**
	 * @param array $form  One form definition from forms.php.
	 * @param array $post  The submitted text fields (already unslashed).
	 * @param array $files Uploaded files by field key: list of
	 *                     array( name, size, tmp_name, error ).
	 * @return array array( 'items' => list, 'errors' => map, 'files' => map ).
	 */
	public static function validate( array $form, array $post, array $files ) {
		$items  = array();
		$errors = array();
		$accept = array();

		foreach ( $form['fields'] as $field ) {
			$key  = $field['key'];
			$type = $field['type'];

			if ( 'heading' === $type || 'note' === $type ) {
				continue;
			}

			if ( 'file' === $type ) {
				$res = self::check_files( $field, isset( $files[ $key ] ) ? $files[ $key ] : array() );
				if ( $res['error'] ) {
					$errors[ $key ] = $res['error'];
				} elseif ( $res['accepted'] ) {
					$accept[ $key ] = $res['accepted'];
				}
				continue;
			}

			$raw      = isset( $post[ $key ] ) ? $post[ $key ] : null;
			$required = ! empty( $field['required'] );

			switch ( $type ) {
				case 'name':
					$res = self::name( $field, $raw );
					break;
				case 'address':
					$res = self::address( $field, $raw );
					break;
				case 'email':
					$res = self::email( $raw, $required );
					break;
				case 'tel':
					$res = self::tel( $raw, $required );
					break;
				case 'radio':
					$res = self::radio( $field, $raw, $required );
					break;
				case 'textarea':
					$res = self::textarea( $field, $raw, $required );
					break;
				default:
					$res = self::text( $raw, $required, self::MAX_TEXT );
			}

			if ( $res['error'] ) {
				$errors[ $key ] = $res['error'];
			} elseif ( '' !== $res['value'] ) {
				$items[] = array(
					'k'     => $key,
					'label' => $field['label'],
					'type'  => $type,
					'value' => $res['value'],
				);
			}
		}

		return array(
			'items'  => $items,
			'errors' => $errors,
			'files'  => $accept,
		);
	}

	/** One line of plain text: tags, control characters and runs of space removed. */
	public static function clean_line( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = strip_tags( (string) $value );
		$value = preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $value );
		$value = preg_replace( '/\s+/u', ' ', (string) $value );
		return trim( (string) $value );
	}

	/** Several lines of plain text; line breaks kept, everything else as clean_line. */
	public static function clean_block( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = strip_tags( (string) str_replace( "\r\n", "\n", (string) $value ) );
		$value = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', '', $value );
		$value = preg_replace( "/[ \t]+/u", ' ', (string) $value );
		$value = preg_replace( "/\n{3,}/", "\n\n", (string) $value );
		return trim( (string) $value );
	}

	private static function length( $value ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value );
	}

	private static function text( $raw, $required, $max ) {
		$value = self::clean_line( $raw );
		if ( '' === $value ) {
			return array( 'value' => '', 'error' => $required ? 'This field is required.' : '' );
		}
		if ( self::length( $value ) > $max ) {
			return array( 'value' => '', 'error' => 'Please keep this under ' . $max . ' characters.' );
		}
		return array( 'value' => $value, 'error' => '' );
	}

	private static function textarea( $field, $raw, $required ) {
		$value = self::clean_block( $raw );
		if ( '' === $value ) {
			return array( 'value' => '', 'error' => $required ? 'This field is required.' : '' );
		}
		if ( self::length( $value ) > self::MAX_TEXTAREA ) {
			return array( 'value' => '', 'error' => 'Please keep this under ' . self::MAX_TEXTAREA . ' characters.' );
		}
		$max_links = isset( $field['max_links'] ) ? (int) $field['max_links'] : null;
		if ( null !== $max_links && preg_match_all( '#https?://|www\.#i', $value ) > $max_links ) {
			return array( 'value' => '', 'error' => 'Please remove the links from this message.' );
		}
		return array( 'value' => $value, 'error' => '' );
	}

	private static function email( $raw, $required ) {
		$value = self::clean_line( $raw );
		if ( '' === $value ) {
			return array( 'value' => '', 'error' => $required ? 'This field is required.' : '' );
		}
		if ( strlen( $value ) > 254 || ! preg_match( '/^[A-Za-z0-9._%+\-\']+@[A-Za-z0-9](?:[A-Za-z0-9\-]*[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9\-]*[A-Za-z0-9])?)*\.[A-Za-z]{2,}$/', $value ) ) {
			return array( 'value' => '', 'error' => 'Please enter a valid email address.' );
		}
		return array( 'value' => $value, 'error' => '' );
	}

	private static function tel( $raw, $required ) {
		$value = self::clean_line( $raw );
		if ( '' === $value ) {
			return array( 'value' => '', 'error' => $required ? 'This field is required.' : '' );
		}
		$digits = preg_replace( '/\D+/', '', $value );
		if ( ! preg_match( '/^\+?\(?[0-9][0-9 \-().]{5,24}$/', $value ) || strlen( $digits ) < 7 || strlen( $digits ) > 15 ) {
			return array( 'value' => '', 'error' => 'Please enter a valid phone number.' );
		}
		return array( 'value' => $value, 'error' => '' );
	}

	private static function radio( $field, $raw, $required ) {
		$value = self::clean_line( $raw );
		if ( '' === $value ) {
			return array( 'value' => '', 'error' => $required ? 'Please choose one.' : '' );
		}
		if ( ! in_array( $value, $field['choices'], true ) ) {
			return array( 'value' => '', 'error' => 'Please choose one of the options.' );
		}
		return array( 'value' => $value, 'error' => '' );
	}

	private static function name( $field, $raw ) {
		$required = ! empty( $field['required'] );
		if ( ! empty( $field['single'] ) ) {
			return self::text( is_array( $raw ) ? ( isset( $raw['first'] ) ? $raw['first'] : '' ) : $raw, $required, 120 );
		}
		$first = is_array( $raw ) && isset( $raw['first'] ) ? self::clean_line( $raw['first'] ) : '';
		$last  = is_array( $raw ) && isset( $raw['last'] ) ? self::clean_line( $raw['last'] ) : '';
		if ( '' === $first && '' === $last ) {
			return array( 'value' => '', 'error' => $required ? 'Please enter your first and last name.' : '' );
		}
		if ( $required && ( '' === $first || '' === $last ) ) {
			return array( 'value' => '', 'error' => 'Please enter your first and last name.' );
		}
		if ( self::length( $first ) > 80 || self::length( $last ) > 80 ) {
			return array( 'value' => '', 'error' => 'That name is too long.' );
		}
		return array( 'value' => trim( $first . ' ' . $last ), 'error' => '' );
	}

	private static function address( $field, $raw ) {
		$required = ! empty( $field['required'] );
		$parts    = array();
		foreach ( array( 'line1', 'line2', 'city', 'state', 'postal' ) as $p ) {
			$parts[ $p ] = is_array( $raw ) && isset( $raw[ $p ] ) ? self::clean_line( $raw[ $p ] ) : '';
			if ( self::length( $parts[ $p ] ) > 120 ) {
				return array( 'value' => '', 'error' => 'That address is too long.' );
			}
		}
		$any = '' !== implode( '', $parts );
		if ( ! $any ) {
			return array( 'value' => '', 'error' => $required ? 'Please enter the address.' : '' );
		}
		if ( '' === $parts['line1'] || '' === $parts['city'] || '' === $parts['state'] ) {
			return array( 'value' => '', 'error' => 'Please give the street address, city and state.' );
		}
		$line = $parts['line1'];
		if ( '' !== $parts['line2'] ) {
			$line .= ', ' . $parts['line2'];
		}
		$line .= ', ' . $parts['city'] . ', ' . $parts['state'];
		if ( '' !== $parts['postal'] ) {
			$line .= ' ' . $parts['postal'];
		}
		return array( 'value' => $line, 'error' => '' );
	}

	/**
	 * @return array array( 'error' => string, 'accepted' => list of file records ).
	 */
	private static function check_files( $field, array $uploads ) {
		$required = ! empty( $field['required'] );
		$max      = isset( $field['max_files'] ) ? (int) $field['max_files'] : 1;
		$allowed  = isset( $field['extensions'] ) ? $field['extensions'] : array_keys( self::MIME_BY_EXT );

		// Browsers send an empty slot for a file input left blank.
		$uploads = array_values(
			array_filter(
				$uploads,
				static function ( $u ) {
					return isset( $u['error'] ) && UPLOAD_ERR_NO_FILE !== (int) $u['error'] && '' !== (string) $u['name'];
				}
			)
		);

		if ( ! $uploads ) {
			return array( 'error' => $required ? 'Please attach a file.' : '', 'accepted' => array() );
		}
		if ( count( $uploads ) > $max ) {
			return array( 'error' => 'Please attach no more than ' . $max . ' file' . ( 1 === $max ? '' : 's' ) . '.', 'accepted' => array() );
		}

		$accepted = array();
		$total    = 0;
		foreach ( $uploads as $u ) {
			$label = self::clean_line( basename( str_replace( '\\', '/', (string) $u['name'] ) ) );
			if ( UPLOAD_ERR_OK !== (int) $u['error'] ) {
				return array( 'error' => '"' . $label . '" could not be uploaded. Please try again.', 'accepted' => array() );
			}
			$size = (int) $u['size'];
			if ( $size <= 0 || $size > self::MAX_FILE ) {
				return array( 'error' => '"' . $label . '" is too large. The limit is 8 MB per file.', 'accepted' => array() );
			}
			$total += $size;
			if ( $total > self::MAX_TOTAL ) {
				return array( 'error' => 'Those files are too large together. Please send fewer or smaller files.', 'accepted' => array() );
			}
			$ext = strtolower( pathinfo( $label, PATHINFO_EXTENSION ) );
			if ( ! in_array( $ext, $allowed, true ) || ! isset( self::MIME_BY_EXT[ $ext ] ) ) {
				return array( 'error' => '"' . $label . '" is not an allowed file type. Please use ' . strtoupper( implode( ', ', $allowed ) ) . '.', 'accepted' => array() );
			}
			$mime = self::sniff( $u['tmp_name'] );
			if ( ! in_array( $mime, self::MIME_BY_EXT[ $ext ], true ) ) {
				return array( 'error' => '"' . $label . '" does not look like a real ' . strtoupper( $ext ) . ' file.', 'accepted' => array() );
			}
			$accepted[] = array(
				'orig'     => $label,
				'ext'      => 'jpeg' === $ext ? 'jpg' : $ext,
				'size'     => $size,
				'mime'     => $mime,
				'tmp_name' => $u['tmp_name'],
			);
		}
		return array( 'error' => '', 'accepted' => $accepted );
	}

	/**
	 * The file's real content type from its bytes, not from what the browser
	 * claimed. Uses fileinfo when the server has it, and otherwise the leading
	 * bytes of each allowed format. A file that matches neither returns '' and
	 * is refused, so a server missing fileinfo fails closed rather than open.
	 */
	public static function sniff( $path ) {
		if ( ! is_string( $path ) || ! is_file( $path ) ) {
			return '';
		}
		$head = (string) file_get_contents( $path, false, null, 0, 1024 );
		$by_bytes = self::sniff_bytes( $head );

		if ( function_exists( 'finfo_open' ) ) {
			$f = finfo_open( FILEINFO_MIME_TYPE );
			if ( $f ) {
				$mime = (string) finfo_file( $f, $path );
				finfo_close( $f );
				// Both must agree: fileinfo guesses from content too, but the
				// byte check is the one that cannot be talked round.
				return $mime === $by_bytes ? $mime : '';
			}
		}
		return $by_bytes;
	}

	/** Content type from the first bytes alone, for the formats the forms accept. */
	public static function sniff_bytes( $head ) {
		if ( 0 === strncmp( $head, "\xFF\xD8\xFF", 3 ) ) {
			return 'image/jpeg';
		}
		if ( 0 === strncmp( $head, "\x89PNG\r\n\x1A\n", 8 ) ) {
			return 'image/png';
		}
		if ( 0 === strncmp( $head, 'GIF87a', 6 ) || 0 === strncmp( $head, 'GIF89a', 6 ) ) {
			return 'image/gif';
		}
		if ( strlen( $head ) >= 12 && 0 === strncmp( $head, 'RIFF', 4 ) && 'WEBP' === substr( $head, 8, 4 ) ) {
			return 'image/webp';
		}
		if ( false !== strpos( substr( $head, 0, 1024 ), '%PDF-' ) && 0 === strncmp( ltrim( $head ), '%PDF-', 5 ) ) {
			return 'application/pdf';
		}
		return '';
	}
}
