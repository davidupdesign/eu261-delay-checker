<?php
/**
 * EU261 rules engine.
 *
 * @package EU261_Delay_Checker
 */

namespace EU261_Delay_Checker;

defined( 'ABSPATH' ) || exit;

/**
 * Decides whether a delayed flight qualifies for EU261 compensation.
 *
 * Pure PHP with no WordPress calls, so it can be unit-tested on its own.
 * Sources for each rule:
 *
 * - Scope: Regulation (EC) 261/2004, Article 3(1).
 * - Amounts and distance bands: Article 7(1).
 * - 50% reduction: Article 7(2)(c), which the Court applied to delays in Sturgeon.
 * - Compensation for delays of 3 hours or more: CJEU, Sturgeon (C-402/07 and C-432/07).
 */
final class Rules_Engine {

	public const AMOUNTS = array(
		'short'  => 250,
		'medium' => 400,
		'long'   => 600,
	);

	/**
	 * Minimum arrival delay, in minutes, that gives a right to compensation.
	 */
	public const DELAY_THRESHOLD = 180;

	/**
	 * Up to and including this delay (minutes), the airline may halve long-haul
	 * compensation: Article 7(2)(c) applies when arrival "does not exceed" the
	 * scheduled time by four hours.
	 */
	public const REDUCTION_UNTIL = 240;

	/**
	 * Which countries count as EU261 territory.
	 *
	 * @var Eu_Territory
	 */
	private Eu_Territory $territory;

	/**
	 * Creates the engine.
	 *
	 * @param Eu_Territory $territory Countries where EU261 applies.
	 */
	public function __construct( Eu_Territory $territory ) {
		$this->territory = $territory;
	}

	/**
	 * Evaluates a delay claim.
	 *
	 * @param Check_Input $input The flight and delay to check.
	 */
	public function evaluate( Check_Input $input ): Check_Result {
		$distance    = Distance::between( $input->departure, $input->arrival );
		$departs_eu  = $this->territory->contains( $input->departure->country );
		$arrives_eu  = $this->territory->contains( $input->arrival->country );
		$intra_eu    = $departs_eu && $arrives_eu;
		$reasons     = array();
		$notes       = array();
		$carrier_tbd = false;

		if ( 'GB' === strtoupper( $input->departure->country ) ) {
			$notes[] = 'uk261';
		}

		// Article 3(1): who is covered.
		if ( $departs_eu ) {
			$reasons[] = 'departs_eu';
		} elseif ( $arrives_eu && Check_Input::AIRLINE_YES === $input->airline_eu ) {
			$reasons[] = 'arrives_eu_eu_carrier';
		} elseif ( $arrives_eu && Check_Input::AIRLINE_UNKNOWN === $input->airline_eu ) {
			$reasons[]   = 'arrives_eu_carrier_unknown';
			$carrier_tbd = true;
		} elseif ( $arrives_eu ) {
			return new Check_Result( Check_Result::NO, 0, $distance, '', array( 'arrives_eu_non_eu_carrier' ), $notes );
		} else {
			return new Check_Result( Check_Result::NO, 0, $distance, '', array( 'not_in_scope' ), $notes );
		}

		// Article 7(1): distance band.
		$band      = self::band( $distance, $intra_eu );
		$reasons[] = 'band_' . $band;

		if ( $intra_eu && $distance > 3500 ) {
			$reasons[] = 'intra_eu_cap';
		}

		// Sturgeon: compensation starts at a 3-hour arrival delay.
		if ( $input->delay_minutes < self::DELAY_THRESHOLD ) {
			$reasons[] = 'delay_under_3h';
			return new Check_Result( Check_Result::NO, 0, $distance, $band, $reasons, $notes );
		}

		$reasons[] = 'delay_over_3h';
		$amount    = self::AMOUNTS[ $band ];

		// Article 7(2): for long-haul delays of up to 4 hours the airline may pay 50%.
		// The checker shows that lower figure, so it never overstates a claim.
		if ( 'long' === $band && $input->delay_minutes <= self::REDUCTION_UNTIL ) {
			$amount    = intdiv( $amount, 2 );
			$reasons[] = 'reduced_50';
		}

		return new Check_Result(
			$carrier_tbd ? Check_Result::DEPENDS : Check_Result::YES,
			$amount,
			$distance,
			$band,
			$reasons,
			$notes
		);
	}

	/**
	 * The Article 7(1) distance band.
	 *
	 * @param int  $distance_km Great-circle distance in kilometres.
	 * @param bool $intra_eu    Whether both airports are in EU261 territory.
	 * @return string 'short' (up to 1500 km), 'medium' or 'long' (over 3500 km, not intra-EU).
	 */
	public static function band( int $distance_km, bool $intra_eu ): string {
		if ( $distance_km <= 1500 ) {
			return 'short';
		}

		if ( $intra_eu || $distance_km <= 3500 ) {
			return 'medium';
		}

		return 'long';
	}
}
