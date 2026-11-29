<?php
/**
 * Airports used by the unit tests, with coordinates from OurAirports.
 *
 * @return array<string, \EU261_Delay_Checker\Airport>
 */

use EU261_Delay_Checker\Airport;

return array(
	'BER' => new Airport( 'BER', 'Berlin Brandenburg Airport', 'Berlin', 'DE', 52.361738, 13.502341 ),
	'MUC' => new Airport( 'MUC', 'Munich Airport', 'Munich', 'DE', 48.353802, 11.7861 ),
	'TBS' => new Airport( 'TBS', 'Tbilisi International Airport', 'Tbilisi', 'GE', 41.669201, 44.9547 ),
	'LPA' => new Airport( 'LPA', 'Gran Canaria Airport', 'Gran Canaria Island', 'ES', 27.9319, -15.3866 ),
	'HEL' => new Airport( 'HEL', 'Helsinki Vantaa Airport', 'Helsinki', 'FI', 60.318363, 24.963341 ),
	'FRA' => new Airport( 'FRA', 'Frankfurt Airport', 'Frankfurt am Main', 'DE', 50.026706, 8.55835 ),
	'JFK' => new Airport( 'JFK', 'John F Kennedy International Airport', 'New York', 'US', 40.639447, -73.779317 ),
	'LHR' => new Airport( 'LHR', 'London Heathrow Airport', 'London', 'GB', 51.470748, -0.459909 ),
);
