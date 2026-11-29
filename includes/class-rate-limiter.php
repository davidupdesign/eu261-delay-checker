<?php
/**
 * Per-visitor rate limiting.
 *
 * @package EU261_Delay_Checker
 */

namespace EU261_Delay_Checker;

defined( 'ABSPATH' ) || exit;

/**
 * Fixed-window rate limits stored in transients.
 *
 * Each visitor and bucket gets a counter that resets when its window ends.
 * The visitor is identified by an MD5 of their IP, so no IP address is stored.
 * Without a persistent object cache, transients live in the options table and
 * two simultaneous requests can both pass; that is acceptable for abuse
 * protection on a small site.
 */
final class Rate_Limiter {

	/**
	 * Bucket => [ max requests, window in seconds ].
	 */
	public const LIMITS = array(
		'airports' => array( 60, 60 ),
		'check'    => array( 10, 60 ),
		'flight'   => array( 5, 3600 ),
	);

	/**
	 * Counts a request and says whether it is allowed.
	 *
	 * @param string $bucket Which limit to apply: a key of LIMITS.
	 * @return bool False when the visitor is over the limit.
	 */
	public function hit( string $bucket ): bool {
		/**
		 * Filters the rate limits.
		 *
		 * @param array $limits Bucket => [ max requests, window in seconds ].
		 */
		$limits = apply_filters( 'eu261dc_rate_limits', self::LIMITS );

		if ( ! isset( $limits[ $bucket ] ) ) {
			return true;
		}

		[ $max, $window ] = $limits[ $bucket ];

		$key   = 'eu261dc_rl_' . $bucket . '_' . md5( self::client_ip() );
		$now   = time();
		$state = get_transient( $key );

		if ( ! is_array( $state ) || $state['reset'] <= $now ) {
			$state = array(
				'count' => 0,
				'reset' => $now + (int) $window,
			);
		}

		if ( $state['count'] >= $max ) {
			return false;
		}

		++$state['count'];
		set_transient( $key, $state, max( 1, $state['reset'] - $now ) );

		return true;
	}

	/**
	 * The visitor's IP address.
	 *
	 * Uses REMOTE_ADDR only: forwarded headers are easy to fake. Sites behind a
	 * trusted proxy or CDN can supply the real IP through the filter.
	 */
	public static function client_ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		/**
		 * Filters the IP address used for rate limiting.
		 *
		 * @param string $ip The REMOTE_ADDR value.
		 */
		return (string) apply_filters( 'eu261dc_client_ip', $ip );
	}
}
