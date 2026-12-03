<?php
/**
 * Return policy and shipping details in the Product JSON-LD.
 *
 * Search engines and shopping agents compare offers on these. They come from the
 * merchant's own settings and are only printed once the merchant has filled them
 * in: stating free returns or a shipping price the store does not offer would be
 * worse than stating nothing.
 *
 * @package Welcomat
 */

defined( 'ABSPATH' ) || exit;

class Welcomat_Pro_Schema {

	/**
	 * Register hooks.
	 */
	public function hooks() {
		add_filter( 'welcomat_product_jsonld', array( $this, 'enrich' ), 10, 2 );
	}

	/**
	 * Has the merchant entered return or shipping terms?
	 *
	 * @return bool
	 */
	public static function configured() {
		return '' !== (string) Welcomat_Pro::setting( 'return_days' ) || '' !== (string) Welcomat_Pro::setting( 'shipping_rate' );
	}

	/**
	 * Add the terms to the Offer (or AggregateOffer).
	 *
	 * @param array      $schema  Product JSON-LD.
	 * @param WC_Product $product Product.
	 * @return array
	 */
	public function enrich( $schema, $product ) {
		if ( ! Welcomat_Pro_License::can( 'sx' ) || empty( $schema['offers'] ) || ! function_exists( 'WC' ) ) {
			return $schema;
		}
		$country = WC()->countries ? WC()->countries->get_base_country() : '';

		$days = Welcomat_Pro::setting( 'return_days' );
		if ( '' !== (string) $days ) {
			$days   = (int) $days;
			$policy = array(
				'@type'             => 'MerchantReturnPolicy',
				'applicableCountry' => $country,
			);
			if ( $days <= 0 ) {
				$policy['returnPolicyCategory'] = 'https://schema.org/MerchantReturnNotPermitted';
			} else {
				$policy['returnPolicyCategory'] = 'https://schema.org/MerchantReturnFiniteReturnWindow';
				$policy['merchantReturnDays']   = $days;
				$methods                        = array(
					'mail'  => 'ReturnByMail',
					'store' => 'ReturnInStore',
					'kiosk' => 'ReturnAtKiosk',
				);
				$method                         = (string) Welcomat_Pro::setting( 'return_method' );
				$policy['returnMethod']         = 'https://schema.org/' . ( $methods[ $method ] ?? 'ReturnByMail' );
				$policy['returnFees']           = 'customer' === Welcomat_Pro::setting( 'return_fees' ) ? 'https://schema.org/ReturnShippingFees' : 'https://schema.org/FreeReturn';
			}
			$schema['offers']['hasMerchantReturnPolicy'] = $policy;
		}

		$rate = Welcomat_Pro::setting( 'shipping_rate' );
		if ( '' !== (string) $rate && ! $product->is_virtual() ) {
			$schema['offers']['shippingDetails'] = array(
				'@type'               => 'OfferShippingDetails',
				'shippingRate'        => array(
					'@type'    => 'MonetaryAmount',
					'value'    => (float) $rate,
					'currency' => get_woocommerce_currency(),
				),
				'shippingDestination' => array(
					'@type'          => 'DefinedRegion',
					'addressCountry' => $country,
				),
				'deliveryTime'        => array(
					'@type'        => 'ShippingDeliveryTime',
					'handlingTime' => array(
						'@type'    => 'QuantitativeValue',
						'minValue' => (int) Welcomat_Pro::setting( 'handling_min' ),
						'maxValue' => (int) Welcomat_Pro::setting( 'handling_max' ),
						'unitCode' => 'DAY',
					),
					'transitTime'  => array(
						'@type'    => 'QuantitativeValue',
						'minValue' => (int) Welcomat_Pro::setting( 'transit_min' ),
						'maxValue' => (int) Welcomat_Pro::setting( 'transit_max' ),
						'unitCode' => 'DAY',
					),
				),
			);
		}
		return $schema;
	}
}
