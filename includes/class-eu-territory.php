<?php
/**
 * EU261 territory.
 *
 * @package EU261_Delay_Checker
 */

namespace EU261_Delay_Checker;

defined( 'ABSPATH' ) || exit;

/**
 * Knows which countries count as EU261 territory.
 *
 * The regulation applies to the 27 EU member states, and through separate
 * agreements to Iceland, Norway, Liechtenstein and Switzerland. EU
 * outermost regions are part of the EU, but OurAirports files some of them
 * under their own ISO codes, so those codes are listed too. The Canary
 * Islands, Madeira and the Azores are already filed under ES and PT.
 * The UK, Faroe Islands and Greenland are not included.
 */
final class Eu_Territory {

	public const DEFAULT_CODES = array(
		// EU member states.
		'AT',
		'BE',
		'BG',
		'HR',
		'CY',
		'CZ',
		'DK',
		'EE',
		'FI',
		'FR',
		'DE',
		'GR',
		'HU',
		'IE',
		'IT',
		'LV',
		'LT',
		'LU',
		'MT',
		'NL',
		'PL',
		'PT',
		'RO',
		'SK',
		'SI',
		'ES',
		'SE',
		// EEA and Switzerland.
		'IS',
		'NO',
		'LI',
		'CH',
		// Outermost regions with their own ISO codes.
		'GP',
		'MQ',
		'GF',
		'RE',
		'YT',
		'MF',
	);

	/**
	 * Country codes as keys, for constant-time lookup.
	 *
	 * @var array<string, true>
	 */
	private array $codes;

	/**
	 * Creates the territory from a list of ISO country codes.
	 *
	 * @param string[] $codes ISO 3166-1 alpha-2 codes. Defaults to DEFAULT_CODES.
	 */
	public function __construct( array $codes = self::DEFAULT_CODES ) {
		$this->codes = array_fill_keys( array_map( 'strtoupper', $codes ), true );
	}

	/**
	 * Whether a country is EU261 territory.
	 *
	 * @param string $iso_country ISO 3166-1 alpha-2 code, any case.
	 */
	public function contains( string $iso_country ): bool {
		return isset( $this->codes[ strtoupper( $iso_country ) ] );
	}
}
