<?php

use EU261_Delay_Checker\Flight_Api_Client;
use PHPUnit\Framework\TestCase;

final class FlightApiClientTest extends TestCase {

	private function fixture( string $name ): string {
		return file_get_contents( __DIR__ . '/../fixtures/aviationstack-' . $name . '.json' );
	}

	public function test_landed_flight_is_normalized(): void {
		$r = Flight_Api_Client::parse_response( 200, $this->fixture( 'landed' ), '2026-11-29' );

		$this->assertTrue( $r['ok'] );
		$this->assertSame( 'LH2557', $r['flight']['flight_iata'] );
		$this->assertSame( '2026-11-29', $r['flight']['date'] );
		$this->assertSame( 'landed', $r['flight']['status'] );
		$this->assertSame( 'Lufthansa', $r['flight']['airline'] );
		$this->assertSame( 'TBS', $r['flight']['departure_iata'] );
		$this->assertSame( 'MUC', $r['flight']['arrival_iata'] );
		$this->assertSame( 195, $r['flight']['delay_minutes'] );
	}

	public function test_record_for_the_requested_date_is_picked(): void {
		$r = Flight_Api_Client::parse_response( 200, $this->fixture( 'landed' ), '2026-11-28' );

		$this->assertSame( 10, $r['flight']['delay_minutes'] );
	}

	public function test_requested_flight_number_wins_over_codeshares(): void {
		// AviationStack lists a flight's codeshares too, often before the flight itself.
		$r = Flight_Api_Client::parse_response( 200, $this->fixture( 'codeshare' ), '2026-11-28', 'LH400' );

		$this->assertSame( 'LH400', $r['flight']['flight_iata'] );
		$this->assertSame( 'Lufthansa', $r['flight']['airline'] );
		$this->assertSame( 0, $r['flight']['delay_minutes'] );
	}

	public function test_codeshare_number_reports_the_operating_airline(): void {
		// EU261 looks at the airline flying the plane, not the one that sold the ticket.
		$r = Flight_Api_Client::parse_response( 200, $this->fixture( 'codeshare' ), '2026-11-28', 'TG7722' );

		$this->assertSame( 'TG7722', $r['flight']['flight_iata'] );
		$this->assertSame( 'Lufthansa', $r['flight']['airline'] );
	}

	public function test_delay_computed_from_timestamps_when_missing(): void {
		$r = Flight_Api_Client::parse_response( 200, $this->fixture( 'no-delay-field' ), '2026-11-29' );

		$this->assertSame( 195, $r['flight']['delay_minutes'] );
	}

	public function test_delay_is_null_when_it_cannot_be_known(): void {
		$flight = Flight_Api_Client::normalize(
			array(
				'flight_date'   => '2026-11-29',
				'flight_status' => 'active',
				'arrival'       => array( 'iata' => 'MUC', 'scheduled' => '2026-11-29T06:30:00+00:00' ),
				'departure'     => array( 'iata' => 'TBS' ),
				'flight'        => array( 'iata' => 'LH2557' ),
			)
		);

		$this->assertNull( $flight['delay_minutes'] );
	}

	public function test_record_for_other_date_is_not_found(): void {
		$r = Flight_Api_Client::parse_response( 200, $this->fixture( 'landed' ), '2026-11-27' );

		$this->assertSame( array( 'ok' => false, 'code' => 'eu261dc_lookup_not_found' ), $r );
	}

	public function test_empty_data_is_not_found(): void {
		$r = Flight_Api_Client::parse_response( 200, $this->fixture( 'empty' ), '2026-11-29' );

		$this->assertSame( 'eu261dc_lookup_not_found', $r['code'] );
	}

	public function test_invalid_key_is_unauthorized_and_leaks_nothing(): void {
		$r = Flight_Api_Client::parse_response( 401, $this->fixture( 'invalid-key' ), '2026-11-29' );

		$this->assertSame( array( 'ok' => false, 'code' => 'eu261dc_lookup_unauthorized' ), $r );
	}

	public function test_quota_reached(): void {
		$r = Flight_Api_Client::parse_response( 429, $this->fixture( 'quota' ), '2026-11-29' );

		$this->assertSame( 'eu261dc_lookup_quota', $r['code'] );
	}

	public function test_garbage_body_is_bad_response(): void {
		$this->assertSame( 'eu261dc_lookup_bad_response', Flight_Api_Client::parse_response( 200, '<html>oops</html>', '2026-11-29' )['code'] );
		$this->assertSame( 'eu261dc_lookup_bad_response', Flight_Api_Client::parse_response( 200, '{"foo":1}', '2026-11-29' )['code'] );
	}

	public function test_server_error_is_bad_response(): void {
		$this->assertSame( 'eu261dc_lookup_bad_response', Flight_Api_Client::parse_response( 503, '', '2026-11-29' )['code'] );
	}

	public function test_only_todays_and_yesterdays_flights_are_looked_up(): void {
		// The free plan has no historical data, so older dates would waste a request.
		$this->assertTrue( Flight_Api_Client::is_recent( '2026-11-29', '2026-11-29' ) );
		$this->assertTrue( Flight_Api_Client::is_recent( '2026-11-28', '2026-11-29' ) );
		$this->assertFalse( Flight_Api_Client::is_recent( '2026-11-27', '2026-11-29' ) );
		$this->assertTrue( Flight_Api_Client::is_recent( '2026-02-28', '2026-03-01' ) );
	}

	public function test_monthly_budget_left(): void {
		$this->assertSame( 90, Flight_Api_Client::budget_left( array(), '2026-11', 90 ) );
		$this->assertSame( 1, Flight_Api_Client::budget_left( array( 'month' => '2026-11', 'used' => 89 ), '2026-11', 90 ) );
		$this->assertSame( 0, Flight_Api_Client::budget_left( array( 'month' => '2026-11', 'used' => 95 ), '2026-11', 90 ) );
		$this->assertSame( 90, Flight_Api_Client::budget_left( array( 'month' => '2026-10', 'used' => 90 ), '2026-11', 90 ), 'A new month starts a new budget.' );
	}
}
