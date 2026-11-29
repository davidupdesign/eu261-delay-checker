<?php
/**
 * Great-circle distance.
 *
 * @package EU261_Delay_Checker
 */

namespace EU261_Delay_Checker;

defined( 'ABSPATH' ) || exit;

/**
 * Computes the great-circle distance between two points with the haversine
 * formula. EU261 Article 7(4) says distances are measured by the
 * "great circle route method", which is exactly this.
 */
final class Distance {

	/**
	 * Mean Earth radius in kilometres.
	 */
	public const EARTH_RADIUS_KM = 6371;

	/**
	 * Distance in whole kilometres between two coordinates.
	 *
	 * @param float $lat1 Latitude of the first point, in degrees.
	 * @param float $lon1 Longitude of the first point, in degrees.
	 * @param float $lat2 Latitude of the second point, in degrees.
	 * @param float $lon2 Longitude of the second point, in degrees.
	 */
	public static function km( float $lat1, float $lon1, float $lat2, float $lon2 ): int {
		$d_lat = deg2rad( $lat2 - $lat1 );
		$d_lon = deg2rad( $lon2 - $lon1 );

		$h = sin( $d_lat / 2 ) ** 2
			+ cos( deg2rad( $lat1 ) ) * cos( deg2rad( $lat2 ) ) * sin( $d_lon / 2 ) ** 2;

		return (int) round( 2 * self::EARTH_RADIUS_KM * asin( sqrt( $h ) ) );
	}

	/**
	 * Distance in whole kilometres between two airports.
	 *
	 * @param Airport $a First airport.
	 * @param Airport $b Second airport.
	 */
	public static function between( Airport $a, Airport $b ): int {
		return self::km( $a->latitude, $a->longitude, $b->latitude, $b->longitude );
	}
}
