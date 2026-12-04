<?php
/**
 * Plugin Name:       Welcomat Pro
 * Plugin URI:        https://www.godot.sk/welcomat/
 * Description:       Add-on for Welcomat: agentic checkout API, return policy and shipping details in Product JSON-LD, the Agent Ready certificate and badge, and AI-traffic CSV export.
 * Version:           1.1.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  welcomat, woocommerce
 * Update URI:        https://www.godot.sk/welcomat/
 * Author:            Welcomat
 * Author URI:        https://www.godot.sk/welcomat/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       welcomat-pro
 *
 * WC requires at least: 6.0
 * WC tested up to:      11.3
 *
 * @package Welcomat
 */

defined( 'ABSPATH' ) || exit;

define( 'WELCOMAT_PRO_VERSION', '1.1.0' );
define( 'WELCOMAT_PRO_FILE', __FILE__ );
define( 'WELCOMAT_PRO_DIR', plugin_dir_path( __FILE__ ) );

/**
 * Welcomat Pro: boots on the free plugin's `welcomat_loaded` action, so it
 * never runs without it (WordPress 6.5+ also enforces "Requires Plugins").
 */
final class Welcomat_Pro {

	const OPTION = 'welcomat_pro_settings';

	/**
	 * Default settings. Return and shipping fields are empty until the merchant
	 * fills them in: the JSON-LD must state the store's real terms, never a guess.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'show_badge'       => 0,
			'return_days'      => '',
			'return_fees'      => 'free',
			'return_method'    => 'mail',
			'shipping_rate'    => '',
			'handling_min'     => 0,
			'handling_max'     => 1,
			'transit_min'      => 1,
			'transit_max'      => 5,
		);
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function setting( $key ) {
		$all = wp_parse_args( (array) get_option( self::OPTION, array() ), self::defaults() );
		return array_key_exists( $key, $all ) ? $all[ $key ] : null;
	}

	/**
	 * Load and hook everything.
	 */
	public static function boot() {
		require_once WELCOMAT_PRO_DIR . 'includes/class-welcomat-pro-license.php';
		require_once WELCOMAT_PRO_DIR . 'includes/class-welcomat-pro-certificate.php';
		require_once WELCOMAT_PRO_DIR . 'includes/class-welcomat-pro-checkout.php';
		require_once WELCOMAT_PRO_DIR . 'includes/class-welcomat-pro-schema.php';
		require_once WELCOMAT_PRO_DIR . 'includes/class-welcomat-pro-updater.php';
		require_once WELCOMAT_PRO_DIR . 'includes/class-welcomat-pro-admin.php';

		( new Welcomat_Pro_Certificate() )->hooks();
		( new Welcomat_Pro_Checkout() )->hooks();
		( new Welcomat_Pro_Schema() )->hooks();
		( new Welcomat_Pro_Updater() )->hooks();
		if ( is_admin() ) {
			( new Welcomat_Pro_Admin() )->hooks();
		}

		add_filter( 'welcomat_manifest', array( __CLASS__, 'manifest' ) );
		add_filter( 'welcomat_llms_txt_lines', array( __CLASS__, 'llms_lines' ) );
		add_filter( 'welcomat_score_breakdown', array( __CLASS__, 'score' ) );
	}

	/**
	 * Agent manifest: the checkout endpoints, capabilities and the certificate.
	 *
	 * @param array $manifest Manifest from the free plugin.
	 * @return array
	 */
	public static function manifest( $manifest ) {
		$manifest['edition']     = Welcomat_Pro_License::is_pro() ? 'pro' : 'free';
		$manifest['certificate'] = Welcomat_Pro_Certificate::manifest_data();
		if ( Welcomat_Pro_License::can( 'ck' ) && function_exists( 'wc_get_product' ) ) {
			$ns                                    = WELCOMAT_REST_NAMESPACE;
			$manifest['endpoints']['quote']        = rest_url( $ns . '/quote' );
			$manifest['endpoints']['checkout']     = rest_url( $ns . '/checkout' );
			$manifest['capabilities']['add_to_cart']           = true;
			$manifest['capabilities']['programmatic_checkout'] = true;
		}
		return $manifest;
	}

	/**
	 * llms.txt: tell agents how to buy, before the notes section.
	 *
	 * @param string[] $lines llms.txt lines.
	 * @return string[]
	 */
	public static function llms_lines( $lines ) {
		if ( ! Welcomat_Pro_License::can( 'ck' ) || ! function_exists( 'wc_get_product' ) ) {
			return $lines;
		}
		$ns    = WELCOMAT_REST_NAMESPACE;
		$block = array(
			'## Buying',
			'',
			sprintf( '- [Quote](%s): POST items [{id or sku, quantity}] and an optional shipping address; returns prices, taxes and shipping options', rest_url( $ns . '/quote' ) ),
			sprintf( '- [Checkout](%s): POST the same items with the shopper\'s email; creates an unpaid order and returns its payment link for the shopper', rest_url( $ns . '/checkout' ) ),
			'',
		);
		$at = array_search( '## Notes', $lines, true );
		if ( false === $at ) {
			return array_merge( $lines, $block );
		}
		array_splice( $lines, $at, 0, $block );
		return $lines;
	}

	/**
	 * Setup checklist rows for the Pro features.
	 *
	 * @param array $rows Rows from the free plugin.
	 * @return array
	 */
	public static function score( $rows ) {
		$rows['checkout'] = array( Welcomat_Pro_License::can( 'ck' ) ? 20 : 0, 20, __( 'Agentic checkout', 'welcomat-pro' ) );
		$rows['terms']    = array( ( Welcomat_Pro_License::can( 'sx' ) && Welcomat_Pro_Schema::configured() ) ? 10 : 0, 10, __( 'Return & shipping terms in JSON-LD', 'welcomat-pro' ) );
		return $rows;
	}
}
add_action( 'welcomat_loaded', array( 'Welcomat_Pro', 'boot' ) );

/**
 * Stop the daily sweep of unpaid agent orders when Pro is switched off.
 */
register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'welcomat_pro_cancel_stale_orders' );
	}
);

/**
 * Declare compatibility with WooCommerce High-Performance Order Storage: the
 * checkout creates orders only through wc_create_order() and the order objects.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', WELCOMAT_PRO_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', WELCOMAT_PRO_FILE, true );
		}
	}
);

/**
 * Without the free plugin (older WordPress does not enforce "Requires Plugins"), say so.
 */
add_action(
	'admin_notices',
	function () {
		if ( did_action( 'welcomat_loaded' ) || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>';
		echo esc_html__( 'Welcomat Pro is an add-on: install and activate the free Welcomat plugin too.', 'welcomat-pro' );
		echo '</p></div>';
	}
);
