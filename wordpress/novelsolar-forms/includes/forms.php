<?php
/**
 * The forms. Edit this file to change a form; there is no builder screen.
 *
 * Field types: name (first + last), text, textarea, email, tel, radio,
 * address, file, heading (a divider with a title), note (a paragraph of
 * help text). Every field has a stable 'key', which is what is stored.
 *
 * 'notify' are the people emailed on every submission. 'legacy_id' is the
 * WPForms form id these replaced, used only by the importer.
 *
 * @package NovelSolar_Forms
 */

defined( 'ABSPATH' ) || exit;

$nsf_address = static function ( $key, $label, $required ) {
	return array(
		'key'      => $key,
		'type'     => 'address',
		'label'    => $label,
		'required' => $required,
	);
};

$nsf_files = array( 'jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf' );

return array(

	'contact'  => array(
		'title'     => 'Contact Form',
		'legacy_id' => 7250,
		'submit'    => 'Submit',
		'notify'    => array( 'Lekan@novelsolar.com', 'contacts@novelsolar.com' ),
		'from'      => 'Novelsolar <contacts@novelsolar.com>',
		'subject'   => 'New Entry: Contact Form',
		'success'   => 'Thank you for contacting us! We will be in touch with you shortly.',
		'fields'    => array(
			array( 'key' => 'name', 'type' => 'name', 'label' => 'Name', 'required' => true ),
			array( 'key' => 'telephone', 'type' => 'tel', 'label' => 'Telephone', 'required' => true ),
			array( 'key' => 'email', 'type' => 'email', 'label' => 'Email', 'required' => true ),
			array( 'key' => 'message', 'type' => 'textarea', 'label' => 'Comment or Message', 'required' => false, 'max_links' => 2 ),
		),
	),

	'quote'    => array(
		'title'     => 'Request for Quotation (RFQ) Form',
		'legacy_id' => 7239,
		'submit'    => 'Submit',
		'notify'    => array( 'Lekan@novelsolar.com', 'contacts@novelsolar.com', 'omotara@novelsolar.com' ),
		'from'      => 'Novelsolar <contacts@novelsolar.com>',
		'subject'   => 'New Entry: Request a Quote Form',
		'success'   => 'Thank you! Our team will review your request and get back to you promptly with a competitive quotation.',
		'fields'    => array(
			array( 'key' => 'name', 'type' => 'name', 'label' => 'Name', 'required' => true ),
			array( 'key' => 'telephone', 'type' => 'tel', 'label' => 'Telephone / WhatsApp No', 'required' => false ),
			array( 'key' => 'email', 'type' => 'email', 'label' => 'Email', 'required' => false ),
			$nsf_address( 'address', 'Your Home Address', true ),
			array(
				'key'      => 'quotation_type',
				'type'     => 'radio',
				'label'    => 'Type of Quotation you needed',
				'required' => true,
				'choices'  => array( 'Inverter and Battery installation', 'Complete Solar Installation' ),
			),
			array(
				'key'        => 'building_images',
				'type'       => 'file',
				'label'      => 'If it is a complete solar installation, upload the structural image of the building',
				'required'   => false,
				'max_files'  => 9,
				'extensions' => $nsf_files,
			),
			array( 'key' => 'load_list', 'type' => 'textarea', 'label' => 'List the Required Load/Devices to be powered:', 'required' => true, 'max_links' => 2 ),
		),
	),

	'partner'  => array(
		'title'     => 'Partners Registration Form',
		'legacy_id' => 7211,
		'submit'    => 'Submit',
		'notify'    => array( 'partners@novelsolar.com', 'Lekan@novelsolar.com' ),
		'from'      => 'Novelsolar <partners@novelsolar.com>',
		'subject'   => 'New Entry: Partners Registration Form',
		'success'   => 'Thank you! Our team will review your application and get in touch with you regarding the next steps in the registration process.',
		'fields'    => array(
			array( 'key' => 'name', 'type' => 'name', 'label' => 'Name', 'required' => true ),
			array( 'key' => 'telephone', 'type' => 'tel', 'label' => 'Telephone Number', 'required' => true ),
			array( 'key' => 'email', 'type' => 'email', 'label' => 'Email', 'required' => true ),
			array( 'key' => 'place_of_birth', 'type' => 'text', 'label' => 'Place of Birth', 'required' => true ),
			array( 'key' => 'state_of_origin', 'type' => 'text', 'label' => 'State of Origin', 'required' => true ),
			$nsf_address( 'address', 'Address', true ),
			array(
				'key'      => 'partnership_type',
				'type'     => 'radio',
				'label'    => 'Type of Partnership you want to have with us',
				'required' => true,
				'choices'  => array( 'Dealer', 'Engineer', 'Agency' ),
			),
			array( 'key' => 'h_business', 'type' => 'heading', 'label' => 'Business / company Information' ),
			array( 'key' => 'company_name', 'type' => 'text', 'label' => "Company's Name", 'required' => true ),
			$nsf_address( 'company_address', "Company's Address", false ),
			array( 'key' => 'registration', 'type' => 'text', 'label' => 'Registration Date & Number', 'required' => true ),
			array( 'key' => 'popular_products', 'type' => 'text', 'label' => 'Popular Products', 'required' => true ),
			array( 'key' => 'branches', 'type' => 'text', 'label' => 'Are there any branches you have? State them', 'required' => false ),
			array(
				'key'         => 'receipts',
				'type'        => 'file',
				'label'       => 'Upload receipts that show your purchases with us',
				'description' => 'To become a registered partner, you must complete three consecutive purchases from our company. Upload the receipts here.',
				'required'    => true,
				'max_files'   => 4,
				'extensions'  => $nsf_files,
			),
			array( 'key' => 'products_of_interest', 'type' => 'textarea', 'label' => 'List the products of interest', 'required' => true, 'max_links' => 2 ),
		),
	),

	'vip'      => array(
		'title'     => 'Join the VIP List',
		'legacy_id' => 8387,
		'submit'    => 'Join VIP List',
		'notify'    => array( 'jude@novelsolar.com' ),
		'from'      => 'Novelsolar <jude@novelsolar.com>',
		'subject'   => 'New Entry: Join the VIP List',
		'success'   => 'Thank you! You are on the list, and we will be in touch with you shortly.',
		'fields'    => array(
			array(
				'key'   => 'intro',
				'type'  => 'note',
				'label' => "Be the first to know about our limited-time deals. DIY to save more and make your money work harder.\nWeekly business strategies.\nGet early access to our latest and most innovative solar products.",
			),
			array( 'key' => 'name', 'type' => 'name', 'label' => 'Name', 'required' => true, 'single' => true ),
			array( 'key' => 'telephone', 'type' => 'tel', 'label' => 'Phone', 'required' => true ),
			array( 'key' => 'email', 'type' => 'email', 'label' => 'Email', 'required' => true ),
		),
	),

	'itel'     => array(
		'title'     => 'Itel Energy',
		'legacy_id' => 8811,
		'submit'    => 'Submit',
		'notify'    => array( 'Lekan@novelsolar.com' ),
		'from'      => 'Novelsolar <Lekan@novelsolar.com>',
		'subject'   => 'New Entry: Itel Energy Form',
		'success'   => 'Thank you! Our team will review your application and get in touch with you regarding the next steps in the registration process.',
		'fields'    => array(
			array( 'key' => 'h_personal', 'type' => 'heading', 'label' => 'Director / Owner Personal Information' ),
			array( 'key' => 'name', 'type' => 'name', 'label' => 'Name', 'required' => true ),
			array( 'key' => 'telephone', 'type' => 'tel', 'label' => 'Telephone Number', 'required' => true ),
			array( 'key' => 'email', 'type' => 'email', 'label' => 'Email', 'required' => true ),
			array( 'key' => 'state_of_origin', 'type' => 'text', 'label' => 'State of Origin', 'required' => true ),
			$nsf_address( 'address', 'Residential Address', true ),
			array( 'key' => 'h_business', 'type' => 'heading', 'label' => 'Business / company Information' ),
			array( 'key' => 'company_name', 'type' => 'text', 'label' => "Company's Name", 'required' => true ),
			$nsf_address( 'company_address', "Company's Address", false ),
			array( 'key' => 'business_phone', 'type' => 'tel', 'label' => 'Business Phone No', 'required' => true ),
			array( 'key' => 'outlets', 'type' => 'text', 'label' => 'Number of office outlets', 'required' => true ),
			array( 'key' => 'employees', 'type' => 'text', 'label' => 'Number of employees', 'required' => true ),
			array( 'key' => 'website', 'type' => 'text', 'label' => 'Website', 'required' => false ),
			array( 'key' => 'social', 'type' => 'text', 'label' => 'Social Media Handle', 'required' => false ),
			array( 'key' => 'products_of_interest', 'type' => 'textarea', 'label' => 'List the products your company is interested in', 'required' => true, 'max_links' => 2 ),
		),
	),
);
