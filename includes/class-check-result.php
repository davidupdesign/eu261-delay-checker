<?php
/**
 * Rules engine output.
 *
 * @package EU261_Delay_Checker
 */

namespace EU261_Delay_Checker;

defined( 'ABSPATH' ) || exit;

/**
 * The outcome of a delay check. Reasons and notes are machine-readable codes;
 * Messages turns them into translated sentences for people.
 */
final class Check_Result {

	public const YES     = 'yes';
	public const NO      = 'no';
	public const DEPENDS = 'depends';

	/**
	 * Creates a result.
	 *
	 * @param string   $eligible    YES, NO or DEPENDS (covered only if the airline is an EU carrier).
	 * @param int      $amount_eur  Compensation in euros; 0 when not eligible.
	 * @param int      $distance_km Great-circle distance in kilometres.
	 * @param string   $band        'short', 'medium', 'long', or '' when out of scope.
	 * @param string[] $reasons     Reason codes in the order they were decided.
	 * @param string[] $notes       Extra note codes, e.g. 'uk261'.
	 */
	public function __construct(
		public readonly string $eligible,
		public readonly int $amount_eur,
		public readonly int $distance_km,
		public readonly string $band,
		public readonly array $reasons,
		public readonly array $notes,
	) {}

	/**
	 * Plain-array form, used for REST responses and filters.
	 *
	 * @return array{eligible: string, amount_eur: int, distance_km: int, band: string, reasons: string[], notes: string[]}
	 */
	public function to_array(): array {
		return array(
			'eligible'    => $this->eligible,
			'amount_eur'  => $this->amount_eur,
			'distance_km' => $this->distance_km,
			'band'        => $this->band,
			'reasons'     => $this->reasons,
			'notes'       => $this->notes,
		);
	}
}
