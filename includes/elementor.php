<?php
/**
 * Elementor: category "Eatzino – Restaurant" with four widgets. Each one
 * renders through the same code as the shortcodes / blocks.
 * Loaded only when Elementor is active (elementor/widgets/register).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Elementor\Controls_Manager;
use Elementor\Widget_Base;

/** Common parts of all Eatzino widgets. */
abstract class Eatzino_OO_Elementor_Widget extends Widget_Base {

	public function get_categories() {
		return array( 'eatzino' );
	}

	public function get_keywords() {
		return array( 'eatzino', 'order', 'restaurant', 'menu', 'food', 'bestellen', 'speisekarte' );
	}

	public function get_style_depends() {
		return array( 'eatzino-oo' );
	}

	public function get_custom_help_url() {
		return eatzino_oo_admin_url( 'overview' );
	}

	/** Optional "other restaurant" field (second location). */
	protected function add_shop_control() {
		$this->add_control(
			'shop',
			array(
				'label'       => __( 'Restaurant', 'eatzino-online-ordering' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => __( 'Connected restaurant', 'eatzino-online-ordering' ),
				'description' => __( 'Leave empty for the restaurant from Eatzino → Settings. For a second location paste its eatzino.com link.', 'eatzino-online-ordering' ),
				'separator'   => 'before',
			)
		);
	}

	protected function shop_att( $settings ) {
		return isset( $settings['shop'] ) ? trim( (string) $settings['shop'] ) : '';
	}

	/** In the editor: say what is missing instead of an empty box. */
	protected function editor_notice() {
		$plugin = eatzino_oo_settings();
		if ( $plugin['shop_id'] || ! \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
			return false;
		}
		echo '<div class="eatzino-notice" style="padding:16px;border:1px dashed #94a3b8;border-radius:10px;font:14px/1.5 sans-serif">'
			. esc_html__( 'Connect your restaurant first: WordPress → Eatzino → Settings.', 'eatzino-online-ordering' )
			. '</div>';
		return true;
	}
}

class Eatzino_OO_Widget_Order_Button extends Eatzino_OO_Elementor_Widget {

	public function get_name() {
		return 'eatzino-order-button';
	}

	public function get_title() {
		return __( 'Ordering', 'eatzino-online-ordering' );
	}

	public function get_icon() {
		return 'eicon-cart-medium';
	}

	protected function register_controls() {
		$this->start_controls_section( 'content', array( 'label' => __( 'Button', 'eatzino-online-ordering' ) ) );
		$this->add_control(
			'label',
			array(
				'label'       => __( 'Text', 'eatzino-online-ordering' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => eatzino_oo_settings()['label'],
			)
		);
		$this->add_control(
			'style',
			array(
				'label'   => __( 'Style', 'eatzino-online-ordering' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'filled',
				'options' => array(
					'filled'  => __( 'Filled', 'eatzino-online-ordering' ),
					'outline' => __( 'Outline', 'eatzino-online-ordering' ),
				),
			)
		);
		$this->add_control(
			'color',
			array(
				'label' => __( 'Colour', 'eatzino-online-ordering' ),
				'type'  => Controls_Manager::COLOR,
			)
		);
		$this->add_responsive_control(
			'align',
			array(
				'label'     => __( 'Alignment', 'eatzino-online-ordering' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'left'   => array( 'title' => __( 'Left', 'eatzino-online-ordering' ), 'icon' => 'eicon-text-align-left' ),
					'center' => array( 'title' => __( 'Center', 'eatzino-online-ordering' ), 'icon' => 'eicon-text-align-center' ),
					'right'  => array( 'title' => __( 'Right', 'eatzino-online-ordering' ), 'icon' => 'eicon-text-align-right' ),
				),
				'selectors' => array( '{{WRAPPER}} .elementor-widget-container' => 'text-align: {{VALUE}};' ),
			)
		);
		$this->add_shop_control();
		$this->end_controls_section();
	}

	protected function render() {
		if ( $this->editor_notice() ) {
			return;
		}
		$s    = $this->get_settings_for_display();
		$atts = array(
			'style' => ! empty( $s['style'] ) ? $s['style'] : 'filled',
			'shop'  => $this->shop_att( $s ),
		);
		if ( ! empty( $s['label'] ) ) {
			$atts['label'] = $s['label'];
		}
		if ( ! empty( $s['color'] ) && preg_match( '/^#[0-9a-f]{3,8}$/i', $s['color'] ) ) {
			$atts['color'] = $s['color'];
		}
		echo eatzino_oo_button_shortcode( $atts ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside
	}
}

class Eatzino_OO_Widget_Food_Menu extends Eatzino_OO_Elementor_Widget {

	public function get_name() {
		return 'eatzino-food-menu';
	}

	public function get_title() {
		return __( 'Food Menu', 'eatzino-online-ordering' );
	}

	public function get_icon() {
		return 'eicon-price-list';
	}

	protected function register_controls() {
		$this->start_controls_section( 'content', array( 'label' => __( 'Menu', 'eatzino-online-ordering' ) ) );
		$this->add_control(
			'note',
			array(
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => esc_html__( 'Dishes, photos and prices come live from your Eatzino menu. “+” on a dish opens ordering.', 'eatzino-online-ordering' ),
				'content_classes' => 'elementor-descriptor',
			)
		);
		$this->add_control(
			'photos',
			array(
				'label'        => __( 'Photos', 'eatzino-online-ordering' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);
		$this->add_control(
			'categories',
			array(
				'label'        => __( 'Category buttons on top', 'eatzino-online-ordering' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);
		$this->add_control(
			'allergens',
			array(
				'label'        => __( 'Allergens and diet tags', 'eatzino-online-ordering' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);
		$this->add_control(
			'category',
			array(
				'label'       => __( 'Only this category', 'eatzino-online-ordering' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => __( 'e.g. Pizza', 'eatzino-online-ordering' ),
			)
		);
		$this->add_shop_control();
		$this->end_controls_section();
	}

	protected function render() {
		if ( $this->editor_notice() ) {
			return;
		}
		$s = $this->get_settings_for_display();
		echo eatzino_oo_menu_list_shortcode( // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside
			array(
				'photos'     => 'yes' === $s['photos'] ? 'yes' : 'no',
				'categories' => 'yes' === $s['categories'] ? 'yes' : 'no',
				'category'   => isset( $s['category'] ) ? $s['category'] : '',
				'allergens'  => isset( $s['allergens'] ) && 'yes' !== $s['allergens'] ? 'no' : 'yes',
				'shop'       => $this->shop_att( $s ),
			)
		);
	}
}

class Eatzino_OO_Widget_Ordering_Menu extends Eatzino_OO_Elementor_Widget {

	public function get_name() {
		return 'eatzino-ordering-menu';
	}

	public function get_title() {
		return __( 'Ordering Widget', 'eatzino-online-ordering' );
	}

	public function get_icon() {
		return 'eicon-products';
	}

	protected function register_controls() {
		$this->start_controls_section( 'content', array( 'label' => __( 'Ordering widget', 'eatzino-online-ordering' ) ) );
		$this->add_control(
			'note',
			array(
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => esc_html__( 'The complete ordering screen – menu and cart – inside the page.', 'eatzino-online-ordering' ),
				'content_classes' => 'elementor-descriptor',
			)
		);
		$this->add_control(
			'height',
			array(
				'label'   => __( 'Height (px)', 'eatzino-online-ordering' ),
				'type'    => Controls_Manager::NUMBER,
				'default' => 800,
				'min'     => 400,
				'max'     => 3000,
			)
		);
		$this->add_shop_control();
		$this->end_controls_section();
	}

	protected function render() {
		if ( $this->editor_notice() ) {
			return;
		}
		$s = $this->get_settings_for_display();
		echo eatzino_oo_menu_shortcode( // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside
			array(
				'height' => ! empty( $s['height'] ) ? (int) $s['height'] : 800,
				'shop'   => $this->shop_att( $s ),
			)
		);
		// in the editor embed.js mounts the iframe as soon as the widget is added (MutationObserver)
	}
}

class Eatzino_OO_Widget_Reservation extends Eatzino_OO_Elementor_Widget {

	public function get_name() {
		return 'eatzino-reservation';
	}

	public function get_title() {
		return __( 'Table Booking', 'eatzino-online-ordering' );
	}

	public function get_icon() {
		return 'eicon-calendar';
	}

	public function get_keywords() {
		return array( 'eatzino', 'reservation', 'booking', 'table', 'reservierung', 'tisch' );
	}

	protected function register_controls() {
		$this->start_controls_section( 'content', array( 'label' => __( 'Table booking', 'eatzino-online-ordering' ) ) );
		$this->add_control(
			'note',
			array(
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => esc_html__( 'Guests pick party size, day and time and book without an account. Switch reservations on in your Eatzino dashboard first.', 'eatzino-online-ordering' ),
				'content_classes' => 'elementor-descriptor',
			)
		);
		$this->add_control(
			'mode',
			array(
				'label'   => __( 'Show', 'eatzino-online-ordering' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'form',
				'options' => array(
					'form'   => __( 'Booking form in the page', 'eatzino-online-ordering' ),
					'button' => __( 'Button that opens booking', 'eatzino-online-ordering' ),
				),
			)
		);
		$this->add_control(
			'label',
			array(
				'label'       => __( 'Button text', 'eatzino-online-ordering' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => __( 'Book a table', 'eatzino-online-ordering' ),
				'condition'   => array( 'mode' => 'button' ),
			)
		);
		$this->add_shop_control();
		$this->end_controls_section();
	}

	protected function render() {
		if ( $this->editor_notice() ) {
			return;
		}
		$s    = $this->get_settings_for_display();
		$atts = array( 'shop' => $this->shop_att( $s ) );
		if ( isset( $s['mode'] ) && 'button' === $s['mode'] ) {
			if ( ! empty( $s['label'] ) ) {
				$atts['label'] = $s['label'];
			}
			echo eatzino_oo_reservation_button_shortcode( $atts ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside
			return;
		}
		echo eatzino_oo_reservation_shortcode( $atts ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside
	}
}

class Eatzino_OO_Widget_Hours extends Eatzino_OO_Elementor_Widget {

	public function get_name() {
		return 'eatzino-hours';
	}

	public function get_title() {
		return __( 'Opening Hours', 'eatzino-online-ordering' );
	}

	public function get_icon() {
		return 'eicon-clock-o';
	}

	protected function register_controls() {
		$this->start_controls_section( 'content', array( 'label' => __( 'Opening hours', 'eatzino-online-ordering' ) ) );
		$this->add_control(
			'note',
			array(
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => esc_html__( 'Your opening hours from Eatzino, in your restaurant’s time zone. Change them in the Eatzino dashboard.', 'eatzino-online-ordering' ),
				'content_classes' => 'elementor-descriptor',
			)
		);
		$this->add_control(
			'status',
			array(
				'label'        => __( '“Open now” line', 'eatzino-online-ordering' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);
		$this->add_control(
			'text_color',
			array(
				'label'     => __( 'Text colour', 'eatzino-online-ordering' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eatzino-hours, {{WRAPPER}} .eatzino-hours th, {{WRAPPER}} .eatzino-hours td' => 'color: {{VALUE}};' ),
			)
		);
		$this->add_shop_control();
		$this->end_controls_section();
	}

	protected function render() {
		if ( $this->editor_notice() ) {
			return;
		}
		$s = $this->get_settings_for_display();
		echo eatzino_oo_hours_shortcode( // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside
			array(
				'status' => 'yes' === $s['status'] ? 'yes' : 'no',
				'shop'   => $this->shop_att( $s ),
			)
		);
	}
}
