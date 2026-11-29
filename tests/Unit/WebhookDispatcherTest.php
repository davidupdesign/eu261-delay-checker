<?php

use EU261_Delay_Checker\Webhook_Dispatcher;
use PHPUnit\Framework\TestCase;

final class WebhookDispatcherTest extends TestCase {

	public function test_signature_is_hmac_sha256_of_the_body(): void {
		// Known value, computed independently with Python's hmac module.
		$this->assertSame(
			'sha256=aa9e2e3575f5d7098b6caccd790888c36d5fdb63342a73bada2d6a51747a8494',
			Webhook_Dispatcher::sign( '{"a":1}', 'secret' )
		);
	}

	public function test_signature_changes_with_body_and_secret(): void {
		$base = Webhook_Dispatcher::sign( '{"a":1}', 'secret' );

		$this->assertNotSame( $base, Webhook_Dispatcher::sign( '{"a":2}', 'secret' ) );
		$this->assertNotSame( $base, Webhook_Dispatcher::sign( '{"a":1}', 'other' ) );
	}

	public function test_payload_has_event_and_only_allowed_fields(): void {
		$check = array(
			'id'             => '42',
			'created_at'     => '2026-11-29 12:00:00',
			'flight_number'  => 'LH2557',
			'flight_date'    => '2026-11-29',
			'departure_iata' => 'TBS',
			'arrival_iata'   => 'MUC',
			'airline_eu'     => 'yes',
			'delay_minutes'  => '200',
			'distance_km'    => '2688',
			'eligible'       => 'yes',
			'amount_eur'     => '400',
			'source'         => 'manual',
			'webhook_status' => 'queued',
		);

		$payload = Webhook_Dispatcher::build_payload( $check, '2026-11-29T12:00:05+00:00' );

		$this->assertSame( 'check.eligible', $payload['event'] );
		$this->assertSame( '2026-11-29T12:00:05+00:00', $payload['sent_at'] );
		$this->assertSame(
			array( 'id', 'created_at', 'flight_number', 'flight_date', 'departure_iata', 'arrival_iata', 'delay_minutes', 'distance_km', 'eligible', 'amount_eur', 'source' ),
			array_keys( $payload['check'] )
		);
		$this->assertSame( 42, $payload['check']['id'] );
		$this->assertSame( 400, $payload['check']['amount_eur'] );
		$this->assertSame( 200, $payload['check']['delay_minutes'] );
	}

	public function test_retry_schedule(): void {
		$this->assertSame( 60, Webhook_Dispatcher::next_delay( 1 ) );
		$this->assertSame( 300, Webhook_Dispatcher::next_delay( 2 ) );
		$this->assertSame( 1800, Webhook_Dispatcher::next_delay( 3 ) );
		$this->assertNull( Webhook_Dispatcher::next_delay( 4 ) );
	}
}
