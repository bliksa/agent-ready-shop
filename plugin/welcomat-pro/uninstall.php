<?php
/**
 * Uninstall handler: remove Welcomat Pro's options. The free plugin's data stays.
 *
 * @package Welcomat
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'welcomat_pro_settings' );
delete_option( 'welcomat_pro_license_key' );
delete_transient( 'welcomat_pro_update_meta' );
wp_clear_scheduled_hook( 'welcomat_pro_cancel_stale_orders' );
