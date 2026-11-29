<?php
/**
 * Plugin bootstrap and hook wiring.
 *
 * @package EU261_Delay_Checker
 */

namespace EU261_Delay_Checker;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the plugin's services and connects them to WordPress hooks.
 *
 * Every add_action() and add_filter() call lives in this class, so this one
 * file is the map of how the plugin plugs into WordPress.
 */
final class Plugin {

	/**
	 * The single instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Returns the single plugin instance.
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Registers all hooks. Runs on `plugins_loaded`.
	 */
	public function boot(): void {
		Schema::maybe_upgrade();

		$airports = new Airport_Repository();
		$importer = new Airport_Importer( $airports );
		$cron     = new Cron( $importer );

		add_action( 'init', array( $this, 'load_textdomain' ) );

		// Scheduled jobs.
		add_action( Cron::IMPORT_HOOK, array( $cron, 'handle_import' ) );
	}

	/**
	 * Loads translations from the plugin's languages folder.
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain( 'eu261-delay-checker', false, dirname( plugin_basename( EU261DC_PLUGIN_FILE ) ) . '/languages' );
	}

	/**
	 * Runs once when the plugin is activated.
	 */
	public static function activate(): void {
		Schema::install();

		// add_option() does nothing if the option already exists, so
		// re-activating keeps the site's settings.
		add_option(
			Settings::OPTION,
			array_merge( Settings::defaults(), array( 'webhook_secret' => wp_generate_password( 32, false ) ) )
		);

		Cron::schedule();
	}

	/**
	 * Runs once when the plugin is deactivated.
	 */
	public static function deactivate(): void {
		// Data is kept; only scheduled events are removed.
		Cron::unschedule();
	}
}
