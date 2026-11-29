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
	 * Creates the cron handler.
	 *
	 * @param Airport_Importer $importer Airport importer.
	 */
	public function __construct( Airport_Importer $importer ) {
		$this->importer = $importer;
	}

	/**
	 * Schedules the recurring events. Runs on activation.
	 *
	 * The first import is due immediately, so airports appear on the next page
	 * load rather than in a week. Activation itself never downloads anything.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::IMPORT_HOOK ) ) {
			wp_schedule_event( time(), 'weekly', self::IMPORT_HOOK );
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
}
