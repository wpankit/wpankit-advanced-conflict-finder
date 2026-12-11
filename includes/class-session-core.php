<?php
/**
 * Session core: everything the must-use loader needs before normal plugins load.
 *
 * This file runs very early (from mu-plugins), before pluggable functions exist,
 * so it only uses options, the database and plain PHP.
 *
 * @package WPAnkit\ConflictFinder
 */

namespace WPAnkit\ConflictFinder;

defined( 'ABSPATH' ) || exit;

// The loader may already have loaded this file through another path (symlinks).
if ( class_exists( __NAMESPACE__ . '\Session_Core', false ) ) {
	return;
}

/**
 * Reads, checks and applies a Conflict Finder session for the current request.
 */
final class Session_Core {

	const COOKIE        = 'wpcf_session';
	const OPTION_SECRET = 'wpcf_secret';
	const OPTION_RESCUE = 'wpcf_rescue';
	const OPTION_PREFIX = 'wpcf_session_';
	const FATAL_PREFIX  = 'wpcf_fatal_';
	const BASENAME      = 'wpankit-advanced-conflict-finder/wpankit-advanced-conflict-finder.php';
	const LIFETIME      = 3600;

	/**
	 * Session for this request, once looked up. False = not looked up yet.
	 *
	 * @var array|null|false
	 */
	private static $current = false;

	/**
	 * Entry point, called by the must-use loader.
	 */
	public static function boot() {
		if ( ! self::plugin_is_active() ) {
			return;
		}

		if ( isset( $_GET['wpcf-rescue'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The secret rescue key is the check.
			self::handle_rescue( sanitize_text_field( wp_unslash( $_GET['wpcf-rescue'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		$session = self::current();
		if ( ! $session ) {
			return;
		}

		if ( isset( $_GET['wpcf-exit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Ending your own session needs no nonce.
			self::end( $session['id'] );
			self::redirect( remove_query_arg( 'wpcf-exit' ) );
		}

		if ( self::is_control_request() ) {
			// The runner's own requests never load the plugins under test, so a plugin
			// that crashes every page cannot stop the search or the report.
			self::$control = true;
			self::block_saving();
			add_filter( 'pre_get_ready_cron_jobs', '__return_empty_array', PHP_INT_MAX );
			return;
		}

		if ( 'report' === $session['mode'] ) {
			return; // Search finished: the site is normal again for this admin.
		}

		self::apply( $session );
	}

	/**
	 * True for the runner's own requests: its REST routes and its Tools screen.
	 *
	 * @var bool
	 */
	private static $control = false;

	/**
	 * Whether this request is one of the runner's own.
	 *
	 * @return bool
	 */
	private static function is_control_request() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? rawurldecode( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) ) : '';
		if ( false !== strpos( $uri, '/wpcf/v1/' ) || '/wpcf/v1' === substr( $uri, -8 ) ) {
			return true;
		}
		return false !== strpos( $uri, '/wp-admin/' ) && isset( $_GET['page'] ) && 'wpankit-advanced-conflict-finder' === $_GET['page']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing check.
	}

	/**
	 * Removes every filter this class added, so the real plugin list can be changed.
	 */
	public static function detach() {
		remove_filter( 'option_active_plugins', array( __CLASS__, 'filter_plugins' ), PHP_INT_MAX );
		remove_filter( 'pre_update_option_active_plugins', array( __CLASS__, 'keep_stored_plugins' ), PHP_INT_MAX );
		remove_filter( 'site_option_active_sitewide_plugins', array( __CLASS__, 'filter_network_plugins' ), PHP_INT_MAX );
		remove_filter( 'pre_update_site_option_active_sitewide_plugins', array( __CLASS__, 'keep_stored_network_plugins' ), PHP_INT_MAX );
		self::$control = false;
	}

	/**
	 * Filters the plugin list and blocks saving it (both kinds of request).
	 */
	private static function block_saving() {
		add_filter( 'option_active_plugins', array( __CLASS__, 'filter_plugins' ), PHP_INT_MAX );
		add_filter( 'pre_update_option_active_plugins', array( __CLASS__, 'keep_stored_plugins' ), PHP_INT_MAX );
		if ( is_multisite() ) {
			add_filter( 'site_option_active_sitewide_plugins', array( __CLASS__, 'filter_network_plugins' ), PHP_INT_MAX );
			add_filter( 'pre_update_site_option_active_sitewide_plugins', array( __CLASS__, 'keep_stored_network_plugins' ), PHP_INT_MAX );
		}
		if ( ! headers_sent() ) {
			header( 'Cache-Control: no-cache, must-revalidate, max-age=0, private' );
		}
	}

	/**
	 * Whether Conflict Finder itself is active (raw option, before any filter).
	 *
	 * @return bool
	 */
	private static function plugin_is_active() {
		$active = get_option( 'active_plugins', array() );
		if ( is_array( $active ) && in_array( self::BASENAME, $active, true ) ) {
			return true;
		}
		if ( is_multisite() ) {
			$network = get_site_option( 'active_sitewide_plugins', array() );
			return is_array( $network ) && isset( $network[ self::BASENAME ] );
		}
		return false;
	}

	/**
	 * The valid session for this browser, or null.
	 *
	 * A session is valid only when the signed cookie matches a stored session that has
	 * not expired AND the browser's WordPress login belongs to the same login session.
	 *
	 * @return array|null
	 */
	public static function current() {
		if ( false !== self::$current ) {
			return self::$current;
		}
		self::$current = null;

		$id = self::cookie_session_id();
		if ( ! $id ) {
			return null;
		}

		$session = get_option( self::OPTION_PREFIX . $id );
		if ( ! is_array( $session ) || empty( $session['expires'] ) || (int) $session['expires'] < time() ) {
			return null;
		}

		$token = self::login_token();
		if ( ! $token || ! hash_equals( (string) $session['token_hash'], hash( 'sha256', $token ) ) ) {
			return null;
		}

		self::$current = $session;
		return $session;
	}

	/**
	 * Forget the cached lookup (after the session changes in this request).
	 */
	public static function reset_cache() {
		self::$current = false;
	}

	/**
	 * Session id from the signed cookie, or an empty string.
	 *
	 * @return string
	 */
	private static function cookie_session_id() {
		if ( empty( $_COOKIE[ self::COOKIE ] ) ) {
			return '';
		}
		$raw   = sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) );
		$parts = explode( '.', $raw );
		if ( 2 !== count( $parts ) || ! preg_match( '/^[a-f0-9]{32}$/', $parts[0] ) ) {
			return '';
		}
		return hash_equals( self::sign( $parts[0] ), $parts[1] ) ? $parts[0] : '';
	}

	/**
	 * Signs a session id with the site secret.
	 *
	 * @param string $id Session id.
	 * @return string
	 */
	public static function sign( $id ) {
		$secret = (string) get_option( self::OPTION_SECRET, '' );
		if ( '' === $secret ) {
			// Fail closed: a random value never matches a cookie.
			return bin2hex( random_bytes( 32 ) );
		}
		return hash_hmac( 'sha256', $id, $secret );
	}

	/**
	 * Creates this site's signing secret and rescue key when missing. On multisite each
	 * site has its own, and network activation runs the activation hook on one site only.
	 */
	public static function ensure_keys() {
		if ( ! get_option( self::OPTION_SECRET ) ) {
			update_option( self::OPTION_SECRET, bin2hex( random_bytes( 32 ) ), false );
		}
		if ( ! get_option( self::OPTION_RESCUE ) ) {
			update_option( self::OPTION_RESCUE, bin2hex( random_bytes( 20 ) ), false );
		}
	}

	/**
	 * The session token from the browser's logged-in cookie, or an empty string.
	 *
	 * The token ties a Conflict Finder session to one login: another account, or the same
	 * account in another browser, has a different token.
	 *
	 * @return string
	 */
	public static function login_token() {
		$parsed = self::parse_login_cookie();
		return $parsed ? $parsed['token'] : '';
	}

	/**
	 * Parts of the logged-in cookie (no signature check: WordPress checks it later).
	 *
	 * @return array|null Keys: username, expiration, token.
	 */
	private static function parse_login_cookie() {
		if ( ! defined( 'LOGGED_IN_COOKIE' ) ) {
			if ( ! function_exists( 'wp_cookie_constants' ) ) {
				return null;
			}
			wp_cookie_constants();
		}
		if ( empty( $_COOKIE[ LOGGED_IN_COOKIE ] ) ) {
			return null;
		}
		$parts = explode( '|', sanitize_text_field( wp_unslash( $_COOKIE[ LOGGED_IN_COOKIE ] ) ) );
		if ( 4 !== count( $parts ) || (int) $parts[1] < time() ) {
			return null;
		}
		return array(
			'username'   => $parts[0],
			'expiration' => (int) $parts[1],
			'token'      => $parts[2],
		);
	}

	/**
	 * Applies the session to this request: plugin list, theme, cron, caching, error capture.
	 *
	 * @param array $session Session.
	 */
	private static function apply( array $session ) {
		self::block_saving();

		$theme = self::session_theme( $session );
		if ( $theme ) {
			$stylesheet = $theme;
			add_filter(
				'pre_option_stylesheet',
				static function () use ( $stylesheet ) {
					return $stylesheet;
				}
			);
			add_filter(
				'pre_option_template',
				static function () use ( $stylesheet ) {
					return $stylesheet;
				}
			);
		}

		// Scheduled jobs never run with plugins missing.
		if ( ! defined( 'DISABLE_WP_CRON' ) ) {
			define( 'DISABLE_WP_CRON', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Core constant.
		}
		add_filter( 'pre_get_ready_cron_jobs', '__return_empty_array', PHP_INT_MAX );

		// No page cache may store this reduced page.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Page-cache convention.
		}
		if ( ! headers_sent() ) {
			header( 'X-Conflict-Finder-Round: ' . (int) $session['round'] );
		}

		// Recovery Mode must not pause plugins or email the admin for errors we cause on purpose.
		add_filter( 'wp_should_handle_php_error', '__return_false', PHP_INT_MAX );
		register_shutdown_function( array( __CLASS__, 'capture_fatal' ) );

		foreach ( array( 'wp_head', 'admin_head', 'login_head' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'print_error_collector' ), -1000 );
		}
	}

	/**
	 * The theme to force for this session, or an empty string.
	 *
	 * @param array $session Session.
	 * @return string
	 */
	private static function session_theme( array $session ) {
		if ( empty( $session['current']['theme_default'] ) || empty( $session['default_theme'] ) ) {
			return '';
		}
		return (string) $session['default_theme'];
	}

	/**
	 * Plugins this session keeps on, always including Conflict Finder.
	 *
	 * @return array
	 */
	private static function kept() {
		$session = self::current();
		$keep    = ( ! self::$control && $session && isset( $session['current']['plugins'] ) ) ? (array) $session['current']['plugins'] : array();
		$keep[]  = self::BASENAME;
		return $keep;
	}

	/**
	 * Filters the site's active plugins for this session only.
	 *
	 * @param mixed $plugins Active plugins.
	 * @return mixed
	 */
	public static function filter_plugins( $plugins ) {
		if ( ! is_array( $plugins ) ) {
			return $plugins;
		}
		$keep = self::kept();
		return array_values(
			array_filter(
				$plugins,
				static function ( $plugin ) use ( $keep ) {
					return in_array( $plugin, $keep, true );
				}
			)
		);
	}

	/**
	 * Filters network-active plugins for this session only.
	 *
	 * @param mixed $plugins Plugin basename => activation time.
	 * @return mixed
	 */
	public static function filter_network_plugins( $plugins ) {
		if ( ! is_array( $plugins ) ) {
			return $plugins;
		}
		$keep = self::kept();
		return array_intersect_key( $plugins, array_flip( $keep ) );
	}

	/**
	 * Never lets a session save its reduced list: keeps what is stored.
	 *
	 * @return mixed
	 */
	public static function keep_stored_plugins() {
		global $wpdb;
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", 'active_plugins' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Must bypass our own filter to read the stored value.
		return maybe_unserialize( $raw );
	}

	/**
	 * Network version of keep_stored_plugins().
	 *
	 * @return mixed
	 */
	public static function keep_stored_network_plugins() {
		global $wpdb;
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->sitemeta} WHERE meta_key = %s AND site_id = %d LIMIT 1", 'active_sitewide_plugins', get_current_network_id() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Must bypass our own filter to read the stored value.
		return maybe_unserialize( $raw );
	}

	/**
	 * Records a fatal error from this request so the report can show it.
	 */
	public static function capture_fatal() {
		$error = error_get_last();
		if ( ! $error || ! in_array( $error['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR ), true ) ) {
			return;
		}
		$session = self::current();
		if ( ! $session ) {
			return;
		}
		$root = wp_normalize_path( ABSPATH );
		update_option(
			self::FATAL_PREFIX . $session['id'],
			array(
				'key'     => isset( $session['current']['key'] ) ? $session['current']['key'] : '',
				'message' => self::short_message( (string) $error['message'], $root ),
				'file'    => str_replace( $root, '', wp_normalize_path( (string) $error['file'] ) ),
				'line'    => (int) $error['line'],
			),
			false
		);
	}

	/**
	 * First line of an error message, with the site path removed.
	 *
	 * @param string $message Message.
	 * @param string $root    Site root path.
	 * @return string
	 */
	private static function short_message( $message, $root ) {
		$message = str_replace( $root, '', wp_normalize_path( $message ) );
		$lines   = explode( "\n", $message );
		// The file and line are shown separately.
		$first = preg_replace( '/ in \S+:\d+$/', '', trim( $lines[0] ) );
		return substr( (string) $first, 0, 500 );
	}

	/**
	 * Prints a tiny script that records JavaScript errors for the check (C2).
	 */
	public static function print_error_collector() {
		$session = self::current();
		$round   = $session ? (int) $session['round'] : 0;
		// The script only runs in this admin's own session.
		echo '<script id="wpcf-error-collector">(function(){var e=window.__wpcfErrors=[];window.__wpcfRound=' . (int) $round . ';'
			. 'window.addEventListener("error",function(v){if(v.target&&v.target!==window){return;}e.push(String(v.message||"Error")+(v.filename?" ("+String(v.filename).split("?")[0]+":"+v.lineno+")":""));},true);'
			. 'window.addEventListener("unhandledrejection",function(v){var r=v.reason;e.push("Unhandled promise rejection: "+String(r&&r.message?r.message:r));});'
			. 'var c=console.error;console.error=function(){try{e.push("console.error: "+Array.prototype.map.call(arguments,String).join(" "));}catch(x){}return c.apply(console,arguments);};'
			. '})();</script>' . "\n";
	}

	/**
	 * Saves a session (no autoload).
	 *
	 * @param array $session Session.
	 */
	public static function save( array $session ) {
		update_option( self::OPTION_PREFIX . $session['id'], $session, false );
		self::reset_cache();
	}

	/**
	 * Ends a session: deletes its data and the cookie.
	 *
	 * @param string $id Session id.
	 */
	public static function end( $id ) {
		delete_option( self::OPTION_PREFIX . $id );
		delete_option( self::FATAL_PREFIX . $id );
		self::set_cookie( '', time() - YEAR_IN_SECONDS );
		self::reset_cache();
	}

	/**
	 * Sets or clears the session cookie.
	 *
	 * @param string $id      Session id, or '' to clear.
	 * @param int    $expires Expiry timestamp.
	 */
	public static function set_cookie( $id, $expires ) {
		$value = '' === $id ? '' : $id . '.' . self::sign( $id );
		if ( ! headers_sent() ) {
			setcookie( self::COOKIE, $value, $expires, defined( 'SITECOOKIEPATH' ) ? SITECOOKIEPATH : '/', defined( 'COOKIE_DOMAIN' ) ? (string) COOKIE_DOMAIN : '', is_ssl(), true );
			if ( defined( 'ADMIN_COOKIE_PATH' ) && defined( 'SITECOOKIEPATH' ) && ADMIN_COOKIE_PATH !== SITECOOKIEPATH ) {
				setcookie( self::COOKIE, '', time() - YEAR_IN_SECONDS, ADMIN_COOKIE_PATH, defined( 'COOKIE_DOMAIN' ) ? (string) COOKIE_DOMAIN : '', is_ssl(), true );
			}
		}
		if ( '' === $id ) {
			unset( $_COOKIE[ self::COOKIE ] );
		} else {
			$_COOKIE[ self::COOKIE ] = $value;
		}
	}

	/**
	 * A new random session id.
	 *
	 * @return string
	 */
	public static function new_id() {
		return bin2hex( random_bytes( 16 ) );
	}

	/**
	 * Rescue link (S4): starts a session with every other plugin off, even when wp-admin is broken.
	 *
	 * @param string $key Key from the URL.
	 */
	private static function handle_rescue( $key ) {
		$stored = (string) get_option( self::OPTION_RESCUE, '' );
		$login  = self::parse_login_cookie();
		if ( '' === $stored || '' === $key || ! hash_equals( $stored, $key ) || ! $login ) {
			return;
		}

		global $wpdb;
		$user_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->users} WHERE user_login = %s LIMIT 1", $login['username'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Users API is not loaded yet at this point.
		if ( ! $user_id ) {
			return;
		}

		// Single use: a new key replaces the old one.
		update_option( self::OPTION_RESCUE, bin2hex( random_bytes( 20 ) ), false );

		$id = self::new_id();
		self::save(
			array(
				'id'            => $id,
				'user_id'       => $user_id,
				'token_hash'    => hash( 'sha256', $login['token'] ),
				'created'       => time(),
				'expires'       => time() + self::LIFETIME,
				'mode'          => 'rescue',
				'round'         => 0,
				'default_theme' => '',
				'current'       => array(
					'plugins'       => array(),
					'theme_default' => false,
					'key'           => '',
				),
			)
		);
		self::set_cookie( $id, time() + self::LIFETIME );
		self::redirect( admin_url( 'tools.php?page=wpankit-advanced-conflict-finder' ) );
	}

	/**
	 * Redirects and stops (pluggable wp_redirect() is not loaded this early).
	 *
	 * @param string $url URL.
	 */
	private static function redirect( $url ) {
		if ( ! headers_sent() ) {
			header( 'Location: ' . esc_url_raw( $url ), true, 302 );
		}
		exit;
	}
}
