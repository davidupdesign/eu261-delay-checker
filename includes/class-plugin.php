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
		add_action( 'init', array( $this, 'load_textdomain' ) );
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
		// Tables, default options and cron events are added in later tasks.
	}

	/**
	 * Runs once when the plugin is deactivated.
	 */
	public static function deactivate(): void {
		// Cron events are unscheduled here in a later task.
	}
}
