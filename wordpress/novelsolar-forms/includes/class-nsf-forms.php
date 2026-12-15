<?php
/**
 * Registry of the forms defined in forms.php.
 *
 * @package NovelSolar_Forms
 */

defined( 'ABSPATH' ) || exit;

class NSF_Forms {

	private static $forms = null;

	public static function all() {
		if ( null === self::$forms ) {
			self::$forms = (array) require NSFORMS_PATH . 'includes/forms.php';
		}
		return self::$forms;
	}

	public static function get( $id ) {
		$all = self::all();
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/** Form id for a WPForms form id, for the importer. 8780 was a deleted copy of the Itel form. */
	public static function by_legacy_id( $legacy_id ) {
		if ( 8780 === (int) $legacy_id ) {
			return 'itel';
		}
		foreach ( self::all() as $id => $form ) {
			if ( isset( $form['legacy_id'] ) && (int) $form['legacy_id'] === (int) $legacy_id ) {
				return $id;
			}
		}
		return null;
	}
}
