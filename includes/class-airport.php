<?php
/**
 * Airport value object.
 *
 * @package EU261_Delay_Checker
 */

namespace EU261_Delay_Checker;

defined( 'ABSPATH' ) || exit;

/**
 * An airport with the fields the checker needs. Immutable.
 */
final class Airport {

	/**
	 * Creates an airport.
	 *
	 * @param string $iata         Three-letter IATA code, e.g. "TBS".
	 * @param string $name         Airport name.
	 * @param string $municipality City the airport serves.
	 * @param string $country      ISO 3166-1 alpha-2 country code, e.g. "GE".
	 * @param float  $latitude     Latitude in decimal degrees.
	 * @param float  $longitude    Longitude in decimal degrees.
	 */
	public function __construct(
		public readonly string $iata,
		public readonly string $name,
		public readonly string $municipality,
		public readonly string $country,
		public readonly float $latitude,
		public readonly float $longitude,
	) {}

	/**
	 * Builds an airport from a row of the airports table.
	 *
	 * @param array $row Associative row with iata_code, name, municipality, iso_country, latitude, longitude.
	 */
	public static function from_row( array $row ): Airport {
		return new self(
			(string) $row['iata_code'],
			(string) $row['name'],
			(string) $row['municipality'],
			(string) $row['iso_country'],
			(float) $row['latitude'],
			(float) $row['longitude'],
		);
	}

	/**
	 * Public shape used in REST responses.
	 *
	 * @return array{iata: string, name: string, city: string, country: string}
	 */
	public function to_array(): array {
		return array(
			'iata'    => $this->iata,
			'name'    => $this->name,
			'city'    => $this->municipality,
			'country' => $this->country,
		);
	}
}
