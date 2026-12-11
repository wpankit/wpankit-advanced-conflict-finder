<?php
/**
 * Installs and removes the must-use loader, and the site secrets.
 *
 * @package WPAnkit\ConflictFinder
 */

namespace WPAnkit\ConflictFinder;

defined( 'ABSPATH' ) || exit;

/**
 * Loader file management.
 */
final class Loader_Installer {

	const FILE = 'wpankit-conflict-finder-loader.php';

	/**
	 * Activation: secrets + loader.
	 */
	public static function activate() {
		if ( ! get_option( Session_Core::OPTION_SECRET ) ) {
			update_option( Session_Core::OPTION_SECRET, bin2hex( random_bytes( 32 ) ), false );
		}
		if ( ! get_option( Session_Core::OPTION_RESCUE ) ) {
			update_option( Session_Core::OPTION_RESCUE, bin2hex( random_bytes( 20 ) ), false );
		}
		self::install();
	}

	/**
	 * Deactivation: end every session and remove the loader.
	 */
	public static function deactivate() {
		self::delete_sessions();
		self::remove();
	}

	/**
	 * Path of the installed loader.
	 *
	 * @return string
	 */
	public static function target() {
		return trailingslashit( WPMU_PLUGIN_DIR ) . self::FILE;
	}

	/**
	 * Path of the loader that ships with the plugin.
	 *
	 * @return string
	 */
	public static function source() {
		return WPCF_DIR . 'mu-loader/' . self::FILE;
	}

	/**
	 * Whether the installed loader is present and current.
	 *
	 * @return bool
	 */
	public static function is_installed() {
		$target = self::target();
		return is_readable( $target ) && md5_file( $target ) === md5_file( self::source() );
	}

	/**
	 * Copies the loader into mu-plugins. Returns false when the folder is not writable.
	 *
	 * @return bool
	 */
	public static function install() {
		if ( self::is_installed() ) {
			return true;
		}
		$fs = self::filesystem();
		if ( ! $fs ) {
			return false;
		}
		if ( ! $fs->is_dir( WPMU_PLUGIN_DIR ) && ! $fs->mkdir( WPMU_PLUGIN_DIR, FS_CHMOD_DIR ) ) {
			return false;
		}
		return (bool) $fs->copy( self::source(), self::target(), true, FS_CHMOD_FILE ) && self::is_installed();
	}

	/**
	 * Removes the loader.
	 */
	public static function remove() {
		$fs = self::filesystem();
		if ( $fs && $fs->exists( self::target() ) ) {
			$fs->delete( self::target() );
		}
	}

	/**
	 * Deletes every stored session and captured error.
	 */
	public static function delete_sessions() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( Session_Core::OPTION_PREFIX ) . '%', $wpdb->esc_like( Session_Core::FATAL_PREFIX ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Bulk delete of our own options.
		wp_cache_delete( 'alloptions', 'options' );
	}

	/**
	 * Direct filesystem access, or null when WordPress would need FTP credentials.
	 *
	 * @return \WP_Filesystem_Base|null
	 */
	private static function filesystem() {
		global $wp_filesystem;
		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( 'direct' !== get_filesystem_method( array(), WP_CONTENT_DIR ) ) {
			return null;
		}
		if ( ! WP_Filesystem() ) {
			return null;
		}
		return $wp_filesystem;
	}
}
