<?php
/**
 * Database schema.
 *
 * @package EU261_Delay_Checker
 */

namespace EU261_Delay_Checker;

defined( 'ABSPATH' ) || exit;

/**
 * Creates, upgrades and drops the plugin's custom tables.
 *
 * WordPress has no migration files. dbDelta() compares the CREATE TABLE
 * statements below with the live tables and adds or alters whatever differs,
 * so the same install() runs safely on first activation and on every upgrade.
 * DB_VERSION is bumped whenever the statements change.
 */
final class Schema {

	public const DB_VERSION     = '1.0.0';
	public const VERSION_OPTION = 'eu261dc_db_version';

	/**
	 * Full table name with the site's prefix, e.g. "wp_eu261dc_airports".
	 *
	 * @param string $name Short table name: 'airports' or 'checks'.
	 */
	public static function table( string $name ): string {
		global $wpdb;

		return $wpdb->prefix . 'eu261dc_' . $name;
	}

	/**
	 * Creates or updates both tables and records the schema version.
	 */
	public static function install(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$airports        = self::table( 'airports' );
		$checks          = self::table( 'checks' );

		// dbDelta is strict about formatting: one column per line, two spaces
		// after PRIMARY KEY, and KEY rather than INDEX.
		dbDelta(
			"CREATE TABLE {$airports} (
  iata_code char(3) NOT NULL,
  name varchar(191) NOT NULL DEFAULT '',
  municipality varchar(191) NOT NULL DEFAULT '',
  iso_country char(2) NOT NULL DEFAULT '',
  latitude decimal(9,6) NOT NULL,
  longitude decimal(9,6) NOT NULL,
  type varchar(20) NOT NULL DEFAULT '',
  updated_at datetime NOT NULL,
  PRIMARY KEY  (iata_code),
  KEY name (name),
  KEY iso_country (iso_country)
) {$charset_collate};
CREATE TABLE {$checks} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  flight_number varchar(10) DEFAULT NULL,
  flight_date date DEFAULT NULL,
  departure_iata char(3) NOT NULL,
  arrival_iata char(3) NOT NULL,
  airline_eu varchar(7) NOT NULL,
  delay_minutes smallint(5) unsigned NOT NULL,
  distance_km mediumint(8) unsigned NOT NULL,
  eligible varchar(7) NOT NULL,
  amount_eur smallint(5) unsigned NOT NULL DEFAULT 0,
  source varchar(6) NOT NULL DEFAULT 'manual',
  webhook_status varchar(20) DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY created_at (created_at)
) {$charset_collate};"
		);

		update_option( self::VERSION_OPTION, self::DB_VERSION, false );
	}

	/**
	 * Re-runs install() when the stored schema version is out of date.
	 *
	 * Activation hooks don't run when a plugin is updated in place, so this
	 * check on every load is how schema changes reach existing sites.
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( self::VERSION_OPTION ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Drops both tables. Used only on uninstall.
	 */
	public static function drop(): void {
		global $wpdb;

		foreach ( array( 'checks', 'airports' ) as $name ) {
			// %i is the identifier placeholder (WordPress 6.2+): it quotes a table name safely.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Dropping our own tables on uninstall.
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table( $name ) ) );
		}

		delete_option( self::VERSION_OPTION );
	}
}
