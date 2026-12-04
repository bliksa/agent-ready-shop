<?php
/**
 * Plugin Name:       Welcomat
 * Plugin URI:        https://www.godot.sk/welcomat/
 * Description:       Makes a WooCommerce store readable for AI shopping agents: llms.txt, an agent manifest, a product API with OpenAPI, a product feed, Product JSON-LD, AI-agent rules in robots.txt and local AI-traffic analytics.
 * Version:           1.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Welcomat
 * Author URI:        https://www.godot.sk/welcomat/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       welcomat
 *
 * WC requires at least: 6.0
 * WC tested up to:      11.3
 *
 * @package Welcomat
 */

defined( 'ABSPATH' ) || exit;

define( 'WELCOMAT_VERSION', '1.1.0' );
define( 'WELCOMAT_FILE', __FILE__ );
define( 'WELCOMAT_DIR', plugin_dir_path( __FILE__ ) );
define( 'WELCOMAT_URL', plugin_dir_url( __FILE__ ) );
define( 'WELCOMAT_REST_NAMESPACE', 'agent-shop/v1' );
// The public Welcomat site: the admin page links to its audit and to Pro. Nothing is
// fetched from it by this plugin. Override in wp-config.php if you self-host the audit.
if ( ! defined( 'WELCOMAT_SERVICE_URL' ) ) {
	define( 'WELCOMAT_SERVICE_URL', 'https://www.godot.sk/welcomat' );
}

require_once WELCOMAT_DIR . 'includes/class-welcomat-settings.php';
require_once WELCOMAT_DIR . 'includes/class-welcomat-score.php';
require_once WELCOMAT_DIR . 'includes/class-welcomat-bot-verify.php';
require_once WELCOMAT_DIR . 'includes/class-welcomat-analytics.php';
require_once WELCOMAT_DIR . 'includes/class-welcomat-rate-limiter.php';
require_once WELCOMAT_DIR . 'includes/class-welcomat-discovery.php';
require_once WELCOMAT_DIR . 'includes/class-welcomat-rest-api.php';
require_once WELCOMAT_DIR . 'includes/class-welcomat-structured-data.php';
require_once WELCOMAT_DIR . 'includes/class-welcomat-admin.php';

/**
 * Boot the plugin once all plugins (incl. WooCommerce) are loaded.
 */
function welcomat_bootstrap() {
	( new Welcomat_Discovery() )->hooks();
	( new Welcomat_REST_API() )->hooks();
	( new Welcomat_Structured_Data() )->hooks();
	( new Welcomat_Analytics() )->hooks();
	( new Welcomat_Rate_Limiter() )->hooks();

	if ( is_admin() ) {
		( new Welcomat_Admin() )->hooks();
	}

	/**
	 * Fires when Welcomat has registered its hooks. Add-ons boot here.
	 */
	do_action( 'welcomat_loaded' );
}
add_action( 'plugins_loaded', 'welcomat_bootstrap' );

/**
 * Declare compatibility with WooCommerce High-Performance Order Storage.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', WELCOMAT_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', WELCOMAT_FILE, true );
		}
	}
);

/**
 * Admin notice when WooCommerce is missing. The plugin still serves
 * site-level discovery files, but product data will be empty.
 */
add_action(
	'admin_notices',
	function () {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		// Only where it helps: the plugin list and Welcomat's own page.
		if ( class_exists( 'WooCommerce' ) || ! current_user_can( 'activate_plugins' ) || ! $screen || ! in_array( $screen->id, array( 'plugins', 'toplevel_page_welcomat' ), true ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>';
		echo esc_html__( 'Welcomat is active, but WooCommerce was not detected. Discovery files are served, but the product feed will be empty until WooCommerce is installed.', 'welcomat' );
		echo '</p></div>';
	}
);
