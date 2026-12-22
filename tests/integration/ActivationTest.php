<?php declare(strict_types = 1);

namespace QM\Tests;

class ActivationTest extends Test {
	private string $dropin;

	private string $plugin;

	/**
	 * The existing drop-in is shared with the acceptance tests so it gets restored afterwards.
	 */
	private ?string $original_link = null;

	private ?string $original_contents = null;

	#[\Override]
	public function set_up(): void {
		parent::set_up();

		$this->dropin = WP_CONTENT_DIR . '/db.php';
		$this->plugin = plugin_basename( dirname( __DIR__, 2 ) . '/query-monitor.php' );

		if ( is_link( $this->dropin ) ) {
			$this->original_link = (string) readlink( $this->dropin );
		} elseif ( file_exists( $this->dropin ) ) {
			$this->original_contents = (string) file_get_contents( $this->dropin );
		}

		$this->remove_dropin();
	}

	#[\Override]
	public function tear_down(): void {
		$this->remove_dropin();

		if ( null !== $this->original_link ) {
			symlink( $this->original_link, $this->dropin );
		} elseif ( null !== $this->original_contents ) {
			file_put_contents( $this->dropin, $this->original_contents );
		}

		parent::tear_down();
	}

	public function testDropinIsCreatedOnActivationAndDeletedOnDeactivation(): void {
		self::assertFileDoesNotExist( $this->dropin );

		$this->activate();

		self::assertTrue( is_link( $this->dropin ) );
		self::assertSame(
			realpath( dirname( __DIR__, 2 ) . '/wp-content/db.php' ),
			realpath( $this->dropin )
		);

		$this->deactivate();

		self::assertFalse( is_link( $this->dropin ) );
		self::assertFileDoesNotExist( $this->dropin );
	}

	public function testDropinThatDoesNotBelongToQueryMonitorIsNotDeleted(): void {
		$contents = '<?php // Another drop-in';
		file_put_contents( $this->dropin, $contents );

		$this->activate();

		self::assertFalse( is_link( $this->dropin ) );

		$this->deactivate();

		self::assertFileExists( $this->dropin );
		self::assertSame( $contents, file_get_contents( $this->dropin ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function testDropinIsNotCreatedOnActivationWhenFileModsAreDisallowed(): void {
		define( 'DISALLOW_FILE_MODS', true );

		$this->activate();

		self::assertFalse( is_link( $this->dropin ), 'The db.php drop-in should not be created when DISALLOW_FILE_MODS is true' );
		self::assertFileDoesNotExist( $this->dropin );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function testDropinIsNotDeletedOnDeactivationWhenFileModsAreDisallowed(): void {
		$this->activate();

		self::assertTrue( is_link( $this->dropin ) );

		define( 'DISALLOW_FILE_MODS', true );

		$this->deactivate();

		self::assertTrue( is_link( $this->dropin ), 'The db.php drop-in should not be deleted when DISALLOW_FILE_MODS is true' );
	}

	/**
	 * @group ms-required
	 */
	public function testDropinIsNotDeletedOnSingleSiteDeactivationInMultisite(): void {
		$this->activate( false );

		self::assertTrue( is_link( $this->dropin ) );

		$this->deactivate( false );

		self::assertTrue( is_link( $this->dropin ), 'The db.php drop-in should not be deleted when deactivated on one site in a network' );
	}

	private function activate( ?bool $network_wide = null ): void {
		$hook = 'activate_' . $this->plugin;
		$before = did_action( $hook );

		self::assertNull( activate_plugin( $this->plugin, '', $network_wide ?? is_multisite() ) );
		self::assertSame( $before + 1, did_action( $hook ), 'The activation hook did not run' );
	}

	private function deactivate( ?bool $network_wide = null ): void {
		$hook = 'deactivate_' . $this->plugin;
		$before = did_action( $hook );

		deactivate_plugins( $this->plugin, false, $network_wide ?? is_multisite() );

		self::assertSame( $before + 1, did_action( $hook ), 'The deactivation hook did not run' );
	}

	private function remove_dropin(): void {
		if ( is_link( $this->dropin ) || file_exists( $this->dropin ) ) {
			unlink( $this->dropin );
		}
	}
}
