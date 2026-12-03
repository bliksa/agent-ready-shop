<?php
/**
 * Setup score (0..100): how much of the plugin's agent layer is switched on,
 * derived from the plugin's own configuration. It is a checklist for the
 * merchant. The PUBLIC score on the badge and verification page is measured
 * independently by the Welcomat service's live audit and can differ.
 *
 * @package Welcomat
 */

defined( 'ABSPATH' ) || exit;

class Welcomat_Score {

	/**
	 * Per-signal breakdown => [ points, max, label ].
	 *
	 * @return array<string,array{0:int,1:int,2:string}>
	 */
	public static function breakdown() {
		$json_ld = (bool) Welcomat_Settings::get( 'enable_json_ld' );
		$xml     = (bool) Welcomat_Settings::get( 'enable_xml_feed' );

		$rows = array(
			// WordPress serves "Disallow: /" to everyone while "Discourage search engines" is on.
			'robots' => array( get_option( 'blog_public' ) ? 20 : 0, 20, __( 'AI agent access (robots.txt)', 'welcomat' ) ),
			'llms'   => array( 15, 15, __( 'llms.txt guide', 'welcomat' ) ),
			'schema' => array( $json_ld ? 20 : 0, 20, __( 'Product JSON-LD', 'welcomat' ) ),
			'api'    => array( 25, 25, __( 'Agent product API + manifest', 'welcomat' ) ),
			'feed'   => array( $xml ? 20 : 0, 20, __( 'Product feed (XML)', 'welcomat' ) ),
		);

		/**
		 * Filter the setup checklist. Rows are [ points, max, label ].
		 *
		 * @param array $rows Checklist rows.
		 */
		return apply_filters( 'welcomat_score_breakdown', $rows );
	}

	/**
	 * Total AIO score (0..100).
	 *
	 * @return int
	 */
	public static function value() {
		$total = 0;
		$max   = 0;
		foreach ( self::breakdown() as $row ) {
			$total += (int) $row[0];
			$max   += (int) $row[1];
		}
		return $max > 0 ? (int) round( 100 * $total / $max ) : 0;
	}

	/**
	 * Tier from a score.
	 *
	 * @param int|null $score Optional score, defaults to current.
	 * @return string gold|blue|none
	 */
	public static function tier( $score = null ) {
		$s = ( null === $score ) ? self::value() : (int) $score;
		if ( $s >= 85 ) {
			return 'gold';
		}
		return $s >= 60 ? 'blue' : 'none';
	}
}
