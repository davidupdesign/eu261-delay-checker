<?php

use EU261_Delay_Checker\Airport_Importer;
use PHPUnit\Framework\TestCase;

final class AirportImporterTest extends TestCase {

	/**
	 * Fixture rows keyed by ICAO-style ident, parsed the same way the importer reads the CSV.
	 *
	 * @var array<string, array<string, string>>
	 */
	private array $rows = array();

	protected function setUp(): void {
		$handle = fopen( __DIR__ . '/../fixtures/airports-sample.csv', 'r' );
		$header = fgetcsv( $handle, null, ',', '"', '' );

		while ( false !== ( $row = fgetcsv( $handle, null, ',', '"', '' ) ) ) {
			$assoc                         = array_combine( $header, $row );
			$this->rows[ $assoc['ident'] ] = $assoc;
		}

		fclose( $handle );
	}

	public function test_parse_row_keeps_scheduled_large_and_medium_airports_with_iata(): void {
		$parsed = Airport_Importer::parse_row( $this->rows['UGTB'] );

		$this->assertSame( 'TBS', $parsed['iata_code'] );
		$this->assertSame( 'Tbilisi International Airport', $parsed['name'] );
		$this->assertSame( 'Tbilisi', $parsed['municipality'] );
		$this->assertSame( 'GE', $parsed['iso_country'] );
		$this->assertSame( 41.669201, $parsed['latitude'] );
		$this->assertSame( 44.9547, $parsed['longitude'] );
		$this->assertSame( 'large_airport', $parsed['type'] );
	}

	public function test_parse_row_drops_heliports_unscheduled_and_missing_iata(): void {
		$this->assertNull( Airport_Importer::parse_row( $this->rows['00A'] ), 'heliport' );
		$this->assertNull( Airport_Importer::parse_row( $this->rows['DIYO'] ), 'no scheduled service' );
		$this->assertNull( Airport_Importer::parse_row( $this->rows['AR-0767'] ), 'no IATA code' );
	}

	public function test_quoted_commas_apostrophes_and_utf8_survive(): void {
		$cdg = Airport_Importer::parse_row( $this->rows['LFPG'] );
		$gru = Airport_Importer::parse_row( $this->rows['SBGR'] );

		$this->assertSame( "Paris (Roissy-en-France, Val-d'Oise)", $cdg['municipality'] );
		$this->assertSame( 'São Paulo', $gru['municipality'] );
	}

	public function test_long_names_are_cut_to_191_characters(): void {
		$row         = $this->rows['UGTB'];
		$row['name'] = str_repeat( 'é', 300 );

		$this->assertSame( 191, mb_strlen( Airport_Importer::parse_row( $row )['name'] ) );
	}

	public function test_read_rows_yields_header_keyed_rows_from_a_file(): void {
		$rows = iterator_to_array( Airport_Importer::read_rows( __DIR__ . '/../fixtures/airports-sample.csv' ), false );

		$this->assertCount( 6, $rows );
		$this->assertSame( 'UGTB', $rows[0]['ident'] );
	}
}
