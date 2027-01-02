<?php declare(strict_types = 1);

namespace QM\Tests;

class TimerTest extends Test {

	/**
	 * @see https://github.com/johnbillion/query-monitor/issues/1118
	 */
	public function testReadingUnstoppedTimerDoesNotTriggerWarning(): void {
		$timer = new \QM_Timer();
		$timer->start();

		$errors = array();
		$time = null;
		$memory = null;
		set_error_handler( function ( int $errno, string $errstr, string $errfile, int $errline ) use ( &$errors ): bool {
			$errors[] = sprintf( '%s in %s:%d', $errstr, basename( $errfile ), $errline );
			return true;
		} );

		try {
			$time = $timer->get_time();
			$memory = $timer->get_memory();
		} finally {
			restore_error_handler();
		}

		self::assertSame( array(), $errors, 'Reading the time and memory of a timer that was never stopped should not trigger a PHP error' );
		self::assertGreaterThanOrEqual( 0, $time );
		self::assertGreaterThanOrEqual( 0, $memory );
	}

}
