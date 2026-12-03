<?php
/**
 * Welcomat Pro license: offline validation (Ed25519, asymmetric).
 *
 * License keys are self-describing tokens that validate entirely offline (no
 * phone-home). A key encodes version, plan, expiry, feature set, a serial and
 * (optionally) the store domain it is bound to, signed with the vendor's Ed25519 PRIVATE key. This plugin ships only the
 * PUBLIC key and verifies the signature via libsodium, so distributing the
 * plugin publicly does not let anyone forge keys.
 *
 * @package Welcomat
 */

defined( 'ABSPATH' ) || exit;

class Welcomat_Pro_License {

	const OPTION_KEY = 'welcomat_pro_license_key';

	/**
	 * Ed25519 PUBLIC verification key (raw 32 bytes, base64). Safe to ship —
	 * the matching PRIVATE key lives only on the Welcomat server, so a
	 * plugin download cannot forge keys. Generated 2026-12; the private half is not in this repository.
	 */
	const PUBLIC_KEY = 'PK8Wj560qWETvCROAFkyUM9TFUgp+alU8jSWoJy1qNc=';

	/**
	 * Premium feature codes => human labels.
	 */
	const FEATURES = array(
		'ck' => 'Agentic checkout (quote & order API)',
		'sx' => 'Return policy & shipping details in Product JSON-LD',
		'cb' => 'Agent Ready certificate & badge',
		'an' => 'AI-traffic CSV export',
		'au' => 'Automatic updates of Welcomat Pro',
	);

	/**
	 * In-request cache of the validated license.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * The stored (raw) license key.
	 *
	 * @return string
	 */
	public static function key() {
		return trim( (string) get_option( self::OPTION_KEY, '' ) );
	}

	/**
	 * Validated license data for the stored key (cached per request).
	 *
	 * @return array
	 */
	public static function data() {
		if ( null === self::$cache ) {
			self::$cache = self::validate( self::key() );
		}
		return self::$cache;
	}

	/**
	 * Clear the request cache (after the key changes).
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * Is there a currently-valid Pro license?
	 *
	 * @return bool
	 */
	public static function is_pro() {
		$d = self::data();
		return ! empty( $d['valid'] );
	}

	/**
	 * Does the active license unlock a given premium feature?
	 *
	 * @param string $feature Feature code (see FEATURES).
	 * @return bool
	 */
	public static function can( $feature ) {
		$d = self::data();
		if ( empty( $d['valid'] ) ) {
			return false;
		}
		if ( '*' === $d['features'] ) {
			return true;
		}
		return in_array( $feature, (array) $d['features'], true );
	}

	/**
	 * Validate a license key, returning a structured result.
	 *
	 * @param string $key License key (any grouping/case).
	 * @return array{valid:bool,plan?:string,exp?:int,features?:mixed,serial?:string,error?:string,expired?:bool}
	 */
	public static function validate( $key ) {
		$key = self::normalize( $key );
		if ( '' === $key ) {
			return array( 'valid' => false, 'error' => __( 'No license key entered.', 'welcomat-pro' ) );
		}

		if ( ! function_exists( 'sodium_crypto_sign_verify_detached' ) ) {
			return array( 'valid' => false, 'error' => __( 'PHP sodium extension is required to validate licenses.', 'welcomat-pro' ) );
		}

		$blob = self::base32_decode( $key );
		if ( false === $blob || false === strpos( $blob, "\x1f" ) ) {
			return array( 'valid' => false, 'error' => __( 'Malformed license key.', 'welcomat-pro' ) );
		}

		list( $payload, $sig ) = explode( "\x1f", $blob, 2 );
		$pubkey = base64_decode( self::PUBLIC_KEY, true );
		if ( false === $pubkey || SODIUM_CRYPTO_SIGN_BYTES !== strlen( $sig ) || SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES !== strlen( $pubkey ) ) {
			return array( 'valid' => false, 'error' => __( 'Invalid license key.', 'welcomat-pro' ) );
		}
		if ( ! sodium_crypto_sign_verify_detached( $sig, $payload, $pubkey ) ) {
			return array( 'valid' => false, 'error' => __( 'Invalid license key (signature mismatch).', 'welcomat-pro' ) );
		}

		$parts = explode( '|', $payload );
		if ( count( $parts ) < 5 || 'v1' !== $parts[0] ) {
			return array( 'valid' => false, 'error' => __( 'Unsupported license format.', 'welcomat-pro' ) );
		}

		list( , $plan, $exp, $feat, $serial ) = $parts;

		$exp_ts = 0;
		if ( '0' !== $exp ) {
			$exp_ts = strtotime( $exp . ' 23:59:59' );
			if ( $exp_ts && time() > $exp_ts ) {
				return array(
					'valid'   => false,
					'expired' => true,
					'plan'    => $plan,
					'exp'     => $exp_ts,
					/* translators: %s: expiry date (YYYYMMDD) */
					'error'   => sprintf( __( 'License expired on %s.', 'welcomat-pro' ), $exp ),
				);
			}
		}

		// Optional 6th field: the store this key was sold for.
		$bound = isset( $parts[5] ) ? strtolower( trim( $parts[5] ) ) : '';
		if ( '' !== $bound && '*' !== $bound && ! self::domain_matches( $bound, self::site_domain() ) ) {
			return array(
				'valid'  => false,
				'plan'   => $plan,
				'domain' => $bound,
				/* translators: 1: licensed domain, 2: this site's domain */
				'error'  => sprintf( __( 'This license is issued for %1$s and cannot be used on %2$s.', 'welcomat-pro' ), $bound, self::site_domain() ),
			);
		}

		$features = ( '*' === $feat ) ? '*' : array_values( array_filter( explode( ',', $feat ) ) );

		return array(
			'valid'    => true,
			'plan'     => $plan,
			'exp'      => $exp_ts,
			'features' => $features,
			'serial'   => $serial,
			'domain'   => ( '' === $bound ) ? '*' : $bound,
		);
	}

	/**
	 * This site's domain: host only, lower-case, no www.
	 *
	 * @return string
	 */
	public static function site_domain() {
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		return preg_replace( '/^www\./', '', $host );
	}

	/**
	 * Does a license bound to $bound cover $site? Exact host match, plus local
	 * development hosts so a store can be built before it goes live.
	 *
	 * @param string $bound Domain in the license.
	 * @param string $site  This site's domain.
	 * @return bool
	 */
	private static function domain_matches( $bound, $site ) {
		if ( $bound === $site ) {
			return true;
		}
		// Only addresses no public store can have: a public IP is a real shop
		// reached without a domain name and must carry its own key.
		$ip       = trim( $site, '[]' );
		$is_ip    = (bool) filter_var( $ip, FILTER_VALIDATE_IP );
		$is_local = 'localhost' === $site || (bool) preg_match( '/\.(test|local|localhost|invalid)$/', $site )
			|| ( $is_ip && ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) );
		return (bool) apply_filters( 'welcomat_license_domain_matches', $is_local, $bound, $site );
	}

	/**
	 * Normalize a key to the base32 alphabet.
	 *
	 * @param string $key Raw key.
	 * @return string
	 */
	private static function normalize( $key ) {
		return preg_replace( '/[^A-Z2-7]/', '', strtoupper( (string) $key ) );
	}

	/**
	 * RFC 4648 base32 decode (no padding required).
	 *
	 * @param string $str Base32 string.
	 * @return string|false
	 */
	private static function base32_decode( $str ) {
		$alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
		$str      = self::normalize( $str );
		$bits     = '';
		for ( $i = 0, $n = strlen( $str ); $i < $n; $i++ ) {
			$v = strpos( $alphabet, $str[ $i ] );
			if ( false === $v ) {
				return false;
			}
			$bits .= str_pad( decbin( $v ), 5, '0', STR_PAD_LEFT );
		}
		$out = '';
		foreach ( str_split( $bits, 8 ) as $byte ) {
			if ( 8 === strlen( $byte ) ) {
				$out .= chr( bindec( $byte ) );
			}
		}
		return $out;
	}
}
