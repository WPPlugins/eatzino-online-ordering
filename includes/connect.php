<?php
/**
 * "Connect with Eatzino" (1.1.0) and the guided setup on the Overview page.
 *
 * Connect: WordPress → partner.eatzino.com/connect/wordpress (the owner logs in and
 * approves) → back to admin-post.php?action=eatzino_oo_connect with a one-time code
 * → this server swaps the code at api.eatzino.com for the restaurant number.
 * The random "state" ties the answer to the admin who started it.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const EATZINO_OO_CONNECTION = 'eatzino_oo_connection'; // restaurant name/logo from the last connect
const EATZINO_OO_SETUP      = 'eatzino_oo_setup';      // guided setup: which steps are done

/** Saved connection details (name, logo, live …) or an empty array. */
function eatzino_oo_connection() {
	$connection = get_option( EATZINO_OO_CONNECTION, array() );
	return is_array( $connection ) ? $connection : array();
}

/** Allow our own redirect to the Eatzino partner site. */
function eatzino_oo_redirect_hosts( $hosts ) {
	$hosts[] = (string) wp_parse_url( EATZINO_OO_PARTNER_URL, PHP_URL_HOST );
	return $hosts;
}

/** URL of the "Connect with Eatzino" button (starts the flow with a nonce). */
function eatzino_oo_connect_url() {
	return wp_nonce_url( admin_url( 'admin-post.php?action=eatzino_oo_connect_start' ), 'eatzino_oo_connect_start' );
}

/** Step 1: remember a random state for this admin and open partner.eatzino.com. */
function eatzino_oo_connect_start() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'eatzino-online-ordering' ) );
	}
	check_admin_referer( 'eatzino_oo_connect_start' );

	$state = wp_generate_password( 32, false, false );
	set_transient( 'eatzino_oo_state_' . get_current_user_id(), $state, 15 * MINUTE_IN_SECONDS );

	$url = add_query_arg(
		array(
			'site'   => rawurlencode( home_url( '/' ) ),
			'return' => rawurlencode( admin_url( 'admin-post.php?action=eatzino_oo_connect' ) ),
			'state'  => $state,
			'lang'   => eatzino_oo_current_lang(),
		),
		untrailingslashit( EATZINO_OO_PARTNER_URL ) . '/connect/wordpress'
	);

	add_filter( 'allowed_redirect_hosts', 'eatzino_oo_redirect_hosts' );
	wp_safe_redirect( $url );
	exit;
}
add_action( 'admin_post_eatzino_oo_connect_start', 'eatzino_oo_connect_start' );

/** Step 2: back from Eatzino – check the state, swap the code, save the restaurant. */
function eatzino_oo_connect_return() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'eatzino-online-ordering' ) );
	}

	// The state (random, stored for this admin) protects this request instead of a nonce.
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
	$code  = isset( $_GET['eatzino_code'] ) ? sanitize_text_field( wp_unslash( $_GET['eatzino_code'] ) ) : '';
	$error = isset( $_GET['eatzino_error'] ) ? sanitize_key( wp_unslash( $_GET['eatzino_error'] ) ) : '';
	// phpcs:enable

	$key   = 'eatzino_oo_state_' . get_current_user_id();
	$saved = (string) get_transient( $key );
	delete_transient( $key );

	if ( '' === $saved || '' === $state || ! hash_equals( $saved, $state ) ) {
		eatzino_oo_connect_done( 'expired' );
	}
	if ( $error ) {
		eatzino_oo_connect_done( 'cancelled' );
	}

	$response = wp_remote_post(
		untrailingslashit( EATZINO_OO_API_URL ) . '/api/v1/rest/eatzino/wp-connect/exchange',
		array(
			'timeout' => 10,
			'headers' => array(
				'Accept'       => 'application/json',
				'Content-Type' => 'application/json',
			),
			'body'    => wp_json_encode(
				array(
					'code' => $code,
					'site' => home_url( '/' ),
					'lang' => eatzino_oo_current_lang(),
				)
			),
		)
	);
	if ( is_wp_error( $response ) ) {
		eatzino_oo_connect_done( 'network' );
	}
	$body = json_decode( wp_remote_retrieve_body( $response ), true );
	$data = ( is_array( $body ) && ! empty( $body['ok'] ) && ! empty( $body['data']['shop_id'] ) ) ? $body['data'] : null;
	if ( ! $data ) {
		eatzino_oo_connect_done( 'expired' );
	}

	$settings            = eatzino_oo_settings();
	$first               = ! $settings['shop_id'];
	$settings['shop_id'] = absint( $data['shop_id'] );
	// a German restaurant on a WordPress set to English: suggest German for the widget
	if ( $first && '' === $settings['lang'] && isset( $data['lang'] ) && 'de' === $data['lang'] && 'de' !== eatzino_oo_site_lang() ) {
		$settings['lang'] = 'de';
	}
	update_option( EATZINO_OO_OPTION, $settings );

	update_option(
		EATZINO_OO_CONNECTION,
		array(
			'shop_id' => absint( $data['shop_id'] ),
			'name'    => sanitize_text_field( isset( $data['name'] ) ? $data['name'] : '' ),
			'address' => sanitize_text_field( isset( $data['address'] ) ? $data['address'] : '' ),
			'logo'    => esc_url_raw( isset( $data['logo'] ) ? (string) $data['logo'] : '' ),
			'url'     => esc_url_raw( isset( $data['url'] ) ? (string) $data['url'] : '' ),
			'live'    => ! empty( $data['live'] ),
			'at'      => time(),
		),
		false
	);

	$setup = (array) get_option( EATZINO_OO_SETUP, array() );
	if ( $first || empty( $setup ) ) {
		update_option( EATZINO_OO_SETUP, array( 'started' => time() ), false );
	}

	eatzino_oo_flush_cache();
	eatzino_oo_connect_done( 'connected' );
}
add_action( 'admin_post_eatzino_oo_connect', 'eatzino_oo_connect_return' );

/** Back to the Overview with a message. */
function eatzino_oo_connect_done( $result ) {
	wp_safe_redirect( eatzino_oo_admin_url( 'overview', array( 'eatzino-connect' => $result ) ) );
	exit;
}

/** Disconnect: the website stops showing the restaurant (nothing changes in Eatzino). */
function eatzino_oo_disconnect() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'eatzino-online-ordering' ) );
	}
	check_admin_referer( 'eatzino_oo_disconnect' );
	$settings            = eatzino_oo_settings();
	$settings['shop_id'] = 0;
	update_option( EATZINO_OO_OPTION, $settings );
	delete_option( EATZINO_OO_CONNECTION );
	delete_option( EATZINO_OO_SETUP );
	eatzino_oo_flush_cache();
	wp_safe_redirect( eatzino_oo_admin_url( 'settings', array( 'eatzino-connect' => 'disconnected' ) ) );
	exit;
}
add_action( 'admin_post_eatzino_oo_disconnect', 'eatzino_oo_disconnect' );

/* ------------------------------------------------------------ guided setup */

/**
 * The 3 steps on the Overview page: connect · button & language · menu page.
 * Returns null when there is nothing to guide (finished, skipped, or a site that
 * was connected before 1.1.0).
 */
function eatzino_oo_setup_steps( $settings ) {
	$setup = get_option( EATZINO_OO_SETUP, null );
	if ( $settings['shop_id'] && null === $setup ) {
		return null; // connected by hand / before 1.1.0
	}
	$setup = is_array( $setup ) ? $setup : array();
	if ( ! empty( $setup['finished'] ) ) {
		return null;
	}
	$usage = eatzino_oo_usage();
	$steps = array(
		'connect' => (bool) $settings['shop_id'],
		'look'    => ! empty( $setup['look'] ),
		'page'    => ! empty( $setup['page'] ) || (bool) $usage['menu'],
	);
	if ( ! in_array( false, $steps, true ) ) {
		return null;
	}
	return $steps;
}

/** Step 2 form: floating button, position, colour, language. */
function eatzino_oo_setup_look() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'eatzino-online-ordering' ) );
	}
	check_admin_referer( 'eatzino_oo_setup_look' );
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above
	$settings             = eatzino_oo_settings();
	$settings['floating'] = empty( $_POST['floating'] ) ? 0 : 1;
	$settings['position'] = isset( $_POST['position'] ) ? sanitize_key( wp_unslash( $_POST['position'] ) ) : $settings['position'];
	$settings['color']    = isset( $_POST['color'] ) ? sanitize_hex_color( wp_unslash( $_POST['color'] ) ) : $settings['color'];
	$settings['lang']     = isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( $_POST['lang'] ) ) : $settings['lang'];
	// phpcs:enable
	update_option( EATZINO_OO_OPTION, $settings ); // the settings sanitizer checks every value

	$setup         = (array) get_option( EATZINO_OO_SETUP, array() );
	$setup['look'] = time();
	update_option( EATZINO_OO_SETUP, $setup, false );
	wp_safe_redirect( eatzino_oo_admin_url( 'overview' ) . '#eatzino-setup' );
	exit;
}
add_action( 'admin_post_eatzino_oo_setup_look', 'eatzino_oo_setup_look' );

/** Step 3: create and publish a "Menu" page with order button, menu and opening hours. */
function eatzino_oo_setup_page() {
	if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'publish_pages' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'eatzino-online-ordering' ) );
	}
	check_admin_referer( 'eatzino_oo_setup_page' );

	$de      = 'de' === eatzino_oo_current_lang();
	$title   = $de ? 'Speisekarte' : 'Menu';
	$hours   = $de ? 'Öffnungszeiten' : 'Opening hours';
	$content = "<!-- wp:eatzino/order-button /-->\n\n"
		. "<!-- wp:eatzino/menu-list /-->\n\n"
		. '<!-- wp:heading --><h2 class="wp-block-heading">' . esc_html( $hours ) . "</h2><!-- /wp:heading -->\n\n"
		. '<!-- wp:eatzino/hours /-->';

	$page_id = wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => $title,
			'post_content' => $content,
		),
		true
	);
	if ( is_wp_error( $page_id ) ) {
		wp_safe_redirect( eatzino_oo_admin_url( 'overview', array( 'eatzino-page' => 'failed' ) ) );
		exit;
	}

	$setup = get_option( EATZINO_OO_SETUP, null );
	// from the to-do list of a site set up without the guide: don't bring the guide back
	$setup         = is_array( $setup ) ? $setup : array( 'finished' => time() );
	$setup['page'] = absint( $page_id );
	update_option( EATZINO_OO_SETUP, $setup, false );
	eatzino_oo_purge_page_caches();
	wp_safe_redirect( eatzino_oo_admin_url( 'overview', array( 'eatzino-page' => 'created' ) ) );
	exit;
}
add_action( 'admin_post_eatzino_oo_setup_page', 'eatzino_oo_setup_page' );

/** Skip one step ("look" / "page") or the whole guide ("all"). */
function eatzino_oo_setup_skip() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'eatzino-online-ordering' ) );
	}
	check_admin_referer( 'eatzino_oo_setup_skip' );
	$step  = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : '';
	$setup = (array) get_option( EATZINO_OO_SETUP, array() );
	if ( 'all' === $step ) {
		$setup['finished'] = time();
	} elseif ( in_array( $step, array( 'look', 'page' ), true ) ) {
		$setup[ $step ] = 'skipped';
	}
	update_option( EATZINO_OO_SETUP, $setup, false );
	wp_safe_redirect( eatzino_oo_admin_url( 'overview' ) );
	exit;
}
add_action( 'admin_post_eatzino_oo_setup_skip', 'eatzino_oo_setup_skip' );

/** Messages after connect / disconnect / page creation. */
function eatzino_oo_connect_messages() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only picks a message
	$connect = isset( $_GET['eatzino-connect'] ) ? sanitize_key( wp_unslash( $_GET['eatzino-connect'] ) ) : '';
	$page    = isset( $_GET['eatzino-page'] ) ? sanitize_key( wp_unslash( $_GET['eatzino-page'] ) ) : '';
	// phpcs:enable
	$connection = eatzino_oo_connection();
	$messages   = array(
		'connected'    => array(
			'success',
			/* translators: %s: restaurant name */
			sprintf( __( 'Connected to %s. Your website now shows your restaurant.', 'eatzino-online-ordering' ), ! empty( $connection['name'] ) ? $connection['name'] : __( 'your restaurant', 'eatzino-online-ordering' ) ),
		),
		'cancelled'    => array( 'warning', __( 'Connecting was cancelled. Nothing was changed.', 'eatzino-online-ordering' ) ),
		'expired'      => array( 'error', __( 'The connection link expired or was already used. Please click “Connect with Eatzino” again.', 'eatzino-online-ordering' ) ),
		'network'      => array( 'error', __( 'Eatzino could not be reached from this server. Please try again in a moment.', 'eatzino-online-ordering' ) ),
		'disconnected' => array( 'success', __( 'Disconnected. Your website no longer shows the order button. Nothing was changed in Eatzino.', 'eatzino-online-ordering' ) ),
	);
	if ( isset( $messages[ $connect ] ) ) {
		list( $type, $text ) = $messages[ $connect ];
		echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
	}
	if ( 'failed' === $page ) {
		echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'The page could not be created.', 'eatzino-online-ordering' ) . '</p></div>';
	}
}

/** After "Create menu page": where it is and how to put it in the site navigation. */
function eatzino_oo_page_created_notice() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks a message
	if ( ! isset( $_GET['eatzino-page'] ) || 'created' !== sanitize_key( wp_unslash( $_GET['eatzino-page'] ) ) ) {
		return;
	}
	$setup   = (array) get_option( EATZINO_OO_SETUP, array() );
	$page_id = isset( $setup['page'] ) ? absint( $setup['page'] ) : 0;
	if ( ! $page_id || ! get_post( $page_id ) ) {
		return;
	}
	$block = function_exists( 'wp_is_block_theme' ) && call_user_func( 'wp_is_block_theme' ); // WordPress 5.9+
	$nav   = $block ? admin_url( 'site-editor.php?p=%2Fnavigation' ) : admin_url( 'nav-menus.php' );
	?>
	<div class="notice notice-success is-dismissible eatzino-page-notice">
		<p>
			<strong>
				<?php
				/* translators: %s: page title */
				echo esc_html( sprintf( __( 'The page “%s” is online.', 'eatzino-online-ordering' ), get_the_title( $page_id ) ) );
				?>
			</strong>
			<a href="<?php echo esc_url( get_permalink( $page_id ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View page', 'eatzino-online-ordering' ); ?></a> ·
			<a href="<?php echo esc_url( get_edit_post_link( $page_id, 'raw' ) ); ?>"><?php esc_html_e( 'Edit page', 'eatzino-online-ordering' ); ?></a> ·
			<a href="<?php echo esc_url( $nav ); ?>"><?php esc_html_e( 'Add it to your website’s menu', 'eatzino-online-ordering' ); ?></a>
		</p>
	</div>
	<?php
}

/** Overview: the 3-step guide shown until the website is set up. */
function eatzino_oo_setup_card( $settings, $steps ) {
	$order  = array( 'connect', 'look', 'page' );
	$active = '';
	foreach ( $order as $key ) {
		if ( ! $steps[ $key ] ) {
			$active = $key;
			break;
		}
	}
	$number     = array_search( $active, $order, true ) + 1;
	$connection = eatzino_oo_connection();
	$skip       = function ( $step ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=eatzino_oo_setup_skip&step=' . $step ), 'eatzino_oo_setup_skip' );
	};
	$titles     = array(
		'connect' => __( 'Connect your restaurant', 'eatzino-online-ordering' ),
		'look'    => __( 'Choose your order button', 'eatzino-online-ordering' ),
		'page'    => __( 'Add a menu page', 'eatzino-online-ordering' ),
	);
	?>
	<div class="eatzino-setup" id="eatzino-setup">
		<div class="eatzino-setup-head">
			<div>
				<h2><?php esc_html_e( 'Set up online ordering', 'eatzino-online-ordering' ); ?></h2>
				<span>
					<?php
					/* translators: 1: current step, 2: number of steps */
					echo esc_html( sprintf( __( 'Step %1$d of %2$d · about 2 minutes', 'eatzino-online-ordering' ), $number, 3 ) );
					?>
				</span>
			</div>
			<?php if ( $settings['shop_id'] ) : ?>
				<a class="eatzino-todo-link is-muted" href="<?php echo esc_url( $skip( 'all' ) ); ?>"><?php esc_html_e( 'Skip the guide', 'eatzino-online-ordering' ); ?></a>
			<?php endif; ?>
		</div>
		<div class="eatzino-todo-bar"><span style="width:<?php echo esc_attr( (string) (int) round( ( $number - 1 ) / 3 * 100 ) ); ?>%"></span></div>

		<ol class="eatzino-steps">
			<?php foreach ( $order as $i => $key ) : ?>
				<?php $state = $steps[ $key ] ? 'is-done' : ( $key === $active ? 'is-active' : 'is-next' ); ?>
				<li class="<?php echo esc_attr( $state ); ?>">
					<span class="eatzino-step-num" aria-hidden="true"><?php echo esc_html( (string) ( $i + 1 ) ); ?></span>
					<div class="eatzino-step-body">
						<strong><?php echo esc_html( $titles[ $key ] ); ?></strong>

						<?php if ( 'connect' === $key && $steps['connect'] && ! empty( $connection['name'] ) ) : ?>
							<span class="eatzino-step-done"><?php echo esc_html( $connection['name'] ); ?></span>
						<?php endif; ?>

						<?php if ( 'connect' === $key && 'is-active' === $state ) : ?>
							<p><?php esc_html_e( 'Log in with your Eatzino restaurant account and confirm. Your menu, prices and opening hours then come straight from Eatzino – nothing to copy.', 'eatzino-online-ordering' ); ?></p>
							<p>
								<a class="button button-primary button-hero eatzino-connect-btn" href="<?php echo esc_url( eatzino_oo_connect_url() ); ?>"><?php esc_html_e( 'Connect with Eatzino', 'eatzino-online-ordering' ); ?></a>
							</p>
							<p class="description">
								<a href="<?php echo esc_url( untrailingslashit( EATZINO_OO_BASE_URL ) . '/business' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'No Eatzino account yet?', 'eatzino-online-ordering' ); ?></a>
								·
								<a href="<?php echo esc_url( eatzino_oo_admin_url( 'settings' ) ); ?>"><?php esc_html_e( 'Enter your restaurant link by hand', 'eatzino-online-ordering' ); ?></a>
							</p>
						<?php endif; ?>

						<?php if ( 'look' === $key && 'is-active' === $state ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="eatzino-step-form">
								<input type="hidden" name="action" value="eatzino_oo_setup_look" />
								<?php wp_nonce_field( 'eatzino_oo_setup_look' ); ?>
								<label class="eatzino-step-check">
									<input type="checkbox" name="floating" value="1" <?php checked( $settings['floating'], 1 ); ?> />
									<?php esc_html_e( 'Show an “Order online” button in the corner of every page', 'eatzino-online-ordering' ); ?>
								</label>
								<div class="eatzino-step-fields">
									<label>
										<span><?php esc_html_e( 'Corner', 'eatzino-online-ordering' ); ?></span>
										<select name="position">
											<option value="bottom-right" <?php selected( $settings['position'], 'bottom-right' ); ?>><?php esc_html_e( 'Bottom right', 'eatzino-online-ordering' ); ?></option>
											<option value="bottom-left" <?php selected( $settings['position'], 'bottom-left' ); ?>><?php esc_html_e( 'Bottom left', 'eatzino-online-ordering' ); ?></option>
										</select>
									</label>
									<label>
										<span><?php esc_html_e( 'Colour', 'eatzino-online-ordering' ); ?></span>
										<input type="color" name="color" value="<?php echo esc_attr( $settings['color'] ); ?>" />
									</label>
									<label>
										<span><?php esc_html_e( 'Language for guests', 'eatzino-online-ordering' ); ?></span>
										<select name="lang">
											<option value="" <?php selected( $settings['lang'], '' ); ?>><?php esc_html_e( 'Same as this website', 'eatzino-online-ordering' ); ?></option>
											<option value="en" <?php selected( $settings['lang'], 'en' ); ?>>English</option>
											<option value="de" <?php selected( $settings['lang'], 'de' ); ?>>Deutsch</option>
										</select>
									</label>
								</div>
								<p class="eatzino-step-actions">
									<button type="submit" class="button button-primary"><?php esc_html_e( 'Save and continue', 'eatzino-online-ordering' ); ?></button>
									<a class="eatzino-todo-link is-muted" href="<?php echo esc_url( $skip( 'look' ) ); ?>"><?php esc_html_e( 'Skip', 'eatzino-online-ordering' ); ?></a>
								</p>
							</form>
						<?php endif; ?>

						<?php if ( 'page' === $key && 'is-active' === $state ) : ?>
							<p><?php esc_html_e( 'We create the page “Menu” with your order button, your dishes with photos and prices, and your opening hours. Google can read it, and you can edit it like any other page.', 'eatzino-online-ordering' ); ?></p>
							<p class="eatzino-step-actions">
								<a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=eatzino_oo_setup_page' ), 'eatzino_oo_setup_page' ) ); ?>"><?php esc_html_e( 'Create menu page', 'eatzino-online-ordering' ); ?></a>
								<a class="eatzino-todo-link is-muted" href="<?php echo esc_url( $skip( 'page' ) ); ?>"><?php esc_html_e( 'Skip – I’ll place it myself', 'eatzino-online-ordering' ); ?></a>
							</p>
						<?php endif; ?>
					</div>
				</li>
			<?php endforeach; ?>
		</ol>
	</div>
	<?php
}
