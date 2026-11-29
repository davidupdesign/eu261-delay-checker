<?php
/**
 * Plugin Name:       EU261 Delay Checker
 * Plugin URI:        https://github.com/davidupdesign/eu261-delay-checker
 * Description:       Tells passengers whether a delayed flight qualifies for compensation under EU Regulation 261/2004, and how much.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            davidupdesign
 * Author URI:        https://github.com/davidupdesign
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       eu261-delay-checker
 * Domain Path:       /languages
 *
 * @package EU261_Delay_Checker
 */

namespace EU261_Delay_Checker;

defined( 'ABSPATH' ) || exit;

define( 'EU261DC_VERSION', '1.0.0' );
define( 'EU261DC_PLUGIN_FILE', __FILE__ );
define( 'EU261DC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'EU261DC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once EU261DC_PLUGIN_DIR . 'includes/autoload.php';

/*
 * Activation and deactivation hooks must be registered from the main plugin
 * file, so these are the only hook calls outside Plugin. Everything else is
 * wired in Plugin::boot(), which runs once all plugins are loaded.
 */
register_activation_hook( __FILE__, array( Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Plugin::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( Plugin::instance(), 'boot' ) );
