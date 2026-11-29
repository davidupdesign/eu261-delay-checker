<?php
/**
 * Removes everything the plugin stored when it is deleted from the Plugins screen.
 *
 * WordPress runs this file only on uninstall (not on deactivation), and
 * defines WP_UNINSTALL_PLUGIN first.
 *
 * @package EU261_Delay_Checker
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/autoload.php';

EU261_Delay_Checker\Schema::drop();

delete_option( EU261_Delay_Checker\Settings::OPTION );
delete_option( EU261_Delay_Checker\Airport_Importer::STATUS_OPTION );
delete_option( EU261_Delay_Checker\Flight_Api_Client::BUDGET_OPTION );

global $wpdb;

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup of our own transients.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_eu261dc_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_eu261dc_' ) . '%'
	)
);

EU261_Delay_Checker\Cron::unschedule();
