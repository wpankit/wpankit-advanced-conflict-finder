<?php
/**
 * REST routes for the browser runner.
 *
 * @package WPAnkit\ConflictFinder
 */

namespace WPAnkit\ConflictFinder;

defined( 'ABSPATH' ) || exit;

/**
 * Routes under /wpcf/v1.
 */
final class Rest {

	const NS = 'wpcf/v1';

	/**
	 * Registers the routes.
	 */
	public static function register() {
		$can = array( __CLASS__, 'can' );

		register_rest_route(
			self::NS,
			'/state',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'state' ),
				'permission_callback' => $can,
			)
		);
		register_rest_route(
			self::NS,
			'/start',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'start' ),
				'permission_callback' => $can,
				'args'                => array(
					'check'      => array(
						'type'     => 'object',
						'required' => true,
					),
					'pinned'     => array(
						'type'    => 'array',
						'items'   => array( 'type' => 'string' ),
						'default' => array(),
					),
					'test_theme' => array(
						'type'    => 'boolean',
						'default' => true,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/step',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'step' ),
				'permission_callback' => $can,
				'args'                => array(
					'fail'      => array(
						'type'     => 'boolean',
						'required' => true,
					),
					'status'    => array(
						'type'    => 'integer',
						'default' => 0,
					),
					'js_errors' => array(
						'type'    => 'array',
						'items'   => array( 'type' => 'string' ),
						'default' => array(),
					),
					'note'      => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/stop',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'stop' ),
				'permission_callback' => $can,
			)
		);
		register_rest_route(
			self::NS,
			'/deactivate',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'deactivate' ),
				'permission_callback' => $can,
				'args'                => array(
					'plugins' => array(
						'type'     => 'array',
						'items'    => array( 'type' => 'string' ),
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/report',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( __CLASS__, 'clear_report' ),
				'permission_callback' => $can,
			)
		);
	}

	/**
	 * Only admins who can manage plugins.
	 *
	 * @return bool
	 */
	public static function can() {
		return current_user_can( is_multisite() ? 'manage_network_plugins' : 'activate_plugins' );
	}

	/**
	 * Current state: a running search, or the last report.
	 *
	 * @return \WP_REST_Response
	 */
	public static function state() {
		$session = Session_Core::current();
		if ( $session ) {
			return rest_ensure_response( Runner::state( $session ) );
		}
		$report = get_user_meta( get_current_user_id(), Runner::REPORT_META, true );
		return rest_ensure_response(
			is_array( $report ) && $report ? array(
				'status' => 'done',
				'report' => $report,
			) : array( 'status' => 'idle' )
		);
	}

	/**
	 * Starts a search.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function start( \WP_REST_Request $request ) {
		$result = Runner::start(
			array(
				'check'      => (array) $request['check'],
				'pinned'     => (array) $request['pinned'],
				'test_theme' => (bool) $request['test_theme'],
			)
		);
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	/**
	 * Records a round's result.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function step( \WP_REST_Request $request ) {
		$result = Runner::step(
			array(
				'fail'      => (bool) $request['fail'],
				'status'    => (int) $request['status'],
				'js_errors' => (array) $request['js_errors'],
				'note'      => (string) $request['note'],
			)
		);
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	/**
	 * Stops the search.
	 *
	 * @return \WP_REST_Response
	 */
	public static function stop() {
		Runner::stop();
		return rest_ensure_response( array( 'status' => 'idle' ) );
	}

	/**
	 * Forgets the last report.
	 *
	 * @return \WP_REST_Response
	 */
	public static function clear_report() {
		$session = Session_Core::current();
		if ( $session && 'report' === $session['mode'] ) {
			Session_Core::end( $session['id'] );
		}
		delete_user_meta( get_current_user_id(), Runner::REPORT_META );
		return rest_ensure_response( array( 'status' => 'idle' ) );
	}

	/**
	 * Deactivates plugins for everyone (R2). Ends any session first, so the real list is changed.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function deactivate( \WP_REST_Request $request ) {
		$session = Session_Core::current();
		if ( $session && 'report' !== $session['mode'] ) {
			return new \WP_Error( 'wpcf_session_running', __( 'Stop the search before deactivating plugins.', 'wpankit-conflict-finder' ), array( 'status' => 409 ) );
		}
		if ( $session ) {
			Session_Core::end( $session['id'] );
		}
		// Work on the real, stored plugin list from here on.
		Session_Core::detach();
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$active  = Runner::active_plugins();
		$plugins = array_values( array_intersect( array_map( 'strval', (array) $request['plugins'] ), $active ) );
		if ( ! $plugins ) {
			return new \WP_Error( 'wpcf_nothing', __( 'Those plugins are not active.', 'wpankit-conflict-finder' ), array( 'status' => 400 ) );
		}
		foreach ( $plugins as $plugin ) {
			deactivate_plugins( $plugin, false, is_multisite() && is_plugin_active_for_network( $plugin ) );
		}
		return rest_ensure_response( array( 'deactivated' => $plugins ) );
	}
}
