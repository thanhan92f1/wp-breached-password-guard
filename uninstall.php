<?php
/**
 * Removes everything the plugin stored when it is deleted from the Plugins screen.
 *
 * On multisite this cleans the site the plugin is deleted from; options of other sites are left alone.
 *
 * @package BreachedPasswordGuard
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'bpguard_settings' );
delete_metadata( 'user', 0, 'bpguard_breached_password', '', true );

global $wpdb;

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off removal of this plugin's transients; there is no API to delete transients by prefix.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_bpguard_range_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_bpguard_range_' ) . '%'
	)
);
