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
	 * Frontend renderer, shared by the shortcode and the block.
	 *
	 * @var Frontend|null
	 */
	private ?Frontend $frontend = null;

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
		$checks   = new Check_Repository();
		$importer = new Airport_Importer( $airports );
		$cron     = new Cron( $importer, $checks );

		/**
		 * Filters which ISO country codes count as EU261 territory.
		 *
		 * @param string[] $codes ISO 3166-1 alpha-2 codes.
		 */
		$territory = new Eu_Territory( apply_filters( 'eu261dc_eu_country_codes', Eu_Territory::DEFAULT_CODES ) );
		$engine    = new Rules_Engine( $territory );
		$flights   = new Flight_Api_Client( Settings::api_key() );
		$rest      = new Rest_Controller( $airports, $checks, $engine, new Rate_Limiter(), $flights );

		$this->frontend = new Frontend();

		add_action( 'init', array( $this, 'load_textdomain' ) );

		// Frontend: assets, shortcode.
		add_action( 'init', array( $this->frontend, 'register_assets' ) );
		add_action( 'init', array( $this, 'register_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this->frontend, 'enqueue_early' ) );
		add_action( 'wp_head', array( $this->frontend, 'print_json_ld' ) );

		// Block: registered after the assets (priority 20), since block.json refers to the style handle.
		add_action( 'init', array( $this, 'register_block' ), 20 );

		// REST API.
		add_action( 'rest_api_init', array( $rest, 'register_routes' ) );

		// Webhooks: react to our own event, deliver later through WP-Cron.
		$webhooks = new Webhook_Dispatcher( $checks );
		add_action( 'eu261dc_check_completed', array( $webhooks, 'on_check_completed' ), 10, 2 );
		add_action( Webhook_Dispatcher::HOOK, array( $webhooks, 'send' ), 10, 2 );

		// Scheduled jobs.
		add_action( Cron::IMPORT_HOOK, array( $cron, 'handle_import' ) );
		add_action( Cron::CLEANUP_HOOK, array( $cron, 'handle_cleanup' ) );

		// Admin screens are only built in wp-admin.
		if ( is_admin() ) {
			$settings_page = new Admin\Settings_Page();
			$tools_page    = new Admin\Tools_Page( $airports, $checks, $importer );

			add_action( 'admin_menu', array( $settings_page, 'register_menu' ) );
			add_action( 'admin_menu', array( $tools_page, 'register_menu' ) );
			add_action( 'admin_init', array( $settings_page, 'register_settings' ) );
			add_action( 'admin_post_' . Admin\Tools_Page::IMPORT_ACTION, array( $tools_page, 'handle_import_now' ) );
			add_filter( 'plugin_action_links_' . plugin_basename( EU261DC_PLUGIN_FILE ), array( $settings_page, 'action_links' ) );
		}
	}

	/**
	 * The frontend renderer.
	 */
	public function frontend(): Frontend {
		if ( null === $this->frontend ) {
			$this->frontend = new Frontend();
		}

		return $this->frontend;
	}

	/**
	 * Registers the block from its block.json. Runs on `init`.
	 */
	public function register_block(): void {
		register_block_type( EU261DC_PLUGIN_DIR . 'blocks/checker' );
	}

	/**
	 * Registers [eu261_checker]. Runs on `init`.
	 */
	public function register_shortcode(): void {
		add_shortcode( Frontend::SHORTCODE, array( $this->frontend(), 'shortcode' ) );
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
