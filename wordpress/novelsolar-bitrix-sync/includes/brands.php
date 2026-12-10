<?php
/**
 * Brands the sync recognises in a product name.
 *
 * Key is the tag name as a customer sees it; the array is the spellings that
 * appear in real product names. Misspellings are listed deliberately, not
 * tidied: the catalogue genuinely holds "Hthium 1kWh Solar Generator" and
 * "livlotek", and a product the brand page misses is worse than a tag whose
 * alias looks wrong here.
 *
 * Matching is case-insensitive and on word boundaries, so "itel" does not
 * match inside another word. A space in an alias matches any run of spaces or
 * hyphens, so "power china" also catches "Power-China".
 *
 * Only brands listed here are ever written or removed as tags. Any other tag
 * on a product is left alone — the sync owns the brand, not the tag list.
 *
 * @package NovelSolar_Bitrix_Sync
 */

defined( 'ABSPATH' ) || exit;

return array(
	// Partner brands. These drive the /powerchina, /itel, /livoltek, /haisic,
	// /hithium and /yinergy pages, which is why this file exists.
	'PowerChina' => array( 'powerchina', 'power china' ),
	'Hithium'    => array( 'hithium', 'hthium', 'hi thium' ),
	'Itel'       => array( 'itel' ),
	'Livoltek'   => array( 'livoltek', 'livlotek', 'livoltech' ),
	'Yinergy'    => array( 'yinergy' ),
	'Haisic'     => array( 'haisic' ),
);
