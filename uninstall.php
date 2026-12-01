<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * Deletes all custom database tables, options, transients, and scheduled WP-Cron hooks.
 *
 * @package PTI_Link_Health_Auditor
 */

// If uninstall not called from WordPress, then exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Clean up plugin data for a single site.
 *
 * @since 1.0.0
 */
function ptiwebtech2025_lha_uninstall_single_site() {
	global $wpdb;

	$tables = array(
		$wpdb->prefix . 'ptiwebtech2025_lha_references',
		$wpdb->prefix . 'ptiwebtech2025_lha_links',
	);

	foreach ( $tables as $table_name ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table_name ) );
	}

	// Clean up all options used by the plugin.
	delete_option( 'ptiwebtech2025_lha_settings' );
	delete_option( 'ptiwebtech2025_lha_scan_state' );
	delete_option( 'ptiwebtech2025_lha_last_scan_time' );

	// Clean up all transients.
	delete_transient( 'ptiwebtech2025_lha_discovery_cache' );
	delete_transient( 'ptiwebtech2025_lha_cron_lock' );

	// Clear all scheduled WP-Cron events.
	wp_clear_scheduled_hook( 'ptiwebtech2025_lha_scheduled_scan_cron' );
}

if ( is_multisite() ) {
	$ptiwebtech2025_lha_site_ids = get_sites( array( 'fields' => 'ids' ) );
	foreach ( $ptiwebtech2025_lha_site_ids as $ptiwebtech2025_lha_site_id ) {
		switch_to_blog( (int) $ptiwebtech2025_lha_site_id );
		ptiwebtech2025_lha_uninstall_single_site();
		restore_current_blog();
	}
} else {
	ptiwebtech2025_lha_uninstall_single_site();
}
