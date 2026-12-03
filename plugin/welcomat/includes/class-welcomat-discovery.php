<?php
/**
 * Discovery surfaces: /llms.txt, /.well-known/agent-shop.json, robots.txt,
 * and a Google Merchant-style XML product feed.
 *
 * @package Welcomat
 */

defined( 'ABSPATH' ) || exit;

class Welcomat_Discovery {

	/**
	 * Register hooks.
	 */
	public function hooks() {
		add_action( 'init', array( $this, 'serve_virtual_files' ) );
		add_filter( 'robots_txt', array( $this, 'robots_txt' ), 10, 2 );
	}

	/**
	 * Intercept requests for virtual root-level files.
	 */
	public function serve_virtual_files() {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = untrailingslashit( wp_parse_url( $uri, PHP_URL_PATH ) ?? '' );

		switch ( $path ) {
			case '/llms.txt':
				$this->output( 'text/plain; charset=utf-8', $this->llms_txt() );
				break;
			case '/.well-known/agent-shop.json':
			case '/agent-shop.json':
				$this->output( 'application/json; charset=utf-8', wp_json_encode( self::get_manifest(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
				break;
			case '/agent-shop-feed.xml':
				if ( Welcomat_Settings::get( 'enable_xml_feed' ) ) {
					$this->output( 'application/xml; charset=utf-8', $this->cached_xml_feed() );
				}
				break;
		}
	}

	/**
	 * Emit a virtual file and stop.
	 *
	 * @param string $content_type HTTP content type.
	 * @param string $body         Response body.
	 */
	private function output( $content_type, $body ) {
		if ( headers_sent() ) {
			return;
		}
		status_header( 200 );
		header( 'Content-Type: ' . $content_type );
		header( 'X-Robots-Tag: index, follow' );
		header( 'Cache-Control: public, max-age=3600' );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pre-built feed body.
		exit;
	}

	/**
	 * The machine-readable site manifest (also served at the REST /manifest route).
	 *
	 * @return array
	 */
	public static function get_manifest() {
		$has_wc = function_exists( 'wc_get_products' );
		$ns     = WELCOMAT_REST_NAMESPACE;

		$endpoints = array(
			'manifest'   => rest_url( $ns . '/manifest' ),
			'products'   => rest_url( $ns . '/products' ),
			'product'    => rest_url( $ns . '/products/{id}' ),
			'search'     => add_query_arg( 'search', '{query}', rest_url( $ns . '/products' ) ),
			'categories' => rest_url( $ns . '/categories' ),
			'openapi'    => rest_url( $ns . '/openapi.json' ),
			'store_api_cart'     => $has_wc ? rest_url( 'wc/store/v1/cart' ) : null,
			'store_api_checkout' => $has_wc ? rest_url( 'wc/store/v1/checkout' ) : null,
		);
		if ( Welcomat_Settings::get( 'enable_xml_feed' ) ) {
			$endpoints['product_feed_xml'] = home_url( '/agent-shop-feed.xml' );
		}

		$manifest = array(
			'name'        => get_bloginfo( 'name' ),
			'description' => get_bloginfo( 'description' ),
			'url'         => home_url( '/' ),
			'generator'   => 'agent-ready-shop/' . WELCOMAT_VERSION,
			'language'    => get_bloginfo( 'language' ),
			'commerce'    => array(
				'platform' => $has_wc ? 'woocommerce' : 'unknown',
				'currency' => $has_wc ? get_woocommerce_currency() : null,
				'enabled'  => $has_wc,
			),
			'capabilities' => array(
				'browse_products'       => $has_wc,
				'search_products'       => $has_wc,
				'read_inventory'        => $has_wc,
				'read_pricing'          => $has_wc,
				'add_to_cart'           => false,
				'programmatic_checkout' => false,
			),
			'endpoints'     => $endpoints,
			'rate_limits'   => Welcomat_Settings::get( 'enable_rate_limit' ) ? ( new Welcomat_Rate_Limiter() )->advertised_limits() : null,
			'documentation' => home_url( '/llms.txt' ),
			'policies'      => self::policies(),
			// Published only when the merchant enters an address for agents.
			'contact'       => Welcomat_Settings::get( 'contact_email' ) ? array( 'email' => Welcomat_Settings::get( 'contact_email' ) ) : null,
		);

		/**
		 * Filter the agent manifest before it is served. Welcomat Pro adds its
		 * checkout endpoints and certificate here.
		 *
		 * @param array $manifest The manifest array.
		 */
		return apply_filters( 'welcomat_manifest', $manifest );
	}

	/**
	 * Resolve known policy page URLs.
	 *
	 * @return array
	 */
	private static function policies() {
		$policies = array(
			'privacy' => function_exists( 'get_privacy_policy_url' ) ? ( get_privacy_policy_url() ?: null ) : null,
		);

		if ( function_exists( 'wc_get_page_id' ) ) {
			$terms_id = (int) get_option( 'woocommerce_terms_page_id' );
			if ( $terms_id > 0 ) {
				$policies['terms'] = get_permalink( $terms_id ) ?: null;
			}
		}

		return array_filter( $policies );
	}

	/**
	 * Build the llms.txt body (follows the llms.txt convention: H1, summary
	 * blockquote, then link sections).
	 *
	 * @return string
	 */
	private function llms_txt() {
		$name  = get_bloginfo( 'name' );
		$desc  = get_bloginfo( 'description' );
		$intro = trim( (string) Welcomat_Settings::get( 'llms_intro' ) );
		$ns    = WELCOMAT_REST_NAMESPACE;

		$lines   = array();
		$lines[] = '# ' . $name;
		$lines[] = '';
		$lines[] = '> ' . ( $desc ? $desc : 'Online shop. Product data is available to AI agents in structured form.' );
		$lines[] = '';
		if ( $intro ) {
			$lines[] = $intro;
		} else {
			$lines[] = 'This store is optimized for AI shopping agents. Product, pricing, and';
			$lines[] = 'availability data is available as JSON. Prefer the API endpoints below over';
			$lines[] = 'scraping HTML.';
		}
		$lines[] = '';
		$lines[] = '## Machine-readable endpoints';
		$lines[] = '';
		$lines[] = sprintf( '- [Agent manifest](%s): capabilities and endpoint index (JSON)', home_url( '/.well-known/agent-shop.json' ) );
		$lines[] = sprintf( '- [OpenAPI spec](%s): formal API description', rest_url( $ns . '/openapi.json' ) );
		$lines[] = sprintf( '- [Product feed](%s): all products with price, stock, SKU, GTIN', rest_url( $ns . '/products' ) );
		$lines[] = sprintf( '- [Product search](%s): full-text search', add_query_arg( 'search', 'QUERY', rest_url( $ns . '/products' ) ) );
		$lines[] = sprintf( '- [Categories](%s): product taxonomy', rest_url( $ns . '/categories' ) );
		if ( Welcomat_Settings::get( 'enable_xml_feed' ) ) {
			$lines[] = sprintf( '- [Google product feed](%s): RSS 2.0 / Merchant format', home_url( '/agent-shop-feed.xml' ) );
		}
		$lines[] = '';

		if ( function_exists( 'wc_get_products' ) ) {
			$lines[] = '## Cart & checkout';
			$lines[] = '';
			$lines[] = sprintf( '- [Cart API](%s): WooCommerce Store API (add/update/remove items)', rest_url( 'wc/store/v1/cart' ) );
			$lines[] = sprintf( '- [Checkout API](%s): WooCommerce Store API checkout', rest_url( 'wc/store/v1/checkout' ) );
			$lines[] = '';
		}

		$policies = self::policies();
		if ( $policies ) {
			$lines[] = '## Policies';
			$lines[] = '';
			foreach ( $policies as $label => $url ) {
				$lines[] = sprintf( '- [%s policy](%s)', ucfirst( $label ), $url );
			}
			$lines[] = '';
		}

		$lines[] = '## Notes';
		$lines[] = '';
		$lines[] = '- Prices include the store currency in each product object.';
		$lines[] = '- Availability values map to schema.org: InStock, OutOfStock, OnBackOrder.';
		$lines[] = '- Respect robots.txt and rate limits. Identify your agent in the User-Agent header.';
		$lines[] = '';


		/**
		 * Filter the llms.txt lines before they are served.
		 *
		 * @param string[] $lines One line per entry.
		 */
		$lines = apply_filters( 'welcomat_llms_txt_lines', $lines );
		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * The feed loads every product, so it is kept for the feed-cache time. The
	 * cache version changes when a product or the settings are saved.
	 *
	 * @return string
	 */
	private function cached_xml_feed() {
		$ttl = (int) Welcomat_Settings::get( 'cache_ttl' );
		if ( $ttl <= 0 ) {
			return $this->xml_feed();
		}
		$key  = 'welcomat_xml_' . get_option( 'welcomat_cache_version', 1 );
		$body = get_transient( $key );
		if ( ! is_string( $body ) ) {
			$body = $this->xml_feed();
			set_transient( $key, $body, $ttl );
		}
		return $body;
	}

	/**
	 * Text for an XML element. Product texts hold HTML entities such as &nbsp;
	 * that XML does not define, so they are decoded first and re-escaped for XML.
	 *
	 * @param string $text Text, possibly with HTML.
	 * @return string
	 */
	private static function xml_text( $text ) {
		$text = html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return htmlspecialchars( $text, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Build a Google Merchant-style RSS 2.0 product feed.
	 *
	 * @return string
	 */
	private function xml_feed() {
		$max = (int) Welcomat_Settings::get( 'feed_max_items' );


		$xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml .= '<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0">' . "\n";
		$xml .= "  <channel>\n";
		$xml .= '    <title>' . self::xml_text( get_bloginfo( 'name' ) ) . "</title>\n";
		$xml .= '    <link>' . esc_url( home_url( '/' ) ) . "</link>\n";
		$xml .= '    <description>' . self::xml_text( get_bloginfo( 'description' ) ) . "</description>\n";

		if ( function_exists( 'wc_get_products' ) ) {
			$products = wc_get_products( array(
				'status' => 'publish',
				'limit'  => $max,
				'return' => 'objects',
			) );
			$currency = get_woocommerce_currency();

			foreach ( $products as $product ) {
				if ( ! $product->is_visible() || post_password_required( $product->get_id() ) ) {
					continue;
				}
				$price = $product->get_price();
				if ( '' === $price ) {
					continue;
				}
				$image        = wp_get_attachment_image_url( $product->get_image_id(), 'full' );
				$availability = $product->is_in_stock() ? 'in_stock' : 'out_of_stock';
				if ( 'onbackorder' === $product->get_stock_status() ) {
					$availability = 'backorder';
				}

				$xml .= "    <item>\n";
				$xml .= '      <g:id>' . self::xml_text( $product->get_sku() ?: (string) $product->get_id() ) . "</g:id>\n";
				$xml .= '      <g:title>' . self::xml_text( $product->get_name() ) . "</g:title>\n";
				$xml .= '      <g:description>' . self::xml_text( $product->get_short_description() ?: $product->get_description() ) . "</g:description>\n";
				$xml .= '      <g:link>' . esc_url( get_permalink( $product->get_id() ) ) . "</g:link>\n";
				if ( $image ) {
					$xml .= '      <g:image_link>' . esc_url( $image ) . "</g:image_link>\n";
				}
				$xml .= '      <g:availability>' . esc_html( $availability ) . "</g:availability>\n";
				$xml .= '      <g:price>' . esc_html( wc_format_decimal( $price, 2 ) . ' ' . $currency ) . "</g:price>\n";
				$xml .= "      <g:condition>new</g:condition>\n";
				if ( method_exists( $product, 'get_global_unique_id' ) && $product->get_global_unique_id() ) {
					$xml .= '      <g:gtin>' . self::xml_text( $product->get_global_unique_id() ) . "</g:gtin>\n";
				}
				$xml .= "    </item>\n";
			}
		}

		$xml .= "  </channel>\n</rss>\n";
		return $xml;
	}

	/**
	 * Append discovery hints and one explicit group for AI agents to the
	 * robots.txt WordPress generates.
	 *
	 * Agents named in a group of their own ignore the `User-agent: *` group, so
	 * the group repeats that group's rules (WordPress's, WooCommerce's and other
	 * plugins') and adds the pages a shopping agent has no business in (cart,
	 * checkout, account, add-to-cart links) next to `Allow: /`.
	 * A physical robots.txt file replaces this output entirely; the admin page
	 * says so.
	 *
	 * @param string $output Existing robots.txt output.
	 * @param bool   $public Whether the site is public.
	 * @return string
	 */
	public function robots_txt( $output, $public ) {
		if ( ! $public ) {
			return $output;
		}

		$block_training = (bool) Welcomat_Settings::get( 'block_training_bots' );
		$training       = self::training_bots();
		$agents         = array();
		foreach ( (array) apply_filters( 'welcomat_allowed_agents', Welcomat_Settings::allowed_agents() ) as $agent ) {
			if ( '*' === $agent || ( $block_training && in_array( $agent, $training, true ) ) ) {
				continue; // the wildcard group belongs to WordPress; blocked bots get their own group.
			}
			$agents[] = $agent;
		}

		$ns      = WELCOMAT_REST_NAMESPACE;
		$output .= "\n# --- Welcomat: AI shopping agents ---\n";
		$output .= '# Agent manifest: ' . home_url( '/.well-known/agent-shop.json' ) . "\n";
		$output .= '# LLM guide: ' . home_url( '/llms.txt' ) . "\n";
		$output .= '# Product API: ' . rest_url( $ns . '/products' ) . "\n";

		if ( $agents ) {
			$output .= "\n";
			foreach ( $agents as $agent ) {
				$output .= 'User-agent: ' . $agent . "\n";
			}
			$output .= "Allow: /\n";
			list( $disallow, $allow ) = self::wildcard_rules( $output );
			foreach ( array_unique( array_merge( $disallow, self::private_paths() ) ) as $path ) {
				$output .= 'Disallow: ' . $path . "\n";
			}
			foreach ( $allow as $path ) {
				$output .= 'Allow: ' . $path . "\n";
			}
		}

		// Disallow AI *training* crawlers while still welcoming shopping agents.
		if ( $block_training ) {
			$output .= "\n# AI training crawlers: no model training on this store\n";
			foreach ( $training as $bot ) {
				$output .= 'User-agent: ' . $bot . "\n";
			}
			$output .= "Disallow: /\n";
		}

		return $output . "# --- end Welcomat ---\n";
	}

	/**
	 * The Disallow and Allow paths of the `User-agent: *` group(s) in robots.txt.
	 *
	 * @param string $robots robots.txt text.
	 * @return array{0:string[],1:string[]} Disallowed paths, allowed paths (other than "/").
	 */
	private static function wildcard_rules( $robots ) {
		$disallow = array();
		$allow    = array();
		$in_star  = false;
		$in_rules = false;
		foreach ( preg_split( '/\r\n|\r|\n/', $robots ) as $line ) {
			$line = trim( preg_replace( '/#.*$/', '', $line ) );
			if ( ! preg_match( '/^([A-Za-z-]+)\s*:\s*(.*)$/', $line, $m ) ) {
				continue;
			}
			$field = strtolower( $m[1] );
			$value = trim( $m[2] );
			if ( 'user-agent' === $field ) {
				// Consecutive User-agent lines open one group; one after rules opens the next.
				$in_star  = ( $in_rules ? false : $in_star ) || '*' === $value;
				$in_rules = false;
				continue;
			}
			if ( 'disallow' === $field || 'allow' === $field ) {
				$in_rules = true;
				if ( $in_star && '' !== $value && '/' !== $value ) {
					if ( 'disallow' === $field ) {
						$disallow[] = $value;
					} else {
						$allow[] = $value;
					}
				}
			}
		}
		return array( array_values( array_unique( $disallow ) ), array_values( array_unique( $allow ) ) );
	}

	/**
	 * Paths an agent should not crawl: the admin, and the store's cart, checkout
	 * and account pages (an agent buys through the API, not through these).
	 *
	 * @return string[]
	 */
	private static function private_paths() {
		$paths = array( '/wp-admin/', '/*?add-to-cart=', '/*?*add-to-cart=' );
		if ( function_exists( 'wc_get_page_id' ) ) {
			$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
			foreach ( array( 'cart', 'checkout', 'myaccount' ) as $page ) {
				$id   = wc_get_page_id( $page );
				$link = $id > 0 ? get_permalink( $id ) : '';
				$path = $link ? (string) wp_parse_url( $link, PHP_URL_PATH ) : '';
				// Only pretty paths: on plain permalinks the page is "/?page_id=…".
				if ( '' !== $path && '/' !== $path && $path !== $home ) {
					$paths[] = trailingslashit( $path );
				}
			}
		}
		return array_values( array_unique( (array) apply_filters( 'welcomat_robots_private_paths', $paths ) ) );
	}

	/**
	 * Crawlers used primarily for LLM training / dataset collection.
	 *
	 * @return string[]
	 */
	public static function training_bots() {
		return apply_filters( 'welcomat_training_bots', array( 'CCBot', 'Google-Extended', 'Applebot-Extended', 'Bytespider', 'GPTBot', 'ClaudeBot', 'Meta-ExternalAgent' ) );
	}
}
