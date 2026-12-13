<?php
/**
 * Uninstall cleanup for AI Search Visibility.
 *
 * Runs only when the plugin is deleted from the Plugins screen. Removes every
 * option, transient and scheduled event the plugin created, so nothing is left
 * behind. Deactivating the plugin does NOT run this file.
 *
 * @package AI_Search_Visibility
 */

// Exit if this file is called directly or not during an uninstall.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove all of this plugin's stored data for the current site.
 */
function aisfw_uninstall_cleanup() {
	// Options.
	$options = array(
		'aisfw_opts',          // settings
		'aisfw_bot_log',       // 30-day crawl tally
		'aisfw_endpoint_hits', // llms.txt / markdown fetch counts
		'aisfw_ip_ranges',     // cached AI company IP ranges
		'aisfw_site_token',    // anonymous study site id
		'aisfw_ver',           // version marker
	);
	foreach ( $options as $opt ) {
		delete_option( $opt );
	}

	// Transients.
	delete_transient( 'aisfw_llms_check' );

	// Scheduled events.
	$hooks = array(
		'aisfw_flush_log',
		'aisfw_report',
		'aisfw_verify_refresh',
		'aisfw_verify_refresh_once',
	);
	foreach ( $hooks as $hook ) {
		wp_clear_scheduled_hook( $hook );
	}
}

if ( is_multisite() ) {
	// Clean every site in the network.
	$aisfw_site_ids = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
	foreach ( $aisfw_site_ids as $aisfw_site_id ) {
		switch_to_blog( (int) $aisfw_site_id );
		aisfw_uninstall_cleanup();
		restore_current_blog();
	}
} else {
	aisfw_uninstall_cleanup();
}
