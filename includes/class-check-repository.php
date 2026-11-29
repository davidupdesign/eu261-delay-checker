<?php
/**
 * Checks table access.
 *
 * @package EU261_Delay_Checker
 */

namespace EU261_Delay_Checker;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the anonymous log of compensation checks.
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
 * -- This class owns a custom table; the admin log must always show fresh rows.
 */
final class Check_Repository {

	/**
	 * Column formats for $wpdb->insert(), which prepares the values itself.
	 */
	private const FORMATS = array(
		'created_at'     => '%s',
		'flight_number'  => '%s',
		'flight_date'    => '%s',
		'departure_iata' => '%s',
		'arrival_iata'   => '%s',
		'airline_eu'     => '%s',
		'delay_minutes'  => '%d',
		'distance_km'    => '%d',
		'eligible'       => '%s',
		'amount_eur'     => '%d',
		'source'         => '%s',
		'webhook_status' => '%s',
	);

	/**
	 * Logs a check.
	 *
	 * @param array $data Column => value, without id or created_at.
	 * @return int New row ID, or 0 on failure.
	 */
	public function insert( array $data ): int {
		global $wpdb;

		$data['created_at'] = current_time( 'mysql', true );
		$data               = array_intersect_key( $data, self::FORMATS );

		// One format per column, in the same order as $data.
		$formats = array_map( static fn( $column ) => self::FORMATS[ $column ], array_keys( $data ) );

		$wpdb->insert( Schema::table( 'checks' ), $data, $formats );

		return (int) $wpdb->insert_id;
	}

	/**
	 * One check by ID.
	 *
	 * @param int $id Check ID.
	 */
	public function find( int $id ): ?array {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'checks' ), $id ),
			ARRAY_A
		);

		return $row ? $row : null;
	}

	/**
	 * Most recent checks first.
	 *
	 * @param int $limit Maximum rows.
	 */
	public function recent( int $limit = 50 ): array {
		global $wpdb;

		return $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d', Schema::table( 'checks' ), $limit ),
			ARRAY_A
		);
	}

	/**
	 * Records where a check's webhook delivery stands.
	 *
	 * @param int    $id     Check ID.
	 * @param string $status 'queued', 'sent', 'failed' or 'skipped'.
	 */
	public function set_webhook_status( int $id, string $status ): void {
		global $wpdb;

		$wpdb->update( Schema::table( 'checks' ), array( 'webhook_status' => $status ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
	}

	/**
	 * Deletes checks older than a number of days.
	 *
	 * @param int $days Retention period in days.
	 * @return int Rows deleted.
	 */
	public function delete_older_than_days( int $days ): int {
		global $wpdb;

		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );

		return (int) $wpdb->query(
			$wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', Schema::table( 'checks' ), $cutoff )
		);
	}
}
