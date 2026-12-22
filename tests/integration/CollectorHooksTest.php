<?php declare(strict_types = 1);

namespace QM\Tests;

class CollectorHooksTest extends Test {

	public function testActionsAreListedInFiringOrderWhenAllHooksAreShown(): void {
		global $wp_actions;

		// A callback added before the action fires, as plugins commonly do for `init`.
		add_action( 'qm_test_second_action', static function (): void {} );
		add_filter( 'qm_test_unfired_filter', '__return_null' );

		do_action( 'qm_test_first_action' );
		do_action( 'qm_test_second_action' );

		// Avoids defining QM_SHOW_ALL_HOOKS, which would leak into other tests.
		$collector = new class() extends \QM_Collector_Hooks {
			#[\Override]
			protected function show_all_hooks(): bool {
				return true;
			}
		};
		$collector->process();
		$data = $collector->get_data();

		self::assertTrue( $data->all_hooks );

		$listed = array_column( $data->hooks, 'name' );
		$fired = array_keys( $wp_actions );

		$listed_actions = array_values( array_intersect( $listed, $fired ) );
		$expected = array_values( array_intersect( $fired, $listed ) );

		self::assertSame(
			$expected,
			$listed_actions,
			'Actions that fired should be listed in the order they fired when all hooks are shown'
		);

		self::assertSame(
			$listed_actions,
			array_slice( $listed, 0, count( $listed_actions ) ),
			'Actions that fired should be listed before hooks that did not fire when all hooks are shown'
		);
	}

}
