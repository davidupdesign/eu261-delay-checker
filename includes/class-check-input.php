<?php
/**
 * Rules engine input.
 *
 * @package EU261_Delay_Checker
 */

namespace EU261_Delay_Checker;

use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

/**
 * Everything the rules engine needs to decide a delay claim. Immutable and
 * validated on construction, so the engine never sees impossible input.
 */
final class Check_Input {

	public const AIRLINE_YES     = 'yes';
	public const AIRLINE_NO      = 'no';
	public const AIRLINE_UNKNOWN = 'unknown';

	/**
	 * Creates a check input.
	 *
	 * @param Airport $departure     Departure airport.
	 * @param Airport $arrival       Arrival airport.
	 * @param int     $delay_minutes Delay at arrival, in minutes.
	 * @param string  $airline_eu    Whether the operating airline is EU/EEA/Swiss: one of the AIRLINE_* constants.
	 *
	 * @throws InvalidArgumentException When the input cannot describe a real flight.
	 */
	public function __construct(
		public readonly Airport $departure,
		public readonly Airport $arrival,
		public readonly int $delay_minutes,
		public readonly string $airline_eu,
	) {
		if ( $departure->iata === $arrival->iata ) {
			throw new InvalidArgumentException( 'Departure and arrival must be different airports.' );
		}

		if ( $delay_minutes < 0 ) {
			throw new InvalidArgumentException( 'Delay cannot be negative.' );
		}

		if ( ! in_array( $airline_eu, array( self::AIRLINE_YES, self::AIRLINE_NO, self::AIRLINE_UNKNOWN ), true ) ) {
			throw new InvalidArgumentException( 'Unknown airline_eu value.' );
		}
	}
}
