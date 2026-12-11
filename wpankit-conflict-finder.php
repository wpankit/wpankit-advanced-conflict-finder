<?php
/**
 * Plugin Name:       Conflict Finder
 * Plugin URI:        https://applyfilters.com/plugins/conflict-finder/
 * Description:       Find which plugin broke your site, automatically. Plugins are switched off only for you while it tests, so visitors see the normal site.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            ApplyFilters
 * Author URI:        https://applyfilters.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wpankit-conflict-finder
 *
 * @package WPAnkit\ConflictFinder
 */

defined( 'ABSPATH' ) || exit;

define( 'WPCF_VERSION', '1.0.0' );
define( 'WPCF_FILE', __FILE__ );
define( 'WPCF_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPCF_URL', plugin_dir_url( __FILE__ ) );

require_once WPCF_DIR . 'includes/class-session-core.php';
require_once WPCF_DIR . 'includes/class-need-test.php';
require_once WPCF_DIR . 'includes/class-bisector.php';
require_once WPCF_DIR . 'includes/class-loader-installer.php';
require_once WPCF_DIR . 'includes/class-runner.php';
require_once WPCF_DIR . 'includes/class-rest.php';
require_once WPCF_DIR . 'includes/class-admin.php';

register_activation_hook( __FILE__, array( 'WPAnkit\ConflictFinder\Loader_Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'WPAnkit\ConflictFinder\Loader_Installer', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'WPAnkit\ConflictFinder\Admin', 'init' ) );
add_action( 'rest_api_init', array( 'WPAnkit\ConflictFinder\Rest', 'register' ) );
