<?php declare(strict_types = 1);

namespace QM\Tests;

class CollectorHooksTest extends Test {

	/**
	 * QM_SHOW_ALL_HOOKS is a constant, so this runs in its own process to avoid leaking it into other tests.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function testActionsAreListedInFiringOrderWhenAllHooksAreShown(): void {
		global $wp_actions;

		// A callback added before the action fires, as plugins commonly do for `init`.
		add_action( 'qm_test_second_action', static function (): void {} );
		add_filter( 'qm_test_unfired_filter', '__return_null' );

		do_action( 'qm_test_first_action' );
		do_action( 'qm_test_second_action' );

		define( 'QM_SHOW_ALL_HOOKS', true );

		$collector = new \QM_Collector_Hooks();
		$collector->process();
		$data = $collector->get_data();

		self::assertTrue( $data->all_hooks );

		$listed = array_column( $data->hooks, 'name' );
		$fired = array_keys( $wp_actions );

		$listed_actions = array_values( array_intersect( $listed, $fired ) );
		$expected = array_values( array_intersect( $fired, $listed ) );

		// assertSame() can't be used here because a ComparisonFailure breaks reporting from an isolated process.
		self::assertTrue(
			$expected === $listed_actions,
			sprintf(
				"Actions that fired should be listed in the order they fired when QM_SHOW_ALL_HOOKS is enabled.\nExpected: %s\nActual:   %s",
				implode( ', ', $expected ),
				implode( ', ', $listed_actions )
			)
		);

		$first_listed = array_slice( $listed, 0, count( $listed_actions ) );

		self::assertTrue(
			$first_listed === $listed_actions,
			sprintf(
				"Actions that fired should be listed before hooks that did not fire when QM_SHOW_ALL_HOOKS is enabled.\nExpected: %s\nActual:   %s",
				implode( ', ', $listed_actions ),
				implode( ', ', $first_listed )
			)
		);
	}

}
