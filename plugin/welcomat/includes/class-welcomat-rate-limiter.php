<?php
/**
 * Rate limiting for the agentic REST layer.
 *
 * Design principles:
 *  - A 429 is an instruction ("wait N seconds"), never a bare rejection.
 *  - Checkout gets the largest budget, and a logged-in customer is never throttled.
 *  - Per (client, class) token buckets. The full budget goes only to what the
 *    site can verify: a crawler whose IP is in its operator's published ranges,
 *    or a logged-in user. Anything a client merely claims about itself (an agent
 *    id, an unchecked signature or Authorization header, the User-Agent) is
 *    ignored, or changing it would buy a fresh budget.
 *  - Unverified clients share one bucket per IP address.
 *  - Buckets live in a persistent object cache; MySQL transients are a loudly
 *    flagged degraded fallback only.
 *  - Circuit breaker applies to `discovery` only, never cart/checkout.
 *
 * @package Welcomat
 */

defined( 'ABSPATH' ) || exit;

class Welcomat_Rate_Limiter {

	const GROUP = 'welcomat_rl';

	/**
	 * Verified-tier budgets per class: [ limit/min, burst ].
	 * Starting points — tune to observed P99. Filterable via `welcomat_rate_limits`.
	 */
	private function limits() {
		return apply_filters( 'welcomat_rate_limits', array(
			'discovery' => array( 'limit' => 300, 'burst' => 400 ),
			'cart'      => array( 'limit' => 60,  'burst' => 90 ),
			'checkout'  => array( 'limit' => 600, 'burst' => 600 ),
		) );
	}

	/** Anonymous / unidentified traffic gets a fraction of the budget. */
	const ANON_FACTOR = 0.2;

	/** Circuit breaker (discovery only). */
	const CB_THRESHOLD = 5;   // consecutive 429s before tripping.
	const CB_BASE      = 60;  // base open seconds (exponential reopen).

	/** Stashed headers for the successful-response filter. */
	private $applied = null;

	/**
	 * Register hooks.
	 */
	public function hooks() {
		if ( ! Welcomat_Settings::get( 'enable_rate_limit' ) ) {
			return;
		}
		add_filter( 'rest_pre_dispatch', array( $this, 'maybe_limit' ), 10, 3 );
		add_filter( 'rest_post_dispatch', array( $this, 'attach_headers' ), 10, 3 );
	}

	/**
	 * Advertised limits for the manifest (verified tier).
	 *
	 * @return array
	 */
	public function advertised_limits() {
		$out = array();
		foreach ( $this->limits() as $class => $b ) {
			$out[ $class ] = array(
				'limit_per_min'  => $b['limit'],
				'burst'          => $b['burst'],
				'anonymous_pct'  => (int) ( self::ANON_FACTOR * 100 ),
			);
		}
		return $out;
	}

	/**
	 * Middleware: enforce the bucket for our namespace before dispatch.
	 *
	 * @param mixed           $result  Short-circuit result (null = continue).
	 * @param WP_REST_Server  $server  Server.
	 * @param WP_REST_Request $request Request.
	 * @return mixed
	 */
	public function maybe_limit( $result, $server, $request ) {
		if ( null !== $result ) {
			return $result; // Something already handled it.
		}
		$route = $request->get_route();
		if ( 0 !== strpos( ltrim( $route, '/' ), WELCOMAT_REST_NAMESPACE . '/' ) ) {
			return $result; // Not our namespace.
		}
		// Never limit an authenticated site admin testing the API.
		if ( current_user_can( 'manage_options' ) ) {
			return $result;
		}

		$class = $this->classify( $route );

		// A logged-in customer finishing a purchase is never held up.
		if ( 'checkout' === $class && $this->in_the_money( $request ) ) {
			return $result;
		}

		list( $agent_id, $verified ) = $this->identify( $request );

		// Circuit breaker (discovery only).
		if ( 'discovery' === $class ) {
			$brk = $this->cache_get( 'brk:' . $agent_id );
			if ( is_array( $brk ) && ! empty( $brk['until'] ) && $brk['until'] > time() ) {
				$b = $this->limit_for( $class, $verified );
				return $this->deny( $class, $b['limit'], 0, $brk['until'] - time(), $brk['until'] );
			}
		}

		$budget = $this->limit_for( $class, $verified );
		$bucket = $this->consume( $agent_id, $class, $budget );

		if ( ! $bucket['ok'] ) {
			if ( 'discovery' === $class ) {
				$this->trip_breaker( $agent_id );
			}
			$reset = time() + $bucket['retry_after'];
			return $this->deny( $class, $budget['limit'], 0, $bucket['retry_after'], $reset );
		}

		// Allowed — reset breaker streak and stash success headers.
		if ( 'discovery' === $class ) {
			$this->cache_delete( 'cb:' . $agent_id );
		}
		$this->applied = array(
			'route'     => $route,
			'limit'     => $budget['limit'],
			'remaining' => (int) floor( $bucket['tokens'] ),
			'reset'     => time() + (int) ceil( ( $budget['burst'] - $bucket['tokens'] ) / max( 0.001, $budget['limit'] / 60 ) ),
			'scope'     => $class,
		);
		return $result;
	}

	/**
	 * Add X-RateLimit-* headers to successful responses on our namespace.
	 *
	 * @param WP_REST_Response $response Response.
	 * @param WP_REST_Server   $server   Server.
	 * @param WP_REST_Request  $request  Request.
	 * @return WP_REST_Response
	 */
	public function attach_headers( $response, $server, $request ) {
		if ( $this->applied && $response instanceof WP_REST_Response && $this->applied['route'] === $request->get_route() ) {
			$response->header( 'X-RateLimit-Limit', $this->applied['limit'] );
			$response->header( 'X-RateLimit-Remaining', $this->applied['remaining'] );
			$response->header( 'X-RateLimit-Reset', $this->applied['reset'] );
			$response->header( 'X-RateLimit-Scope', $this->applied['scope'] );
		}
		return $response;
	}

	/**
	 * Build a readable 429 (Retry-After + rate headers + problem+json w/ scope).
	 *
	 * @param string $scope       Rate-limit class.
	 * @param int    $limit       Budget.
	 * @param int    $remaining   Remaining.
	 * @param int    $retry_after Seconds.
	 * @param int    $reset       Reset unix ts.
	 * @return WP_REST_Response
	 */
	private function deny( $scope, $limit, $remaining, $retry_after, $reset ) {
		$retry_after = max( 1, (int) $retry_after );
		$body = array(
			'type'   => home_url( '/errors/too-many-requests' ),
			'title'  => 'Too Many Requests',
			'detail' => sprintf( '%s budget exceeded. Retry after %ds.', ucfirst( $scope ), $retry_after ),
			'scope'  => $scope,
		);
		$response = new WP_REST_Response( $body, 429 );
		$response->header( 'Content-Type', 'application/problem+json; charset=' . get_option( 'blog_charset' ) );
		$response->header( 'Retry-After', $retry_after );
		$response->header( 'X-RateLimit-Limit', $limit );
		$response->header( 'X-RateLimit-Remaining', max( 0, (int) $remaining ) );
		$response->header( 'X-RateLimit-Reset', (int) $reset );
		$response->header( 'X-RateLimit-Scope', $scope );
		return $response;
	}

	/**
	 * Map a route to its rate-limit class.
	 *
	 * @param string $route REST route.
	 * @return string discovery|cart|checkout
	 */
	private function classify( $route ) {
		if ( preg_match( '#/checkout/?$#', $route ) ) {
			return 'checkout';
		}
		if ( preg_match( '#/(quote|cart)/?$#', $route ) ) {
			return 'cart';
		}
		return 'discovery';
	}

	/**
	 * Is this a checkout the site has authenticated? Only a logged-in user
	 * counts: headers, cookies and mandates a client sends are not checked
	 * here, so they cannot exempt anyone. A payment integration that does verify
	 * a mandate can say so through the filter.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	private function in_the_money( $request ) {
		return (bool) apply_filters( 'welcomat_rate_limit_in_the_money', is_user_logged_in(), $request );
	}

	/**
	 * Resolve [ client_id, verified ]. Verified = a logged-in user, or a crawler
	 * whose IP matches its operator's published ranges.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array{0:string,1:bool}
	 */
	private function identify( $request ) {
		if ( is_user_logged_in() ) {
			return array( 'u_' . get_current_user_id(), true );
		}

		// Behind a reverse proxy or CDN, REMOTE_ADDR is the proxy: supply the real
		// address from the header your proxy sets through this filter.
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0';
		$ip = (string) apply_filters( 'welcomat_client_ip', $ip );
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

		// A crawler whose IP is confirmed against its operator's published ranges
		// earns the verified tier; a spoofed one stays anonymous.
		$label = '';
		foreach ( Welcomat_Analytics::AGENTS as $needle => $canon ) {
			if ( false !== stripos( $ua, $needle ) ) {
				$label = $canon;
				break;
			}
		}
		if ( $label && 'verified' === Welcomat_Bot_Verify::status( $label, $ip ) ) {
			return array( 'bot_' . substr( md5( $label . '|' . $ip ), 0, 12 ), true );
		}

		return array( 'anon_' . substr( md5( $ip ), 0, 12 ), false );
	}

	/**
	 * Tier-adjusted [limit, burst] for a class.
	 *
	 * @param string $class    Class.
	 * @param bool   $verified Verified tier.
	 * @return array{limit:int,burst:int}
	 */
	private function limit_for( $class, $verified ) {
		$all = $this->limits();
		$b   = $all[ $class ] ?? $all['discovery'];
		$f   = $verified ? 1.0 : self::ANON_FACTOR;
		return array(
			'limit' => max( 1, (int) round( $b['limit'] * $f ) ),
			'burst' => max( 1, (int) round( $b['burst'] * $f ) ),
		);
	}

	/**
	 * Token-bucket consume of 1 token.
	 *
	 * @param string $agent_id Agent id.
	 * @param string $class    Class.
	 * @param array  $budget   [limit, burst].
	 * @return array{ok:bool,tokens:float,retry_after:int}
	 */
	private function consume( $agent_id, $class, $budget ) {
		$key   = 'rl:' . $agent_id . ':' . $class;
		$now   = microtime( true );
		$rate  = $budget['limit'] / 60.0; // tokens per second.
		$state = $this->cache_get( $key );
		if ( ! is_array( $state ) ) {
			$state = array( 'tokens' => (float) $budget['burst'], 'last' => $now );
		}

		$elapsed = max( 0.0, $now - (float) $state['last'] );
		$tokens  = min( (float) $budget['burst'], (float) $state['tokens'] + $elapsed * $rate );

		if ( $tokens < 1.0 ) {
			$retry = (int) ceil( ( 1.0 - $tokens ) / max( 0.001, $rate ) );
			$this->cache_set( $key, array( 'tokens' => $tokens, 'last' => $now ), 120 );
			return array( 'ok' => false, 'tokens' => $tokens, 'retry_after' => $retry );
		}

		$tokens -= 1.0;
		$this->cache_set( $key, array( 'tokens' => $tokens, 'last' => $now ), 120 );
		return array( 'ok' => true, 'tokens' => $tokens, 'retry_after' => 0 );
	}

	/**
	 * Trip / escalate the discovery circuit breaker for an agent.
	 *
	 * @param string $agent_id Agent id.
	 */
	private function trip_breaker( $agent_id ) {
		$streak = (int) $this->cache_get( 'cb:' . $agent_id ) + 1;
		$this->cache_set( 'cb:' . $agent_id, $streak, 120 );
		if ( $streak < self::CB_THRESHOLD ) {
			return;
		}
		$trips = (int) $this->cache_get( 'cbn:' . $agent_id ) + 1;
		$open  = min( 600, self::CB_BASE * ( 2 ** min( 4, $trips - 1 ) ) ); // exponential reopen, capped 10m.
		$this->cache_set( 'cbn:' . $agent_id, $trips, HOUR_IN_SECONDS );
		$this->cache_set( 'brk:' . $agent_id, array( 'until' => time() + $open ), $open );
	}

	// --- Storage abstraction (persistent object cache preferred) ---

	/** True when a real persistent object cache is present. */
	public static function persistent() {
		return function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache();
	}

	private function cache_get( $key ) {
		if ( self::persistent() ) {
			$v = wp_cache_get( $key, self::GROUP );
			return ( false === $v ) ? null : $v;
		}
		$v = get_transient( self::GROUP . '_' . md5( $key ) );
		return ( false === $v ) ? null : $v;
	}

	private function cache_set( $key, $value, $ttl ) {
		if ( self::persistent() ) {
			wp_cache_set( $key, $value, self::GROUP, $ttl );
			return;
		}
		set_transient( self::GROUP . '_' . md5( $key ), $value, $ttl );
	}

	private function cache_delete( $key ) {
		if ( self::persistent() ) {
			wp_cache_delete( $key, self::GROUP );
			return;
		}
		delete_transient( self::GROUP . '_' . md5( $key ) );
	}
}
