<?php
/**
 * PHPUnit bootstrap.
 *
 * The unit tests cover the pure-PHP domain classes (distance, territory,
 * rules engine, parsers), so WordPress itself is not loaded. ABSPATH only
 * needs to exist so the plugin files' direct-access guard lets them load.
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', sys_get_temp_dir() . '/' );
}

require_once dirname( __DIR__ ) . '/includes/autoload.php';
