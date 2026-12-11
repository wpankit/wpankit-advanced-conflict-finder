<?php
/**
 * The halving engine (B1–B4). Plain PHP, no WordPress calls, so it can be tested alone.
 *
 * The engine is replayed from the start on every round: it walks the search using the
 * results it already has, and stops at the first test it has no result for. That keeps
 * the state tiny (just the results) and makes every run deterministic.
 *
 * @package WPAnkit\ConflictFinder
 */

namespace WPAnkit\ConflictFinder;

defined( 'ABSPATH' ) || exit;

/**
 * Finds the smallest set of plugins (or the theme) that causes a problem.
 */
final class Bisector {

	/**
	 * Every suspect plugin, sorted.
	 *
	 * @var string[]
	 */
	private $all;

	/**
	 * Plugins kept on in every test (pinned by the admin).
	 *
	 * @var string[]
	 */
	private $fixed;

	/**
	 * Plugin => plugins it requires.
	 *
	 * @var array
	 */
	private $deps;

	/**
	 * Test key => true when the problem showed, false when it did not.
	 *
	 * @var array
	 */
	private $results;

	/**
	 * Whether to test with the default theme first (B3).
	 *
	 * @var bool
	 */
	private $test_theme;

	/**
	 * Constructor.
	 *
	 * @param string[] $suspects   Plugins that may be switched off.
	 * @param string[] $fixed      Plugins always kept on.
	 * @param array    $deps       Plugin => required plugins.
	 * @param array    $results    Test key => bool (problem showed).
	 * @param bool     $test_theme Test with the default theme first.
	 */
	public function __construct( array $suspects, array $fixed, array $deps, array $results, $test_theme ) {
		$fixed = array_values( array_unique( $fixed ) );
		$all   = array_values( array_diff( array_unique( $suspects ), $fixed ) );
		sort( $all );
		sort( $fixed );
		$this->all        = $all;
		$this->fixed      = $fixed;
		$this->deps       = $deps;
		$this->results    = $results;
		$this->test_theme = (bool) $test_theme;
	}

	/**
	 * The next step: either a test to run or the answer.
	 *
	 * @return array Either ['test' => [...]] or ['done' => ['kind' => ..., 'culprits' => [...]]].
	 */
	public function next() {
		try {
			return array( 'done' => $this->solve() );
		} catch ( Need_Test $need ) {
			return array( 'test' => $need->test );
		}
	}

	/**
	 * Key for a test, used to store its result.
	 *
	 * @param string[] $plugins       Plugins on (already expanded).
	 * @param bool     $theme_default Default theme on.
	 * @return string
	 */
	public static function key( array $plugins, $theme_default ) {
		sort( $plugins );
		return md5( ( $theme_default ? 't1' : 't0' ) . '|' . implode( ',', $plugins ) );
	}

	/**
	 * Rough number of rounds for a single culprit: baseline, all off, halving, confirm.
	 *
	 * @param int $count Number of suspects.
	 * @return int
	 */
	public static function estimate_rounds( $count ) {
		return 3 + (int) ceil( log( max( 2, $count ), 2 ) );
	}

	/**
	 * The search itself.
	 *
	 * @return array
	 * @throws Need_Test When a test result is missing.
	 */
	private function solve() {
		// 1. The problem must show with everything on, or there is nothing to find.
		if ( ! $this->fails( $this->all ) ) {
			return array(
				'kind'     => 'not_reproduced',
				'culprits' => array(),
			);
		}

		// 2. Theme first (B3): if the default theme makes it go away, the theme is involved.
		if ( $this->test_theme && ! $this->fails( $this->all, true ) ) {
			return array(
				'kind'     => 'theme',
				'culprits' => array(),
			);
		}

		// 3. With every suspect off, is it still there? Then it is not one of these plugins.
		if ( $this->fails( array() ) ) {
			return array(
				'kind'     => 'not_plugins',
				'culprits' => array(),
			);
		}

		// 4. Halving (B1), with pair detection (B2).
		$culprits = $this->find( array(), $this->all );
		sort( $culprits );
		return array(
			'kind'     => count( $culprits ) > 1 ? 'combination' : 'plugin',
			'culprits' => $culprits,
		);
	}

	/**
	 * Smallest subset of $candidates that, together with $base, still shows the problem.
	 *
	 * Assumes the problem shows with $base + $candidates and not with $base alone.
	 *
	 * @param string[] $base       Plugins kept on for this part of the search.
	 * @param string[] $candidates Plugins to narrow down.
	 * @return string[]
	 * @throws Need_Test When a test result is missing.
	 */
	private function find( array $base, array $candidates ) {
		$candidates = array_values( $candidates );

		// Already broken with the base alone: nothing from the candidates is needed.
		if ( $this->fails( $base ) ) {
			return array();
		}

		// Fast path for the common case, one culprit: when the first half is fine, assume
		// the other half without testing it, then confirm the single plugin at the end.
		if ( count( $candidates ) > 1 ) {
			$guess = $this->narrow( $base, $candidates );
			if ( $this->fails( array_merge( $base, array( $guess ) ) ) ) {
				return array( $guess );
			}
		}

		// Careful path: the problem needs more than one plugin.
		while ( isset( $candidates[1] ) ) {
			$half = (int) ceil( count( $candidates ) / 2 );
			$a    = array_slice( $candidates, 0, $half );
			$b    = array_slice( $candidates, $half );

			if ( $this->fails( array_merge( $base, $a ) ) ) {
				$candidates = $a;
				continue;
			}
			if ( $this->fails( array_merge( $base, $b ) ) ) {
				$candidates = $b;
				continue;
			}

			// Neither half alone: the problem needs plugins from both halves.
			$from_a = $this->find( array_merge( $base, $b ), $a );
			$from_b = $this->find( array_merge( $base, $from_a ), $b );
			return array_values( array_unique( array_merge( $from_a, $from_b ) ) );
		}
		return $candidates;
	}

	/**
	 * Halves without testing the second half: one test per round.
	 *
	 * @param string[] $base       Plugins kept on.
	 * @param string[] $candidates Plugins to narrow down (two or more).
	 * @return string The single plugin left.
	 * @throws Need_Test When a test result is missing.
	 */
	private function narrow( array $base, array $candidates ) {
		$candidates = array_values( $candidates );
		while ( isset( $candidates[1] ) ) {
			$half       = (int) ceil( count( $candidates ) / 2 );
			$a          = array_slice( $candidates, 0, $half );
			$candidates = $this->fails( array_merge( $base, $a ) ) ? $a : array_slice( $candidates, $half );
		}
		return $candidates[0];
	}

	/**
	 * Whether the problem shows with these plugins on (plus fixed ones and dependencies).
	 *
	 * @param string[] $plugins       Plugins on.
	 * @param bool     $theme_default Default theme on.
	 * @return bool
	 * @throws Need_Test When this test has not been run yet.
	 */
	private function fails( array $plugins, $theme_default = false ) {
		$set = $this->expand( array_merge( $this->fixed, $plugins ) );
		$key = self::key( $set, $theme_default );
		if ( ! array_key_exists( $key, $this->results ) ) {
			$test = array(
				'plugins'       => $set,
				'theme_default' => (bool) $theme_default,
				'key'           => $key,
			);
			// Internal control flow: the exception is caught by next() and never printed.
			throw new Need_Test( $test ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
		return (bool) $this->results[ $key ];
	}

	/**
	 * Adds every plugin's required plugins (B4), recursively.
	 *
	 * @param string[] $plugins Plugins.
	 * @return string[] Sorted, unique.
	 */
	public function expand( array $plugins ) {
		$out   = array();
		$queue = array_values( array_unique( $plugins ) );
		while ( $queue ) {
			$plugin = array_shift( $queue );
			if ( isset( $out[ $plugin ] ) ) {
				continue;
			}
			$out[ $plugin ] = true;
			if ( ! empty( $this->deps[ $plugin ] ) ) {
				foreach ( (array) $this->deps[ $plugin ] as $required ) {
					$queue[] = $required;
				}
			}
		}
		$list = array_keys( $out );
		sort( $list );
		return $list;
	}
}
