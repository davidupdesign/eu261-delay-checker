<?php
/**
 * Settings screen.
 *
 * @package EU261_Delay_Checker
 */

namespace EU261_Delay_Checker\Admin;

use EU261_Delay_Checker\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Settings → EU261 Checker, built on the Settings API.
 *
 * The register_setting() call declares the option and its sanitize callback; WordPress
 * then handles the form post to options.php, the nonce, the capability check
 * and saving. This class only describes the fields and cleans the input.
 */
final class Settings_Page {

	public const SLUG   = 'eu261dc-settings';
	private const GROUP = 'eu261dc_settings_group';

	/**
	 * Adds the page under Settings. Runs on `admin_menu`.
	 */
	public function register_menu(): void {
		add_options_page(
			__( 'EU261 Delay Checker', 'eu261-delay-checker' ),
			__( 'EU261 Checker', 'eu261-delay-checker' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Declares the option, sections and fields. Runs on `admin_init`.
	 */
	public function register_settings(): void {
		register_setting(
			self::GROUP,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => Settings::defaults(),
			)
		);

		add_settings_section(
			'eu261dc_lookup',
			__( 'Flight lookup', 'eu261-delay-checker' ),
			static function () {
				echo '<p>' . esc_html__( 'With an AviationStack key, visitors can fill in the route and delay from a flight number. The free plan covers recent flights and 100 lookups a month. Without a key, visitors enter the delay themselves.', 'eu261-delay-checker' ) . '</p>';
			},
			self::SLUG
		);
		add_settings_field( 'aviationstack_key', __( 'AviationStack API key', 'eu261-delay-checker' ), array( $this, 'render_key_field' ), self::SLUG, 'eu261dc_lookup', array( 'label_for' => 'eu261dc-aviationstack-key' ) );

		add_settings_section(
			'eu261dc_webhook',
			__( 'Webhook', 'eu261-delay-checker' ),
			static function () {
				echo '<p>' . esc_html__( 'When a check finds compensation is due, the plugin can send it to another system, such as a CRM or an automation tool. Each request is signed with the secret below in the X-EU261DC-Signature header.', 'eu261-delay-checker' ) . '</p>';
			},
			self::SLUG
		);
		add_settings_field( 'webhook_url', __( 'Webhook URL', 'eu261-delay-checker' ), array( $this, 'render_url_field' ), self::SLUG, 'eu261dc_webhook', array( 'label_for' => 'eu261dc-webhook-url' ) );
		add_settings_field( 'webhook_secret', __( 'Signing secret', 'eu261-delay-checker' ), array( $this, 'render_secret_field' ), self::SLUG, 'eu261dc_webhook', array( 'label_for' => 'eu261dc-webhook-secret' ) );

		add_settings_section( 'eu261dc_log', __( 'Check log', 'eu261-delay-checker' ), '__return_false', self::SLUG );
		add_settings_field( 'retention_days', __( 'Keep checks for', 'eu261-delay-checker' ), array( $this, 'render_retention_field' ), self::SLUG, 'eu261dc_log', array( 'label_for' => 'eu261dc-retention-days' ) );
	}

	/**
	 * Cleans the submitted settings before WordPress saves them.
	 *
	 * @param mixed $input Raw submitted values.
	 * @return array Clean settings.
	 */
	public function sanitize( mixed $input ): array {
		$input = is_array( $input ) ? $input : array();
		$clean = Settings::all();

		// The stored key is never printed back into the form, so an empty field means "keep it".
		$key = sanitize_text_field( $input['aviationstack_key'] ?? '' );
		if ( '' !== $key ) {
			$clean['aviationstack_key'] = $key;
		}

		$raw_url = trim( (string) ( $input['webhook_url'] ?? '' ) );
		$url     = esc_url_raw( $raw_url, array( 'https' ) );
		if ( '' === $raw_url ) {
			$clean['webhook_url'] = '';
		} elseif ( '' !== $url ) {
			$clean['webhook_url'] = $url;
		} else {
			add_settings_error(
				Settings::OPTION,
				'eu261dc_webhook_url',
				__( 'The webhook URL must start with https://. The previous URL was kept.', 'eu261-delay-checker' )
			);
		}

		$secret                  = sanitize_text_field( $input['webhook_secret'] ?? '' );
		$clean['webhook_secret'] = '' !== $secret ? $secret : wp_generate_password( 32, false );

		$clean['retention_days'] = min( 365, max( 1, (int) ( $input['retention_days'] ?? 90 ) ) );

		return $clean;
	}

	/**
	 * Renders the page.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<p>
				<?php
				printf(
					/* translators: %s: the shortcode. */
					esc_html__( 'Add the checker to any page with the EU261 Delay Checker block or the %s shortcode.', 'eu261-delay-checker' ),
					'<code>[eu261_checker]</code>'
				);
				?>
			</p>
			<form action="options.php" method="post">
				<?php
				settings_fields( self::GROUP );
				do_settings_sections( self::SLUG );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * The API key field. The saved key is never sent back to the browser.
	 */
	public function render_key_field(): void {
		if ( Settings::key_from_constant() ) {
			printf(
				'<input type="text" id="eu261dc-aviationstack-key" class="regular-text" value="%s" disabled>',
				esc_attr__( 'Set in wp-config.php', 'eu261-delay-checker' )
			);
			return;
		}

		$saved = '' !== (string) Settings::get( 'aviationstack_key' );
		printf(
			'<input type="password" id="eu261dc-aviationstack-key" name="%1$s[aviationstack_key]" class="regular-text" autocomplete="off" placeholder="%2$s">',
			esc_attr( Settings::OPTION ),
			esc_attr( $saved ? __( 'Saved. Leave empty to keep it.', 'eu261-delay-checker' ) : '' )
		);
		printf(
			'<p class="description">%s</p>',
			sprintf(
				/* translators: %s: constant name. */
				esc_html__( 'Or define %s in wp-config.php to keep the key out of the database.', 'eu261-delay-checker' ),
				'<code>' . esc_html( Settings::KEY_CONSTANT ) . '</code>'
			)
		);
	}

	/**
	 * The webhook URL field.
	 */
	public function render_url_field(): void {
		printf(
			'<input type="url" id="eu261dc-webhook-url" name="%1$s[webhook_url]" class="regular-text code" value="%2$s" placeholder="https://">',
			esc_attr( Settings::OPTION ),
			esc_attr( (string) Settings::get( 'webhook_url' ) )
		);
		echo '<p class="description">' . esc_html__( 'Leave empty to turn webhooks off.', 'eu261-delay-checker' ) . '</p>';
	}

	/**
	 * The signing secret field.
	 */
	public function render_secret_field(): void {
		printf(
			'<input type="text" id="eu261dc-webhook-secret" name="%1$s[webhook_secret]" class="regular-text code" value="%2$s" autocomplete="off">',
			esc_attr( Settings::OPTION ),
			esc_attr( (string) Settings::get( 'webhook_secret' ) )
		);
		echo '<p class="description">' . esc_html__( 'The receiving system uses this to check that requests really came from this site. Clear it to generate a new one.', 'eu261-delay-checker' ) . '</p>';
	}

	/**
	 * The retention field.
	 */
	public function render_retention_field(): void {
		printf(
			'<input type="number" id="eu261dc-retention-days" name="%1$s[retention_days]" class="small-text" min="1" max="365" value="%2$d"> %3$s',
			esc_attr( Settings::OPTION ),
			absint( Settings::get( 'retention_days' ) ),
			esc_html__( 'days', 'eu261-delay-checker' )
		);
		echo '<p class="description">' . esc_html__( 'Older checks are deleted once a day. Checks never include names, emails or IP addresses.', 'eu261-delay-checker' ) . '</p>';
	}

	/**
	 * Adds a Settings link to the plugin's row on the Plugins screen.
	 *
	 * @param string[] $links Existing action links.
	 * @return string[]
	 */
	public function action_links( array $links ): array {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'options-general.php?page=' . self::SLUG ) ),
				esc_html__( 'Settings', 'eu261-delay-checker' )
			)
		);

		return $links;
	}
}
