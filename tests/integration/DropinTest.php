<?php declare(strict_types = 1);

namespace QM\Tests;

class DropinTest extends Test {
	private string $dir;

	#[\Override]
	public function set_up(): void {
		parent::set_up();

		$this->dir = get_temp_dir() . 'qm-dropin-' . uniqid();
		mkdir( $this->dir . '/wp-content', 0777, true );
	}

	#[\Override]
	public function tear_down(): void {
		unlink( $this->dir . '/wp-content/db.php' );
		rmdir( $this->dir . '/wp-content' );
		rmdir( $this->dir );

		parent::tear_down();
	}

	public function testCopiedDropinDoesNothing(): void {
		$copy = $this->dir . '/wp-content/db.php';
		copy( dirname( __DIR__, 2 ) . '/wp-content/db.php', $copy );

		// Included inside a closure so the drop-in can't replace the global `$wpdb`.
		$result = ( static fn () => include $copy )();

		self::assertNull( $result, 'The drop-in should return early when it cannot locate Query Monitor.' );
	}
}
