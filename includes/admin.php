<?php
/**
 * WordPress admin: own "Eatzino" menu with
 *  - Overview: connected restaurant + a to-do list that ticks itself off
 *    (restaurant connected / live / menu / order button / menu page / hours …)
 *  - Settings: connect the restaurant (any eatzino.com link or the number),
 *    button + language, blocks / shortcodes / Elementor widgets.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/connect.php';

/** The cat mark as a menu icon (WordPress recolours it to fit the admin colour scheme). */
function eatzino_oo_menu_icon() {
	$file = dirname( EATZINO_OO_FILE ) . '/assets/menu-icon.svg';
	$svg  = is_readable( $file ) ? file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
	return $svg ? 'data:image/svg+xml;base64,' . base64_encode( $svg ) : 'dashicons-store'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
}

function eatzino_oo_admin_menu() {
	add_menu_page(
		__( 'Eatzino', 'eatzino-online-ordering' ),
		__( 'Eatzino', 'eatzino-online-ordering' ),
		'manage_options',
		'eatzino',
		'eatzino_oo_overview_page',
		eatzino_oo_menu_icon(),
		58
	);
	add_submenu_page(
		'eatzino',
		__( 'Eatzino – Overview', 'eatzino-online-ordering' ),
		__( 'Overview', 'eatzino-online-ordering' ),
		'manage_options',
		'eatzino',
		'eatzino_oo_overview_page'
	);
	add_submenu_page(
		'eatzino',
		__( 'Eatzino Online Ordering', 'eatzino-online-ordering' ),
		__( 'Settings', 'eatzino-online-ordering' ),
		'manage_options',
		'eatzino-online-ordering',
		'eatzino_oo_settings_page'
	);
}
add_action( 'admin_menu', 'eatzino_oo_admin_menu' );

function eatzino_oo_admin_init() {
	register_setting(
		'eatzino_oo',
		EATZINO_OO_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'eatzino_oo_sanitize',
			'default'           => eatzino_oo_defaults(),
		)
	);
}
add_action( 'admin_init', 'eatzino_oo_admin_init' );

function eatzino_oo_action_links( $links ) {
	array_unshift(
		$links,
		'<a href="' . esc_url( eatzino_oo_admin_url( 'overview' ) ) . '">' . esc_html__( 'Overview', 'eatzino-online-ordering' ) . '</a>',
		'<a href="' . esc_url( eatzino_oo_admin_url( 'settings' ) ) . '">' . esc_html__( 'Settings', 'eatzino-online-ordering' ) . '</a>'
	);
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( EATZINO_OO_FILE ), 'eatzino_oo_action_links' );

/**
 * After saving: empty the page caches of common cache plugins, otherwise
 * visitors keep getting pages without (or with the old) order button.
 */
function eatzino_oo_purge_page_caches() {
	// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hooks of the cache plugins themselves
	do_action( 'litespeed_purge_all' ); // LiteSpeed Cache (Hostinger)
	if ( function_exists( 'rocket_clean_domain' ) ) {
		rocket_clean_domain(); // WP Rocket
	}
	if ( function_exists( 'w3tc_flush_all' ) ) {
		w3tc_flush_all(); // W3 Total Cache
	}
	if ( function_exists( 'wp_cache_clear_cache' ) ) {
		wp_cache_clear_cache(); // WP Super Cache
	}
	if ( function_exists( 'wpfc_clear_all_cache' ) ) {
		wpfc_clear_all_cache( true ); // WP Fastest Cache
	}
	do_action( 'sg_cachepress_purge_cache' ); // SiteGround
	do_action( 'breeze_clear_all_cache' ); // Cloudways Breeze
	// phpcs:enable
}
add_action( 'update_option_' . EATZINO_OO_OPTION, 'eatzino_oo_purge_page_caches' );
add_action( 'add_option_' . EATZINO_OO_OPTION, 'eatzino_oo_purge_page_caches' );

/** "Reload menu now" – drops the cached menu/hours. */
function eatzino_oo_refresh() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'eatzino-online-ordering' ) );
	}
	check_admin_referer( 'eatzino_oo_refresh' );
	eatzino_oo_flush_cache();
	eatzino_oo_purge_page_caches();
	$back = isset( $_GET['back'] ) && 'overview' === sanitize_key( wp_unslash( $_GET['back'] ) ) ? 'overview' : 'settings';
	wp_safe_redirect( eatzino_oo_admin_url( $back, array( 'eatzino-refreshed' => 1 ) ) );
	exit;
}
add_action( 'admin_post_eatzino_oo_refresh', 'eatzino_oo_refresh' );

/** To-do list: dismiss / mark done, or bring an item back. */
function eatzino_oo_todo_action() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'eatzino-online-ordering' ) );
	}
	check_admin_referer( 'eatzino_oo_todo' );
	$item = isset( $_GET['item'] ) ? sanitize_key( wp_unslash( $_GET['item'] ) ) : '';
	$mode = isset( $_GET['mode'] ) ? sanitize_key( wp_unslash( $_GET['mode'] ) ) : '';
	$done = (array) get_option( 'eatzino_oo_todo', array() );
	if ( $item ) {
		if ( 'undo' === $mode ) {
			unset( $done[ $item ] );
		} else {
			$done[ $item ] = 'done' === $mode ? 'done' : 'dismissed';
		}
		update_option( 'eatzino_oo_todo', $done, false );
	}
	wp_safe_redirect( eatzino_oo_admin_url( 'overview' ) );
	exit;
}
add_action( 'admin_post_eatzino_oo_todo', 'eatzino_oo_todo_action' );

function eatzino_oo_admin_assets( $hook ) {
	if ( in_array( $hook, array( 'toplevel_page_eatzino', 'eatzino_page_eatzino-online-ordering' ), true ) ) {
		wp_enqueue_style( 'eatzino-oo', plugins_url( 'assets/eatzino.css', EATZINO_OO_FILE ), array(), EATZINO_OO_VERSION );
	}
}
add_action( 'admin_enqueue_scripts', 'eatzino_oo_admin_assets' );

/** Number of dishes on the connected restaurant's menu. */
function eatzino_oo_dish_count( $shop_id ) {
	$count = 0;
	foreach ( eatzino_oo_menu( $shop_id ) as $category ) {
		$count += isset( $category['products'] ) ? count( (array) $category['products'] ) : 0;
	}
	return $count;
}

/**
 * Where Eatzino is used on the site: post ID of a published page/post that
 * contains an order button, a menu or the opening hours (block, shortcode,
 * Elementor widget or plain HTML attribute), 0 if none.
 */
function eatzino_oo_usage() {
	global $wpdb;
	$kinds = array(
		'button' => array( '[eatzino_order_button', '[eatzino_order_link', 'wp:eatzino/order-button', '"widgetType":"eatzino-order-button"', 'data-eatzino-order', '#eatzino-order', 'eatzino-order"' ),
		'menu'   => array( '[eatzino_menu', 'wp:eatzino/menu', '"widgetType":"eatzino-food-menu"', '"widgetType":"eatzino-ordering-menu"', 'data-eatzino-menu' ),
		'hours'  => array( '[eatzino_hours', 'wp:eatzino/hours', '"widgetType":"eatzino-hours"' ),
	);
	$found = array();
	foreach ( $kinds as $kind => $needles ) {
		$content = array();
		$meta    = array();
		foreach ( $needles as $needle ) {
			$like      = '%' . $wpdb->esc_like( $needle ) . '%';
			$content[] = $wpdb->prepare( 'p.post_content LIKE %s', $like );
			$meta[]    = $wpdb->prepare( 'm.meta_value LIKE %s', $like );
		}
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		$id = (int) $wpdb->get_var(
			"SELECT p.ID FROM {$wpdb->posts} p
			 WHERE p.post_status = 'publish' AND p.post_type NOT IN ('revision','nav_menu_item')
			 AND (" . implode( ' OR ', $content ) . ') LIMIT 1'
		);
		if ( ! $id ) {
			// Elementor keeps its layout (also headers/footers built with it) in post meta
			$id = (int) $wpdb->get_var(
				"SELECT p.ID FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id
				 WHERE m.meta_key = '_elementor_data' AND p.post_status = 'publish'
				 AND (" . implode( ' OR ', $meta ) . ') LIMIT 1'
			);
		}
		// phpcs:enable
		$found[ $kind ] = $id;
	}
	return $found;
}

/** The connected restaurant as a small card (or what is wrong). */
function eatzino_oo_connection_card( $settings, $back = 'settings' ) {
	if ( ! $settings['shop_id'] ) {
		return;
	}
	$shop       = eatzino_oo_shop( $settings['shop_id'] );
	$connection = eatzino_oo_connection();
	if ( ! $shop && ! empty( $connection['name'] ) && (int) $connection['shop_id'] === (int) $settings['shop_id'] ) {
		// connected with "Connect with Eatzino", but not verified (live) yet – the public API doesn't list it
		?>
		<div class="eatzino-admin-card">
			<?php if ( ! empty( $connection['logo'] ) ) : ?>
				<img src="<?php echo esc_url( $connection['logo'] ); ?>" alt="" width="56" height="56" />
			<?php endif; ?>
			<div>
				<strong><?php echo esc_html( $connection['name'] ); ?></strong>
				<span><?php echo esc_html( isset( $connection['address'] ) ? $connection['address'] : '' ); ?></span>
				<span class="eatzino-admin-meta">
					<span class="eatzino-dot is-opens_later"></span><?php esc_html_e( 'Connected · waiting for verification by Eatzino. The order button appears once your restaurant is live.', 'eatzino-online-ordering' ); ?>
				</span>
			</div>
			<div class="eatzino-admin-card-actions">
				<a class="button" href="<?php echo esc_url( EATZINO_OO_PARTNER_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open Eatzino dashboard', 'eatzino-online-ordering' ); ?></a>
			</div>
		</div>
		<?php
		return;
	}
	if ( ! $shop ) {
		echo '<div class="notice notice-error inline"><p>'
			. esc_html__( 'Eatzino could not be reached, or this restaurant is not live yet. Restaurants appear once Eatzino has verified them.', 'eatzino-online-ordering' )
			. '</p></div>';
		return;
	}
	$tr     = isset( $shop['translation'] ) ? (array) $shop['translation'] : array();
	$state  = eatzino_oo_opening_state( $shop );
	$count  = eatzino_oo_dish_count( $settings['shop_id'] );
	$labels = array(
		'open'         => __( 'Open now', 'eatzino-online-ordering' ),
		'opens_later'  => __( 'Opens later today', 'eatzino-online-ordering' ),
		'closed_today' => __( 'Closed today', 'eatzino-online-ordering' ),
		'paused'       => __( 'Not taking online orders right now', 'eatzino-online-ordering' ),
	);
	?>
	<div class="eatzino-admin-card">
		<?php if ( ! empty( $shop['logo_img'] ) ) : ?>
			<img src="<?php echo esc_url( $shop['logo_img'] ); ?>" alt="" width="56" height="56" />
		<?php endif; ?>
		<div>
			<strong><?php echo esc_html( isset( $tr['title'] ) ? $tr['title'] : '' ); ?></strong>
			<span><?php echo esc_html( isset( $tr['address'] ) ? $tr['address'] : '' ); ?></span>
			<span class="eatzino-admin-meta">
				<span class="eatzino-dot is-<?php echo esc_attr( $state['state'] ); ?>"></span><?php echo esc_html( $labels[ $state['state'] ] ); ?>
				· <?php
				/* translators: %d: number of dishes */
				echo esc_html( sprintf( _n( '%d dish on the menu', '%d dishes on the menu', $count, 'eatzino-online-ordering' ), $count ) );
				?>
			</span>
		</div>
		<div class="eatzino-admin-card-actions">
			<a class="button" href="<?php echo esc_url( eatzino_oo_shop_url( $shop ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open on eatzino.com', 'eatzino-online-ordering' ); ?></a>
			<a class="button" href="<?php echo esc_url( untrailingslashit( EATZINO_OO_BASE_URL ) . '/embed/' . absint( $settings['shop_id'] ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Preview widget', 'eatzino-online-ordering' ); ?></a>
			<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=eatzino_oo_refresh&back=' . $back ), 'eatzino_oo_refresh' ) ); ?>"><?php esc_html_e( 'Reload menu now', 'eatzino-online-ordering' ); ?></a>
		</div>
	</div>
	<?php
}

/** Link that marks a to-do item done / dismissed / back. */
function eatzino_oo_todo_url( $item, $mode ) {
	return wp_nonce_url( admin_url( 'admin-post.php?action=eatzino_oo_todo&item=' . rawurlencode( $item ) . '&mode=' . rawurlencode( $mode ) ), 'eatzino_oo_todo' );
}

/** The to-do items with their state. */
function eatzino_oo_todo_items( $settings ) {
	$shop_id  = $settings['shop_id'];
	$shop     = $shop_id ? eatzino_oo_shop( $shop_id ) : null;
	$dishes   = $shop ? eatzino_oo_dish_count( $shop_id ) : 0;
	$usage    = eatzino_oo_usage();
	$manual   = (array) get_option( 'eatzino_oo_todo', array() );
	$partner  = EATZINO_OO_PARTNER_URL;

	$items = array(
		array(
			'id'     => 'connect',
			'title'  => __( 'Connect your Eatzino restaurant', 'eatzino-online-ordering' ),
			'text'   => __( 'Log in with your Eatzino restaurant account – one click, no links to copy.', 'eatzino-online-ordering' ),
			'done'   => (bool) $shop_id,
			'auto'   => true,
			'action' => array( __( 'Connect with Eatzino', 'eatzino-online-ordering' ), eatzino_oo_connect_url(), false ),
		),
		array(
			'id'     => 'live',
			'title'  => __( 'Get verified by Eatzino', 'eatzino-online-ordering' ),
			'text'   => __( 'Guests can order as soon as Eatzino has checked your restaurant (usually 1–2 working days).', 'eatzino-online-ordering' ),
			'done'   => (bool) $shop,
			'auto'   => true,
			'action' => array( __( 'Open Eatzino dashboard', 'eatzino-online-ordering' ), $partner, true ),
		),
		array(
			'id'     => 'menu',
			'title'  => __( 'Set up your menu', 'eatzino-online-ordering' ),
			'text'   => __( 'Dishes, prices, photos and options – in your Eatzino dashboard. This website always shows the current menu.', 'eatzino-online-ordering' ),
			'done'   => $dishes > 0,
			'auto'   => true,
			'action' => array( __( 'Edit menu', 'eatzino-online-ordering' ), $partner, true ),
		),
		array(
			'id'     => 'button',
			'title'  => __( 'Add an ordering button to your website', 'eatzino-online-ordering' ),
			'text'   => __( 'The floating button in the corner, or the “Ordering” widget (Elementor) / “Eatzino Order Button” block on a page.', 'eatzino-online-ordering' ),
			'done'   => ! empty( $settings['floating'] ) || $usage['button'],
			'auto'   => true,
			'action' => array( __( 'Settings', 'eatzino-online-ordering' ), eatzino_oo_admin_url( 'settings' ), false ),
		),
		array(
			'id'     => 'menu_page',
			'title'  => __( 'Add a menu section on a page', 'eatzino-online-ordering' ),
			'text'   => __( 'Your dishes with photos and prices as part of the page – Google can read it. Elementor: widget “Food Menu”.', 'eatzino-online-ordering' ),
			'done'   => (bool) $usage['menu'],
			'auto'   => true,
			'action' => array( __( 'Create a menu page', 'eatzino-online-ordering' ), wp_nonce_url( admin_url( 'admin-post.php?action=eatzino_oo_setup_page' ), 'eatzino_oo_setup_page' ), false ),
			'time'   => __( '1 min', 'eatzino-online-ordering' ),
		),
		array(
			'id'     => 'hours',
			'title'  => __( 'Add an opening hours section on a page', 'eatzino-online-ordering' ),
			'text'   => __( 'Always current, with “Open now”. Elementor: widget “Opening Hours” – e.g. in your footer.', 'eatzino-online-ordering' ),
			'done'   => (bool) $usage['hours'],
			'auto'   => true,
			'action' => array( __( 'Copy shortcode', 'eatzino-online-ordering' ), '[eatzino_hours]', false ),
			'time'   => __( '1 min', 'eatzino-online-ordering' ),
		),
		array(
			'id'     => 'test',
			'title'  => __( 'Place a test order', 'eatzino-online-ordering' ),
			'text'   => __( 'Order once on your own website and accept it in the Eatzino dashboard – so you know how it feels for guests.', 'eatzino-online-ordering' ),
			'done'   => false,
			'auto'   => false,
			'action' => array( __( 'Open my website', 'eatzino-online-ordering' ), home_url( '/' ), true ),
			'time'   => __( '3 min', 'eatzino-online-ordering' ),
		),
		array(
			'id'     => 'share',
			'title'  => __( 'Tell your guests', 'eatzino-online-ordering' ),
			'text'   => __( 'Add your ordering link to Google Business Profile, Instagram and WhatsApp, and print the QR code on flyers and receipts.', 'eatzino-online-ordering' ),
			'done'   => false,
			'auto'   => false,
			'action' => array( __( 'Get link & QR code', 'eatzino-online-ordering' ), $partner . '/seller/website-ordering', true ),
			'time'   => __( '5 min', 'eatzino-online-ordering' ),
		),
	);

	foreach ( $items as &$item ) {
		$item['manual'] = isset( $manual[ $item['id'] ] ) ? $manual[ $item['id'] ] : '';
		if ( 'done' === $item['manual'] ) {
			$item['done'] = true;
		}
	}
	unset( $item );
	return $items;
}

function eatzino_oo_overview_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$settings = eatzino_oo_settings();
	$items    = eatzino_oo_todo_items( $settings );
	$open     = array_filter(
		$items,
		function ( $i ) {
			return ! $i['done'] && 'dismissed' !== $i['manual'];
		}
	);
	$done     = count(
		array_filter(
			$items,
			function ( $i ) {
				return $i['done'];
			}
		)
	);
	$percent  = (int) round( $done / count( $items ) * 100 );
	?>
	<div class="wrap eatzino-admin eatzino-overview">
		<div class="eatzino-ov-head">
			<div>
				<h1><?php esc_html_e( 'Eatzino', 'eatzino-online-ordering' ); ?></h1>
				<p class="eatzino-admin-lead"><?php esc_html_e( 'Commission-free online ordering on your own website.', 'eatzino-online-ordering' ); ?></p>
			</div>
			<a class="button button-primary button-hero eatzino-ov-cta" href="<?php echo esc_url( EATZINO_OO_PARTNER_URL ); ?>" target="_blank" rel="noopener">
				<?php esc_html_e( 'Open Eatzino dashboard', 'eatzino-online-ordering' ); ?>
			</a>
		</div>

		<?php if ( isset( $_GET['eatzino-refreshed'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'The menu was reloaded from Eatzino.', 'eatzino-online-ordering' ); ?></p></div>
		<?php endif; ?>
		<?php eatzino_oo_connect_messages(); ?>
		<?php eatzino_oo_page_created_notice(); ?>

		<?php eatzino_oo_connection_card( $settings, 'overview' ); ?>

		<?php
		$steps = eatzino_oo_setup_steps( $settings );
		if ( $steps ) {
			eatzino_oo_setup_card( $settings, $steps );
			echo '</div>';
			return;
		}
		?>

		<div class="eatzino-todo">
			<div class="eatzino-todo-head">
				<h2><?php esc_html_e( 'To do', 'eatzino-online-ordering' ); ?></h2>
				<span class="eatzino-todo-count">
					<?php
					/* translators: 1: steps done, 2: all steps */
					echo esc_html( sprintf( __( '%1$d of %2$d done', 'eatzino-online-ordering' ), $done, count( $items ) ) );
					?>
				</span>
			</div>
			<div class="eatzino-todo-bar"><span style="width:<?php echo esc_attr( $percent ); ?>%"></span></div>
			<ol class="eatzino-todo-list">
				<?php foreach ( $items as $item ) : ?>
					<?php
					if ( 'dismissed' === $item['manual'] && ! $item['done'] ) {
						continue;
					}
					list( $label, $url, $external ) = $item['action'];
					$is_code = 0 === strpos( $url, '[' );
					?>
					<li class="<?php echo $item['done'] ? 'is-done' : ''; ?>">
						<span class="eatzino-todo-check" aria-hidden="true"></span>
						<div class="eatzino-todo-body">
							<strong><?php echo esc_html( $item['title'] ); ?></strong>
							<?php if ( ! $item['done'] ) : ?>
								<span><?php echo esc_html( $item['text'] ); ?></span>
							<?php endif; ?>
						</div>
						<div class="eatzino-todo-actions">
							<?php if ( ! $item['done'] ) : ?>
								<?php if ( ! empty( $item['time'] ) ) : ?>
									<span class="eatzino-todo-time"><?php echo esc_html( $item['time'] ); ?></span>
								<?php endif; ?>
								<?php if ( $is_code ) : ?>
									<code class="eatzino-todo-code"><?php echo esc_html( $url ); ?></code>
								<?php else : ?>
									<a class="button" href="<?php echo esc_url( $url ); ?>"<?php echo $external ? ' target="_blank" rel="noopener"' : ''; ?>><?php echo esc_html( $label ); ?></a>
								<?php endif; ?>
								<?php if ( ! $item['auto'] ) : ?>
									<a class="eatzino-todo-link" href="<?php echo esc_url( eatzino_oo_todo_url( $item['id'], 'done' ) ); ?>"><?php esc_html_e( 'Mark as done', 'eatzino-online-ordering' ); ?></a>
								<?php endif; ?>
								<a class="eatzino-todo-link is-muted" href="<?php echo esc_url( eatzino_oo_todo_url( $item['id'], 'dismiss' ) ); ?>"><?php esc_html_e( 'Dismiss', 'eatzino-online-ordering' ); ?></a>
							<?php elseif ( 'done' === $item['manual'] ) : ?>
								<a class="eatzino-todo-link is-muted" href="<?php echo esc_url( eatzino_oo_todo_url( $item['id'], 'undo' ) ); ?>"><?php esc_html_e( 'Undo', 'eatzino-online-ordering' ); ?></a>
							<?php endif; ?>
						</div>
					</li>
				<?php endforeach; ?>
			</ol>
			<?php if ( ! $open ) : ?>
				<p class="eatzino-todo-done"><?php esc_html_e( 'All set – your website takes orders. Good luck!', 'eatzino-online-ordering' ); ?></p>
			<?php endif; ?>
		</div>

		<div class="eatzino-ov-help">
			<h2><?php esc_html_e( 'Place it on your pages', 'eatzino-online-ordering' ); ?></h2>
			<ul>
				<li><strong>Elementor:</strong> <?php esc_html_e( 'in the widget panel open “Eatzino – Restaurant”: Ordering, Food Menu, Ordering Widget, Opening Hours.', 'eatzino-online-ordering' ); ?></li>
				<li><strong><?php esc_html_e( 'Block editor', 'eatzino-online-ordering' ); ?>:</strong> <?php esc_html_e( 'add a block and search for “Eatzino”.', 'eatzino-online-ordering' ); ?></li>
				<li><strong><?php esc_html_e( 'Other page builders', 'eatzino-online-ordering' ); ?>:</strong> <?php esc_html_e( 'use a shortcode element –', 'eatzino-online-ordering' ); ?> <a href="<?php echo esc_url( eatzino_oo_admin_url( 'settings' ) ); ?>#eatzino-shortcodes"><?php esc_html_e( 'all shortcodes', 'eatzino-online-ordering' ); ?></a>.</li>
			</ul>
			<p class="description"><?php esc_html_e( 'Questions? partner@eatzino.com', 'eatzino-online-ordering' ); ?></p>
		</div>
	</div>
	<?php
}

function eatzino_oo_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$settings = eatzino_oo_settings();
	$name     = EATZINO_OO_OPTION;
	$base     = untrailingslashit( EATZINO_OO_BASE_URL );
	?>
	<div class="wrap eatzino-admin">
		<h1><?php esc_html_e( 'Eatzino Online Ordering', 'eatzino-online-ordering' ); ?></h1>
		<p class="eatzino-admin-lead">
			<?php esc_html_e( 'Guests order on your website, the order arrives in your Eatzino dashboard – no commission. Your menu, prices and opening hours are managed in Eatzino; this website always shows the current version.', 'eatzino-online-ordering' ); ?>
		</p>

		<?php if ( isset( $_GET['eatzino-refreshed'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'The menu was reloaded from Eatzino.', 'eatzino-online-ordering' ); ?></p></div>
		<?php endif; ?>

		<?php eatzino_oo_connect_messages(); ?>
		<?php eatzino_oo_connection_card( $settings ); ?>

		<form method="post" action="options.php">
			<?php settings_fields( 'eatzino_oo' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="eatzino-shop-id"><?php esc_html_e( 'Your restaurant', 'eatzino-online-ordering' ); ?></label></th>
					<td>
						<p class="eatzino-connect-row">
							<a class="button <?php echo $settings['shop_id'] ? '' : 'button-primary eatzino-connect-btn'; ?>" href="<?php echo esc_url( eatzino_oo_connect_url() ); ?>">
								<?php echo $settings['shop_id'] ? esc_html__( 'Connect a different restaurant', 'eatzino-online-ordering' ) : esc_html__( 'Connect with Eatzino', 'eatzino-online-ordering' ); ?>
							</a>
							<?php if ( $settings['shop_id'] ) : ?>
								<a class="eatzino-disconnect" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=eatzino_oo_disconnect' ), 'eatzino_oo_disconnect' ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Disconnect? The order button disappears from your website. Nothing is changed in Eatzino.', 'eatzino-online-ordering' ) ); ?>');"><?php esc_html_e( 'Disconnect', 'eatzino-online-ordering' ); ?></a>
							<?php else : ?>
								<a href="<?php echo esc_url( $base . '/business' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'No Eatzino account yet?', 'eatzino-online-ordering' ); ?></a>
							<?php endif; ?>
						</p>
						<details class="eatzino-manual">
							<summary><?php esc_html_e( 'Enter the restaurant link by hand', 'eatzino-online-ordering' ); ?></summary>
							<input type="text" class="regular-text" id="eatzino-shop-id" name="<?php echo esc_attr( $name ); ?>[shop_id]" value="<?php echo esc_attr( $settings['shop_id'] ? $settings['shop_id'] : '' ); ?>" placeholder="https://eatzino.com/de/…/restaurant/…" />
							<p class="description">
								<?php esc_html_e( 'Paste the link of your restaurant page on eatzino.com – or the restaurant number from your Eatzino dashboard (Restaurant → Profile & hours).', 'eatzino-online-ordering' ); ?>
							</p>
						</details>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Floating button', 'eatzino-online-ordering' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[floating]" value="1" <?php checked( $settings['floating'], 1 ); ?> />
							<?php esc_html_e( 'Show an order button in the corner of every page', 'eatzino-online-ordering' ); ?>
						</label>
						<p>
							<select name="<?php echo esc_attr( $name ); ?>[position]" aria-label="<?php esc_attr_e( 'Button position', 'eatzino-online-ordering' ); ?>">
								<option value="bottom-right" <?php selected( $settings['position'], 'bottom-right' ); ?>><?php esc_html_e( 'Bottom right', 'eatzino-online-ordering' ); ?></option>
								<option value="bottom-left" <?php selected( $settings['position'], 'bottom-left' ); ?>><?php esc_html_e( 'Bottom left', 'eatzino-online-ordering' ); ?></option>
							</select>
						</p>
						<p>
							<select name="<?php echo esc_attr( $name ); ?>[button]" aria-label="<?php esc_attr_e( 'The button opens', 'eatzino-online-ordering' ); ?>">
								<option value="order" <?php selected( $settings['button'], 'order' ); ?>><?php esc_html_e( 'The button opens: online ordering', 'eatzino-online-ordering' ); ?></option>
								<option value="reserve" <?php selected( $settings['button'], 'reserve' ); ?>><?php esc_html_e( 'The button opens: table booking', 'eatzino-online-ordering' ); ?></option>
							</select>
						</p>
						<p class="description"><?php esc_html_e( 'The button moves up by itself when a chat or “back to top” button is in the same corner, and steps aside while a cookie banner is open.', 'eatzino-online-ordering' ); ?></p>
						<p class="description"><?php esc_html_e( 'Table booking needs reservations switched on in your Eatzino dashboard (Tables & bookings → Reservations).', 'eatzino-online-ordering' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="eatzino-label"><?php esc_html_e( 'Button text', 'eatzino-online-ordering' ); ?></label></th>
					<td>
						<input type="text" class="regular-text" id="eatzino-label" name="<?php echo esc_attr( $name ); ?>[label]" value="<?php echo esc_attr( $settings['label'] ); ?>" />
						<p class="description"><?php esc_html_e( 'With German as the language, the standard text is shown as “Online bestellen”.', 'eatzino-online-ordering' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="eatzino-color"><?php esc_html_e( 'Button colour', 'eatzino-online-ordering' ); ?></label></th>
					<td><input type="color" id="eatzino-color" name="<?php echo esc_attr( $name ); ?>[color]" value="<?php echo esc_attr( $settings['color'] ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="eatzino-lang"><?php esc_html_e( 'Language', 'eatzino-online-ordering' ); ?></label></th>
					<td>
						<select id="eatzino-lang" name="<?php echo esc_attr( $name ); ?>[lang]">
							<option value="" <?php selected( $settings['lang'], '' ); ?>>
								<?php
								/* translators: %s: language of this WordPress site */
								echo esc_html( sprintf( __( 'Same as this website (now: %s)', 'eatzino-online-ordering' ), 'de' === eatzino_oo_site_lang() ? 'Deutsch' : 'English' ) );
								?>
							</option>
							<option value="en" <?php selected( $settings['lang'], 'en' ); ?>>English</option>
							<option value="de" <?php selected( $settings['lang'], 'de' ); ?>>Deutsch</option>
						</select>
						<p class="description"><?php esc_html_e( 'Your website is in German but WordPress is set to English? Choose “Deutsch” here. Dishes you have only entered in one language are shown in that language.', 'eatzino-online-ordering' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Google', 'eatzino-online-ordering' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[schema]" value="1" <?php checked( $settings['schema'], 1 ); ?> />
							<?php esc_html_e( 'Add restaurant information for search engines (name, address, opening hours, menu) on pages with your menu or opening hours', 'eatzino-online-ordering' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Switch off if an SEO plugin already adds restaurant data.', 'eatzino-online-ordering' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
			<p class="description"><?php esc_html_e( 'Saving also empties the page cache of LiteSpeed Cache, WP Rocket, W3 Total Cache, WP Super Cache and similar plugins, so visitors see the change at once.', 'eatzino-online-ordering' ); ?></p>
		</form>

		<h2 id="eatzino-shortcodes"><?php esc_html_e( 'Place it on your pages', 'eatzino-online-ordering' ); ?></h2>
		<p><?php esc_html_e( 'Elementor: open “Eatzino – Restaurant” in the widget panel. Block editor: search for “Eatzino”. Other page builders: use a shortcode element:', 'eatzino-online-ordering' ); ?></p>
		<table class="widefat striped eatzino-admin-codes">
			<tbody>
				<tr>
					<td><code>[eatzino_menu_list]</code></td>
					<td><?php esc_html_e( 'Your menu as part of the page – dishes, photos and prices that Google can read. “+” opens ordering for that dish. Best for a “Menu” page.', 'eatzino-online-ordering' ); ?></td>
				</tr>
				<tr>
					<td><code>[eatzino_order_button]</code></td>
					<td><?php esc_html_e( 'A button that opens ordering in an overlay. Options: label="…" color="#…" style="outline".', 'eatzino-online-ordering' ); ?></td>
				</tr>
				<tr>
					<td><code>[eatzino_hours]</code></td>
					<td><?php esc_html_e( 'Your opening hours with “Open now / Opens at …” in your restaurant’s time.', 'eatzino-online-ordering' ); ?></td>
				</tr>
				<tr>
					<td><code>[eatzino_menu height="800"]</code></td>
					<td><?php esc_html_e( 'The complete ordering widget inside the page.', 'eatzino-online-ordering' ); ?></td>
				</tr>
				<tr>
					<td><code>[eatzino_reservation]</code></td>
					<td><?php esc_html_e( 'The table booking form inside the page – guests pick party size, day and time, no account needed.', 'eatzino-online-ordering' ); ?></td>
				</tr>
				<tr>
					<td><code>[eatzino_reservation_button]</code></td>
					<td><?php esc_html_e( 'A button that opens table booking in an overlay.', 'eatzino-online-ordering' ); ?></td>
				</tr>
				<tr>
					<td><code>[eatzino_order_link]Order now[/eatzino_order_link]</code></td>
					<td><?php esc_html_e( 'A text link that opens ordering – e.g. in a menu item or a paragraph.', 'eatzino-online-ordering' ); ?></td>
				</tr>
			</tbody>
		</table>
		<p class="description">
			<?php esc_html_e( 'Any link or button of your theme can open ordering too: give it the CSS class or attribute data-eatzino-order, or link it to #eatzino-order.', 'eatzino-online-ordering' ); ?>
		</p>
		<p class="description">
			<?php esc_html_e( 'Guests order completely on your website: they choose dishes, confirm their e-mail address with a code and place the order in the ordering window.', 'eatzino-online-ordering' ); ?>
		</p>
	</div>
	<?php
}

/** Remind the admin until a restaurant is connected. */
function eatzino_oo_admin_notice() {
	$screen = get_current_screen();
	if ( ! current_user_can( 'manage_options' ) || ! $screen || 'plugins' !== $screen->id ) {
		return;
	}
	$settings = eatzino_oo_settings();
	if ( $settings['shop_id'] ) {
		return;
	}
	echo '<div class="notice notice-warning is-dismissible"><p>'
		. esc_html__( 'Eatzino Online Ordering is almost ready:', 'eatzino-online-ordering' )
		. ' <a href="' . esc_url( eatzino_oo_connect_url() ) . '">'
		. esc_html__( 'Connect with Eatzino', 'eatzino-online-ordering' )
		. '</a> – ' . esc_html__( 'log in once and confirm, that’s all.', 'eatzino-online-ordering' ) . '</p></div>';
}
add_action( 'admin_notices', 'eatzino_oo_admin_notice' );
