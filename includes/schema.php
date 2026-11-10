<?php
/**
 * schema.org "Restaurant" data for Google on pages that show the Eatzino menu
 * or opening hours: name, address, phone, opening hours, menu + order link.
 * Can be switched off in the settings (e.g. when an SEO plugin already adds it).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function eatzino_oo_schema() {
	$settings = eatzino_oo_settings();
	if ( empty( $settings['schema'] ) || empty( $GLOBALS['eatzino_oo_page_shop'] ) ) {
		return;
	}
	$shop = $GLOBALS['eatzino_oo_page_shop'];
	$tr   = isset( $shop['translation'] ) ? (array) $shop['translation'] : array();
	$url  = eatzino_oo_shop_url( $shop );

	$days  = array(
		'monday'    => 'Monday',
		'tuesday'   => 'Tuesday',
		'wednesday' => 'Wednesday',
		'thursday'  => 'Thursday',
		'friday'    => 'Friday',
		'saturday'  => 'Saturday',
		'sunday'    => 'Sunday',
	);
	$hours = array();
	foreach ( isset( $shop['shop_working_days'] ) ? (array) $shop['shop_working_days'] : array() as $day ) {
		if ( empty( $day['disabled'] ) && isset( $days[ $day['day'] ] ) ) {
			$hours[] = array(
				'@type'     => 'OpeningHoursSpecification',
				'dayOfWeek' => $days[ $day['day'] ],
				'opens'     => str_replace( '-', ':', $day['from'] ),
				'closes'    => '00:00' === str_replace( '-', ':', $day['to'] ) ? '23:59' : str_replace( '-', ':', $day['to'] ),
			);
		}
	}

	$data = array_filter(
		array(
			'@context'                  => 'https://schema.org',
			'@type'                     => 'Restaurant',
			'name'                      => isset( $tr['title'] ) ? $tr['title'] : get_bloginfo( 'name' ),
			'url'                       => home_url( '/' ),
			'image'                     => ! empty( $shop['background_img'] ) ? $shop['background_img'] : ( ! empty( $shop['logo_img'] ) ? $shop['logo_img'] : null ),
			'logo'                      => ! empty( $shop['logo_img'] ) ? $shop['logo_img'] : null,
			'telephone'                 => ! empty( $shop['phone'] ) ? $shop['phone'] : null,
			'address'                   => ! empty( $tr['address'] ) ? $tr['address'] : null,
			'hasMenu'                   => $url,
			'openingHoursSpecification' => $hours ? $hours : null,
			'potentialAction'           => array(
				'@type'  => 'OrderAction',
				'target' => $url,
			),
		)
	);

	// HTML characters hex-escaped, so a restaurant text can never close the script tag
	$json = wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
	wp_print_inline_script_tag( $json, array( 'type' => 'application/ld+json' ) );
}
add_action( 'wp_footer', 'eatzino_oo_schema', 99 );
