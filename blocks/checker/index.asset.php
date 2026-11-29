<?php
/**
 * Dependencies of the block's editor script.
 *
 * A build tool would generate this file. The script uses no build step, so it
 * is written by hand: without it, WordPress would load index.js before the
 * wp.blocks and wp.element globals it relies on.
 *
 * @package EU261_Delay_Checker
 */

defined( 'ABSPATH' ) || exit;

return array(
	'dependencies' => array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ),
	'version'      => EU261DC_VERSION,
);
