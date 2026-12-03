<?php
/**
 * Uninstall handler: remove the options and cached data the plugin created.
 *
 * @package Welcomat
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'welcomat_settings' );
delete_option( 'welcomat_cache_version' );
delete_option( 'welcomat_analytics' );
delete_transient( 'welcomat_health_checks' );

// Cached API pages, bot-range lists and rate-limit buckets are transients named
// welcomat_*; their names carry hashes, so they are found by prefix.
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off cleanup on uninstall.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_welcomat_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_welcomat_' ) . '%'
	)
);
