<?php
/**
 * Plugin Name:       Eatzino Online Ordering
 * Plugin URI:        https://eatzino.com/business/website-widget
 * Description:       Online food ordering for your restaurant website: an "Order online" button, your menu as page content, opening hours and the full ordering widget. Orders arrive in your Eatzino dashboard. 0 % commission.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.2
 * Author:            Aximatix
 * Author URI:        https://aximatix.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       eatzino-online-ordering
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EATZINO_OO_VERSION', '1.0.0' );
define( 'EATZINO_OO_OPTION', 'eatzino_oo_settings' );
define( 'EATZINO_OO_FILE', __FILE__ );

// Hosted by Eatzino. Override in wp-config.php for testing.
if ( ! defined( 'EATZINO_OO_BASE_URL' ) ) {
	define( 'EATZINO_OO_BASE_URL', 'https://eatzino.com' );
}
if ( ! defined( 'EATZINO_OO_API_URL' ) ) {
	define( 'EATZINO_OO_API_URL', 'https://api.eatzino.com' );
}

/** Default settings. */
function eatzino_oo_defaults() {
	return array(
		'shop_id'  => 0,
		'label'    => __( 'Order online', 'eatzino-online-ordering' ),
		'color'    => '#006FDE',
		'position' => 'bottom-right',
		'floating' => 1,
		'button'   => 'order', // what the floating button opens: order | reserve
		'lang'     => '', // '' = follow the site language
		'schema'   => 1,  // restaurant data for Google
	);
}

/** Saved settings merged with the defaults. */
function eatzino_oo_settings() {
	$saved = get_option( EATZINO_OO_OPTION, array() );
	return wp_parse_args( is_array( $saved ) ? $saved : array(), eatzino_oo_defaults() );
}

require_once __DIR__ . '/includes/api.php';
require_once __DIR__ . '/includes/shortcodes.php';
require_once __DIR__ . '/includes/schema.php';
if ( is_admin() ) {
	require_once __DIR__ . '/includes/admin.php';
}

/** Settings sanitizer. */
function eatzino_oo_sanitize( $input ) {
	$defaults = eatzino_oo_defaults();
	$input    = is_array( $input ) ? $input : array();
	$output   = array();

	$raw               = isset( $input['shop_id'] ) ? $input['shop_id'] : '';
	$output['shop_id'] = eatzino_oo_resolve_shop_id( $raw );
	if ( ! $output['shop_id'] && '' !== trim( (string) $raw ) ) {
		add_settings_error(
			EATZINO_OO_OPTION,
			'eatzino_oo_shop',
			__( 'This restaurant was not found. Paste the link of your restaurant page on eatzino.com or enter its number.', 'eatzino-online-ordering' )
		);
	}

	$label           = isset( $input['label'] ) ? sanitize_text_field( $input['label'] ) : '';
	$output['label'] = '' !== $label ? $label : $defaults['label'];

	$color           = isset( $input['color'] ) ? sanitize_hex_color( $input['color'] ) : '';
	$output['color'] = $color ? $color : $defaults['color'];

	$output['position'] = ( isset( $input['position'] ) && 'bottom-left' === $input['position'] ) ? 'bottom-left' : 'bottom-right';
	$output['floating'] = empty( $input['floating'] ) ? 0 : 1;
	$output['button']   = ( isset( $input['button'] ) && 'reserve' === $input['button'] ) ? 'reserve' : 'order';
	$output['schema']   = empty( $input['schema'] ) ? 0 : 1;
	$output['lang']     = ( isset( $input['lang'] ) && in_array( $input['lang'], array( 'en', 'de' ), true ) ) ? $input['lang'] : '';

	eatzino_oo_flush_cache();
	return $output;
}

/** Front end: the hosted widget script with this site's configuration. */
function eatzino_oo_enqueue() {
	$settings = eatzino_oo_settings();
	if ( ! $settings['shop_id'] ) {
		return;
	}

	wp_enqueue_script(
		'eatzino-widget',
		untrailingslashit( EATZINO_OO_BASE_URL ) . '/embed.js',
		array(),
		EATZINO_OO_VERSION,
		true
	);

	$config = array(
		'base'     => untrailingslashit( EATZINO_OO_BASE_URL ),
		'shop'     => (string) $settings['shop_id'],
		'label'    => $settings['label'],
		'color'    => $settings['color'],
		'position' => $settings['position'],
		'floating' => $settings['floating'] ? 'true' : 'false',
		'button'   => $settings['button'],
		'lang'     => eatzino_oo_current_lang(),
		'source'   => 'wordpress',
	);

	wp_add_inline_script(
		'eatzino-widget',
		'window.EatzinoWidgetConfig = ' . wp_json_encode( $config ) . ';',
		'before'
	);
}
add_action( 'wp_enqueue_scripts', 'eatzino_oo_enqueue' );

/**
 * Blocks (rendered on the server through the shortcodes).
 */
function eatzino_oo_register_blocks() {
	if ( ! function_exists( 'register_block_type' ) ) {
		return;
	}

	wp_register_script(
		'eatzino-oo-blocks',
		plugins_url( 'assets/blocks.js', __FILE__ ),
		array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-i18n', 'wp-server-side-render' ),
		EATZINO_OO_VERSION,
		true
	);
	wp_set_script_translations( 'eatzino-oo-blocks', 'eatzino-online-ordering' );
	$settings = eatzino_oo_settings();
	wp_add_inline_script(
		'eatzino-oo-blocks',
		'window.EatzinoBlocksConfig = ' . wp_json_encode(
			array(
				'label'     => $settings['label'],
				'color'     => $settings['color'],
				'connected' => (bool) $settings['shop_id'],
			)
		) . ';',
		'before'
	);
	wp_register_style( 'eatzino-oo', plugins_url( 'assets/eatzino.css', __FILE__ ), array(), EATZINO_OO_VERSION );

	$blocks = array(
		'eatzino/order-button' => array(
			'attributes' => array(
				'label' => array( 'type' => 'string', 'default' => '' ),
				'style' => array( 'type' => 'string', 'default' => 'filled' ),
			),
			'render'     => function ( $a ) {
				$atts = array( 'style' => isset( $a['style'] ) ? $a['style'] : 'filled' );
				if ( ! empty( $a['label'] ) ) {
					$atts['label'] = $a['label'];
				}
				return '<p class="wp-block-eatzino-order-button">' . eatzino_oo_button_shortcode( $atts ) . '</p>';
			},
		),
		'eatzino/menu'         => array(
			'attributes' => array( 'height' => array( 'type' => 'number', 'default' => 800 ) ),
			'render'     => function ( $a ) {
				return eatzino_oo_menu_shortcode( array( 'height' => isset( $a['height'] ) ? $a['height'] : 800 ) );
			},
		),
		'eatzino/menu-list'    => array(
			'attributes' => array(
				'photos'   => array( 'type' => 'boolean', 'default' => true ),
				'category' => array( 'type' => 'string', 'default' => '' ),
			),
			'render'     => function ( $a ) {
				return eatzino_oo_menu_list_shortcode(
					array(
						'photos'   => empty( $a['photos'] ) ? 'no' : 'yes',
						'category' => isset( $a['category'] ) ? $a['category'] : '',
					)
				);
			},
		),
		'eatzino/reservation'  => array(
			'attributes' => array(
				'mode'  => array( 'type' => 'string', 'default' => 'form' ),
				'label' => array( 'type' => 'string', 'default' => '' ),
			),
			'render'     => function ( $a ) {
				if ( isset( $a['mode'] ) && 'button' === $a['mode'] ) {
					$atts = empty( $a['label'] ) ? array() : array( 'label' => $a['label'] );
					return '<p class="wp-block-eatzino-reservation-button">' . eatzino_oo_reservation_button_shortcode( $atts ) . '</p>';
				}
				return eatzino_oo_reservation_shortcode( array() );
			},
		),
		'eatzino/hours'        => array(
			'attributes' => array( 'status' => array( 'type' => 'boolean', 'default' => true ) ),
			'render'     => function ( $a ) {
				return eatzino_oo_hours_shortcode( array( 'status' => empty( $a['status'] ) ? 'no' : 'yes' ) );
			},
		),
	);

	foreach ( $blocks as $name => $block ) {
		register_block_type(
			$name,
			array(
				'api_version'     => 2,
				'editor_script'   => 'eatzino-oo-blocks',
				'editor_style'    => 'eatzino-oo',
				'attributes'      => $block['attributes'],
				'render_callback' => $block['render'],
			)
		);
	}
}
add_action( 'init', 'eatzino_oo_register_blocks' );

/**
 * Elementor: own category "Eatzino – Restaurant" + widgets.
 */
function eatzino_oo_elementor_category( $elements_manager ) {
	$elements_manager->add_category(
		'eatzino',
		array(
			'title' => __( 'Eatzino – Restaurant', 'eatzino-online-ordering' ),
			'icon'  => 'eicon-cart-medium',
		)
	);
}
add_action( 'elementor/elements/categories_registered', 'eatzino_oo_elementor_category' );

function eatzino_oo_elementor_widgets( $widgets_manager ) {
	require_once __DIR__ . '/includes/elementor.php';
	foreach ( array( 'Order_Button', 'Food_Menu', 'Ordering_Menu', 'Reservation', 'Hours' ) as $name ) {
		$class = 'Eatzino_OO_Widget_' . $name;
		$widgets_manager->register( new $class() );
	}
}
add_action( 'elementor/widgets/register', 'eatzino_oo_elementor_widgets' );

/** Elementor's editor preview needs the widget script even before a restaurant page is saved. */
function eatzino_oo_elementor_preview() {
	eatzino_oo_enqueue();
}
add_action( 'elementor/preview/enqueue_scripts', 'eatzino_oo_elementor_preview' );
