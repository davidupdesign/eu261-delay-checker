<?php

use EU261_Delay_Checker\Distance;
use PHPUnit\Framework\TestCase;

final class DistanceTest extends TestCase {

	private array $airports;

	protected function setUp(): void {
		$this->airports = require __DIR__ . '/../fixtures/airports.php';
	}

	public function test_known_route_distances(): void {
		$a = $this->airports;

		$this->assertSame( 462, Distance::between( $a['BER'], $a['MUC'] ) );
		$this->assertSame( 2688, Distance::between( $a['TBS'], $a['MUC'] ) );
		$this->assertSame( 4696, Distance::between( $a['LPA'], $a['HEL'] ) );
		$this->assertSame( 6189, Distance::between( $a['FRA'], $a['JFK'] ) );
		$this->assertSame( 5540, Distance::between( $a['LHR'], $a['JFK'] ) );
	}

	public function test_distance_is_symmetric(): void {
		$a = $this->airports;

		$this->assertSame(
			Distance::between( $a['TBS'], $a['MUC'] ),
			Distance::between( $a['MUC'], $a['TBS'] )
		);
	}

	public function test_same_point_is_zero(): void {
		$this->assertSame( 0, Distance::km( 41.669201, 44.9547, 41.669201, 44.9547 ) );
	}
}
