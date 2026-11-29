<?php
/**
 * Scheduled jobs.
 *
 * @package EU261_Delay_Checker
 */

namespace EU261_Delay_Checker;

defined( 'ABSPATH' ) || exit;

/**
 * Schedules the plugin's WP-Cron events and handles the recurring ones.
 *
 * WP-Cron is not a system clock: WordPress checks for due events when a page
 * is requested and runs them then. On a production site you'd set
 * DISABLE_WP_CRON and call wp-cron.php from a real cron job instead.
 */
final class Cron {

	public const IMPORT_HOOK  = 'eu261dc_import_airports';
	public const CLEANUP_HOOK = 'eu261dc_cleanup_checks';
	public const WEBHOOK_HOOK = 'eu261dc_send_webhook';

	/**
	 * Airport importer.
	 *
	 * @var Airport_Importer
	 */
	private Airport_Importer $importer;

	/**
	 * Checks table access.
	 *
	 * @var Check_Repository
	 */
	private Check_Repository $checks;

	/**
	 * Creates the cron handler.
	 *
	 * @param Airport_Importer $importer Airport importer.
	 * @param Check_Repository $checks   Checks table access.
	 */
	public function __construct( Airport_Importer $importer, Check_Repository $checks ) {
		$this->importer = $importer;
		$this->checks   = $checks;
	}

	/**
	 * Schedules the recurring events: a weekly airport import and a daily log cleanup. Runs on activation.
	 *
	 * The first import is due immediately, so airports appear on the next page
	 * load rather than in a week. Activation itself never downloads anything.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::IMPORT_HOOK ) ) {
			wp_schedule_event( time(), 'weekly', self::IMPORT_HOOK );
		}

		if ( ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CLEANUP_HOOK );
		}
	}

	/**
	 * Removes every event the plugin scheduled. Runs on deactivation and uninstall.
	 */
	public static function unschedule(): void {
		foreach ( array( self::IMPORT_HOOK, self::CLEANUP_HOOK, self::WEBHOOK_HOOK ) as $hook ) {
			wp_unschedule_hook( $hook );
		}
	}

	/**
	 * Handles the import event.
	 */
	public function handle_import(): void {
		$this->importer->run();
	}

	/**
	 * Handles the daily cleanup event: deletes checks older than the retention period.
	 */
	public function handle_cleanup(): void {
		$this->checks->delete_older_than_days( max( 1, (int) Settings::get( 'retention_days' ) ) );
	}
}
