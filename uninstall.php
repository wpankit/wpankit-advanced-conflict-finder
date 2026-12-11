<?php
/**
 * Removes everything Conflict Finder stored: options and reports on every site, and the loader.
 *
 * @package WPAnkit\ConflictFinder
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Deletes Conflict Finder's options on the current site.
 */
function wpcf_uninstall_site() {
	global $wpdb;
	delete_option( 'wpcf_secret' );
	delete_option( 'wpcf_rescue' );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( 'wpcf_session_' ) . '%', $wpdb->esc_like( 'wpcf_fatal_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Removing our own options on uninstall.
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $wpcf_site_id ) {
		switch_to_blog( $wpcf_site_id );
		wpcf_uninstall_site();
		restore_current_blog();
	}
} else {
	wpcf_uninstall_site();
}

// Reports are user options: the key carries each site's table prefix.
global $wpdb;
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", '%' . $wpdb->esc_like( 'wpcf_last_report' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Removing our own data on uninstall.

$wpcf_loader = trailingslashit( WPMU_PLUGIN_DIR ) . 'wpankit-advanced-conflict-finder-loader.php';
if ( file_exists( $wpcf_loader ) ) {
	wp_delete_file( $wpcf_loader );
}
