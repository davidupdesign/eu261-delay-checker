<?php
/**
 * AviationStack client.
 *
 * @package EU261_Delay_Checker
 */

namespace EU261_Delay_Checker;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Looks up a flight's route and arrival delay on AviationStack.
 *
 * The browser never calls AviationStack: it calls our REST route, and this
 * class calls the API from the server, so the key stays secret (the same idea
 * as a Next.js route handler acting as a backend-for-frontend). Responses are
 * cached in transients and calls are throttled, because the free plan allows
 * 100 requests a month and one per minute.
 */
final class Flight_Api_Client {

	public const ENDPOINT      = 'https://api.aviationstack.com/v1/flights';
	public const THROTTLE_KEY  = 'eu261dc_aviationstack_throttle';
	public const BUDGET_OPTION = 'eu261dc_lookup_budget';
	public const EXHAUSTED_KEY = 'eu261dc_lookup_exhausted';

	/**
	 * API requests the site may spend per calendar month. The free plan allows
	 * 100; the rest is headroom for testing. Filterable for paid plans.
	 */
	public const DEFAULT_MONTHLY_BUDGET = 90;

	/**
	 * HTTP status our REST route returns for each failure code. Provider-side
	 * problems map to 5xx so the browser never sees a misleading 401.
	 */
	private const STATUS = array(
		'eu261dc_lookup_not_found'    => 404,
		'eu261dc_lookup_unauthorized' => 502,
		'eu261dc_lookup_quota'        => 503,
		'eu261dc_lookup_too_old'      => 422,
		'eu261dc_lookup_bad_response' => 502,
		'eu261dc_lookup_unavailable'  => 502,
	);

	/**
	 * AviationStack access key.
	 *
	 * @var string
	 */
	private string $api_key;

	/**
	 * Creates the client.
	 *
	 * @param string $api_key AviationStack access key; empty disables lookups.
	 */
	public function __construct( string $api_key ) {
		$this->api_key = $api_key;
	}

	/**
	 * Whether a key is configured.
	 */
	public function is_configured(): bool {
		return '' !== $this->api_key;
	}

	/**
	 * Looks up a flight on a date.
	 *
	 * @param string $flight_iata Flight number, e.g. "LH2557".
	 * @param string $date        Flight date, Y-m-d.
	 * @return array|WP_Error Normalized flight (see normalize()) or an error safe to show visitors.
	 */
	public function lookup( string $flight_iata, string $date ): array|WP_Error {
		// The free plan only has current flights, so an older date would waste a request.
		if ( ! self::is_recent( $date, wp_date( 'Y-m-d' ) ) ) {
			return $this->to_result( self::failure( 'eu261dc_lookup_too_old' ) );
		}

		$cache_key = 'eu261dc_flight_' . md5( $flight_iata . '|' . $date );
		$cached    = get_transient( $cache_key );

		if ( is_array( $cached ) ) {
			return $this->to_result( $cached );
		}

		// Site-wide quota protection: stop once the provider has said the month's
		// quota is used up, or once this site's own monthly budget is spent.
		if ( get_transient( self::EXHAUSTED_KEY ) || ! $this->spend_from_budget() ) {
			return $this->to_result( self::failure( 'eu261dc_lookup_quota' ) );
		}

		// The provider allows one request a minute on the free plan.
		if ( get_transient( self::THROTTLE_KEY ) ) {
			return new WP_Error( 'eu261dc_lookup_busy', Messages::lookup_error( 'eu261dc_lookup_busy' ), array( 'status' => 429 ) );
		}
		set_transient( self::THROTTLE_KEY, 1, MINUTE_IN_SECONDS );

		$url = add_query_arg(
			array(
				'access_key'  => rawurlencode( $this->api_key ),
				'flight_iata' => rawurlencode( $flight_iata ),
			),
			self::ENDPOINT
		);

		$response = wp_remote_get( $url, array( 'timeout' => 10 ) );

		if ( is_wp_error( $response ) ) {
			// The WP_Error may contain the URL, and with it the key, so it is not passed on.
			$parsed = array(
				'ok'   => false,
				'code' => 'eu261dc_lookup_unavailable',
			);
		} else {
			$parsed = self::parse_response(
				(int) wp_remote_retrieve_response_code( $response ),
				(string) wp_remote_retrieve_body( $response ),
				$date,
				$flight_iata
			);
		}

		if ( ! $parsed['ok'] && 'eu261dc_lookup_quota' === $parsed['code'] ) {
			// No point asking again until the provider's quota resets on the 1st.
			set_transient( self::EXHAUSTED_KEY, 1, max( HOUR_IN_SECONDS, strtotime( 'first day of next month 00:00 UTC' ) - time() ) );
		}

		set_transient( $cache_key, $parsed, self::cache_ttl( $parsed ) );

		return $this->to_result( $parsed );
	}

	/**
	 * Whether a flight date is today or yesterday, the only dates the free plan covers.
	 *
	 * @param string $date  Flight date, Y-m-d.
	 * @param string $today Today's date in the site's timezone, Y-m-d.
	 */
	public static function is_recent( string $date, string $today ): bool {
		$yesterday = gmdate( 'Y-m-d', (int) strtotime( $today . ' 00:00 UTC -1 day' ) );

		return $date >= $yesterday && $date <= $today;
	}

	/**
	 * Requests left this month.
	 *
	 * @param array  $state  Stored budget: [ 'month' => 'Y-m', 'used' => int ].
	 * @param string $month  Current month, Y-m.
	 * @param int    $budget Monthly budget.
	 */
	public static function budget_left( array $state, string $month, int $budget ): int {
		$used = ( $state['month'] ?? '' ) === $month ? (int) ( $state['used'] ?? 0 ) : 0;

		return max( 0, $budget - $used );
	}

	/**
	 * Counts one request against this month's budget.
	 *
	 * @return bool False when the budget is already spent.
	 */
	private function spend_from_budget(): bool {
		$month = gmdate( 'Y-m' );
		$state = get_option( self::BUDGET_OPTION, array() );
		$state = is_array( $state ) ? $state : array();

		/**
		 * Filters how many AviationStack requests the site may make per month.
		 *
		 * @param int $budget Requests per calendar month.
		 */
		$budget = (int) apply_filters( 'eu261dc_monthly_lookup_budget', self::DEFAULT_MONTHLY_BUDGET );

		$left = self::budget_left( $state, $month, $budget );
		if ( $left < 1 ) {
			return false;
		}

		update_option(
			self::BUDGET_OPTION,
			array(
				'month' => $month,
				'used'  => $budget - $left + 1,
			),
			false
		);

		return true;
	}

	/**
	 * Interprets an AviationStack response. Pure, so it is unit-tested.
	 *
	 * Failures carry only a code: nothing from the provider's body is passed
	 * on, so nothing it echoes back (such as the key) can reach a visitor.
	 *
	 * @param int    $http_code   HTTP status code.
	 * @param string $body        Response body.
	 * @param string $date        The requested flight date, Y-m-d.
	 * @param string $flight_iata The requested flight number, e.g. "LH400".
	 * @return array{ok: true, flight: array}|array{ok: false, code: string}
	 */
	public static function parse_response( int $http_code, string $body, string $date, string $flight_iata = '' ): array {
		$json = json_decode( $body, true );

		if ( is_array( $json ) && isset( $json['error']['code'] ) ) {
			$error = (string) $json['error']['code'];

			if ( in_array( $error, array( 'invalid_access_key', 'missing_access_key', 'inactive_user' ), true ) ) {
				return self::failure( 'eu261dc_lookup_unauthorized' );
			}
			if ( in_array( $error, array( 'usage_limit_reached', 'rate_limit_reached' ), true ) ) {
				return self::failure( 'eu261dc_lookup_quota' );
			}
			return self::failure( 'eu261dc_lookup_bad_response' );
		}

		if ( 401 === $http_code || 403 === $http_code ) {
			return self::failure( 'eu261dc_lookup_unauthorized' );
		}
		if ( 429 === $http_code ) {
			return self::failure( 'eu261dc_lookup_quota' );
		}
		if ( $http_code < 200 || $http_code >= 300 || ! is_array( $json ) || ! isset( $json['data'] ) || ! is_array( $json['data'] ) ) {
			return self::failure( 'eu261dc_lookup_bad_response' );
		}

		$on_date = array_values(
			array_filter(
				$json['data'],
				static fn( $record ) => is_array( $record ) && ( $record['flight_date'] ?? '' ) === $date
			)
		);

		if ( ! $on_date ) {
			return self::failure( 'eu261dc_lookup_not_found' );
		}

		// The response also lists the flight's codeshares (the same plane sold
		// under other airlines' numbers), so prefer the number the visitor typed.
		$record = $on_date[0];
		foreach ( $on_date as $candidate ) {
			if ( strtoupper( (string) ( $candidate['flight']['iata'] ?? '' ) ) === strtoupper( $flight_iata ) ) {
				$record = $candidate;
				break;
			}
		}

		return array(
			'ok'     => true,
			'flight' => self::normalize( $record ),
		);
	}

	/**
	 * Maps one AviationStack flight record to the fields the checker uses.
	 *
	 * @param array $record One item of the response's `data` array.
	 * @return array{flight_iata: string, date: string, status: string, airline: string, departure_iata: string, arrival_iata: string, scheduled_arrival: string, actual_arrival: string, delay_minutes: int|null}
	 */
	public static function normalize( array $record ): array {
		$arrival = is_array( $record['arrival'] ?? null ) ? $record['arrival'] : array();
		$delay   = null;

		if ( isset( $arrival['delay'] ) && is_numeric( $arrival['delay'] ) ) {
			$delay = max( 0, (int) $arrival['delay'] );
		} elseif ( ! empty( $arrival['scheduled'] ) && ! empty( $arrival['actual'] ) ) {
			// Both timestamps use the same notation, so their difference holds.
			$scheduled = strtotime( (string) $arrival['scheduled'] );
			$actual    = strtotime( (string) $arrival['actual'] );
			if ( false !== $scheduled && false !== $actual ) {
				$delay = max( 0, intdiv( $actual - $scheduled, 60 ) );
			}
		}

		// On a codeshare, EU261 looks at the airline flying the plane, which
		// AviationStack names (in lower case) under flight.codeshared.
		$operator = $record['flight']['codeshared']['airline_name'] ?? '';
		$airline  = '' !== $operator ? ucwords( (string) $operator ) : (string) ( $record['airline']['name'] ?? '' );

		return array(
			'flight_iata'       => strtoupper( (string) ( $record['flight']['iata'] ?? '' ) ),
			'date'              => (string) ( $record['flight_date'] ?? '' ),
			'status'            => (string) ( $record['flight_status'] ?? '' ),
			'airline'           => $airline,
			'departure_iata'    => strtoupper( (string) ( $record['departure']['iata'] ?? '' ) ),
			'arrival_iata'      => strtoupper( (string) ( $arrival['iata'] ?? '' ) ),
			'scheduled_arrival' => (string) ( $arrival['scheduled'] ?? '' ),
			'actual_arrival'    => (string) ( $arrival['actual'] ?? '' ),
			'delay_minutes'     => $delay,
		);
	}

	/**
	 * How long to cache a parsed response: landed flights won't change, others might.
	 *
	 * @param array $parsed Output of parse_response().
	 */
	private static function cache_ttl( array $parsed ): int {
		if ( ! $parsed['ok'] ) {
			return 5 * MINUTE_IN_SECONDS;
		}

		return 'landed' === $parsed['flight']['status'] ? 30 * DAY_IN_SECONDS : 15 * MINUTE_IN_SECONDS;
	}

	/**
	 * Turns a parsed response into the lookup() return value.
	 *
	 * @param array $parsed Output of parse_response().
	 */
	private function to_result( array $parsed ): array|WP_Error {
		if ( $parsed['ok'] ) {
			return $parsed['flight'];
		}

		return new WP_Error(
			$parsed['code'],
			Messages::lookup_error( $parsed['code'] ),
			array( 'status' => self::STATUS[ $parsed['code'] ] ?? 502 )
		);
	}

	/**
	 * A failure result.
	 *
	 * @param string $code Error code.
	 */
	private static function failure( string $code ): array {
		return array(
			'ok'   => false,
			'code' => $code,
		);
	}
}
