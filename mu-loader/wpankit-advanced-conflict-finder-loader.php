<?php
/**
 * Plugin Name: Conflict Finder loader
 * Description: Lets Conflict Finder switch plugins off for your own browser session only. Added and removed by Conflict Finder; does nothing on its own.
 * Version:     1.0.0
 * Author:      Ankit Panchal
 * License:     GPL-2.0-or-later
 *
 * @package WPAnkit\ConflictFinder
 */

defined( 'ABSPATH' ) || exit;

$wpcf_loader_core = WP_PLUGIN_DIR . '/wpankit-advanced-conflict-finder/includes/class-session-core.php';
if ( is_readable( $wpcf_loader_core ) ) {
	require_once $wpcf_loader_core;
	\WPAnkit\ConflictFinder\Session_Core::boot();
}
unset( $wpcf_loader_core );
