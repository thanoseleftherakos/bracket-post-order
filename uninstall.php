<?php
/**
 * Fired when the plugin is uninstalled.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Delete everything the plugin stored on the current site.
 */
function bracket_po_uninstall_site() {
	global $wpdb;

	delete_option( 'bracket_po_settings' );
	delete_option( 'bracket_po_db_version' );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bulk cleanup on uninstall, no caching needed.
	$wpdb->delete( $wpdb->termmeta, [ 'meta_key' => '_bracket_po_order' ] );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bulk cleanup on uninstall.
	$wpdb->query(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_bracket\\_po\\_stale\\_%' OR option_name LIKE '\\_transient\\_timeout\\_bracket\\_po\\_stale\\_%'"
	);
}

if ( is_multisite() ) {
	foreach ( get_sites( [ 'fields' => 'ids', 'number' => 0 ] ) as $bracket_po_site_id ) {
		switch_to_blog( $bracket_po_site_id );
		bracket_po_uninstall_site();
		restore_current_blog();
	}
} else {
	bracket_po_uninstall_site();
}
