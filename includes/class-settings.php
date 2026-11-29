<?php
/**
 * Plugin settings.
 *
 * @package EU261_Delay_Checker
 */

namespace EU261_Delay_Checker;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the plugin's settings, stored as one array in the options table.
 */
final class Settings {

	public const OPTION = 'eu261dc_settings';

	/**
	 * A wp-config.php constant that, when defined, overrides the stored key
	 * so the secret never has to live in the database.
	 */
	public const KEY_CONSTANT = 'EU261DC_AVIATIONSTACK_KEY';

	/**
	 * Default values for every setting.
	 *
	 * @return array{aviationstack_key: string, webhook_url: string, webhook_secret: string, retention_days: int}
	 */
	public static function defaults(): array {
		return array(
			'aviationstack_key' => '',
			'webhook_url'       => '',
			'webhook_secret'    => '',
			'retention_days'    => 90,
		);
	}

	/**
	 * All settings, with defaults filled in for anything missing.
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );

		return wp_parse_args( is_array( $stored ) ? $stored : array(), self::defaults() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting name, e.g. 'webhook_url'.
	 */
	public static function get( string $key ): mixed {
		return self::all()[ $key ] ?? null;
	}

	/**
	 * The AviationStack key: the wp-config.php constant if set, else the stored setting.
	 */
	public static function api_key(): string {
		if ( self::key_from_constant() ) {
			return (string) constant( self::KEY_CONSTANT );
		}

		return (string) self::get( 'aviationstack_key' );
	}

	/**
	 * Whether the key comes from wp-config.php.
	 */
	public static function key_from_constant(): bool {
		return defined( self::KEY_CONSTANT ) && '' !== (string) constant( self::KEY_CONSTANT );
	}
}
