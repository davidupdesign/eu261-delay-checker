<?php
/**
 * Airports table access.
 *
 * @package EU261_Delay_Checker
 */

namespace EU261_Delay_Checker;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the airports table. All SQL goes through $wpdb->prepare().
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
 * -- This class owns a custom table, so direct queries are the point. Lookups are cheap primary-key
 * or indexed reads; results that are worth caching are cached by their callers.
 */
final class Airport_Repository {

	/**
	 * Rows per INSERT statement during bulk upserts.
	 */
	private const CHUNK_SIZE = 500;

	/**
	 * Finds an airport by IATA code.
	 *
	 * @param string $iata Three-letter code, any case.
	 */
	public function find( string $iata ): ?Airport {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE iata_code = %s', Schema::table( 'airports' ), strtoupper( $iata ) ),
			ARRAY_A
		);

		return $row ? Airport::from_row( $row ) : null;
	}

	/**
	 * Searches by IATA code, city or name.
	 *
	 * Ranking: exact IATA match, then IATA prefix, then city prefix, then name contains.
	 *
	 * @param string $term  Search text, at least 2 characters.
	 * @param int    $limit Maximum results.
	 * @return Airport[]
	 */
	public function search( string $term, int $limit = 10 ): array {
		global $wpdb;

		$prefix   = $wpdb->esc_like( $term ) . '%';
		$contains = '%' . $wpdb->esc_like( $term ) . '%';

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i
				WHERE iata_code LIKE %s OR municipality LIKE %s OR name LIKE %s
				ORDER BY CASE
					WHEN iata_code = %s THEN 0
					WHEN iata_code LIKE %s THEN 1
					WHEN municipality LIKE %s THEN 2
					ELSE 3
				END, name ASC
				LIMIT %d',
				Schema::table( 'airports' ),
				$prefix,
				$prefix,
				$contains,
				$term,
				$prefix,
				$prefix,
				$limit
			),
			ARRAY_A
		);

		return array_map( array( Airport::class, 'from_row' ), $rows );
	}

	/**
	 * Inserts new airports and updates existing ones, in chunks.
	 *
	 * @param array[] $rows       Rows shaped like Airport_Importer::parse_row() output.
	 * @param string  $updated_at UTC MySQL datetime stamped on every row.
	 * @return int Number of rows written.
	 */
	public function upsert_many( array $rows, string $updated_at ): int {
		global $wpdb;

		$table = Schema::table( 'airports' );

		foreach ( array_chunk( $rows, self::CHUNK_SIZE ) as $chunk ) {
			$placeholders = array();
			$values       = array( $table );

			foreach ( $chunk as $row ) {
				$placeholders[] = '(%s, %s, %s, %s, %f, %f, %s, %s)';
				array_push(
					$values,
					$row['iata_code'],
					$row['name'],
					$row['municipality'],
					$row['iso_country'],
					$row['latitude'],
					$row['longitude'],
					$row['type'],
					$updated_at
				);
			}

			$sql = 'INSERT INTO %i (iata_code, name, municipality, iso_country, latitude, longitude, type, updated_at) VALUES '
				. implode( ', ', $placeholders )
				. ' ON DUPLICATE KEY UPDATE name = VALUES(name), municipality = VALUES(municipality),'
				. ' iso_country = VALUES(iso_country), latitude = VALUES(latitude), longitude = VALUES(longitude),'
				. ' type = VALUES(type), updated_at = VALUES(updated_at)';

			// The placeholder list is built above from fixed strings, so the query is fully prepared.
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( $wpdb->prepare( $sql, $values ) );
		}

		return count( $rows );
	}

	/**
	 * Deletes airports not touched since a given time (dropped from the source data).
	 *
	 * @param string $updated_at UTC MySQL datetime.
	 * @return int Rows deleted.
	 */
	public function delete_older_than( string $updated_at ): int {
		global $wpdb;

		return (int) $wpdb->query(
			$wpdb->prepare( 'DELETE FROM %i WHERE updated_at < %s', Schema::table( 'airports' ), $updated_at )
		);
	}

	/**
	 * Number of airports stored.
	 */
	public function count(): int {
		global $wpdb;

		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Schema::table( 'airports' ) ) );
	}
}
