<?php declare(strict_types = 1);

namespace QM\Tests;

class CollectorDoingItWrongTest extends Test {

	/**
	 * @var \QM_Collector_Doing_It_Wrong
	 */
	public $collector;

	private const EARLY_TEXT_DOMAIN = 'qm-test-early-translation';

	/**
	 * How many nested "translation loading triggered too early" notices to allow before the
	 * text domain is forced to a loaded state, which ends any recursion cleanly.
	 */
	private const EARLY_RECURSION_LIMIT = 10;

	private ?\QM_Collector_Caps $caps = null;

	private ?int $previous_user = null;

	/**
	 * @var array<string, int>
	 */
	private array $saved_actions = array();

	/**
	 * @var array<string, mixed>
	 */
	private array $saved_globals = array();

	private int $early_translation_notices = 0;

	#[\Override]
	public function set_up(): void {
		parent::set_up();

		$this->collector = new \QM_Collector_Doing_It_Wrong();
		$this->collector->set_up();
	}

	#[\Override]
	public function tear_down(): void {
		global $wp_actions;

		foreach ( $this->saved_actions as $action => $count ) {
			$wp_actions[ $action ] = $count;
		}

		foreach ( $this->saved_globals as $name => $value ) {
			$GLOBALS[ $name ] = $value;
		}

		if ( null !== $this->previous_user ) {
			wp_set_current_user( $this->previous_user );
		}

		if ( $this->caps ) {
			$this->caps->tear_down();
		}

		$this->collector->tear_down();

		parent::tear_down();
	}

	/**
	 * @dataProvider dataDeprecatedCalls
	 * @param callable(): void $trigger
	 * @param class-string<\QM_Wrong<*>> $expected_class
	 */
	public function testItCollectsDeprecatedCall( callable $trigger, string $deprecated, string $expected_class, string $expected_message ): void {
		$this->setExpectedDeprecated( $deprecated );

		$trigger();

		$this->assertCollected( $expected_class, $expected_message );
	}

	/**
	 * @return array<string, array{
	 *   0: callable(): void,
	 *   1: string,
	 *   2: class-string<\QM_Wrong<*>>,
	 *   3: string,
	 * }>
	 */
	public function dataDeprecatedCalls(): array {
		return array(
			'argument' => array(
				static function (): void {
					_deprecated_argument( 'my_function', '2.0.0' );
				},
				'my_function',
				\QM_Deprecated_Argument_Run::class,
				'Function my_function was called with an argument that is deprecated since version 2.0.0 with no alternative available.',
			),
			'argument with message' => array(
				static function (): void {
					_deprecated_argument( 'my_function', '2.0.0', 'Use <code>$foo</code> instead.' );
				},
				'my_function',
				\QM_Deprecated_Argument_Run::class,
				'Function my_function was called with an argument that is deprecated since version 2.0.0! Use $foo instead.',
			),
			'file' => array(
				static function (): void {
					_deprecated_file( 'my_file.php', '2.0.0' );
				},
				'my_file.php',
				\QM_Deprecated_File_Included::class,
				'File my_file.php is deprecated since version 2.0.0 with no alternative available.',
			),
			'file with replacement and message' => array(
				static function (): void {
					_deprecated_file( 'my_file.php', '2.0.0', 'new_file.php', '<em>Extra</em> info.' );
				},
				'my_file.php',
				\QM_Deprecated_File_Included::class,
				'File my_file.php is deprecated since version 2.0.0! Use new_file.php instead. Extra info.',
			),
			'function' => array(
				static function (): void {
					_deprecated_function( 'my_function', '2.0.0' );
				},
				'my_function',
				\QM_Deprecated_Function_Run::class,
				'Function my_function is deprecated since version 2.0.0 with no alternative available.',
			),
			'function with replacement' => array(
				static function (): void {
					_deprecated_function( 'my_function', '2.0.0', 'new_function' );
				},
				'my_function',
				\QM_Deprecated_Function_Run::class,
				'Function my_function is deprecated since version 2.0.0! Use new_function instead.',
			),
			'hook' => array(
				static function (): void {
					_deprecated_hook( 'my_hook', '2.0.0' );
				},
				'my_hook',
				\QM_Deprecated_Hook_Run::class,
				'Hook my_hook is deprecated since version 2.0.0 with no alternative available.',
			),
			'hook with replacement and message' => array(
				static function (): void {
					_deprecated_hook( 'my_hook', '2.0.0', 'new_hook', '<em>Extra</em> info.' );
				},
				'my_hook',
				\QM_Deprecated_Hook_Run::class,
				'Hook my_hook is deprecated since version 2.0.0! Use new_hook instead. Extra info.',
			),
		);
	}

	/**
	 * @dataProvider dataDeprecatedClassCalls
	 */
	public function testItCollectsDeprecatedClass( string $replacement, string $expected_message ): void {
		if ( ! function_exists( '_deprecated_class' ) ) {
			self::markTestSkipped( '_deprecated_class() requires WordPress 6.4 or later.' );
		}

		$this->setExpectedDeprecated( 'My_Class' );

		_deprecated_class( 'My_Class', '2.0.0', $replacement );

		$this->assertCollected( \QM_Deprecated_Class_Run::class, $expected_message );
	}

	/**
	 * @return array<string, array{
	 *   0: string,
	 *   1: string,
	 * }>
	 */
	public function dataDeprecatedClassCalls(): array {
		return array(
			'no replacement' => array(
				'',
				'Class My_Class is deprecated since version 2.0.0 with no alternative available.',
			),
			'replacement' => array(
				'New_Class',
				'Class My_Class is deprecated since version 2.0.0! Use New_Class instead.',
			),
		);
	}

	public function testItCollectsDoingItWrong(): void {
		$this->setExpectedIncorrectUsage( 'my_function' );

		_doing_it_wrong( 'my_function', 'This is <strong>wrong</strong>.', '2.0.0' );

		$this->assertCollected(
			\QM_Doing_It_Wrong_Run::class,
			'Function my_function was called incorrectly. This is wrong. (This message was added in version 2.0.0.)'
		);
	}

	public function testItCollectsDeprecatedConstructor(): void {
		// WP_UnitTestCase doesn't handle deprecated constructors.
		add_filter( 'deprecated_constructor_trigger_error', '__return_false' );

		_deprecated_constructor( 'My_Class', '2.0.0', 'My_Parent' );

		$this->assertCollected(
			\QM_Deprecated_Constructor_Run::class,
			'The called constructor method for My_Class class in My_Parent is deprecated since version 2.0.0! Use <code>__construct()</code> instead.'
		);
	}

	/**
	 * @dataProvider dataTriggeredErrors
	 * @param callable(): void $trigger
	 */
	public function testPhpErrorIsTriggeredForUserWhoCanViewQueryMonitor( string $function_name, callable $trigger, string $expected_deprecated, string $expected_incorrect ): void {
		if ( ! function_exists( $function_name ) ) {
			self::markTestSkipped( "{$function_name}() is not available in this version of WordPress." );
		}

		// The WP test suite prevents these errors from being triggered. Hooks are restored in parent::tear_down().
		foreach ( array( 'doing_it_wrong', 'deprecated_function', 'deprecated_argument', 'deprecated_class', 'deprecated_file', 'deprecated_hook' ) as $type ) {
			remove_filter( "{$type}_trigger_error", '__return_false' );
		}

		$user = self::factory()->user->create_and_get();
		// Granted directly because administrators only get this cap on single site.
		$user->add_cap( 'view_query_monitor' );
		wp_set_current_user( $user->ID );

		self::assertTrue( current_user_can( 'view_query_monitor' ) );

		if ( '' !== $expected_deprecated ) {
			$this->setExpectedDeprecated( $expected_deprecated );
		}

		if ( '' !== $expected_incorrect ) {
			$this->setExpectedIncorrectUsage( $expected_incorrect );
		}

		$errors = array();

		set_error_handler( static function ( int $errno, string $errstr ) use ( &$errors ): bool {
			$errors[] = $errstr;
			return true;
		} );

		try {
			$trigger();
		} finally {
			restore_error_handler();
		}

		self::assertCount( 1, $errors, 'The PHP error should be triggered so it reaches the error log' );
	}

	/**
	 * @return array<string, array{
	 *   0: string,
	 *   1: callable(): void,
	 *   2: string,
	 *   3: string,
	 * }>
	 */
	public function dataTriggeredErrors(): array {
		return array(
			'argument' => array(
				'_deprecated_argument',
				static function (): void {
					_deprecated_argument( 'my_function', '2.0.0' );
				},
				'my_function',
				'',
			),
			'class' => array(
				'_deprecated_class',
				static function (): void {
					_deprecated_class( 'My_Class', '2.0.0' );
				},
				'My_Class',
				'',
			),
			'constructor' => array(
				'_deprecated_constructor',
				static function (): void {
					_deprecated_constructor( 'My_Class', '2.0.0' );
				},
				'',
				'',
			),
			'doing it wrong' => array(
				'_doing_it_wrong',
				static function (): void {
					_doing_it_wrong( 'my_function', 'This is wrong.', '2.0.0' );
				},
				'',
				'my_function',
			),
			'file' => array(
				'_deprecated_file',
				static function (): void {
					_deprecated_file( 'my_file.php', '2.0.0' );
				},
				'my_file.php',
				'',
			),
			'function' => array(
				'_deprecated_function',
				static function (): void {
					_deprecated_function( 'my_function', '2.0.0' );
				},
				'my_function',
				'',
			),
			'hook' => array(
				'_deprecated_hook',
				static function (): void {
					_deprecated_hook( 'my_hook', '2.0.0' );
				},
				'my_hook',
				'',
			),
		);
	}

	/**
	 * @param class-string<\QM_Wrong<*>> $expected_class
	 */
	private function assertCollected( string $expected_class, string $expected_message ): void {
		$actions = $this->collector->get_data()->actions;

		self::assertCount( 1, $actions );
		self::assertInstanceOf( $expected_class, $actions[0] );

		// Some messages have a trailing space when the optional message is empty.
		self::assertSame( $expected_message, trim( $actions[0]->jsonSerialize()['message'] ) );
	}

	public function testEarlyTranslationInCapabilityCheckDoesNotRecurse(): void {
		$this->simulate_early_loading_as_admin();
		$this->setExpectedIncorrectUsage( '_load_textdomain_just_in_time' );
		$this->register_unloaded_text_domain( self::EARLY_TEXT_DOMAIN );

		$filter = static function ( array $caps ): array {
			__( 'Hello', self::EARLY_TEXT_DOMAIN );
			return $caps;
		};
		add_filter( 'map_meta_cap', $filter );

		try {
			current_user_can( 'edit_posts' );
		} finally {
			remove_filter( 'map_meta_cap', $filter );
		}

		self::assertSame(
			1,
			$this->early_translation_notices,
			'Loading a translation too early inside a capability check should trigger one notice. More than one means the doing_it_wrong_trigger_error filter re-entered the capability check recursively.'
		);
	}

	public function testCapabilityCheckWithCapsCollectorDoesNotLoadQmTranslationsEarly(): void {
		$this->simulate_early_loading_as_admin();
		$this->caps = new \QM_Collector_Caps();
		$this->caps->set_up();
		$this->register_unloaded_text_domain( 'query-monitor' );

		current_user_can( 'edit_posts' );

		$this->setExpectedIncorrectUsage( 'my_function' );
		_doing_it_wrong( 'my_function', 'This is wrong.', '2.0.0' );

		self::assertSame( 0, $this->early_translation_notices );
	}

	/**
	 * @param string $function_name
	 * @param string $message
	 */
	public function stop_early_translation_recursion( $function_name, $message ): void {
		if ( '_load_textdomain_just_in_time' !== $function_name ) {
			return;
		}

		$this->early_translation_notices++;

		if ( $this->early_translation_notices < self::EARLY_RECURSION_LIMIT ) {
			return;
		}

		// Marking the domain as loaded makes the next __() call return without recursing.
		foreach ( array( self::EARLY_TEXT_DOMAIN, 'query-monitor' ) as $domain ) {
			if ( str_contains( $message, $domain ) ) {
				$GLOBALS['l10n'][ $domain ] = new \NOOP_Translations();
			}
		}
	}

	/**
	 * Translations loaded before after_setup_theme trigger a _doing_it_wrong() notice.
	 */
	private function simulate_early_loading_as_admin(): void {
		global $wp_actions, $wp_textdomain_registry, $wp_version;

		if ( version_compare( $wp_version, '6.7-alpha', '<' ) ) {
			self::markTestSkipped( 'The notice for loading translations too early requires WordPress 6.7 or later.' );
		}

		$this->saved_globals = array(
			'l10n' => $GLOBALS['l10n'] ?? array(),
			'l10n_unloaded' => $GLOBALS['l10n_unloaded'] ?? array(),
			'wp_textdomain_registry' => $wp_textdomain_registry,
		);
		$GLOBALS['wp_textdomain_registry'] = clone $wp_textdomain_registry;

		$this->previous_user = get_current_user_id();
		wp_set_current_user( self::factory()->user->create( array(
			'role' => 'administrator',
		) ) );

		// Hooks are restored in parent::tear_down().
		add_action( 'doing_it_wrong_run', array( $this, 'stop_early_translation_recursion' ), 1, 2 );

		foreach ( array( 'after_setup_theme', 'init' ) as $action ) {
			if ( isset( $wp_actions[ $action ] ) ) {
				$this->saved_actions[ $action ] = $wp_actions[ $action ];
				unset( $wp_actions[ $action ] );
			}
		}
	}

	private function register_unloaded_text_domain( string $domain ): void {
		global $wp_textdomain_registry;

		unset( $GLOBALS['l10n'][ $domain ], $GLOBALS['l10n_unloaded'][ $domain ] );
		$wp_textdomain_registry->set( $domain, determine_locale(), '/tmp/' . $domain . '/' );
	}

}
