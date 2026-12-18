<?php
/**
 * Talks to the Eatzino API from the WordPress server (menu, opening hours,
 * resolving a pasted restaurant link). Answers are cached in transients so a
 * page view never waits for Eatzino; the cache is short (menus change).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const EATZINO_OO_CACHE_TTL = 10 * MINUTE_IN_SECONDS;

/**
 * GET a JSON URL of the Eatzino API, with two safety nets so a page view never
 * hangs or goes blank when Eatzino is slow or down:
 *  - the last good answer is kept for 7 days and shown while Eatzino is unreachable;
 *  - a failed request is remembered for a minute, so the next page views don't wait again.
 *
 * @param string   $url     full URL.
 * @param callable $extract turns the decoded body into the value to return (null = not found).
 * @param int      $ttl     cache lifetime in seconds (0 = no cache).
 */
function eatzino_oo_fetch( $url, $extract, $ttl = EATZINO_OO_CACHE_TTL ) {
	$key   = 'eatzino_oo_' . md5( $url );
	$stale = 'eatzino_oo_s_' . md5( $url );

	if ( $ttl ) {
		$cached = get_transient( $key );
		if ( false !== $cached ) {
			if ( 'down' === $cached ) {
				$backup = get_transient( $stale );
				return false === $backup ? null : $backup;
			}
			return 'none' === $cached ? null : $cached;
		}
	}

	$response = wp_remote_get(
		$url,
		array(
			'timeout' => 5,
			'headers' => array( 'Accept' => 'application/json' ),
		)
	);

	$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
	if ( 0 === $code || $code >= 500 || 429 === $code ) {
		// Eatzino unreachable: show the last good answer, try again in a minute
		if ( $ttl ) {
			set_transient( $key, 'down', MINUTE_IN_SECONDS );
			$backup = get_transient( $stale );
			return false === $backup ? null : $backup;
		}
		return null;
	}

	$body = json_decode( wp_remote_retrieve_body( $response ), true );
	$data = ( 200 === $code && is_array( $body ) ) ? call_user_func( $extract, $body ) : null;

	if ( $ttl ) {
		// "not found" is cached briefly too, so a wrong ID can't hammer the API
		set_transient( $key, null === $data ? 'none' : $data, null === $data ? MINUTE_IN_SECONDS : $ttl );
		if ( null !== $data ) {
			set_transient( $stale, $data, 7 * DAY_IN_SECONDS );
		}
	}

	return $data;
}

/**
 * GET an Eatzino REST endpoint and return its "data" (or null).
 *
 * @param string $path  e.g. "shops/1".
 * @param array  $query query arguments.
 * @param int    $ttl   cache lifetime in seconds (0 = no cache).
 */
function eatzino_oo_api_get( $path, $query = array(), $ttl = EATZINO_OO_CACHE_TTL ) {
	return eatzino_oo_fetch(
		add_query_arg( $query, untrailingslashit( EATZINO_OO_API_URL ) . '/api/v1/rest/' . ltrim( $path, '/' ) ),
		function ( $body ) {
			return isset( $body['data'] ) ? $body['data'] : null;
		},
		$ttl
	);
}

/**
 * Extra facts per dish from the public menu (approved restaurants only):
 * the price range across sizes/choices and the days/times a dish is offered.
 *
 * @return array uuid => array{min:float,max:float,schedule:?array}
 */
function eatzino_oo_dish_facts( $shop_id ) {
	$shop_id = absint( $shop_id );
	if ( ! $shop_id ) {
		return array();
	}
	$menu = eatzino_oo_fetch(
		untrailingslashit( EATZINO_OO_API_URL ) . '/api/v1/connect/public/restaurants/' . $shop_id . '/menu',
		function ( $body ) {
			return ! empty( $body['categories'] ) && is_array( $body['categories'] ) ? $body['categories'] : null;
		}
	);
	$facts = array();
	foreach ( is_array( $menu ) ? $menu : array() as $category ) {
		foreach ( isset( $category['dishes'] ) ? (array) $category['dishes'] : array() as $dish ) {
			if ( empty( $dish['eatzino_id'] ) ) {
				continue;
			}
			$base = isset( $dish['price'] ) ? (float) $dish['price'] : 0;
			$min  = $base;
			$max  = $base;
			// every option is a required single choice: its cheapest/dearest choice adds up
			foreach ( isset( $dish['options'] ) ? (array) $dish['options'] : array() as $option ) {
				$prices = array();
				foreach ( isset( $option['choices'] ) ? (array) $option['choices'] : array() as $choice ) {
					$prices[] = isset( $choice['price'] ) ? (float) $choice['price'] : 0;
				}
				if ( $prices ) {
					$min += min( $prices );
					$max += max( $prices );
				}
			}
			$facts[ $dish['eatzino_id'] ] = array(
				'min'      => $min,
				'max'      => $max,
				'schedule' => ! empty( $dish['schedule'] ) && is_array( $dish['schedule'] ) ? $dish['schedule'] : null,
			);
		}
	}
	return $facts;
}

/** Remove every cached Eatzino answer (settings saved, "Refresh" clicked). */
function eatzino_oo_flush_cache() {
	global $wpdb;
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_eatzino\_oo\_%' OR option_name LIKE '\_transient\_timeout\_eatzino\_oo\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- no API to delete transients by prefix
}

/**
 * Turns whatever the restaurant pasted into its numeric Eatzino ID:
 *   12
 *   https://eatzino.com/shop/12 · /embed/12 · /restaurant/12
 *   https://eatzino.com/de/chemnitz/restaurant/trattoria-italiana (readable link)
 */
function eatzino_oo_resolve_shop_id( $value ) {
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return 0;
	}
	if ( ctype_digit( $value ) ) {
		return absint( $value );
	}
	if ( preg_match( '~/(?:shop|embed|restaurant)/(\d+)(?:[/?#]|$)~', $value, $match ) ) {
		return absint( $match[1] );
	}
	if ( preg_match( '~/(?:de|en)/([a-z0-9-]+)/restaurant/([a-z0-9-]+)~', $value, $match ) ) {
		$found = eatzino_oo_api_get(
			'eatzino/shop-path',
			array(
				'city' => $match[1],
				'slug' => $match[2],
			),
			0
		);
		return ! empty( $found['id'] ) ? absint( $found['id'] ) : 0;
	}
	return 0;
}

/** Language for API calls and the widget: setting, else the WordPress site language. */
function eatzino_oo_current_lang( $override = '' ) {
	if ( in_array( $override, array( 'en', 'de' ), true ) ) {
		return $override;
	}
	$settings = eatzino_oo_settings();
	if ( in_array( $settings['lang'], array( 'en', 'de' ), true ) ) {
		return $settings['lang'];
	}
	return eatzino_oo_site_lang();
}

/** Language of this WordPress site (not of the logged-in admin): 'de' or 'en'. */
function eatzino_oo_site_lang() {
	return 0 === stripos( get_locale(), 'de' ) ? 'de' : 'en';
}

if ( ! defined( 'EATZINO_OO_PARTNER_URL' ) ) {
	define( 'EATZINO_OO_PARTNER_URL', 'https://partner.eatzino.com' ); // override in wp-config.php for testing
}

/** Admin URL of one of our pages: 'overview' or 'settings'. */
function eatzino_oo_admin_url( $page = 'settings', $args = array() ) {
	$slug = 'overview' === $page ? 'eatzino' : 'eatzino-online-ordering';
	return add_query_arg( array_merge( array( 'page' => $slug ), $args ), admin_url( 'admin.php' ) );
}


/** Restaurant details (name, logo, address, hours, timezone, links). */
function eatzino_oo_shop( $shop_id, $lang = '' ) {
	$shop_id = absint( $shop_id );
	if ( ! $shop_id ) {
		return null;
	}
	return eatzino_oo_api_get( 'shops/' . $shop_id, array( 'lang' => eatzino_oo_current_lang( $lang ) ) );
}

/** Menu: list of categories, each with its dishes. */
function eatzino_oo_menu( $shop_id, $lang = '' ) {
	$shop_id = absint( $shop_id );
	if ( ! $shop_id ) {
		return array();
	}
	$data = eatzino_oo_api_get( 'shops/' . $shop_id . '/products', array( 'lang' => eatzino_oo_current_lang( $lang ) ) );
	return ( is_array( $data ) && isset( $data['all'] ) && is_array( $data['all'] ) ) ? $data['all'] : array();
}

/** Public restaurant page on eatzino.com (readable URL when the shop has one). */
function eatzino_oo_shop_url( $shop, $lang = '' ) {
	$base = untrailingslashit( EATZINO_OO_BASE_URL );
	$lang = eatzino_oo_current_lang( $lang );
	if ( is_array( $shop ) && ! empty( $shop['city_slug'] ) && ! empty( $shop['url_slug'] ) ) {
		return $base . '/' . $lang . '/' . $shop['city_slug'] . '/restaurant/' . $shop['url_slug'];
	}
	$id = is_array( $shop ) ? ( isset( $shop['id'] ) ? $shop['id'] : 0 ) : $shop;
	return $base . '/shop/' . absint( $id );
}

/**
 * Price in the restaurant's own currency (never converted):
 * "12,50 €" / "€12.50", "₹1,250.00", "$12.50".
 *
 * @param float      $amount   price.
 * @param string     $lang     'en' | 'de' | '' (current).
 * @param array|null $currency the restaurant's currency from the API (symbol, title, position).
 */
function eatzino_oo_price( $amount, $lang = '', $currency = null ) {
	$amount = (float) $amount;
	$de     = 'de' === eatzino_oo_current_lang( $lang );
	$code   = is_array( $currency ) && ! empty( $currency['title'] ) ? strtoupper( $currency['title'] ) : 'EUR';
	$symbol = is_array( $currency ) && ! empty( $currency['symbol'] ) ? $currency['symbol'] : '€';
	$number = $de ? number_format( $amount, 2, ',', '.' ) : number_format( $amount, 2, '.', ',' );
	if ( 'EUR' === $code ) {
		return $de ? $number . ' €' : '€' . $number;
	}
	$after = is_array( $currency ) && isset( $currency['position'] ) && 'after' === $currency['position'];
	return $after ? $number . ' ' . $symbol : $symbol . $number;
}

/**
 * Open / closed right now, in the RESTAURANT's time zone.
 *
 * @return array{state:string,from?:string,to?:string,day?:string}
 *         state: open | opens_later | closed_today | paused
 */
function eatzino_oo_opening_state( $shop ) {
	if ( ! is_array( $shop ) ) {
		return array( 'state' => 'closed_today' );
	}
	if ( empty( $shop['open'] ) ) {
		return array( 'state' => 'paused' );
	}
	try {
		$tz = new DateTimeZone( ! empty( $shop['timezone'] ) ? $shop['timezone'] : 'Europe/Berlin' );
	} catch ( Exception $e ) {
		$tz = new DateTimeZone( 'Europe/Berlin' );
	}
	$now   = new DateTimeImmutable( 'now', $tz );
	$days  = isset( $shop['shop_working_days'] ) && is_array( $shop['shop_working_days'] ) ? $shop['shop_working_days'] : array();
	$today = strtolower( $now->format( 'l' ) );

	foreach ( isset( $shop['shop_closed_date'] ) ? (array) $shop['shop_closed_date'] : array() as $closed ) {
		if ( isset( $closed['day'] ) && substr( $closed['day'], 0, 10 ) === $now->format( 'Y-m-d' ) ) {
			return array( 'state' => 'closed_today' );
		}
	}

	foreach ( $days as $day ) {
		if ( ! isset( $day['day'] ) || $day['day'] !== $today ) {
			continue;
		}
		if ( ! empty( $day['disabled'] ) ) {
			return array( 'state' => 'closed_today' );
		}
		$from    = str_replace( '-', ':', $day['from'] );
		$to      = str_replace( '-', ':', $day['to'] );
		$minutes = (int) $now->format( 'G' ) * 60 + (int) $now->format( 'i' );
		list( $fh, $fm ) = array_map( 'intval', explode( ':', $from ) + array( 0, 0 ) );
		list( $th, $tm ) = array_map( 'intval', explode( ':', $to ) + array( 0, 0 ) );
		$open  = $fh * 60 + $fm;
		$close = $th * 60 + $tm;
		if ( $close <= $open ) {
			$close += 24 * 60; // "00:00" = midnight
		}
		if ( $minutes < $open ) {
			return array( 'state' => 'opens_later', 'from' => $from, 'to' => $to );
		}
		if ( $minutes < $close ) {
			return array( 'state' => 'open', 'from' => $from, 'to' => $to );
		}
		return array( 'state' => 'closed_today', 'from' => $from, 'to' => $to );
	}
	return empty( $days ) ? array( 'state' => 'open' ) : array( 'state' => 'closed_today' );
}
