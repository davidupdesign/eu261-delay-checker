<?php
/**
 * OurAirports importer.
 *
 * @package EU261_Delay_Checker
 */

namespace EU261_Delay_Checker;

use Generator;
use RuntimeException;
use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * Downloads the public-domain OurAirports dataset and loads the airports the
 * checker needs (large and medium airports with scheduled service and an
 * IATA code, roughly 3,000 rows) into the airports table.
 */
final class Airport_Importer {

	public const SOURCE_URL    = 'https://davidmegginson.github.io/ourairports-data/airports.csv';
	public const STATUS_OPTION = 'eu261dc_import_status';
	public const LOCK_KEY      = 'eu261dc_import_lock';

	/**
	 * A full download yields about 3,000 airports. Far fewer means the file was
	 * cut off or changed shape, so stale rows are kept rather than deleted.
	 */
	public const MIN_EXPECTED_ROWS = 1000;

	/**
	 * Airports table access.
	 *
	 * @var Airport_Repository
	 */
	private Airport_Repository $repository;

	/**
	 * Creates the importer.
	 *
	 * @param Airport_Repository $repository Airports table access.
	 */
	public function __construct( Airport_Repository $repository ) {
		$this->repository = $repository;
	}

	/**
	 * Downloads and imports the dataset. Safe to call from cron or an admin action.
	 *
	 * @return array{status: string, imported: int, finished_at: string, duration_s: float, error: string}
	 */
	public function run(): array {
		if ( get_transient( self::LOCK_KEY ) ) {
			return $this->status( 'locked', 0, 0.0, '' );
		}

		// A lock, so a cron run and an "Import now" click can't overlap.
		set_transient( self::LOCK_KEY, 1, 10 * MINUTE_IN_SECONDS );

		$started = microtime( true );

		try {
			$imported = $this->import_from_source( current_time( 'mysql', true ) );
			$status   = $this->status( 'ok', $imported, microtime( true ) - $started, '' );
		} catch ( Throwable $e ) {
			$status = $this->status( 'error', 0, microtime( true ) - $started, $e->getMessage() );
		} finally {
			delete_transient( self::LOCK_KEY );
		}

		update_option( self::STATUS_OPTION, $status, false );

		return $status;
	}

	/**
	 * Downloads the CSV, imports it, then removes airports no longer in the source.
	 *
	 * @param string $run_at UTC MySQL datetime marking this run.
	 * @return int Airports imported.
	 * @throws RuntimeException When the download fails or yields too few airports.
	 */
	private function import_from_source( string $run_at ): int {
		// download_url() lives in an admin-only file that isn't loaded during cron.
		require_once ABSPATH . 'wp-admin/includes/file.php';

		$file = download_url( self::SOURCE_URL, 60 );
		if ( is_wp_error( $file ) ) {
			throw new RuntimeException( esc_html( $file->get_error_message() ) );
		}

		try {
			$imported = $this->import_file( $file, $run_at );
		} finally {
			wp_delete_file( $file );
		}

		if ( $imported < self::MIN_EXPECTED_ROWS ) {
			throw new RuntimeException(
				/* translators: %d: number of airports found in the downloaded file. */
				esc_html( sprintf( __( 'Only %d airports found; kept the existing data.', 'eu261-delay-checker' ), $imported ) )
			);
		}

		$this->repository->delete_older_than( $run_at );

		return $imported;
	}

	/**
	 * Imports a downloaded CSV file.
	 *
	 * @param string $path       Path to the OurAirports airports.csv.
	 * @param string $updated_at UTC MySQL datetime stamped on every imported row.
	 * @return int Airports imported.
	 */
	public function import_file( string $path, string $updated_at ): int {
		$batch    = array();
		$imported = 0;

		foreach ( self::read_rows( $path ) as $row ) {
			$airport = self::parse_row( $row );
			if ( null === $airport ) {
				continue;
			}

			$batch[] = $airport;
			if ( count( $batch ) >= 500 ) {
				$imported += $this->repository->upsert_many( $batch, $updated_at );
				$batch     = array();
			}
		}

		if ( $batch ) {
			$imported += $this->repository->upsert_many( $batch, $updated_at );
		}

		return $imported;
	}

	/**
	 * Streams a CSV file as header-keyed rows, one at a time, so the 12 MB
	 * file is never held in memory. fgetcsv handles quoted commas and quotes.
	 *
	 * @param string $path CSV file path.
	 * @return Generator<int, array<string, string>>
	 * @throws RuntimeException When the file can't be opened.
	 */
	public static function read_rows( string $path ): Generator {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming a local temp file; WP_Filesystem has no streaming reader.
		$handle = fopen( $path, 'r' );
		if ( false === $handle ) {
			throw new RuntimeException( 'Could not open the airports file.' );
		}

		try {
			$header = fgetcsv( $handle, null, ',', '"', '' );
			if ( ! is_array( $header ) ) {
				return;
			}

			$columns = count( $header );
			while ( false !== ( $row = fgetcsv( $handle, null, ',', '"', '' ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
				if ( count( $row ) === $columns ) {
					yield array_combine( $header, $row );
				}
			}
		} finally {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Pairs with fopen above.
			fclose( $handle );
		}
	}

	/**
	 * Turns one OurAirports row into a row for the airports table, or null if
	 * the airport isn't useful to the checker.
	 *
	 * @param array<string, string> $row Header-keyed CSV row.
	 * @return array{iata_code: string, name: string, municipality: string, iso_country: string, latitude: float, longitude: float, type: string}|null
	 */
	public static function parse_row( array $row ): ?array {
		$iata = $row['iata_code'] ?? '';
		$type = $row['type'] ?? '';

		if ( ! preg_match( '/^[A-Z]{3}$/', $iata )
			|| ! in_array( $type, array( 'large_airport', 'medium_airport' ), true )
			|| 'yes' !== ( $row['scheduled_service'] ?? '' ) ) {
			return null;
		}

		return array(
			'iata_code'    => $iata,
			'name'         => mb_substr( (string) ( $row['name'] ?? '' ), 0, 191 ),
			'municipality' => mb_substr( (string) ( $row['municipality'] ?? '' ), 0, 191 ),
			'iso_country'  => strtoupper( (string) ( $row['iso_country'] ?? '' ) ),
			'latitude'     => (float) ( $row['latitude_deg'] ?? 0 ),
			'longitude'    => (float) ( $row['longitude_deg'] ?? 0 ),
			'type'         => $type,
		);
	}

	/**
	 * Builds a status array.
	 *
	 * @param string $status   'ok', 'error' or 'locked'.
	 * @param int    $imported Airports imported.
	 * @param float  $duration Seconds taken.
	 * @param string $error    Error message, if any.
	 */
	private function status( string $status, int $imported, float $duration, string $error ): array {
		return array(
			'status'      => $status,
			'imported'    => $imported,
			'finished_at' => current_time( 'mysql', true ),
			'duration_s'  => round( $duration, 2 ),
			'error'       => $error,
		);
	}
}
