<?php
/**
 * Removes everything Conflict Finder stored: options, reports and the loader.
 *
 * @package WPAnkit\ConflictFinder
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

delete_option( 'wpcf_secret' );
delete_option( 'wpcf_rescue' );
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( 'wpcf_session_' ) . '%', $wpdb->esc_like( 'wpcf_fatal_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Removing our own options on uninstall.
delete_metadata( 'user', 0, 'wpcf_last_report', '', true );

$wpcf_loader = trailingslashit( WPMU_PLUGIN_DIR ) . 'wpankit-conflict-finder-loader.php';
if ( file_exists( $wpcf_loader ) ) {
	wp_delete_file( $wpcf_loader );
}
