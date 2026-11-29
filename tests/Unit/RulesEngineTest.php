<?php

use EU261_Delay_Checker\Check_Input;
use EU261_Delay_Checker\Check_Result;
use EU261_Delay_Checker\Eu_Territory;
use EU261_Delay_Checker\Rules_Engine;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RulesEngineTest extends TestCase {

	private array $airports;
	private Rules_Engine $engine;

	protected function setUp(): void {
		$this->airports = require __DIR__ . '/../fixtures/airports.php';
		$this->engine   = new Rules_Engine( new Eu_Territory() );
	}

	private function check( string $from, string $to, int $delay, string $airline_eu ): Check_Result {
		return $this->engine->evaluate(
			new Check_Input( $this->airports[ $from ], $this->airports[ $to ], $delay, $airline_eu )
		);
	}

	public function test_short_intra_eu_flight(): void {
		$r = $this->check( 'BER', 'MUC', 200, 'yes' );

		$this->assertSame( Check_Result::YES, $r->eligible );
		$this->assertSame( 250, $r->amount_eur );
		$this->assertSame( 'short', $r->band );
		$this->assertSame( array( 'departs_eu', 'band_short', 'delay_over_3h' ), $r->reasons );
		$this->assertSame( array(), $r->notes );
	}

	public function test_into_eu_on_eu_carrier(): void {
		$r = $this->check( 'TBS', 'MUC', 200, 'yes' );

		$this->assertSame( Check_Result::YES, $r->eligible );
		$this->assertSame( 400, $r->amount_eur );
		$this->assertSame( 2688, $r->distance_km );
		$this->assertSame( array( 'arrives_eu_eu_carrier', 'band_medium', 'delay_over_3h' ), $r->reasons );
	}

	public function test_into_eu_on_non_eu_carrier_not_covered(): void {
		$r = $this->check( 'TBS', 'MUC', 200, 'no' );

		$this->assertSame( Check_Result::NO, $r->eligible );
		$this->assertSame( 0, $r->amount_eur );
		$this->assertSame( '', $r->band );
		$this->assertSame( 2688, $r->distance_km );
		$this->assertSame( array( 'arrives_eu_non_eu_carrier' ), $r->reasons );
	}

	public function test_out_of_eu_on_non_eu_carrier_covered(): void {
		$r = $this->check( 'MUC', 'TBS', 200, 'no' );

		$this->assertSame( Check_Result::YES, $r->eligible );
		$this->assertSame( 400, $r->amount_eur );
		$this->assertSame( array( 'departs_eu', 'band_medium', 'delay_over_3h' ), $r->reasons );
	}

	public function test_long_intra_eu_capped_at_400(): void {
		$r = $this->check( 'LPA', 'HEL', 200, 'yes' );

		$this->assertSame( Check_Result::YES, $r->eligible );
		$this->assertSame( 400, $r->amount_eur );
		$this->assertSame( 4696, $r->distance_km );
		$this->assertSame( 'medium', $r->band );
		$this->assertSame( array( 'departs_eu', 'band_medium', 'intra_eu_cap', 'delay_over_3h' ), $r->reasons );
	}

	public function test_long_haul_3_to_4_hours_reduced(): void {
		$r = $this->check( 'FRA', 'JFK', 210, 'yes' );

		$this->assertSame( Check_Result::YES, $r->eligible );
		$this->assertSame( 300, $r->amount_eur );
		$this->assertSame( 'long', $r->band );
		$this->assertSame( array( 'departs_eu', 'band_long', 'delay_over_3h', 'reduced_50' ), $r->reasons );
	}

	public function test_long_haul_over_4_hours_full(): void {
		$r = $this->check( 'FRA', 'JFK', 245, 'yes' );

		$this->assertSame( 600, $r->amount_eur );
		$this->assertSame( array( 'departs_eu', 'band_long', 'delay_over_3h' ), $r->reasons );
	}

	public function test_under_three_hours_not_eligible(): void {
		$r = $this->check( 'BER', 'MUC', 179, 'yes' );

		$this->assertSame( Check_Result::NO, $r->eligible );
		$this->assertSame( 0, $r->amount_eur );
		$this->assertSame( 'short', $r->band );
		$this->assertSame( array( 'departs_eu', 'band_short', 'delay_under_3h' ), $r->reasons );
	}

	public function test_uk_departure_not_covered_with_note(): void {
		$r = $this->check( 'LHR', 'JFK', 300, 'yes' );

		$this->assertSame( Check_Result::NO, $r->eligible );
		$this->assertSame( 0, $r->amount_eur );
		$this->assertSame( array( 'not_in_scope' ), $r->reasons );
		$this->assertSame( array( 'uk261' ), $r->notes );
	}

	public function test_into_eu_carrier_unknown_depends(): void {
		$r = $this->check( 'JFK', 'FRA', 300, 'unknown' );

		$this->assertSame( Check_Result::DEPENDS, $r->eligible );
		$this->assertSame( 600, $r->amount_eur );
		$this->assertSame( array( 'arrives_eu_carrier_unknown', 'band_long', 'delay_over_3h' ), $r->reasons );
	}

	public function test_delay_boundaries(): void {
		// Article 7(2)(c): the 50% reduction applies when the delay "does not exceed" four hours.
		$this->assertSame( 300, $this->check( 'FRA', 'JFK', 180, 'yes' )->amount_eur );
		$this->assertSame( 300, $this->check( 'FRA', 'JFK', 239, 'yes' )->amount_eur );
		$this->assertSame( 300, $this->check( 'FRA', 'JFK', 240, 'yes' )->amount_eur );
		$this->assertSame( 600, $this->check( 'FRA', 'JFK', 241, 'yes' )->amount_eur );
	}

	public function test_band_boundaries(): void {
		$this->assertSame( 'short', Rules_Engine::band( 1500, false ) );
		$this->assertSame( 'medium', Rules_Engine::band( 1501, false ) );
		$this->assertSame( 'medium', Rules_Engine::band( 3500, false ) );
		$this->assertSame( 'long', Rules_Engine::band( 3501, false ) );
		$this->assertSame( 'medium', Rules_Engine::band( 3501, true ) );
		$this->assertSame( 'medium', Rules_Engine::band( 1501, true ) );
	}

	public function test_to_array_has_the_documented_keys(): void {
		$this->assertSame(
			array( 'eligible', 'amount_eur', 'distance_km', 'band', 'reasons', 'notes' ),
			array_keys( $this->check( 'BER', 'MUC', 200, 'yes' )->to_array() )
		);
	}

	#[DataProvider( 'invalid_inputs' )]
	public function test_invalid_input_throws( string $from, string $to, int $delay, string $airline_eu ): void {
		$this->expectException( InvalidArgumentException::class );

		new Check_Input( $this->airports[ $from ], $this->airports[ $to ], $delay, $airline_eu );
	}

	public static function invalid_inputs(): array {
		return array(
			'same airport'    => array( 'MUC', 'MUC', 200, 'yes' ),
			'negative delay'   => array( 'BER', 'MUC', -1, 'yes' ),
			'unknown airline'  => array( 'BER', 'MUC', 200, 'maybe' ),
		);
	}
}
