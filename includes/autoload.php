<?php
/**
 * Class autoloader.
 *
 * Maps classes in the EU261_Delay_Checker namespace to files that follow the
 * WordPress naming convention:
 *
 *   EU261_Delay_Checker\Rules_Engine        => includes/class-rules-engine.php
 *   EU261_Delay_Checker\Admin\Settings_Page => includes/admin/class-settings-page.php
 *
 * This replaces Composer's autoloader so the plugin has no runtime
 * dependencies and works when copied straight into wp-content/plugins.
 *
 * @package EU261_Delay_Checker
 */

defined( 'ABSPATH' ) || exit;

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'EU261_Delay_Checker\\';

		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}

		$parts = explode( '\\', substr( $class_name, strlen( $prefix ) ) );
		$class = array_pop( $parts );

		$directory = '';
		foreach ( $parts as $part ) {
			$directory .= strtolower( $part ) . '/';
		}

		$file = __DIR__ . '/' . $directory . 'class-' . strtolower( str_replace( '_', '-', $class ) ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);
