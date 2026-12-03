<?php
/**
 * Admin UI: dashboard with health checks + settings form.
 *
 * @package Welcomat
 */

defined( 'ABSPATH' ) || exit;

class Welcomat_Admin {

	const CHECK_TRANSIENT = 'welcomat_health_checks';

	/**
	 * Register hooks.
	 */
	public function hooks() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( WELCOMAT_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Add the top-level admin menu.
	 */
	public function menu() {
		add_menu_page(
			__( 'Welcomat', 'welcomat' ),
			__( 'Welcomat', 'welcomat' ),
			'manage_options',
			'welcomat',
			array( $this, 'render' ),
			'dashicons-rest-api',
			58
		);
	}

	/**
	 * Register the settings group.
	 */
	public function register_settings() {
		register_setting(
			'welcomat_settings_group',
			Welcomat_Settings::OPTION,
			array( 'sanitize_callback' => array( 'Welcomat_Settings', 'sanitize' ) )
		);
	}

	/**
	 * Add a Settings link on the plugins list.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public function action_links( $links ) {
		$url = admin_url( 'admin.php?page=welcomat' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'welcomat' ) . '</a>' );
		return $links;
	}

	/**
	 * Run (and cache) the health checks.
	 *
	 * @param bool $force Bypass cache.
	 * @return array[]
	 */
	private function health( $force = false ) {
		if ( ! $force ) {
			$cached = get_transient( self::CHECK_TRANSIENT );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$checks = array();
		$has_wc = class_exists( 'WooCommerce' );

		$checks[] = array(
			'label'  => __( 'WooCommerce active', 'welcomat' ),
			'status' => $has_wc ? 'ok' : 'fail',
			'note'   => $has_wc ? __( 'Detected.', 'welcomat' ) : __( 'Not found — product data will be empty.', 'welcomat' ),
		);

		if ( $has_wc && function_exists( 'wc_get_products' ) ) {
			$count    = wp_count_posts( 'product' );
			$published = isset( $count->publish ) ? (int) $count->publish : 0;
			$checks[]  = array(
				'label'  => __( 'Published products', 'welcomat' ),
				'status' => $published > 0 ? 'ok' : 'warn',
				/* translators: %d: number of published products */
				'note'   => sprintf( _n( '%d product exposed.', '%d products exposed.', $published, 'welcomat' ), $published ),
			);
		}

		list( $llms_ok, $llms_note ) = $this->url_ok( home_url( '/llms.txt' ) );
		$checks[] = array(
			'label'  => 'llms.txt',
			'status' => $llms_ok ? 'ok' : 'warn',
			'note'   => $llms_ok ? __( 'Reachable.', 'welcomat' ) : $llms_note,
		);

		list( $man_ok, $man_note ) = $this->url_ok( home_url( '/.well-known/agent-shop.json' ) );
		$checks[] = array(
			'label'  => '/.well-known/agent-shop.json',
			'status' => $man_ok ? 'ok' : 'warn',
			'note'   => $man_ok ? __( 'Reachable.', 'welcomat' ) : __( 'Not reachable — server may intercept /.well-known/.', 'welcomat' ),
		);

		list( $api_ok, $api_note ) = $this->url_ok( rest_url( WELCOMAT_REST_NAMESPACE . '/products' ) );
		$checks[] = array(
			'label'  => __( 'REST product feed', 'welcomat' ),
			'status' => $api_ok ? 'ok' : 'fail',
			'note'   => $api_ok ? __( 'Responding.', 'welcomat' ) : $api_note,
		);

		// Physical robots.txt overrides the filter.
		$robots_file = ABSPATH . 'robots.txt';
		if ( file_exists( $robots_file ) ) {
			$checks[] = array(
				'label'  => __( 'robots.txt hints', 'welcomat' ),
				'status' => 'warn',
				'note'   => __( 'A physical robots.txt exists; add the AI-agent rules to it manually.', 'welcomat' ),
			);
		}

		// Duplicate-schema warning.
		$conflicts = array();
		if ( defined( 'WPSEO_VERSION' ) ) {
			$conflicts[] = 'Yoast SEO';
		}
		if ( class_exists( 'RankMath' ) ) {
			$conflicts[] = 'Rank Math';
		}
		// Only Welcomat's own block can duplicate theirs; with it off there is nothing to warn about.
		if ( $conflicts && Welcomat_Settings::get( 'enable_json_ld' ) ) {
			$checks[] = array(
				'label'  => __( 'Structured data conflicts', 'welcomat' ),
				'status' => 'warn',
				/* translators: %s: names of SEO plugins */
				'note'   => sprintf( __( '%s also emits Product schema. Disable duplicates below or in that plugin.', 'welcomat' ), implode( ', ', $conflicts ) ),
			);
		}

		set_transient( self::CHECK_TRANSIENT, $checks, 5 * MINUTE_IN_SECONDS );
		return $checks;
	}

	/**
	 * Loopback GET a URL, returning [bool ok, string note].
	 *
	 * @param string $url URL.
	 * @return array{0:bool,1:string}
	 */
	private function url_ok( $url ) {
		$res = wp_remote_get( $url, array(
			'timeout'     => 5,
			'redirection' => 2,
			// The same rule WordPress core applies to its own loopback requests.
			'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core's own filter.
			'headers'     => array( 'User-Agent' => 'Welcomat-HealthCheck/' . WELCOMAT_VERSION ),
		) );
		if ( is_wp_error( $res ) ) {
			return array( false, $res->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		return array( $code >= 200 && $code < 400, 'HTTP ' . $code );
	}

	/**
	 * The Pro panel: Welcomat Pro renders its license and certificate here.
	 * Without Pro, one quiet box says what Pro adds; nothing in this plugin is
	 * locked or limited.
	 */
	private function render_pro_panel() {
		if ( has_action( 'welcomat_admin_pro_panel' ) ) {
			/**
			 * Welcomat Pro renders its license, certificate and settings here.
			 */
			do_action( 'welcomat_admin_pro_panel' );
			return;
		}
		echo '<div style="border:1px solid #c3c4c7;background:#fff;padding:12px 16px;margin:16px 0;max-width:820px;border-radius:4px">';
		echo '<h2 style="margin:.2em 0 .4em">' . esc_html__( 'Welcomat Pro', 'welcomat' ) . '</h2>';
		echo '<p style="margin:.2em 0">' . esc_html__( 'A separate add-on for stores that want agents to buy, not only read:', 'welcomat' ) . '</p>';
		echo '<ul style="margin:.2em 0 .6em 1.4em;list-style:disc">';
		echo '<li>' . esc_html__( 'Agentic checkout: agents price a basket and create a ready-to-pay order through the API.', 'welcomat' ) . '</li>';
		echo '<li>' . esc_html__( 'Return policy and shipping details in your Product JSON-LD, from your own settings.', 'welcomat' ) . '</li>';
		echo '<li>' . esc_html__( 'The Agent Ready certificate and badge, backed by a live audit of your store.', 'welcomat' ) . '</li>';
		echo '<li>' . esc_html__( 'AI-traffic export to CSV.', 'welcomat' ) . '</li>';
		echo '</ul>';
		printf(
			'<p style="margin:.2em 0"><a href="%s" target="_blank" rel="noopener">%s</a></p>',
			esc_url( trailingslashit( WELCOMAT_SERVICE_URL ) . '#pro' ),
			esc_html__( 'About Welcomat Pro', 'welcomat' )
		);
		echo '</div>';
	}

	/**
	 * Render the AIO score + AI traffic dashboard.
	 */
	private function render_dashboard() {
		$score = Welcomat_Score::value();
		$tier  = Welcomat_Score::tier( $score );
		$color = ( 'gold' === $tier ) ? '#0a7d28' : ( ( 'blue' === $tier ) ? '#2271b1' : '#996800' );
		$sum   = Welcomat_Analytics::summary();

		echo '<div style="display:flex;gap:16px;flex-wrap:wrap;margin:16px 0;max-width:820px">';

		// Score card.
		echo '<div style="flex:1;min-width:300px;background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:16px 18px">';
		echo '<h2 style="margin:0 0 4px">' . esc_html__( 'Setup score', 'welcomat' ) . '</h2>';
		echo '<p class="description" style="margin:0 0 10px">' . esc_html__( 'How much of the agent layer is switched on here. What agents actually see from outside is measured by a free audit:', 'welcomat' ) . ' <a href="' . esc_url( add_query_arg( 'audit', rawurlencode( home_url( '/' ) ), trailingslashit( WELCOMAT_SERVICE_URL ) ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'run it now', 'welcomat' ) . '</a>.</p>';
		echo '<div style="display:flex;align-items:center;gap:16px">';
		echo '<div style="width:88px;height:88px;border-radius:50%;border:6px solid ' . esc_attr( $color ) . ';display:flex;flex-direction:column;align-items:center;justify-content:center;flex-shrink:0">';
		echo '<span style="font-size:28px;font-weight:700;color:' . esc_attr( $color ) . '">' . (int) $score . '</span>';
		echo '<span style="font-size:9px;color:#8c8f94;letter-spacing:.05em">/ 100</span></div>';
		echo '<ul style="margin:0;flex:1">';
		foreach ( Welcomat_Score::breakdown() as $row ) {
			$on = $row[0] >= $row[1];
			echo '<li style="list-style:none;display:flex;justify-content:space-between;padding:2px 0">';
			echo '<span><span class="dashicons dashicons-' . ( $on ? 'yes' : 'minus' ) . '" style="color:' . ( $on ? '#008a20' : '#a7aaad' ) . ';vertical-align:-3px"></span> ' . esc_html( $row[2] ) . '</span>';
			echo '<span style="color:#50575e">' . (int) $row[0] . '/' . (int) $row[1] . '</span></li>';
		}
		echo '</ul></div></div>';

		// AI traffic card.
		echo '<div style="flex:1;min-width:300px;background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:16px 18px">';
		echo '<h2 style="margin:0 0 10px">' . esc_html__( 'AI traffic (last 30 days)', 'welcomat' ) . '</h2>';
		if ( $sum['total'] <= 0 ) {
			echo '<p class="description">' . esc_html__( 'No AI-agent visits recorded yet. Data appears here as GPTBot, ClaudeBot, PerplexityBot and AI referrals reach your store.', 'welcomat' ) . '</p>';
		} else {
			echo '<p style="margin:.2em 0"><span style="font-size:26px;font-weight:700;color:#1d2327">' . esc_html( number_format_i18n( $sum['total'] ) ) . '</span> <span style="color:#50575e">' . esc_html__( 'AI hits', 'welcomat' ) . '</span>';
			if ( $sum['verified'] || $sum['spoofed'] ) {
				echo ' &middot; <span style="color:#007017">' . esc_html( number_format_i18n( $sum['verified'] ) ) . ' ' . esc_html__( 'verified', 'welcomat' ) . '</span>';
				if ( $sum['spoofed'] ) {
					echo ' &middot; <span style="color:#b32d2e">' . esc_html( number_format_i18n( $sum['spoofed'] ) ) . ' ' . esc_html__( 'spoofed', 'welcomat' ) . '</span>';
				}
			}
			echo '</p>';
			$agents = array_slice( $sum['agents'], 0, 5, true );
			echo '<table style="width:100%;border-collapse:collapse;margin-top:6px">';
			foreach ( $agents as $label => $n ) {
				echo '<tr><td style="padding:3px 0;font-family:monospace;color:#1d2327">' . esc_html( $label ) . '</td>';
				echo '<td style="padding:3px 0;text-align:right"><span style="background:#edfaef;color:#007017;padding:1px 8px;border-radius:3px;font-weight:600">' . esc_html( number_format_i18n( $n ) ) . '</span></td></tr>';
			}
			echo '</table>';

			// Pages agents read / pages AI cites.
			$this->mini_list( __( 'Top pages read by agents', 'welcomat' ), array_slice( $sum['pages'], 0, 4, true ) );
			$this->mini_list( __( 'Pages cited by AI assistants', 'welcomat' ), array_slice( $sum['cited'], 0, 4, true ) );
			$this->mini_list( __( 'What agents searched for', 'welcomat' ), array_slice( $sum['searches'], 0, 6, true ) );
			$this->mini_list( __( 'Searches that found nothing', 'welcomat' ), array_slice( $sum['misses'], 0, 4, true ) );

			if ( ! empty( $sum['referrals'] ) ) {
				echo '<p style="margin:.8em 0 .2em;color:#50575e">' . esc_html__( 'Referrals from AI assistants:', 'welcomat' ) . '</p>';
				$parts = array();
				foreach ( array_slice( $sum['referrals'], 0, 4, true ) as $label => $n ) {
					$parts[] = esc_html( $label ) . ' (' . esc_html( number_format_i18n( $n ) ) . ')';
				}
				echo '<p style="margin:0 0 .6em">' . implode( ' &middot; ', $parts ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- parts escaped above.
			}

			/**
			 * Actions under the AI-traffic summary (Welcomat Pro adds the CSV export).
			 */
			do_action( 'welcomat_admin_traffic_actions' );
		}
		echo '</div></div>';
	}

	/**
	 * Render a small "label → count" list (paths).
	 *
	 * @param string $title Heading.
	 * @param array  $rows  path => count.
	 */
	private function mini_list( $title, $rows ) {
		if ( empty( $rows ) ) {
			return;
		}
		echo '<p style="margin:.8em 0 .2em;color:#50575e">' . esc_html( $title ) . ':</p>';
		echo '<table style="width:100%;border-collapse:collapse">';
		foreach ( $rows as $path => $n ) {
			echo '<tr><td style="padding:2px 0;font-family:monospace;color:#2271b1;font-size:12px;max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' . esc_html( $path ) . '</td>';
			echo '<td style="padding:2px 0;text-align:right;color:#50575e">' . esc_html( number_format_i18n( $n ) ) . '</td></tr>';
		}
		echo '</table>';
	}

	/**
	 * Render the admin page.
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$force = isset( $_GET['welcomat_recheck'] ) && check_admin_referer( 'welcomat_recheck' );
		if ( $force ) {
			delete_transient( self::CHECK_TRANSIENT );
		}
		$checks   = $this->health( $force );
		$settings = Welcomat_Settings::all();
		$ns       = WELCOMAT_REST_NAMESPACE;

		$colors = array( 'ok' => '#008a20', 'warn' => '#996800', 'fail' => '#b32d2e' );
		$icons  = array( 'ok' => 'yes-alt', 'warn' => 'warning', 'fail' => 'dismiss' );
		?>
		<div class="wrap welcomat-wrap">
			<h1><span class="dashicons dashicons-rest-api" style="font-size:28px;height:28px;width:28px;vertical-align:-4px"></span> <?php esc_html_e( 'Welcomat', 'welcomat' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Surfaces your catalog to AI shopping agents via structured data, a clean API, and discovery files.', 'welcomat' ); ?></p>

			<?php $this->render_dashboard(); ?>

			<?php $this->render_pro_panel(); ?>

			<h2 style="margin-top:1.5em"><?php esc_html_e( 'Health checks', 'welcomat' ); ?>
				<a class="button button-secondary" style="margin-left:8px" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=welcomat&welcomat_recheck=1' ), 'welcomat_recheck' ) ); ?>"><?php esc_html_e( 'Re-run', 'welcomat' ); ?></a>
			</h2>
			<table class="widefat striped" style="max-width:820px">
				<tbody>
				<?php foreach ( $checks as $c ) : ?>
					<tr>
						<td style="width:28px"><span class="dashicons dashicons-<?php echo esc_attr( $icons[ $c['status'] ] ); ?>" style="color:<?php echo esc_attr( $colors[ $c['status'] ] ); ?>"></span></td>
						<td style="width:240px"><strong><?php echo esc_html( $c['label'] ); ?></strong></td>
						<td><?php echo esc_html( $c['note'] ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<h2 style="margin-top:2em"><?php esc_html_e( 'Endpoints', 'welcomat' ); ?></h2>
			<table class="widefat striped" style="max-width:820px">
				<tbody>
				<?php
				$endpoints = array(
					'Manifest'      => home_url( '/.well-known/agent-shop.json' ),
					'llms.txt'      => home_url( '/llms.txt' ),
					'Product feed (JSON)' => rest_url( $ns . '/products' ),
					'OpenAPI spec'  => rest_url( $ns . '/openapi.json' ),
					'Product feed (XML)'  => $settings['enable_xml_feed'] ? home_url( '/agent-shop-feed.xml' ) : null,
				);
				foreach ( $endpoints as $label => $url ) :
					if ( ! $url ) { continue; }
					?>
					<tr>
						<td style="width:240px"><strong><?php echo esc_html( $label ); ?></strong></td>
						<td><a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $url ); ?> <span class="dashicons dashicons-external" style="font-size:14px;height:14px;width:14px;vertical-align:-2px"></span></a></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<h2 style="margin-top:2em"><?php esc_html_e( 'Settings', 'welcomat' ); ?></h2>
			<form method="post" action="options.php">
				<?php settings_fields( 'welcomat_settings_group' ); ?>
				<table class="form-table" role="presentation" style="max-width:820px">
					<tr>
						<th scope="row"><?php esc_html_e( 'Structured data', 'welcomat' ); ?></th>
						<td>
							<label><input type="checkbox" name="welcomat_settings[enable_json_ld]" value="1" <?php checked( $settings['enable_json_ld'] ); ?>> <?php esc_html_e( 'Output Product JSON-LD on product pages', 'welcomat' ); ?></label><br>
							<label><input type="checkbox" name="welcomat_settings[disable_wc_schema]" value="1" <?php checked( $settings['disable_wc_schema'] ); ?>> <?php esc_html_e( 'Suppress WooCommerce native Product schema (avoid duplicates)', 'welcomat' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'AI traffic analytics', 'welcomat' ); ?></th>
						<td>
							<label><input type="checkbox" name="welcomat_settings[enable_analytics]" value="1" <?php checked( $settings['enable_analytics'] ); ?>> <?php esc_html_e( 'Record visits from AI agents and AI-assistant referrals (30-day rolling window)', 'welcomat' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Agentic rate limiting', 'welcomat' ); ?></th>
						<td>
							<label><input type="checkbox" name="welcomat_settings[enable_rate_limit]" value="1" <?php checked( $settings['enable_rate_limit'] ); ?>> <?php esc_html_e( 'Protect the agent API with per-agent token buckets (never throttles the checkout money-path)', 'welcomat' ); ?></label>
							<?php if ( ! Welcomat_Rate_Limiter::persistent() ) : ?>
								<p class="description" style="color:#996800"><?php esc_html_e( 'No persistent object cache detected — limiter will run in degraded mode (MySQL). Add Redis/Memcached for production.', 'welcomat' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Block AI training crawlers', 'welcomat' ); ?></th>
						<td>
							<label><input type="checkbox" name="welcomat_settings[block_training_bots]" value="1" <?php checked( $settings['block_training_bots'] ); ?>> <?php esc_html_e( 'Disallow model-training bots (CCBot, Google-Extended, Bytespider…) in robots.txt while still welcoming shopping agents', 'welcomat' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Product feed (XML)', 'welcomat' ); ?></th>
						<td>
							<label><input type="checkbox" name="welcomat_settings[enable_xml_feed]" value="1" <?php checked( $settings['enable_xml_feed'] ); ?>> <?php esc_html_e( 'Serve a Google Merchant-style feed at /agent-shop-feed.xml', 'welcomat' ); ?></label><br>
							<label><?php esc_html_e( 'Max items in feed:', 'welcomat' ); ?> <input type="number" name="welcomat_settings[feed_max_items]" value="<?php echo esc_attr( $settings['feed_max_items'] ); ?>" min="10" max="5000" step="10" style="width:90px"></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="welcomat_cache_ttl"><?php esc_html_e( 'Feed cache (seconds)', 'welcomat' ); ?></label></th>
						<td>
							<input type="number" id="welcomat_cache_ttl" name="welcomat_settings[cache_ttl]" value="<?php echo esc_attr( $settings['cache_ttl'] ); ?>" min="0" step="60" style="width:120px">
							<p class="description"><?php esc_html_e( '0 disables caching. Cache clears automatically when a product is updated.', 'welcomat' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="welcomat_llms_intro"><?php esc_html_e( 'llms.txt intro', 'welcomat' ); ?></label></th>
						<td><textarea id="welcomat_llms_intro" name="welcomat_settings[llms_intro]" rows="3" class="large-text" placeholder="<?php esc_attr_e( 'Optional custom summary for AI agents…', 'welcomat' ); ?>"><?php echo esc_textarea( $settings['llms_intro'] ); ?></textarea></td>
					</tr>
					<tr>
						<th scope="row"><label for="welcomat_contact_email"><?php esc_html_e( 'Contact e-mail for agents', 'welcomat' ); ?></label></th>
						<td>
							<input type="email" id="welcomat_contact_email" name="welcomat_settings[contact_email]" value="<?php echo esc_attr( $settings['contact_email'] ); ?>" class="regular-text">
							<p class="description"><?php esc_html_e( 'Optional. Published in the agent manifest; leave empty to publish no address.', 'welcomat' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="welcomat_agents"><?php esc_html_e( 'Allowed AI agents', 'welcomat' ); ?></label></th>
						<td>
							<textarea id="welcomat_agents" name="welcomat_settings[allowed_agents]" rows="5" class="large-text code"><?php echo esc_textarea( $settings['allowed_agents'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'One user-agent per line. They get one group in robots.txt that allows the store and keeps them out of the admin, cart, checkout and account pages.', 'welcomat' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
