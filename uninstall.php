<?php
// Runs when the plugin is deleted in WordPress: remove its settings and cached data.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'eatzino_oo_settings' );
delete_option( 'eatzino_oo_todo' );
delete_option( 'eatzino_oo_connection' );
delete_option( 'eatzino_oo_setup' );

global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- no API to delete transients by prefix
$wpdb->query(
	"DELETE FROM {$wpdb->options}
	 WHERE option_name LIKE '\\_transient\\_eatzino\\_oo\\_%'
	    OR option_name LIKE '\\_transient\\_timeout\\_eatzino\\_oo\\_%'"
);
