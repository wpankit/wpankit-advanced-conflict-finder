<?php
/**
 * Engine tests for the halving search. Plain PHP, no WordPress needed: php tests/run.php
 *
 * Each case plants a problem (an "oracle" that says whether a set of plugins shows it),
 * then plays the rounds the way the browser runner would and checks the answer.
 *
 * @package WPAnkit\ConflictFinder
 */

define( 'ABSPATH', __DIR__ . '/' );
require __DIR__ . '/../includes/class-need-test.php';
require __DIR__ . '/../includes/class-bisector.php';

use WPAnkit\ConflictFinder\Bisector;

$passed = 0;
$failed = 0;

/**
 * Runs a search against an oracle.
 *
 * @param string[] $suspects   Plugins.
 * @param callable $oracle     fn( string[] $plugins, bool $theme_default ): bool.
 * @param array    $opts       fixed, deps, test_theme.
 * @return array [done, rounds, tested sets]
 */
function wpcf_play( array $suspects, callable $oracle, array $opts = array() ) {
	$results = array();
	$rounds  = 0;
	$tested  = array();
	while ( $rounds < 200 ) {
		$engine = new Bisector( $suspects, $opts['fixed'] ?? array(), $opts['deps'] ?? array(), $results, $opts['test_theme'] ?? false );
		$step   = $engine->next();
		if ( isset( $step['done'] ) ) {
			return array( $step['done'], $rounds, $tested );
		}
		$test = $step['test'];
		if ( array_key_exists( $test['key'], $results ) ) {
			throw new RuntimeException( 'Engine asked for the same test twice' );
		}
		$tested[]                = $test;
		$results[ $test['key'] ] = (bool) $oracle( $test['plugins'], $test['theme_default'] );
		++$rounds;
	}
	throw new RuntimeException( 'Too many rounds' );
}

/**
 * Asserts.
 *
 * @param string $name What.
 * @param bool   $ok   Result.
 * @param string $info Details on failure.
 */
function wpcf_check( $name, $ok, $info = '' ) {
	global $passed, $failed;
	if ( $ok ) {
		++$passed;
		echo "  ok    $name\n";
	} else {
		++$failed;
		echo "  FAIL  $name $info\n";
	}
}

/**
 * Plugin list p01/p01.php … pNN.
 *
 * @param int $n Count.
 * @return string[]
 */
function wpcf_plugins( $n ) {
	$out = array();
	for ( $i = 1; $i <= $n; $i++ ) {
		$slug  = sprintf( 'p%02d', $i );
		$out[] = "$slug/$slug.php";
	}
	return $out;
}

$all = wpcf_plugins( 30 );

echo "Single culprit\n";
foreach ( array( 0, 7, 14, 15, 29 ) as $i ) {
	$bad                        = $all[ $i ];
	list( $done, $rounds )      = wpcf_play(
		$all,
		function ( $set ) use ( $bad ) {
			return in_array( $bad, $set, true );
		}
	);
	wpcf_check( "finds $bad", 'plugin' === $done['kind'] && array( $bad ) === $done['culprits'], json_encode( $done ) );
	wpcf_check( "$bad in 8 rounds or fewer (took $rounds)", $rounds <= 8 );
}

echo "Pairs that only fail together\n";
foreach ( array( array( 2, 20 ), array( 0, 1 ), array( 28, 29 ), array( 5, 13 ), array( 14, 15 ) ) as $pair ) {
	$a                     = $all[ $pair[0] ];
	$b                     = $all[ $pair[1] ];
	list( $done, $rounds ) = wpcf_play(
		$all,
		function ( $set ) use ( $a, $b ) {
			return in_array( $a, $set, true ) && in_array( $b, $set, true );
		}
	);
	$want = array( $a, $b );
	sort( $want );
	wpcf_check( "finds pair $a + $b ($rounds rounds)", 'combination' === $done['kind'] && $want === $done['culprits'], json_encode( $done ) );
}

echo "Three plugins needed together\n";
$trio                  = array( $all[3], $all[17], $all[25] );
list( $done, $rounds ) = wpcf_play(
	$all,
	function ( $set ) use ( $trio ) {
		return ! array_diff( $trio, $set );
	}
);
wpcf_check( "finds the trio ($rounds rounds)", $trio === $done['culprits'], json_encode( $done ) );

echo "Either of two plugins causes it (two separate culprits)\n";
list( $done ) = wpcf_play(
	$all,
	function ( $set ) use ( $all ) {
		return in_array( $all[4], $set, true ) || in_array( $all[22], $set, true );
	}
);
wpcf_check( 'names one real culprit', 'plugin' === $done['kind'] && in_array( $done['culprits'][0], array( $all[4], $all[22] ), true ), json_encode( $done ) );

echo "Not reproduced, not plugins, theme\n";
list( $done ) = wpcf_play(
	$all,
	function () {
		return false;
	}
);
wpcf_check( 'nothing fails → not_reproduced', 'not_reproduced' === $done['kind'] );

list( $done ) = wpcf_play(
	$all,
	function () {
		return true;
	}
);
wpcf_check( 'everything fails → not_plugins', 'not_plugins' === $done['kind'] );

list( $done, $rounds ) = wpcf_play(
	$all,
	function ( $set, $theme_default ) {
		return ! $theme_default;
	},
	array( 'test_theme' => true )
);
wpcf_check( "theme problem → theme in 2 rounds (took $rounds)", 'theme' === $done['kind'] && 2 === $rounds );

list( $done ) = wpcf_play(
	$all,
	function ( $set, $theme_default ) use ( $all ) {
		return in_array( $all[9], $set, true );
	},
	array( 'test_theme' => true )
);
wpcf_check( 'theme test on, plugin problem → still finds the plugin', array( $all[9] ) === $done['culprits'] );

echo "Pinned plugins and dependencies\n";
$woo   = 'woocommerce/woocommerce.php';
$addon = 'woo-addon/woo-addon.php';
$list  = array_merge( $all, array( $woo, $addon ) );
$deps  = array( $addon => array( $woo ) );
list( $done, $rounds, $tested ) = wpcf_play(
	$list,
	function ( $set ) use ( $addon, $woo ) {
		if ( in_array( $addon, $set, true ) && ! in_array( $woo, $set, true ) ) {
			throw new RuntimeException( 'Add-on tested without WooCommerce' );
		}
		return in_array( $addon, $set, true );
	},
	array( 'deps' => $deps )
);
wpcf_check( 'add-on found, WooCommerce always on with it', array( $addon ) === $done['culprits'], json_encode( $done ) );

$pinned                         = $all[0];
list( $done, $rounds, $tested ) = wpcf_play(
	$all,
	function ( $set ) use ( $all ) {
		return in_array( $all[12], $set, true );
	},
	array( 'fixed' => array( $pinned ) )
);
$always = true;
foreach ( $tested as $t ) {
	$always = $always && in_array( $pinned, $t['plugins'], true );
}
wpcf_check( 'pinned plugin is on in every test', $always );
wpcf_check( 'pinned plugin is never named', array( $all[12] ) === $done['culprits'] );

echo "Edge sizes\n";
list( $done ) = wpcf_play(
	array( 'only/only.php' ),
	function ( $set ) {
		return in_array( 'only/only.php', $set, true );
	}
);
wpcf_check( 'one plugin', array( 'only/only.php' ) === $done['culprits'] );

$big = wpcf_plugins( 99 );
list( $done, $rounds ) = wpcf_play(
	$big,
	function ( $set ) use ( $big ) {
		return in_array( $big[61], $set, true );
	}
);
wpcf_check( "99 plugins, one culprit in 10 rounds or fewer (took $rounds)", array( $big[61] ) === $done['culprits'] && $rounds <= 10 );

echo "Keys\n";
wpcf_check( 'key ignores order', Bisector::key( array( 'b', 'a' ), false ) === Bisector::key( array( 'a', 'b' ), false ) );
wpcf_check( 'key depends on theme', Bisector::key( array( 'a' ), false ) !== Bisector::key( array( 'a' ), true ) );
wpcf_check( 'estimate for 30 plugins is 8', 8 === Bisector::estimate_rounds( 30 ) );

echo "\n$passed passed, $failed failed\n";
exit( $failed ? 1 : 0 );
