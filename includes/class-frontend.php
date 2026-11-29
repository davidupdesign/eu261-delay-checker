<?php
/**
 * Frontend output.
 *
 * @package EU261_Delay_Checker
 */

namespace EU261_Delay_Checker;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the checker for the shortcode and the block, and loads its assets
 * only on pages that show it.
 */
final class Frontend {

	public const HANDLE    = 'eu261dc-checker';
	public const SHORTCODE = 'eu261_checker';
	public const BLOCK     = 'eu261dc/checker';

	/**
	 * Whether the JS config has been printed on this page.
	 *
	 * @var bool
	 */
	private bool $config_added = false;

	/**
	 * Registers (declares, without loading) the CSS and JS. Runs on `init`.
	 */
	public function register_assets(): void {
		wp_register_style( self::HANDLE, EU261DC_PLUGIN_URL . 'assets/css/checker.css', array(), EU261DC_VERSION );
		wp_register_script(
			self::HANDLE,
			EU261DC_PLUGIN_URL . 'assets/js/checker.js',
			array(),
			EU261DC_VERSION,
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
	}

	/**
	 * Loads the stylesheet in <head> when the current page contains the checker,
	 * so the form doesn't shift once styles arrive. Runs on `wp_enqueue_scripts`.
	 */
	public function enqueue_early(): void {
		if ( $this->page_has_checker() ) {
			wp_enqueue_style( self::HANDLE );
		}
	}

	/**
	 * Whether the main post on this page uses the shortcode or block.
	 */
	public function page_has_checker(): bool {
		if ( ! is_singular() ) {
			return false;
		}

		$post = get_post();

		return $post instanceof \WP_Post
			&& ( has_shortcode( $post->post_content, self::SHORTCODE ) || has_block( self::BLOCK, $post ) );
	}

	/**
	 * Prints schema.org JSON-LD describing the checker, on pages that contain it.
	 * Runs on `wp_head`.
	 */
	public function print_json_ld(): void {
		if ( ! $this->page_has_checker() ) {
			return;
		}

		$data = array(
			'@context'            => 'https://schema.org',
			'@type'               => 'WebApplication',
			'name'                => __( 'EU261 flight delay compensation checker', 'eu261-delay-checker' ),
			'description'         => __( 'Check whether a delayed flight qualifies for compensation under EU Regulation 261/2004, and how much.', 'eu261-delay-checker' ),
			'url'                 => get_permalink(),
			'applicationCategory' => 'TravelApplication',
			'operatingSystem'     => 'Any',
			'offers'              => array(
				'@type'         => 'Offer',
				'price'         => '0',
				'priceCurrency' => 'EUR',
			),
		);

		/**
		 * Filters the checker's JSON-LD before it is printed.
		 *
		 * @param array $data schema.org data.
		 */
		$data = apply_filters( 'eu261dc_json_ld', $data );

		// JSON_HEX_TAG turns < and > into \u003C / \u003E, so no value can close the script tag.
		wp_print_inline_script_tag(
			(string) wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ),
			array( 'type' => 'application/ld+json' )
		);
	}

	/**
	 * Shortcode callback for [eu261_checker title="..."].
	 *
	 * @param array|string $atts Shortcode attributes (an empty string when there are none).
	 */
	public function shortcode( array|string $atts ): string {
		return $this->render( is_array( $atts ) ? $atts : array() );
	}

	/**
	 * Renders the checker. Shared by the shortcode and the block.
	 *
	 * @param array $atts Attributes: 'title'.
	 * @return string Escaped HTML.
	 */
	public function render( array $atts ): string {
		$atts = shortcode_atts(
			array( 'title' => __( 'Check your flight delay compensation', 'eu261-delay-checker' ) ),
			$atts,
			self::SHORTCODE
		);

		// Enqueued here, so the files load only where the checker is shown.
		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script( self::HANDLE );

		if ( ! $this->config_added ) {
			wp_add_inline_script( self::HANDLE, 'window.eu261dcChecker = ' . wp_json_encode( $this->config() ) . ';', 'before' );
			$this->config_added = true;
		}

		$title          = (string) $atts['title'];
		$lookup_enabled = '' !== Settings::api_key();
		$id             = wp_unique_id( 'eu261dc-' );

		ob_start();
		include EU261DC_PLUGIN_DIR . 'templates/checker-form.php';

		return (string) ob_get_clean();
	}

	/**
	 * Settings and translated strings for checker.js.
	 */
	private function config(): array {
		return array(
			'restUrl'       => esc_url_raw( rest_url( Rest_Controller::NAMESPACE . '/' ) ),
			'nonce'         => wp_create_nonce( 'wp_rest' ),
			'lookupEnabled' => '' !== Settings::api_key(),
			'i18n'          => array(
				'pickAirport'    => __( 'Choose an airport from the list.', 'eu261-delay-checker' ),
				'enterFlight'    => __( 'Enter the flight number and date first.', 'eu261-delay-checker' ),
				'badDelay'       => __( 'Enter the delay as whole hours and minutes, up to 72 hours in total.', 'eu261-delay-checker' ),
				'finding'        => __( 'Finding flight…', 'eu261-delay-checker' ),
				'checking'       => __( 'Checking…', 'eu261-delay-checker' ),
				/* translators: %s: flight number, e.g. LH2557. */
				'found'          => __( 'Found %s. We filled in the route and delay; check them before you continue.', 'eu261-delay-checker' ),
				/* translators: %s: flight number, e.g. LH2557. */
				'foundNoDelay'   => __( 'Found %s and filled in the route. Its arrival delay isn\'t known yet, so enter it yourself.', 'eu261-delay-checker' ),
				'rateLimited'    => __( 'Too many checks in a short time. Wait a minute and try again.', 'eu261-delay-checker' ),
				'expired'        => __( 'This page has expired. Reload it and try again.', 'eu261-delay-checker' ),
				'network'        => __( 'Could not reach the server. Check your connection and try again.', 'eu261-delay-checker' ),
				/* translators: %s: amount, e.g. €400. */
				'verdictYes'     => __( 'You can claim %s per passenger.', 'eu261-delay-checker' ),
				/* translators: %s: amount, e.g. €600. */
				'verdictDepends' => __( 'You can claim %s per passenger if your airline is based in the EU, Iceland, Norway, Liechtenstein or Switzerland.', 'eu261-delay-checker' ),
				'verdictNo'      => __( 'This delay doesn\'t qualify for EU261 compensation.', 'eu261-delay-checker' ),
				'stubYes'        => __( 'per passenger', 'eu261-delay-checker' ),
				'stubDepends'    => __( 'if EU airline', 'eu261-delay-checker' ),
				'stubNo'         => __( 'not covered', 'eu261-delay-checker' ),
				'distance'       => __( 'Distance', 'eu261-delay-checker' ),
				'delay'          => __( 'Arrival delay', 'eu261-delay-checker' ),
				/* translators: %s: distance in kilometres. */
				'km'             => __( '%s km', 'eu261-delay-checker' ),
				/* translators: 1: hours, 2: minutes. */
				'hoursMinutes'   => __( '%1$s h %2$s min', 'eu261-delay-checker' ),
				'why'            => __( 'How we worked it out', 'eu261-delay-checker' ),
			),
		);
	}
}
