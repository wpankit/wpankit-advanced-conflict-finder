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

	const FILE = 'wpankit-advanced-conflict-finder-loader.php';

	/**
	 * Activation: secrets + loader. Other sites of a network get their keys on first use.
	 */
	public static function activate() {
		Session_Core::ensure_keys();
		self::install();
	}

	/**
	 * Deactivation: end the sessions, and remove the loader unless another site of the
	 * network still uses the plugin.
	 *
	 * @param bool $network_wide Whether the plugin is being network-deactivated.
	 */
	public static function deactivate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			) as $site_id ) {
				switch_to_blog( $site_id );
				self::delete_sessions();
				restore_current_blog();
			}
			self::remove();
			return;
		}
		self::delete_sessions();
		if ( ! self::active_elsewhere() ) {
			self::remove();
		}
	}

	/**
	 * Whether the plugin stays active somewhere else on the network.
	 *
	 * @return bool
	 */
	private static function active_elsewhere() {
		if ( ! is_multisite() ) {
			return false;
		}
		$network = (array) get_site_option( 'active_sitewide_plugins', array() );
		if ( isset( $network[ Session_Core::BASENAME ] ) ) {
			return true;
		}
		$current = get_current_blog_id();
		foreach ( get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		) as $site_id ) {
			if ( (int) $site_id !== $current && in_array( Session_Core::BASENAME, (array) get_blog_option( $site_id, 'active_plugins', array() ), true ) ) {
				return true;
			}
		}
		return false;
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
