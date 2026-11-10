<?php
/**
 * Shortcodes (also used by the blocks):
 *   [eatzino_order_button]  button that opens ordering in an overlay
 *   [eatzino_menu]          the ordering widget inside the page (iframe)
 *   [eatzino_menu_list]     the menu as real page content (SEO) – "Add" opens ordering
 *   [eatzino_hours]         opening hours + "open now" in the restaurant's time zone
 *   [eatzino_order_link]    a plain text link to ordering
 *   [eatzino_reservation]   the table booking form inside the page (grows with its content)
 *   [eatzino_reservation_button]  button that opens table booking in an overlay
 * All accept shop="12" (or a pasted link) and lang="en|de".
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Shop ID for a shortcode: its own shop="" or the one from the settings. */
function eatzino_oo_shortcode_shop( $value ) {
	$settings = eatzino_oo_settings();
	if ( '' !== (string) $value && (string) $value !== (string) $settings['shop_id'] ) {
		return eatzino_oo_resolve_shop_id( $value );
	}
	return absint( $settings['shop_id'] );
}

/** Message shown to editors when no restaurant is connected yet. */
function eatzino_oo_missing_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return '';
	}
	return '<p class="eatzino-notice"><a href="' . esc_url( eatzino_oo_admin_url( 'settings' ) ) . '">'
		. esc_html__( 'Eatzino: please connect your restaurant in the plugin settings.', 'eatzino-online-ordering' )
		. '</a></p>';
}

/** Styles for the server-rendered parts – only on pages that use them. */
function eatzino_oo_use_styles() {
	wp_enqueue_style( 'eatzino-oo', plugins_url( 'assets/eatzino.css', EATZINO_OO_FILE ), array(), EATZINO_OO_VERSION );
}

/**
 * Text in the language the guest sees: WordPress translates by the site locale,
 * but the widget language can be set to German on an English WordPress.
 *
 * @param string $text translated text (site locale).
 * @param string $de   German text.
 * @param string $lang widget language.
 */
function eatzino_oo_text( $text, $de, $lang ) {
	return ( 'de' === $lang && 'de' !== eatzino_oo_site_lang() ) ? $de : $text;
}

/** Button text: the standard text follows the widget language, an own text stays as typed. */
function eatzino_oo_order_label( $label, $lang ) {
	$label = (string) $label;
	if ( '' === trim( $label ) || in_array( $label, array( 'Order online', __( 'Order online', 'eatzino-online-ordering' ) ), true ) ) {
		return 'de' === $lang ? 'Online bestellen' : __( 'Order online', 'eatzino-online-ordering' );
	}
	return $label;
}

/** Remember the restaurant shown on this page (for the structured data in the footer). */
function eatzino_oo_mark_shop( $shop ) {
	if ( is_array( $shop ) && ! empty( $shop['id'] ) ) {
		$GLOBALS['eatzino_oo_page_shop'] = $shop;
	}
}

/* ---------------------------------------------------------------- button */

function eatzino_oo_button_shortcode( $atts ) {
	$settings = eatzino_oo_settings();
	$atts     = shortcode_atts(
		array(
			'label' => $settings['label'],
			'color' => $settings['color'],
			'shop'  => '',
			'lang'  => '',
			'style' => 'filled', // filled | outline
		),
		$atts,
		'eatzino_order_button'
	);

	$shop = eatzino_oo_shortcode_shop( $atts['shop'] );
	if ( ! $shop ) {
		return eatzino_oo_missing_notice();
	}

	$color = sanitize_hex_color( $atts['color'] );
	$color = $color ? $color : $settings['color'];
	$lang  = eatzino_oo_current_lang( $atts['lang'] );
	$style = 'outline' === $atts['style']
		? 'background:transparent;color:' . $color . ';box-shadow:inset 0 0 0 2px ' . $color . ';'
		: 'background:' . $color . ';color:#fff;';

	// A real link: still works without JavaScript; embed.js turns the click
	// into the ordering overlay.
	return sprintf(
		'<a href="%1$s" class="eatzino-order-button" data-eatzino-order data-eatzino-shop="%2$d" data-eatzino-lang="%3$s" style="display:inline-block;%4$sborder-radius:999px;padding:14px 26px;font-weight:600;line-height:1;text-decoration:none;">%5$s</a>',
		esc_url( eatzino_oo_shop_url( $shop, $lang ) ),
		$shop,
		esc_attr( $lang ),
		esc_attr( $style ),
		esc_html( eatzino_oo_order_label( $atts['label'], $lang ) )
	);
}
/**
 * Shortcode output gets its own row: a bare inline link is not placed in the
 * content column by block themes (constrained layout). The blocks and the
 * Elementor widget call the button functions directly and wrap them themselves.
 */
function eatzino_oo_button_row( $html ) {
	return '<span class="eatzino-oo-button-row" style="display:block;">' . $html . '</span>';
}

add_shortcode(
	'eatzino_order_button',
	function ( $atts ) {
		return eatzino_oo_button_row( eatzino_oo_button_shortcode( $atts ) );
	}
);

/* ------------------------------------------------------------ text link */

function eatzino_oo_link_shortcode( $atts, $content = '' ) {
	$settings = eatzino_oo_settings();
	$atts     = shortcode_atts( array( 'shop' => '', 'lang' => '' ), $atts, 'eatzino_order_link' );
	$shop     = eatzino_oo_shortcode_shop( $atts['shop'] );
	if ( ! $shop ) {
		return eatzino_oo_missing_notice();
	}
	$lang = eatzino_oo_current_lang( $atts['lang'] );
	$text = '' !== trim( (string) $content ) ? $content : esc_html( eatzino_oo_order_label( $settings['label'], $lang ) );
	return sprintf(
		'<a href="%1$s" data-eatzino-order data-eatzino-shop="%2$d" data-eatzino-lang="%3$s">%4$s</a>',
		esc_url( eatzino_oo_shop_url( $shop, $lang ) ),
		$shop,
		esc_attr( $lang ),
		wp_kses_post( $text )
	);
}
add_shortcode( 'eatzino_order_link', 'eatzino_oo_link_shortcode' );

/* ------------------------------------------------- ordering widget inline */

function eatzino_oo_menu_shortcode( $atts ) {
	$settings = eatzino_oo_settings();
	$atts     = shortcode_atts(
		array(
			'height' => 800,
			'shop'   => '',
			'lang'   => '',
		),
		$atts,
		'eatzino_menu'
	);

	$shop = eatzino_oo_shortcode_shop( $atts['shop'] );
	if ( ! $shop ) {
		return eatzino_oo_missing_notice();
	}

	$height = min( max( absint( $atts['height'] ), 300 ), 3000 );
	$lang   = eatzino_oo_current_lang( $atts['lang'] );

	return sprintf(
		'<div class="eatzino-menu" data-eatzino-menu data-eatzino-shop="%1$d" data-height="%2$d" data-eatzino-lang="%3$s"><a href="%4$s">%5$s</a></div>',
		$shop,
		$height,
		esc_attr( $lang ),
		esc_url( eatzino_oo_shop_url( $shop, $lang ) ),
		esc_html( eatzino_oo_order_label( $settings['label'], $lang ) )
	);
}
add_shortcode( 'eatzino_menu', 'eatzino_oo_menu_shortcode' );

/* ------------------------------------------------------- table booking */

/** eatzino.com booking page (redirects to the readable /<lang>/<city>/restaurant/<slug>/reserve). */
function eatzino_oo_reserve_url( $shop, $lang = '' ) {
	$lang = eatzino_oo_current_lang( $lang );
	return untrailingslashit( EATZINO_OO_BASE_URL ) . '/reserve/' . absint( $shop ) . ( 'de' === $lang ? '?lang=de' : '' );
}

function eatzino_oo_reservation_label( $lang ) {
	return 'de' === eatzino_oo_current_lang( $lang ) ? 'Tisch reservieren' : __( 'Book a table', 'eatzino-online-ordering' );
}

function eatzino_oo_reservation_shortcode( $atts ) {
	$atts = shortcode_atts( array( 'shop' => '', 'lang' => '' ), $atts, 'eatzino_reservation' );
	$shop = eatzino_oo_shortcode_shop( $atts['shop'] );
	if ( ! $shop ) {
		return eatzino_oo_missing_notice();
	}
	$lang = eatzino_oo_current_lang( $atts['lang'] );
	// embed.js replaces the link with the booking form (iframe that grows with its content)
	return sprintf(
		'<div class="eatzino-reservation" data-eatzino-reservation data-eatzino-shop="%1$d" data-eatzino-lang="%2$s"><a href="%3$s">%4$s</a></div>',
		$shop,
		esc_attr( $lang ),
		esc_url( eatzino_oo_reserve_url( $shop, $lang ) ),
		esc_html( eatzino_oo_reservation_label( $lang ) )
	);
}
add_shortcode( 'eatzino_reservation', 'eatzino_oo_reservation_shortcode' );

function eatzino_oo_reservation_button_shortcode( $atts ) {
	$settings = eatzino_oo_settings();
	$atts     = shortcode_atts(
		array(
			'label' => '',
			'color' => $settings['color'],
			'shop'  => '',
			'lang'  => '',
			'style' => 'filled', // filled | outline
		),
		$atts,
		'eatzino_reservation_button'
	);
	$shop = eatzino_oo_shortcode_shop( $atts['shop'] );
	if ( ! $shop ) {
		return eatzino_oo_missing_notice();
	}
	$lang  = eatzino_oo_current_lang( $atts['lang'] );
	$color = sanitize_hex_color( $atts['color'] );
	$color = $color ? $color : $settings['color'];
	$label = '' !== trim( (string) $atts['label'] ) ? $atts['label'] : eatzino_oo_reservation_label( $lang );
	$style = 'outline' === $atts['style']
		? 'background:transparent;color:' . $color . ';box-shadow:inset 0 0 0 2px ' . $color . ';'
		: 'background:' . $color . ';color:#fff;';
	return sprintf(
		'<a href="%1$s" class="eatzino-reserve-button" data-eatzino-reserve data-eatzino-shop="%2$d" data-eatzino-lang="%3$s" style="display:inline-block;%4$sborder-radius:999px;padding:14px 26px;font-weight:600;line-height:1;text-decoration:none;">%5$s</a>',
		esc_url( eatzino_oo_reserve_url( $shop, $lang ) ),
		$shop,
		esc_attr( $lang ),
		esc_attr( $style ),
		esc_html( $label )
	);
}
add_shortcode(
	'eatzino_reservation_button',
	function ( $atts ) {
		return eatzino_oo_button_row( eatzino_oo_reservation_button_shortcode( $atts ) );
	}
);

/* ------------------------------------------- menu as page content (SEO) */

/** A dish's price, or 0 when it has none (such dishes are left out of the menu list). */
function eatzino_oo_dish_price( $dish ) {
	foreach ( array( 'total_price', 'price' ) as $key ) {
		if ( isset( $dish['stock'][ $key ] ) && is_numeric( $dish['stock'][ $key ] ) ) {
			return max( 0, (float) $dish['stock'][ $key ] );
		}
	}
	return 0;
}

function eatzino_oo_menu_list_shortcode( $atts ) {
	$settings = eatzino_oo_settings();
	$atts     = shortcode_atts(
		array(
			'shop'       => '',
			'lang'       => '',
			'photos'     => 'yes',
			'category'   => '', // only this category (name)
			'categories' => 'yes', // the category pills on top
		),
		$atts,
		'eatzino_menu_list'
	);

	$shop_id = eatzino_oo_shortcode_shop( $atts['shop'] );
	if ( ! $shop_id ) {
		return eatzino_oo_missing_notice();
	}
	$lang = eatzino_oo_current_lang( $atts['lang'] );
	$shop = eatzino_oo_shop( $shop_id, $lang );
	$menu = eatzino_oo_menu( $shop_id, $lang );
	eatzino_oo_use_styles();
	eatzino_oo_mark_shop( $shop );

	$order_url = eatzino_oo_shop_url( $shop ? $shop : $shop_id, $lang );
	$color     = $settings['color'];
	$currency  = is_array( $shop ) && isset( $shop['currency'] ) ? $shop['currency'] : null;

	if ( ! $menu ) {
		// API unreachable or no dishes yet – the order button still works
		return '<div class="eatzino-ml" style="--ez-color:' . esc_attr( $color ) . '">'
			. eatzino_oo_button_shortcode( array( 'shop' => $shop_id, 'lang' => $lang ) )
			. '</div>';
	}

	$only    = trim( (string) $atts['category'] );
	$photos  = 'no' !== $atts['photos'];
	$visible = array();
	foreach ( $menu as $category ) {
		$title = isset( $category['translation']['title'] ) ? $category['translation']['title'] : '';
		if ( '' !== $only && 0 !== strcasecmp( $only, $title ) ) {
			continue;
		}
		$dishes = isset( $category['products'] ) && is_array( $category['products'] ) ? $category['products'] : array();
		if ( ! empty( $category['children'] ) ) {
			foreach ( (array) $category['children'] as $child ) {
				$dishes = array_merge( $dishes, isset( $child['products'] ) ? (array) $child['products'] : array() );
			}
		}
		// dishes without a price can't be ordered – the ordering window hides them too
		$dishes = array_values( array_filter( $dishes, 'eatzino_oo_dish_price' ) );
		if ( $dishes ) {
			$visible[] = array(
				'id'     => 'eatzino-cat-' . ( isset( $category['id'] ) ? absint( $category['id'] ) : count( $visible ) ),
				'title'  => $title,
				'dishes' => $dishes,
			);
		}
	}

	ob_start();
	?>
	<section class="eatzino-ml" style="--ez-color:<?php echo esc_attr( $color ); ?>" data-eatzino-shop="<?php echo esc_attr( $shop_id ); ?>">
		<?php if ( 'no' !== $atts['categories'] && count( $visible ) > 1 ) : ?>
			<nav class="eatzino-ml-cats" aria-label="<?php esc_attr_e( 'Menu categories', 'eatzino-online-ordering' ); ?>">
				<?php foreach ( $visible as $category ) : ?>
					<a href="#<?php echo esc_attr( $category['id'] ); ?>"><?php echo esc_html( $category['title'] ); ?></a>
				<?php endforeach; ?>
			</nav>
		<?php endif; ?>

		<?php foreach ( $visible as $category ) : ?>
			<div class="eatzino-ml-cat" id="<?php echo esc_attr( $category['id'] ); ?>">
				<h3 class="eatzino-ml-cat-title"><?php echo esc_html( $category['title'] ); ?></h3>
				<ul class="eatzino-ml-list">
					<?php
					foreach ( $category['dishes'] as $dish ) :
						$name  = isset( $dish['translation']['title'] ) ? $dish['translation']['title'] : '';
						$desc  = isset( $dish['translation']['description'] ) ? $dish['translation']['description'] : '';
						$price = eatzino_oo_dish_price( $dish );
						$uuid  = isset( $dish['uuid'] ) ? $dish['uuid'] : '';
						?>
						<li class="eatzino-ml-dish">
							<div class="eatzino-ml-text">
								<h4><?php echo esc_html( $name ); ?></h4>
								<?php if ( $desc ) : ?>
									<p><?php echo esc_html( $desc ); ?></p>
								<?php endif; ?>
								<span class="eatzino-ml-price"><?php echo esc_html( eatzino_oo_price( $price, $lang, $currency ) ); ?></span>
							</div>
							<?php if ( $photos && ! empty( $dish['img'] ) ) : ?>
								<img class="eatzino-ml-photo" src="<?php echo esc_url( $dish['img'] ); ?>" alt="<?php echo esc_attr( $name ); ?>" loading="lazy" width="96" height="96" />
							<?php endif; ?>
							<a class="eatzino-ml-add" href="<?php echo esc_url( add_query_arg( 'product', $uuid, $order_url ) ); ?>"
								data-eatzino-order data-eatzino-shop="<?php echo esc_attr( $shop_id ); ?>"
								data-eatzino-lang="<?php echo esc_attr( $lang ); ?>"
								data-eatzino-product="<?php echo esc_attr( $uuid ); ?>"
								aria-label="<?php echo esc_attr( sprintf( eatzino_oo_text( /* translators: dish name */ __( 'Order %s', 'eatzino-online-ordering' ), '%s bestellen', $lang ), $name ) ); ?>">+</a>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endforeach; ?>

		<div class="eatzino-ml-foot">
			<?php echo eatzino_oo_button_shortcode( array( 'shop' => $shop_id, 'lang' => $lang ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		</div>
	</section>
	<?php
	return ob_get_clean();
}
add_shortcode( 'eatzino_menu_list', 'eatzino_oo_menu_list_shortcode' );

/* ------------------------------------------------------- opening hours */

function eatzino_oo_hours_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'shop'   => '',
			'lang'   => '',
			'status' => 'yes', // the "open now" line
		),
		$atts,
		'eatzino_hours'
	);

	$shop_id = eatzino_oo_shortcode_shop( $atts['shop'] );
	if ( ! $shop_id ) {
		return eatzino_oo_missing_notice();
	}
	$lang = eatzino_oo_current_lang( $atts['lang'] );
	$shop = eatzino_oo_shop( $shop_id, $lang );
	if ( ! $shop ) {
		return '';
	}
	eatzino_oo_use_styles();
	eatzino_oo_mark_shop( $shop );

	global $wp_locale;
	// Monday first; weekday names in the site's language (WordPress translates them)
	$names = array();
	foreach ( array( 'monday' => 1, 'tuesday' => 2, 'wednesday' => 3, 'thursday' => 4, 'friday' => 5, 'saturday' => 6, 'sunday' => 0 ) as $key => $index ) {
		$names[ $key ] = eatzino_oo_text(
			$wp_locale ? $wp_locale->get_weekday( $index ) : ucfirst( $key ),
			array( 'Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag' )[ $index ],
			$lang
		);
	}
	$days  = array();
	foreach ( isset( $shop['shop_working_days'] ) ? (array) $shop['shop_working_days'] : array() as $day ) {
		if ( isset( $day['day'] ) ) {
			$days[ $day['day'] ] = $day;
		}
	}
	try {
		$tz = new DateTimeZone( ! empty( $shop['timezone'] ) ? $shop['timezone'] : 'Europe/Berlin' );
	} catch ( Exception $e ) {
		$tz = new DateTimeZone( 'Europe/Berlin' );
	}
	$today = strtolower( ( new DateTimeImmutable( 'now', $tz ) )->format( 'l' ) );
	$state = eatzino_oo_opening_state( $shop );

	switch ( $state['state'] ) {
		case 'open':
			/* translators: %s: closing time, e.g. 22:00 */
			$status_text = sprintf( eatzino_oo_text( __( 'Open now · until %s', 'eatzino-online-ordering' ), 'Jetzt geöffnet · bis %s', $lang ), $state['to'] );
			break;
		case 'opens_later':
			/* translators: %s: opening time, e.g. 11:00 */
			$status_text = sprintf( eatzino_oo_text( __( 'Opens today at %s', 'eatzino-online-ordering' ), 'Öffnet heute um %s', $lang ), $state['from'] );
			break;
		case 'paused':
			$status_text = eatzino_oo_text( __( 'Not taking online orders right now', 'eatzino-online-ordering' ), 'Nimmt gerade keine Online-Bestellungen an', $lang );
			break;
		default:
			$status_text = eatzino_oo_text( __( 'Closed today', 'eatzino-online-ordering' ), 'Heute geschlossen', $lang );
	}

	ob_start();
	?>
	<div class="eatzino-hours">
		<?php if ( 'no' !== $atts['status'] ) : ?>
			<p class="eatzino-hours-status is-<?php echo esc_attr( $state['state'] ); ?>"><span aria-hidden="true"></span><?php echo esc_html( $status_text ); ?></p>
		<?php endif; ?>
		<table>
			<tbody>
				<?php foreach ( $names as $key => $label ) : ?>
					<?php
					$day    = isset( $days[ $key ] ) ? $days[ $key ] : null;
					$closed = ! $day || ! empty( $day['disabled'] );
					?>
					<tr class="<?php echo $key === $today ? 'is-today' : ''; ?>">
						<th scope="row"><?php echo esc_html( $label ); ?></th>
						<td>
							<?php
							echo esc_html(
								$closed
									? eatzino_oo_text( __( 'Closed', 'eatzino-online-ordering' ), 'Geschlossen', $lang )
									: str_replace( '-', ':', $day['from'] ) . ' – ' . str_replace( '-', ':', $day['to'] )
							);
							?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'eatzino_hours', 'eatzino_oo_hours_shortcode' );
