<?php
/**
 * Signal used by the halving engine when a test has no result yet.
 *
 * @package WPAnkit\ConflictFinder
 */

namespace WPAnkit\ConflictFinder;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown inside the search when a test has no result yet.
 */
final class Need_Test extends \Exception {

	/**
	 * The test to run: plugins (expanded) and whether the default theme is used.
	 *
	 * @var array
	 */
	public $test;

	/**
	 * Constructor.
	 *
	 * @param array $test Test.
	 */
	public function __construct( array $test ) {
		parent::__construct( 'need test' );
		$this->test = $test;
	}
}
