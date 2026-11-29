<?php

use EU261_Delay_Checker\Eu_Territory;
use PHPUnit\Framework\TestCase;

final class EuTerritoryTest extends TestCase {

	public function test_member_states_eea_switzerland_and_outermost_regions_are_inside(): void {
		$territory = new Eu_Territory();

		foreach ( array( 'DE', 'ES', 'IS', 'NO', 'CH', 'RE', 'GP' ) as $code ) {
			$this->assertTrue( $territory->contains( $code ), "$code should be EU261 territory" );
		}
	}

	public function test_uk_georgia_faroe_and_greenland_are_outside(): void {
		$territory = new Eu_Territory();

		foreach ( array( 'GB', 'GE', 'FO', 'GL' ) as $code ) {
			$this->assertFalse( $territory->contains( $code ), "$code should not be EU261 territory" );
		}
	}

	public function test_lowercase_codes_are_accepted(): void {
		$this->assertTrue( ( new Eu_Territory() )->contains( 'de' ) );
	}

	public function test_custom_code_list_replaces_the_default(): void {
		$territory = new Eu_Territory( array( 'GE' ) );

		$this->assertTrue( $territory->contains( 'GE' ) );
		$this->assertFalse( $territory->contains( 'DE' ) );
	}
}
