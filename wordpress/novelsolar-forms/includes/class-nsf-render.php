<?php
/**
 * [novelsolar_form id="contact"] - draws a form.
 *
 * The markup carries nothing specific to the visitor, so a cached page is
 * correct for everyone. The browser asks for a signed token when the page
 * loads and sends the form with fetch(); see assets/nsf.js.
 *
 * @package NovelSolar_Forms
 */

defined( 'ABSPATH' ) || exit;

class NSF_Render {

	public static function init() {
		add_shortcode( 'novelsolar_form', array( __CLASS__, 'shortcode' ) );
	}

	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'id' => '' ), $atts, 'novelsolar_form' );
		$form = NSF_Forms::get( sanitize_key( $atts['id'] ) );
		if ( ! $form ) {
			return current_user_can( 'edit_pages' ) ? '<p>Unknown form: ' . esc_html( $atts['id'] ) . '</p>' : '';
		}
		$id = sanitize_key( $atts['id'] );

		wp_enqueue_style( 'nsf', NSFORMS_URL . 'assets/nsf.css', array(), filemtime( NSFORMS_PATH . 'assets/nsf.css' ) );
		wp_enqueue_script( 'nsf', NSFORMS_URL . 'assets/nsf.js', array(), filemtime( NSFORMS_PATH . 'assets/nsf.js' ), true );
		wp_localize_script( 'nsf', 'NSF', array( 'rest' => esc_url_raw( rest_url( 'novelsolar-forms/v1/' ) ) ) );

		$html = '<form class="nsf-form" data-form="' . esc_attr( $id ) . '" method="post" enctype="multipart/form-data" action="#">';
		foreach ( $form['fields'] as $field ) {
			$html .= self::field( $id, $field );
		}
		$html .= '<div class="nsf-hp" aria-hidden="true"><label>Leave this field empty<input type="text" name="nsf_website" tabindex="-1" autocomplete="off" value=""></label></div>';
		$html .= '<input type="hidden" name="nsf_t" value=""><input type="hidden" name="nsf_s" value="">';
		$html .= '<div class="nsf-actions"><button type="submit" class="nsf-submit">' . esc_html( $form['submit'] ) . '</button></div>';
		$html .= '<div class="nsf-status" role="status" aria-live="polite"></div>';
		$html .= '<noscript><p class="nsf-noscript">This form needs JavaScript. Please turn it on, or call us on 08122615555.</p></noscript>';
		$html .= '</form>';

		return $html;
	}

	private static function label( $fid, $field ) {
		$req = ! empty( $field['required'] ) ? ' <span class="nsf-req" aria-hidden="true">*</span>' : '';
		return '<label class="nsf-label" for="' . esc_attr( $fid ) . '">' . esc_html( $field['label'] ) . $req . '</label>';
	}

	private static function wrap( $key, $inner, $extra = '' ) {
		return '<div class="nsf-field' . $extra . '" data-key="' . esc_attr( $key ) . '">' . $inner
			. '<p class="nsf-error" id="nsf-err-' . esc_attr( $key ) . '" hidden></p></div>';
	}

	private static function input( $type, $name, $id, $field, $attrs = '', $autocomplete = '' ) {
		return '<input type="' . esc_attr( $type ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"'
			. ( ! empty( $field['required'] ) ? ' required' : '' )
			. ( $autocomplete ? ' autocomplete="' . esc_attr( $autocomplete ) . '"' : '' )
			. ' aria-describedby="nsf-err-' . esc_attr( $field['key'] ) . '"' . $attrs . '>';
	}

	private static function field( $form_id, array $field ) {
		$key  = $field['key'];
		$base = 'nsf-' . $form_id . '-' . $key;
		$req  = ! empty( $field['required'] );

		switch ( $field['type'] ) {
			case 'heading':
				return '<h3 class="nsf-heading">' . esc_html( $field['label'] ) . '</h3>';

			case 'note':
				return '<p class="nsf-note">' . nl2br( esc_html( $field['label'] ) ) . '</p>';

			case 'name':
				if ( ! empty( $field['single'] ) ) {
					return self::wrap( $key, self::label( $base, $field ) . self::input( 'text', 'f[' . $key . ']', $base, $field, ' maxlength="120"', 'name' ) );
				}
				$req_mark = $req ? ' <span class="nsf-req" aria-hidden="true">*</span>' : '';
				return self::wrap(
					$key,
					'<fieldset class="nsf-group"><legend class="nsf-label">' . esc_html( $field['label'] ) . $req_mark . '</legend><div class="nsf-row">'
					. '<div class="nsf-sub"><input type="text" id="' . esc_attr( $base ) . '-first" name="f[' . esc_attr( $key ) . '][first]" maxlength="80" autocomplete="given-name"' . ( $req ? ' required' : '' ) . ' aria-describedby="nsf-err-' . esc_attr( $key ) . '"><label for="' . esc_attr( $base ) . '-first">First</label></div>'
					. '<div class="nsf-sub"><input type="text" id="' . esc_attr( $base ) . '-last" name="f[' . esc_attr( $key ) . '][last]" maxlength="80" autocomplete="family-name"' . ( $req ? ' required' : '' ) . '><label for="' . esc_attr( $base ) . '-last">Last</label></div>'
					. '</div></fieldset>'
				);

			case 'email':
				return self::wrap( $key, self::label( $base, $field ) . self::input( 'email', 'f[' . $key . ']', $base, $field, ' maxlength="254" inputmode="email"', 'email' ) );

			case 'tel':
				return self::wrap( $key, self::label( $base, $field ) . self::input( 'tel', 'f[' . $key . ']', $base, $field, ' maxlength="30" inputmode="tel"', 'tel' ) );

			case 'text':
				return self::wrap( $key, self::label( $base, $field ) . self::input( 'text', 'f[' . $key . ']', $base, $field, ' maxlength="200"' ) );

			case 'textarea':
				return self::wrap(
					$key,
					self::label( $base, $field ) . '<textarea id="' . esc_attr( $base ) . '" name="f[' . esc_attr( $key ) . ']" rows="5" maxlength="5000"' . ( $req ? ' required' : '' ) . ' aria-describedby="nsf-err-' . esc_attr( $key ) . '"></textarea>'
				);

			case 'radio':
				$out = '<fieldset class="nsf-group"><legend class="nsf-label">' . esc_html( $field['label'] ) . ( $req ? ' <span class="nsf-req" aria-hidden="true">*</span>' : '' ) . '</legend>';
				foreach ( $field['choices'] as $i => $choice ) {
					$out .= '<label class="nsf-choice"><input type="radio" name="f[' . esc_attr( $key ) . ']" value="' . esc_attr( $choice ) . '"' . ( $req && 0 === $i ? ' required' : '' ) . '> <span>' . esc_html( $choice ) . '</span></label>';
				}
				return self::wrap( $key, $out . '</fieldset>' );

			case 'address':
				$a = static function ( $part, $label, $required, $ac ) use ( $key, $base ) {
					return '<div class="nsf-sub"><input type="text" id="' . esc_attr( $base . '-' . $part ) . '" name="f[' . esc_attr( $key ) . '][' . $part . ']" maxlength="120" autocomplete="' . esc_attr( $ac ) . '"' . ( $required ? ' required' : '' ) . '><label for="' . esc_attr( $base . '-' . $part ) . '">' . esc_html( $label ) . '</label></div>';
				};
				return self::wrap(
					$key,
					'<fieldset class="nsf-group"><legend class="nsf-label">' . esc_html( $field['label'] ) . ( $req ? ' <span class="nsf-req" aria-hidden="true">*</span>' : '' ) . '</legend>'
					. $a( 'line1', 'Street address', $req, 'address-line1' )
					. $a( 'line2', 'Address line 2 (optional)', false, 'address-line2' )
					. '<div class="nsf-row">' . $a( 'city', 'City', $req, 'address-level2' ) . $a( 'state', 'State', $req, 'address-level1' ) . $a( 'postal', 'Postal code (optional)', false, 'postal-code' ) . '</div></fieldset>'
				);

			case 'file':
				$max  = isset( $field['max_files'] ) ? (int) $field['max_files'] : 1;
				$exts = isset( $field['extensions'] ) ? $field['extensions'] : array();
				$acc  = '.' . implode( ',.', $exts );
				$help = ( ! empty( $field['description'] ) ? esc_html( $field['description'] ) . ' ' : '' )
					. 'Up to ' . $max . ' file' . ( 1 === $max ? '' : 's' ) . ', 8 MB each (' . esc_html( strtoupper( implode( ', ', $exts ) ) ) . ').';
				return self::wrap(
					$key,
					self::label( $base, $field ) . '<p class="nsf-help" id="' . esc_attr( $base ) . '-help">' . $help . '</p>'
					. '<input type="file" id="' . esc_attr( $base ) . '" name="files_' . esc_attr( $key ) . '[]" accept="' . esc_attr( $acc ) . '"' . ( $max > 1 ? ' multiple' : '' ) . ( $req ? ' required' : '' ) . ' data-max="' . (int) $max . '" aria-describedby="' . esc_attr( $base ) . '-help nsf-err-' . esc_attr( $key ) . '">'
				);
		}
		return '';
	}
}
