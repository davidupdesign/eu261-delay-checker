<?php
/**
 * User-facing messages.
 *
 * @package EU261_Delay_Checker
 */

namespace EU261_Delay_Checker;

defined( 'ABSPATH' ) || exit;

/**
 * Turns the rules engine's codes into translated sentences.
 *
 * Kept apart from the engine so the engine stays free of WordPress functions.
 */
final class Messages {

	/**
	 * Sentence for a reason code.
	 *
	 * @param string $code Reason code from Rules_Engine.
	 */
	public static function reason( string $code ): string {
		switch ( $code ) {
			case 'departs_eu':
				return __( 'Your flight departed from the EU, Iceland, Norway, Liechtenstein or Switzerland, so EU261 applies whatever the airline.', 'eu261-delay-checker' );
			case 'arrives_eu_eu_carrier':
				return __( 'Your flight arrived in the EU on an EU-based airline, so EU261 applies.', 'eu261-delay-checker' );
			case 'arrives_eu_carrier_unknown':
				return __( 'Flights into the EU are covered only when the airline is EU-based. Check where your airline is registered.', 'eu261-delay-checker' );
			case 'arrives_eu_non_eu_carrier':
				return __( 'Flights into the EU from outside are covered only when the airline is EU-based, so EU261 does not apply.', 'eu261-delay-checker' );
			case 'not_in_scope':
				return __( 'EU261 covers flights that depart from the EU, or arrive in the EU on an EU airline. This flight is neither.', 'eu261-delay-checker' );
			case 'band_short':
				return __( 'Flights of 1,500 km or less: €250.', 'eu261-delay-checker' );
			case 'band_medium':
				return __( 'Flights of 1,500 to 3,500 km, and flights within the EU over 1,500 km: €400.', 'eu261-delay-checker' );
			case 'band_long':
				return __( 'Flights over 3,500 km: €600.', 'eu261-delay-checker' );
			case 'intra_eu_cap':
				return __( 'Flights within the EU are capped at €400, however long they are.', 'eu261-delay-checker' );
			case 'delay_under_3h':
				return __( 'Compensation starts when you arrive 3 hours or more late.', 'eu261-delay-checker' );
			case 'delay_over_3h':
				return __( 'You arrived 3 hours or more late, which qualifies for compensation.', 'eu261-delay-checker' );
			case 'reduced_50':
				return __( 'For flights over 3,500 km delayed 3 to 4 hours, the airline may pay 50%, so the amount shown is that lower figure.', 'eu261-delay-checker' );
			default:
				return $code;
		}
	}

	/**
	 * Sentence for a note code.
	 *
	 * @param string $code Note code from Rules_Engine.
	 */
	public static function note( string $code ): string {
		if ( 'uk261' === $code ) {
			return __( 'Flights from the UK fall under UK261, a similar UK law that this checker does not assess.', 'eu261-delay-checker' );
		}

		return $code;
	}

	/**
	 * Sentence for a flight lookup error. Never mentions keys or provider details.
	 *
	 * @param string $code Lookup error code from Flight_Api_Client or Rest_Controller.
	 */
	public static function lookup_error( string $code ): string {
		switch ( $code ) {
			case 'eu261dc_lookup_not_found':
				return __( 'We could not find that flight on that date. Live lookup only covers recent flights, so please enter the delay yourself.', 'eu261-delay-checker' );
			case 'eu261dc_lookup_quota':
				return __( 'Flight lookup has reached its monthly limit. Please enter the delay yourself.', 'eu261-delay-checker' );
			case 'eu261dc_lookup_too_old':
				return __( 'Live lookup only covers today\'s and yesterday\'s flights. Please enter the delay yourself.', 'eu261-delay-checker' );
			case 'eu261dc_lookup_busy':
				return __( 'Flight lookup is busy. Try again in a minute, or enter the delay yourself.', 'eu261-delay-checker' );
			case 'eu261dc_lookup_disabled':
				return __( 'Flight lookup is not set up on this site. Please enter the delay yourself.', 'eu261-delay-checker' );
			default:
				// Covers unauthorized, bad_response and unavailable: visitors can't fix any of those.
				return __( 'Flight lookup is not available right now. Please enter the delay yourself.', 'eu261-delay-checker' );
		}
	}

	/**
	 * The disclaimer shown with every result.
	 */
	public static function disclaimer(): string {
		return __( 'This is an estimate, not legal advice. Airlines do not have to pay when the delay was caused by extraordinary circumstances, such as severe weather or air traffic control strikes.', 'eu261-delay-checker' );
	}
}
