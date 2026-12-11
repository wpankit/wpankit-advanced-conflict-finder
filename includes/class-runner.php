<?php
/**
 * Runs a search: starts a session, records each round's result, builds the report.
 *
 * @package WPAnkit\ConflictFinder
 */

namespace WPAnkit\ConflictFinder;

defined( 'ABSPATH' ) || exit;

/**
 * Server side of the search.
 */
final class Runner {

	const CHECKS      = array( 'page', 'js', 'text_missing', 'text_present', 'manual' );
	const REPORT_META = 'wpcf_last_report';
	const MAX_ROUNDS  = 60;

	/**
	 * Default block themes we can test with, newest first.
	 */
	const DEFAULT_THEMES = array( 'twentytwentyfive', 'twentytwentyfour', 'twentytwentythree', 'twentytwentytwo' );

	/**
	 * Starts a search for the current user.
	 *
	 * @param array $args check (type, url, text), pinned (basenames), test_theme (bool).
	 * @return array|\WP_Error Public state.
	 */
	public static function start( array $args ) {
		Session_Core::ensure_keys();
		$current = Session_Core::current();
		if ( $current ) {
			Session_Core::end( $current['id'] );
		}

		$token = Session_Core::login_token();
		if ( '' === $token ) {
			return new \WP_Error( 'wpcf_no_login', __( 'Your login could not be read. Log out, log in again and retry.', 'wpankit-advanced-conflict-finder' ), array( 'status' => 400 ) );
		}
		if ( ! Loader_Installer::install() ) {
			return new \WP_Error( 'wpcf_no_loader', __( 'The must-use loader is missing and could not be added. See the instructions on this page.', 'wpankit-advanced-conflict-finder' ), array( 'status' => 500 ) );
		}

		$check = self::sanitize_check( isset( $args['check'] ) ? (array) $args['check'] : array() );
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		$suspects = self::active_plugins();
		$pinned   = array_values( array_intersect( isset( $args['pinned'] ) ? array_map( 'strval', (array) $args['pinned'] ) : array(), $suspects ) );
		$default  = self::default_theme();

		$session = array(
			'id'            => Session_Core::new_id(),
			'user_id'       => get_current_user_id(),
			'token_hash'    => hash( 'sha256', $token ),
			'created'       => time(),
			'expires'       => time() + Session_Core::LIFETIME,
			'mode'          => 'find',
			'check'         => $check,
			'suspects'      => $suspects,
			'pinned'        => $pinned,
			'deps'          => self::dependencies( $suspects ),
			'test_theme'    => ! empty( $args['test_theme'] ) && '' !== $default,
			'default_theme' => $default,
			'results'       => array(),
			'evidence'      => array(),
			'log'           => array(),
			'round'         => 0,
			'current'       => array(),
		);

		Session_Core::set_cookie( $session['id'], $session['expires'] );
		delete_user_option( get_current_user_id(), self::REPORT_META );
		return self::advance( $session );
	}

	/**
	 * Records the result of the current round and moves on.
	 *
	 * @param array $result fail (bool), plus evidence: status, js_errors, note.
	 * @return array|\WP_Error Public state.
	 */
	public static function step( array $result ) {
		$session = Session_Core::current();
		if ( ! $session || 'find' !== $session['mode'] || empty( $session['current']['key'] ) ) {
			return new \WP_Error( 'wpcf_no_session', __( 'No search is running. It may have timed out after 60 minutes.', 'wpankit-advanced-conflict-finder' ), array( 'status' => 409 ) );
		}

		$key                         = $session['current']['key'];
		$fail                        = ! empty( $result['fail'] );
		$session['results'][ $key ]  = $fail;
		$session['evidence'][ $key ] = self::evidence( $session, $result );
		$session['log'][]            = array(
			'round'         => (int) $session['round'],
			'on'            => count( $session['current']['plugins'] ),
			'theme_default' => ! empty( $session['current']['theme_default'] ),
			'fail'          => $fail,
		);
		delete_option( Session_Core::FATAL_PREFIX . $session['id'] );

		return self::advance( $session );
	}

	/**
	 * Stops the current search.
	 */
	public static function stop() {
		$session = Session_Core::current();
		if ( $session ) {
			Session_Core::end( $session['id'] );
		}
	}

	/**
	 * Works out the next round, or finishes with a report.
	 *
	 * @param array $session Session.
	 * @return array Public state.
	 */
	private static function advance( array $session ) {
		$engine = new Bisector( $session['suspects'], $session['pinned'], $session['deps'], $session['results'], $session['test_theme'] );
		$next   = $engine->next();

		if ( isset( $next['done'] ) || $session['round'] >= self::MAX_ROUNDS ) {
			$outcome = isset( $next['done'] ) ? $next['done'] : array(
				'kind'     => 'too_many',
				'culprits' => array(),
			);
			$report  = self::report( $session, $outcome );
			// A user option is kept per site on multisite: each site has its own report.
			update_user_option( get_current_user_id(), self::REPORT_META, $report );

			// Keep a "report" session: the site is normal again, but the runner's own
			// requests still skip other plugins, so "deactivate" works even if the
			// culprit crashes every page.
			$session['mode']    = 'report';
			$session['current'] = array(
				'plugins'       => array(),
				'theme_default' => false,
				'key'           => '',
			);
			Session_Core::save( $session );
			return array(
				'status' => 'done',
				'report' => $report,
			);
		}

		$session['round']   = (int) $session['round'] + 1;
		$session['current'] = $next['test'];
		Session_Core::save( $session );
		return self::state( $session );
	}

	/**
	 * Public view of a running session.
	 *
	 * @param array $session Session.
	 * @return array
	 */
	public static function state( array $session ) {
		if ( 'report' === $session['mode'] ) {
			$report = get_user_option( self::REPORT_META, (int) $session['user_id'] );
			return array(
				'status' => 'done',
				'report' => is_array( $report ) ? $report : null,
			);
		}
		if ( 'find' !== $session['mode'] ) {
			return array(
				'status' => 'rescue',
				'exit'   => self::exit_url(),
			);
		}
		$names = self::plugin_names();
		$on    = array();
		foreach ( $session['current']['plugins'] as $basename ) {
			$on[] = isset( $names[ $basename ] ) ? $names[ $basename ] : $basename;
		}
		return array(
			'status'        => 'running',
			'round'         => (int) $session['round'],
			'estimate'      => max( (int) $session['round'], Bisector::estimate_rounds( count( $session['suspects'] ) ) + ( $session['test_theme'] ? 1 : 0 ) ),
			'suspects'      => count( $session['suspects'] ),
			'on'            => $on,
			'theme_default' => ! empty( $session['current']['theme_default'] ),
			'default_theme' => self::theme_name( $session['default_theme'] ),
			'check'         => $session['check'],
			'log'           => $session['log'],
			'expires'       => (int) $session['expires'],
		);
	}

	/**
	 * Evidence for one round: what the browser saw plus any fatal error the loader caught.
	 *
	 * @param array $session Session.
	 * @param array $result  Result from the browser.
	 * @return array
	 */
	private static function evidence( array $session, array $result ) {
		$evidence = array(
			'status'    => isset( $result['status'] ) ? (int) $result['status'] : 0,
			'js_errors' => array_slice( array_map( 'sanitize_text_field', isset( $result['js_errors'] ) ? (array) $result['js_errors'] : array() ), 0, 5 ),
			'note'      => isset( $result['note'] ) ? sanitize_text_field( (string) $result['note'] ) : '',
			'fatal'     => null,
		);
		$fatal    = get_option( Session_Core::FATAL_PREFIX . $session['id'] );
		if ( is_array( $fatal ) && isset( $fatal['key'] ) && $fatal['key'] === $session['current']['key'] ) {
			$evidence['fatal'] = array(
				'message' => sanitize_text_field( $fatal['message'] ),
				'file'    => sanitize_text_field( $fatal['file'] ),
				'line'    => (int) $fatal['line'],
			);
		}
		return $evidence;
	}

	/**
	 * Builds the report (R1).
	 *
	 * @param array $session Session.
	 * @param array $outcome Engine outcome.
	 * @return array
	 */
	private static function report( array $session, array $outcome ) {
		$all      = get_plugins();
		$hosted   = self::wporg_hosted();
		$network  = is_multisite() ? (array) Session_Core::keep_stored_network_plugins() : array();
		$culprits = array();
		foreach ( $outcome['culprits'] as $basename ) {
			$data       = isset( $all[ $basename ] ) ? $all[ $basename ] : array();
			$slug       = dirname( $basename );
			$on_wporg   = '.' !== $slug && in_array( $basename, $hosted, true );
			$culprits[] = array(
				'basename'  => $basename,
				// Read the stored list: this runs in a control request, where it is filtered.
				'network'   => is_multisite() && isset( $network[ $basename ] ),
				'name'      => isset( $data['Name'] ) ? $data['Name'] : $basename,
				'version'   => isset( $data['Version'] ) ? $data['Version'] : '',
				'author'    => isset( $data['Author'] ) ? wp_strip_all_tags( $data['Author'] ) : '',
				'support'   => $on_wporg ? 'https://wordpress.org/support/plugin/' . rawurlencode( $slug ) . '/' : '',
				'changelog' => $on_wporg ? 'https://wordpress.org/plugins/' . rawurlencode( $slug ) . '/#developers' : '',
			);
		}

		// Evidence from the smallest failing test: the one closest to the culprit.
		$best = null;
		foreach ( $session['results'] as $key => $fail ) {
			if ( $fail && isset( $session['evidence'][ $key ] ) ) {
				$size = self::test_size( $session, $key );
				if ( null === $best || $size < $best[0] ) {
					$best = array( $size, $session['evidence'][ $key ] );
				}
			}
		}

		$theme = wp_get_theme();
		return array(
			'kind'          => $outcome['kind'],
			'culprits'      => $culprits,
			'evidence'      => $best ? $best[1] : null,
			'check'         => $session['check'],
			'rounds'        => count( $session['log'] ),
			'tested'        => count( $session['suspects'] ),
			'pinned'        => self::names_for( $session['pinned'] ),
			'theme'         => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
			'default_theme' => self::theme_name( $session['default_theme'] ),
			'wp'            => get_bloginfo( 'version' ),
			'php'           => PHP_VERSION,
			'finished'      => time(),
		);
	}

	/**
	 * Number of plugins in the test stored under a key (from the round log order).
	 *
	 * @param array  $session Session.
	 * @param string $key     Test key.
	 * @return int
	 */
	private static function test_size( array $session, $key ) {
		$keys = array_keys( $session['results'] );
		$i    = array_search( $key, $keys, true );
		return ( false !== $i && isset( $session['log'][ $i ] ) ) ? (int) $session['log'][ $i ]['on'] : PHP_INT_MAX;
	}

	/**
	 * Validates the check the admin chose (C1–C5).
	 *
	 * @param array $check Raw check.
	 * @return array|\WP_Error
	 */
	private static function sanitize_check( array $check ) {
		$type = isset( $check['type'] ) ? sanitize_key( $check['type'] ) : '';
		if ( ! in_array( $type, self::CHECKS, true ) ) {
			return new \WP_Error( 'wpcf_bad_check', __( 'Choose what is broken.', 'wpankit-advanced-conflict-finder' ), array( 'status' => 400 ) );
		}
		$url = isset( $check['url'] ) ? esc_url_raw( trim( (string) $check['url'] ) ) : '';
		if ( ! self::same_origin( $url ) ) {
			return new \WP_Error( 'wpcf_bad_url', __( 'Enter a page on this site, starting with the same address as your dashboard.', 'wpankit-advanced-conflict-finder' ), array( 'status' => 400 ) );
		}
		$text = isset( $check['text'] ) ? sanitize_text_field( (string) $check['text'] ) : '';
		if ( in_array( $type, array( 'text_missing', 'text_present' ), true ) && '' === $text ) {
			return new \WP_Error( 'wpcf_no_text', __( 'Enter the text to look for.', 'wpankit-advanced-conflict-finder' ), array( 'status' => 400 ) );
		}
		return array(
			'type' => $type,
			'url'  => $url,
			'text' => $text,
		);
	}

	/**
	 * Whether a URL has the same scheme, host and port as the dashboard (the browser tests it).
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function same_origin( $url ) {
		$a = wp_parse_url( $url );
		$b = wp_parse_url( admin_url() );
		if ( empty( $a['host'] ) || empty( $a['scheme'] ) ) {
			return false;
		}
		$port_a = isset( $a['port'] ) ? (int) $a['port'] : 0;
		$port_b = isset( $b['port'] ) ? (int) $b['port'] : 0;
		return strtolower( $a['scheme'] ) === strtolower( $b['scheme'] ) && strtolower( $a['host'] ) === strtolower( $b['host'] ) && $port_a === $port_b;
	}

	/**
	 * Active plugins (site + network), without Conflict Finder.
	 *
	 * @return string[]
	 */
	public static function active_plugins() {
		// Read what is stored, not the (possibly filtered) list this request sees.
		$active = (array) Session_Core::keep_stored_plugins();
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) Session_Core::keep_stored_network_plugins() ) );
		}
		$active = array_values( array_diff( array_unique( array_map( 'strval', $active ) ), array( Session_Core::BASENAME ) ) );
		sort( $active );
		return $active;
	}

	/**
	 * Plugin => plugins it needs (B4): the Requires Plugins header, plus WooCommerce add-ons.
	 *
	 * @param string[] $plugins Active plugins.
	 * @return array
	 */
	public static function dependencies( array $plugins ) {
		$by_slug = array();
		foreach ( $plugins as $basename ) {
			$by_slug[ dirname( $basename ) ] = $basename;
		}
		$deps = array();
		foreach ( $plugins as $basename ) {
			$file = WP_PLUGIN_DIR . '/' . $basename;
			if ( ! is_readable( $file ) ) {
				continue;
			}
			$headers = get_file_data(
				$file,
				array(
					'requires' => 'Requires Plugins',
					'wc'       => 'WC requires at least',
				)
			);
			$needs   = array();
			foreach ( array_filter( array_map( 'trim', explode( ',', (string) $headers['requires'] ) ) ) as $slug ) {
				if ( isset( $by_slug[ $slug ] ) && $by_slug[ $slug ] !== $basename ) {
					$needs[] = $by_slug[ $slug ];
				}
			}
			if ( '' !== trim( (string) $headers['wc'] ) && isset( $by_slug['woocommerce'] ) && 'woocommerce' !== dirname( $basename ) ) {
				$needs[] = $by_slug['woocommerce'];
			}
			if ( $needs ) {
				$deps[ $basename ] = array_values( array_unique( $needs ) );
			}
		}
		return $deps;
	}

	/**
	 * A default block theme that is installed and not active, or ''.
	 *
	 * @return string
	 */
	public static function default_theme() {
		$active = get_stylesheet();
		foreach ( self::DEFAULT_THEMES as $slug ) {
			if ( $slug !== $active && wp_get_theme( $slug )->exists() ) {
				return $slug;
			}
		}
		return '';
	}

	/**
	 * Theme display name.
	 *
	 * @param string $slug Theme folder.
	 * @return string
	 */
	private static function theme_name( $slug ) {
		if ( '' === (string) $slug ) {
			return '';
		}
		$theme = wp_get_theme( $slug );
		return $theme->exists() ? $theme->get( 'Name' ) : $slug;
	}

	/**
	 * Basename => plugin name for all installed plugins.
	 *
	 * @return array
	 */
	public static function plugin_names() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$names = array();
		foreach ( get_plugins() as $basename => $data ) {
			$names[ $basename ] = $data['Name'];
		}
		return $names;
	}

	/**
	 * Names for basenames.
	 *
	 * @param string[] $basenames Basenames.
	 * @return string[]
	 */
	private static function names_for( array $basenames ) {
		$names = self::plugin_names();
		$out   = array();
		foreach ( $basenames as $basename ) {
			$out[] = isset( $names[ $basename ] ) ? $names[ $basename ] : $basename;
		}
		return $out;
	}

	/**
	 * Plugins WordPress.org knows about (from the update check WordPress already did).
	 *
	 * @return string[]
	 */
	private static function wporg_hosted() {
		$updates = get_site_transient( 'update_plugins' );
		$hosted  = array();
		foreach ( array( 'response', 'no_update' ) as $group ) {
			if ( is_object( $updates ) && ! empty( $updates->$group ) ) {
				foreach ( (array) $updates->$group as $basename => $info ) {
					$url = is_object( $info ) && isset( $info->url ) ? (string) $info->url : '';
					if ( false !== strpos( $url, 'wordpress.org/plugins/' ) ) {
						$hosted[] = $basename;
					}
				}
			}
		}
		return $hosted;
	}

	/**
	 * URL that ends the session from any page.
	 *
	 * @return string
	 */
	public static function exit_url() {
		return add_query_arg( 'wpcf-exit', '1', admin_url( 'tools.php?page=wpankit-advanced-conflict-finder' ) );
	}
}
