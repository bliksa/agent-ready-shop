<?php
/**
 * Welcomat Pro admin: the license, the certificate, the return and shipping
 * terms, and the CSV export, all on Welcomat's own admin page.
 *
 * @package Welcomat
 */

defined( 'ABSPATH' ) || exit;

class Welcomat_Pro_Admin {

	/**
	 * Register hooks.
	 */
	public function hooks() {
		add_action( 'admin_init', array( $this, 'handle_license' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_post_welcomat_pro_export_csv', array( $this, 'export_csv' ) );
		add_action( 'welcomat_admin_pro_panel', array( $this, 'render_panel' ) );
		add_action( 'welcomat_admin_traffic_actions', array( $this, 'render_export_button' ) );
	}

	/**
	 * The Pro settings option.
	 */
	public function register_settings() {
		register_setting(
			'welcomat_pro_settings_group',
			Welcomat_Pro::OPTION,
			array( 'sanitize_callback' => array( $this, 'sanitize' ) )
		);
	}

	/**
	 * Sanitize the Pro settings.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public function sanitize( $input ) {
		$input   = is_array( $input ) ? $input : array();
		$days    = trim( (string) ( $input['return_days'] ?? '' ) );
		$rate    = trim( str_replace( ',', '.', (string) ( $input['shipping_rate'] ?? '' ) ) );
		$int     = function ( $key, $default ) use ( $input ) {
			return isset( $input[ $key ] ) && '' !== $input[ $key ] ? min( 60, absint( $input[ $key ] ) ) : $default;
		};
		$out = array(
			'show_badge'    => empty( $input['show_badge'] ) ? 0 : 1,
			'return_days'   => '' === $days ? '' : min( 365, absint( $days ) ),
			'return_fees'   => 'customer' === ( $input['return_fees'] ?? '' ) ? 'customer' : 'free',
			'return_method' => in_array( $input['return_method'] ?? '', array( 'mail', 'store', 'kiosk' ), true ) ? $input['return_method'] : 'mail',
			'shipping_rate' => is_numeric( $rate ) && (float) $rate >= 0 ? wc_format_decimal( $rate, 2 ) : '',
			'handling_min'  => $int( 'handling_min', 0 ),
			'handling_max'  => $int( 'handling_max', 1 ),
			'transit_min'   => $int( 'transit_min', 1 ),
			'transit_max'   => $int( 'transit_max', 5 ),
		);
		$out['handling_max'] = max( $out['handling_min'], $out['handling_max'] );
		$out['transit_max']  = max( $out['transit_min'], $out['transit_max'] );
		return $out;
	}

	/**
	 * Handle license activate/deactivate submissions.
	 */
	public function handle_license() {
		if ( ! isset( $_POST['welcomat_pro_license_action'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'welcomat_pro_license' );

		$action = sanitize_key( wp_unslash( $_POST['welcomat_pro_license_action'] ) );
		if ( 'activate' === $action ) {
			$key = sanitize_text_field( wp_unslash( $_POST['welcomat_pro_license_key'] ?? '' ) );
			update_option( Welcomat_Pro_License::OPTION_KEY, $key, false );
		} elseif ( 'deactivate' === $action ) {
			delete_option( Welcomat_Pro_License::OPTION_KEY );
		}
		Welcomat_Pro_License::flush();
		delete_transient( 'welcomat_health_checks' );

		wp_safe_redirect( admin_url( 'admin.php?page=welcomat' ) );
		exit;
	}

	/**
	 * The CSV export button under the AI-traffic summary.
	 */
	public function render_export_button() {
		if ( ! Welcomat_Pro_License::can( 'an' ) ) {
			return;
		}
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=welcomat_pro_export_csv' ), 'welcomat_pro_export' );
		echo '<p style="margin:.8em 0 0"><a class="button button-secondary" href="' . esc_url( $url ) . '">' . esc_html__( 'Export CSV', 'welcomat-pro' ) . '</a></p>';
	}

	/**
	 * Stream the analytics CSV.
	 */
	public function export_csv() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'welcomat_pro_export' ) || ! Welcomat_Pro_License::can( 'an' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'welcomat-pro' ) );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="welcomat-ai-traffic.csv"' );
		echo Welcomat_Analytics::export_csv(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV text, cells guarded against formula injection.
		exit;
	}

	/**
	 * The Pro panel on Welcomat's admin page.
	 */
	public function render_panel() {
		$is_pro = Welcomat_Pro_License::is_pro();
		$data   = Welcomat_Pro_License::data();
		$key    = Welcomat_Pro_License::key();
		$color  = $is_pro ? '#008a20' : '#c3c4c7';

		echo '<div style="border:1px solid ' . esc_attr( $color ) . ';border-left-width:4px;background:#fff;padding:12px 16px;margin:16px 0;max-width:820px;border-radius:4px">';
		echo '<h2 style="margin-top:0">' . esc_html__( 'Welcomat Pro', 'welcomat-pro' ) . '</h2>';

		if ( $is_pro ) {
			$expires = ! empty( $data['exp'] ) ? date_i18n( get_option( 'date_format' ), $data['exp'] ) : __( 'never', 'welcomat-pro' );
			echo '<p style="margin:.2em 0"><strong style="color:#008a20">' . esc_html__( 'License active.', 'welcomat-pro' ) . '</strong> ';
			printf(
				/* translators: 1: plan, 2: serial, 3: expiry date */
				esc_html__( 'Plan: %1$s · Serial: %2$s · Expires: %3$s', 'welcomat-pro' ),
				'<code>' . esc_html( $data['plan'] ) . '</code>',
				'<code>' . esc_html( $data['serial'] ) . '</code>',
				esc_html( $expires )
			);
			if ( ! empty( $data['domain'] ) && '*' !== $data['domain'] ) {
				/* translators: %s: licensed domain */
				echo ' &middot; ' . sprintf( esc_html__( 'For: %s', 'welcomat-pro' ), '<code>' . esc_html( $data['domain'] ) . '</code>' );
			}
			echo '</p><ul style="margin:.4em 0 .6em 1.4em">';
			foreach ( Welcomat_Pro_License::FEATURES as $code => $label ) {
				$on = Welcomat_Pro_License::can( $code );
				echo '<li style="list-style:disc;color:' . ( $on ? '#1d2327' : '#a7aaad' ) . '">' . esc_html( $label ) . '</li>';
			}
			echo '</ul><form method="post">';
			wp_nonce_field( 'welcomat_pro_license' );
			echo '<input type="hidden" name="welcomat_pro_license_action" value="deactivate">';
			submit_button( __( 'Remove license', 'welcomat-pro' ), 'secondary', 'welcomat_pro_remove', false );
			echo '</form>';
		} else {
			if ( '' !== $key && ! empty( $data['error'] ) ) {
				echo '<div class="notice notice-error inline" style="margin:.5em 0"><p>' . esc_html( $data['error'] ) . '</p></div>';
			}
			echo '<p class="description">' . esc_html__( 'Enter the license key from your purchase.', 'welcomat-pro' ) . '</p>';
			echo '<form method="post" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">';
			wp_nonce_field( 'welcomat_pro_license' );
			echo '<input type="hidden" name="welcomat_pro_license_action" value="activate">';
			echo '<input type="text" name="welcomat_pro_license_key" value="' . esc_attr( $key ) . '" placeholder="XXXXX-XXXXX-XXXXX-…" class="regular-text code" style="min-width:360px;font-family:monospace">';
			submit_button( __( 'Activate', 'welcomat-pro' ), 'primary', 'welcomat_pro_activate', false );
			echo '</form>';
		}

		if ( Welcomat_Pro_License::can( 'cb' ) ) {
			$this->render_certificate();
		}
		if ( Welcomat_Pro_License::can( 'sx' ) || Welcomat_Pro_License::can( 'cb' ) ) {
			$this->render_settings();
		}
		echo '</div>';
	}

	/**
	 * Certificate reference, preview and embed code.
	 */
	private function render_certificate() {
		$embed = Welcomat_Pro_Certificate::embed_html( 'dark' );
		echo '<div style="margin-top:16px;padding-top:14px;border-top:1px solid #e0e0e0">';
		echo '<h3 style="margin:.2em 0">' . esc_html__( 'Agent Ready certificate', 'welcomat-pro' ) . '</h3>';
		printf(
			'<p style="margin:.2em 0">%s <code>%s</code> &middot; <a href="%s" target="_blank" rel="noopener">%s</a></p>',
			esc_html__( 'Reference:', 'welcomat-pro' ),
			esc_html( Welcomat_Pro_Certificate::cert_id() ),
			esc_url( Welcomat_Pro_Certificate::verify_url() ),
			esc_html__( 'Public verification', 'welcomat-pro' )
		);
		echo '<p class="description" style="margin:.2em 0">' . esc_html__( 'The badge shows the score of the live audit the Welcomat service runs on your public store. It cannot be set from here.', 'welcomat-pro' ) . '</p>';
		echo '<p>' . $embed . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_url.
		echo '<textarea readonly class="large-text code" rows="3" style="max-width:640px">' . esc_textarea( $embed ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'Paste it anywhere, or use the shortcode', 'welcomat-pro' ) . ' <code>[agent_ready_badge]</code>.</p>';
		echo '</div>';
	}

	/**
	 * Badge and return/shipping settings.
	 */
	private function render_settings() {
		$s = wp_parse_args( (array) get_option( Welcomat_Pro::OPTION, array() ), Welcomat_Pro::defaults() );
		echo '<div style="margin-top:16px;padding-top:14px;border-top:1px solid #e0e0e0">';
		echo '<form method="post" action="options.php">';
		settings_fields( 'welcomat_pro_settings_group' );
		echo '<table class="form-table" role="presentation">';

		if ( Welcomat_Pro_License::can( 'cb' ) ) {
			echo '<tr><th scope="row">' . esc_html__( 'Badge on the storefront', 'welcomat-pro' ) . '</th><td><label><input type="checkbox" name="welcomat_pro_settings[show_badge]" value="1" ' . checked( $s['show_badge'], 1, false ) . '> ' . esc_html__( 'Show the Agent Ready badge in the corner of every storefront page', 'welcomat-pro' ) . '</label></td></tr>';
		}

		if ( Welcomat_Pro_License::can( 'sx' ) ) {
			$sel = function ( $name, $value, $options ) {
				$html = '<select name="welcomat_pro_settings[' . esc_attr( $name ) . ']">';
				foreach ( $options as $k => $label ) {
					$html .= '<option value="' . esc_attr( $k ) . '"' . selected( $value, $k, false ) . '>' . esc_html( $label ) . '</option>';
				}
				return $html . '</select>';
			};
			$num = function ( $name, $value, $width = 70, $step = '1' ) {
				return '<input type="number" min="0" step="' . esc_attr( $step ) . '" name="welcomat_pro_settings[' . esc_attr( $name ) . ']" value="' . esc_attr( $value ) . '" style="width:' . (int) $width . 'px">';
			};
			$allowed = array(
				'select' => array( 'name' => true ),
				'option' => array( 'value' => true, 'selected' => true ),
				'input'  => array( 'type' => true, 'min' => true, 'step' => true, 'name' => true, 'value' => true, 'style' => true ),
			);

			echo '<tr><th scope="row">' . esc_html__( 'Returns', 'welcomat-pro' ) . '</th><td>';
			echo wp_kses( $num( 'return_days', $s['return_days'] ), $allowed ) . ' ' . esc_html__( 'days to return (0 = no returns; empty = do not state)', 'welcomat-pro' ) . '<br>';
			echo wp_kses( $sel( 'return_fees', $s['return_fees'], array( 'free' => __( 'Free returns', 'welcomat-pro' ), 'customer' => __( 'Customer pays return shipping', 'welcomat-pro' ) ) ), $allowed ) . ' ';
			echo wp_kses( $sel( 'return_method', $s['return_method'], array( 'mail' => __( 'By mail', 'welcomat-pro' ), 'store' => __( 'In store', 'welcomat-pro' ), 'kiosk' => __( 'At a drop-off point', 'welcomat-pro' ) ) ), $allowed );
			echo '</td></tr>';

			echo '<tr><th scope="row">' . esc_html__( 'Shipping', 'welcomat-pro' ) . '</th><td>';
			echo wp_kses( $num( 'shipping_rate', $s['shipping_rate'], 90, '0.01' ), $allowed ) . ' ' . esc_html( get_woocommerce_currency() ) . ' ' . esc_html__( 'standard shipping in your country (0 = free; empty = do not state)', 'welcomat-pro' ) . '<br>';
			echo esc_html__( 'Handling', 'welcomat-pro' ) . ' ' . wp_kses( $num( 'handling_min', $s['handling_min'] ), $allowed ) . '–' . wp_kses( $num( 'handling_max', $s['handling_max'] ), $allowed ) . ' ' . esc_html__( 'days, transit', 'welcomat-pro' ) . ' ' . wp_kses( $num( 'transit_min', $s['transit_min'] ), $allowed ) . '–' . wp_kses( $num( 'transit_max', $s['transit_max'] ), $allowed ) . ' ' . esc_html__( 'days', 'welcomat-pro' );
			echo '<p class="description">' . esc_html__( 'Printed in every product\'s JSON-LD. Enter your real terms: search engines and agents hold you to them.', 'welcomat-pro' ) . '</p>';
			echo '</td></tr>';
		}

		echo '</table>';
		submit_button( __( 'Save Pro settings', 'welcomat-pro' ), 'primary', 'welcomat_pro_save' );
		echo '</form></div>';
	}
}
