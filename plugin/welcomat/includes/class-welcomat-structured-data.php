<?php
/**
 * Schema.org JSON-LD structured data + <head> discovery links.
 *
 * @package Welcomat
 */

defined( 'ABSPATH' ) || exit;

class Welcomat_Structured_Data {

	/**
	 * Register hooks.
	 */
	public function hooks() {
		add_action( 'wp_head', array( $this, 'head_links' ), 1 );

		if ( Welcomat_Settings::get( 'enable_json_ld' ) ) {
			add_action( 'wp_head', array( $this, 'product_json_ld' ), 20 );
		}

		// Optionally suppress WooCommerce's own Product schema to avoid duplicates.
		if ( Welcomat_Settings::get( 'disable_wc_schema' ) ) {
			add_filter( 'woocommerce_structured_data_product', '__return_empty_array', 99 );
		}
	}

	/**
	 * Emit discovery <link>/<meta> tags on every page so agents that render
	 * HTML can still find the machine-readable surfaces.
	 */
	public function head_links() {
		$ns = WELCOMAT_REST_NAMESPACE;

		printf(
			'<link rel="alternate" type="application/json" title="Agent product feed" href="%s" />' . "\n",
			esc_url( rest_url( $ns . '/products' ) )
		);
		printf(
			'<link rel="alternate" type="application/json" title="Agent manifest" href="%s" />' . "\n",
			esc_url( home_url( '/.well-known/agent-shop.json' ) )
		);
		printf(
			'<link rel="alternate" type="text/plain" title="llms.txt" href="%s" />' . "\n",
			esc_url( home_url( '/llms.txt' ) )
		);
		printf( '<meta name="ai-agent-api" content="%s" />' . "\n", esc_url( rest_url( $ns . '/manifest' ) ) );
	}

	/**
	 * Output Product JSON-LD on single product pages.
	 *
	 * WooCommerce ships its own product structured data; if you rely on this
	 * one, disable the native output to avoid duplicates (see readme / issues).
	 */
	public function product_json_ld() {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}

		$product = wc_get_product( get_the_ID() );
		if ( ! $product instanceof WC_Product ) {
			return;
		}

		$availability = 'https://schema.org/' . $this->availability( $product );
		$currency     = get_woocommerce_currency();

		$offers = array(
			'@type'         => 'Offer',
			'url'           => get_permalink( $product->get_id() ),
			'priceCurrency' => $currency,
			'price'         => wc_format_decimal( wc_get_price_to_display( $product ), wc_get_price_decimals() ),
			'availability'  => $availability,
			'itemCondition' => 'https://schema.org/NewCondition',
		);

		// A variable product has a price range, not one price.
		if ( $product->is_type( 'variable' ) ) {
			$low  = $product->get_variation_price( 'min', true );
			$high = $product->get_variation_price( 'max', true );
			if ( '' !== $low && $low !== $high ) {
				$offers = array(
					'@type'         => 'AggregateOffer',
					'url'           => get_permalink( $product->get_id() ),
					'priceCurrency' => $currency,
					'lowPrice'      => wc_format_decimal( $low, wc_get_price_decimals() ),
					'highPrice'     => wc_format_decimal( $high, wc_get_price_decimals() ),
					'offerCount'    => count( $product->get_children() ),
					'availability'  => $availability,
				);
			}
		}

		$schema = array(
			'@context'    => 'https://schema.org/',
			'@type'       => 'Product',
			'name'        => $product->get_name(),
			'description' => wp_strip_all_tags( $product->get_short_description() ? $product->get_short_description() : $product->get_description() ),
			'url'         => get_permalink( $product->get_id() ),
			'offers'      => $offers,
		);

		if ( $product->get_sku() ) {
			$schema['sku'] = $product->get_sku();
		}

		if ( method_exists( $product, 'get_global_unique_id' ) && $product->get_global_unique_id() ) {
			$schema['gtin'] = $product->get_global_unique_id();
		}

		// WooCommerce Brands (core since 9.6) or any plugin using the same taxonomy.
		if ( taxonomy_exists( 'product_brand' ) ) {
			$brands = get_the_terms( $product->get_id(), 'product_brand' );
			if ( is_array( $brands ) && $brands ) {
				$schema['brand'] = array(
					'@type' => 'Brand',
					'name'  => $brands[0]->name,
				);
			}
		}

		$image = wp_get_attachment_image_url( $product->get_image_id(), 'full' );
		if ( $image ) {
			$schema['image'] = $image;
		}

		if ( $product->get_review_count() > 0 ) {
			$schema['aggregateRating'] = array(
				'@type'       => 'AggregateRating',
				'ratingValue' => $product->get_average_rating(),
				'reviewCount' => $product->get_review_count(),
			);
		}

		/**
		 * Filter the Product JSON-LD before it is printed. Welcomat Pro adds the
		 * merchant's return policy and shipping details here.
		 *
		 * @param array      $schema  Schema.org Product.
		 * @param WC_Product $product The product.
		 */
		$schema = apply_filters( 'welcomat_product_jsonld', $schema, $product );

		echo "\n" . '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ) . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with <, > and & hex-escaped.
	}

	/**
	 * WC stock status -> schema.org availability leaf.
	 *
	 * @param WC_Product $product Product.
	 * @return string
	 */
	private function availability( $product ) {
		switch ( $product->get_stock_status() ) {
			case 'instock':
				return 'InStock';
			case 'onbackorder':
				return 'BackOrder';
			default:
				return 'OutOfStock';
		}
	}
}
