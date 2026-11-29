<?php
/**
 * Outbound webhooks.
 *
 * @package EU261_Delay_Checker
 */

namespace EU261_Delay_Checker;

defined( 'ABSPATH' ) || exit;

/**
 * Sends eligible checks to a configured URL, for example a CRM or an
 * automation tool, signed so the receiver can trust them.
 *
 * It listens to the plugin's own `eu261dc_check_completed` action, so the
 * REST controller doesn't know webhooks exist. Delivery runs later through
 * WP-Cron, so a visitor never waits on a slow receiver, and failed
 * deliveries are retried with growing gaps.
 */
final class Webhook_Dispatcher {

	public const HOOK  = Cron::WEBHOOK_HOOK;
	public const EVENT = 'check.eligible';

	/**
	 * Seconds to wait before each retry: after attempt 1, 2 and 3.
	 */
	public const RETRY_DELAYS = array( 60, 300, 1800 );

	/**
	 * Check fields included in the payload. Anything else in the row stays private.
	 */
	private const PAYLOAD_FIELDS = array(
		'id'             => 'int',
		'created_at'     => 'string',
		'flight_number'  => 'string',
		'flight_date'    => 'string',
		'departure_iata' => 'string',
		'arrival_iata'   => 'string',
		'delay_minutes'  => 'int',
		'distance_km'    => 'int',
		'eligible'       => 'string',
		'amount_eur'     => 'int',
		'source'         => 'string',
	);

	/**
	 * Checks table access.
	 *
	 * @var Check_Repository
	 */
	private Check_Repository $checks;

	/**
	 * Creates the dispatcher.
	 *
	 * @param Check_Repository $checks Checks table access.
	 */
	public function __construct( Check_Repository $checks ) {
		$this->checks = $checks;
	}

	/**
	 * Queues a webhook for an eligible check. Runs on `eu261dc_check_completed`.
	 *
	 * @param int   $check_id Row ID in the checks table.
	 * @param array $result   Check result.
	 */
	public function on_check_completed( int $check_id, array $result ): void {
		$eligible = in_array( $result['eligible'] ?? '', array( Check_Result::YES, Check_Result::DEPENDS ), true );

		if ( ! $eligible || '' === (string) Settings::get( 'webhook_url' ) ) {
			$this->checks->set_webhook_status( $check_id, 'skipped' );
			return;
		}

		$this->checks->set_webhook_status( $check_id, 'queued' );

		// Runs on the next WP-Cron pass, after this request has returned.
		wp_schedule_single_event( time(), self::HOOK, array( $check_id, 1 ) );
	}

	/**
	 * Delivers one webhook. Runs on the `eu261dc_send_webhook` cron event.
	 *
	 * @param int $check_id Row ID in the checks table.
	 * @param int $attempt  1 for the first try, 2 to 4 for retries.
	 */
	public function send( int $check_id, int $attempt = 1 ): void {
		$check = $this->checks->find( $check_id );
		if ( null === $check ) {
			return;
		}

		$url = (string) Settings::get( 'webhook_url' );
		if ( '' === $url ) {
			$this->checks->set_webhook_status( $check_id, 'skipped' );
			return;
		}

		$body = (string) wp_json_encode( self::build_payload( $check, gmdate( 'c' ) ) );

		// wp_safe_remote_post refuses localhost and private network addresses,
		// so a webhook URL can't be used to probe the server's own network.
		$response = wp_safe_remote_post(
			$url,
			array(
				'timeout' => 10,
				'headers' => array(
					'Content-Type'        => 'application/json',
					'X-EU261DC-Event'     => self::EVENT,
					'X-EU261DC-Signature' => self::sign( $body, (string) Settings::get( 'webhook_secret' ) ),
				),
				'body'    => $body,
			)
		);

		$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		if ( $code >= 200 && $code < 300 ) {
			$this->checks->set_webhook_status( $check_id, 'sent' );
			return;
		}

		$delay = self::next_delay( $attempt );
		if ( null === $delay ) {
			$this->checks->set_webhook_status( $check_id, 'failed' );
			return;
		}

		wp_schedule_single_event( time() + $delay, self::HOOK, array( $check_id, $attempt + 1 ) );
	}

	/**
	 * The signature header value: an HMAC-SHA256 of the exact body with the shared secret.
	 *
	 * @param string $body   JSON request body.
	 * @param string $secret Shared signing secret.
	 */
	public static function sign( string $body, string $secret ): string {
		return 'sha256=' . hash_hmac( 'sha256', $body, $secret );
	}

	/**
	 * The JSON payload for a check.
	 *
	 * @param array  $check   Row from the checks table.
	 * @param string $sent_at ISO 8601 send time.
	 */
	public static function build_payload( array $check, string $sent_at ): array {
		$fields = array();

		foreach ( self::PAYLOAD_FIELDS as $field => $type ) {
			$value            = $check[ $field ] ?? null;
			$fields[ $field ] = ( 'int' === $type && null !== $value ) ? (int) $value : $value;
		}

		return array(
			'event'   => self::EVENT,
			'check'   => $fields,
			'sent_at' => $sent_at,
		);
	}

	/**
	 * Seconds to wait before the next attempt, or null when retries are used up.
	 *
	 * @param int $attempt The attempt that just failed (1-based).
	 */
	public static function next_delay( int $attempt ): ?int {
		return self::RETRY_DELAYS[ $attempt - 1 ] ?? null;
	}
}
