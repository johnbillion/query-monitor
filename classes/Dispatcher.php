<?php declare(strict_types = 1);
/**
 * Abstract dispatcher.
 *
 * @package query-monitor
 */

if ( ! class_exists( 'QM_Dispatcher' ) ) {
/**
 * @phpstan-type FatalError array{
 *   message: string,
 *   file: string,
 *   line: int,
 *   type?: int,
 *   trace?: mixed|null,
 * }
 */
abstract class QM_Dispatcher {

	/**
	 * Outputter instances.
	 *
	 * @var array<string, QM_Output> Array of outputters.
	 */
	protected $outputters = array();

	/**
	 * Query Monitor plugin instance.
	 *
	 * @var QM_Plugin Plugin instance.
	 */
	protected $qm;

	/**
	 * @var string
	 */
	public $id = '';

	/**
	 * @var bool
	 */
	protected $ceased = false;

	public function __construct( QM_Plugin $qm ) {
		$this->qm = $qm;

		if ( ! defined( 'QM_COOKIE' ) ) {
			define( 'QM_COOKIE', 'wp-query_monitor_' . COOKIEHASH );
		}

		add_action( 'init', array( $this, 'init' ) );

	}

	/**
	 * @return bool
	 */
	abstract public function is_active();

	/**
	 * @param string $message
	 * @param mixed[] $e
	 * @phpstan-param FatalError $e
	 */
	public function output_fatal( $message, array $e ): void {
		print_r( $e );
	}

	/**
	 * @return bool
	 */
	final public function should_dispatch() {

		$e = error_get_last();

		# Don't dispatch if a fatal has occurred:
		if ( ! empty( $e ) && ( $e['type'] & QM_ERROR_FATALS ) ) {
			return false;
		}

		/**
		 * Allows users to disable this dispatcher.
		 *
		 * The dynamic portion of the hook name, `$this->id`, refers to the dispatcher ID.
		 *
		 * Possible filter names include:
		 *
		 *  - `qm/dispatch/html`
		 *  - `qm/dispatch/ajax`
		 *  - `qm/dispatch/redirect`
		 *  - `qm/dispatch/rest`
		 *  - `qm/dispatch/wp_die`
		 *
		 * @since 2.8.0
		 *
		 * @param bool $true Whether or not the dispatcher is enabled.
		 */
		if ( ! apply_filters( "qm/dispatch/{$this->id}", true ) ) {
			return false;
		}

		return $this->is_active();

	}

	/**
	 * @return void
	 */
	public function cease() {
		$this->ceased = true;

		add_filter( "qm/dispatch/{$this->id}", '__return_false' );
	}

	/**
	 * Processes and fetches the outputters for this dispatcher.
	 *
	 * @param string $outputter_id The outputter ID.
	 * @return array<string, QM_Output> Array of outputters.
	 */
	public function get_outputters( $outputter_id ) {
		$collectors = QM_Collectors::init();
		$collectors->process();

		/**
		 * Allows users to filter what outputs.
		 *
		 * The dynamic portion of the hook name, `$outputter_id`, refers to the outputter ID.
		 *
		 * @since 2.8.0
		 *
		 * @param array<string, QM_Output> $outputters Array of outputters.
		 * @param QM_Collectors            $collectors List of collectors.
		 */
		$this->outputters = apply_filters( "qm/outputter/{$outputter_id}", array(), $collectors );

		return $this->outputters;
	}

	/**
	 * @return void
	 */
	public function init() {
		if ( ! self::user_can_view() ) {
			if ( self::may_authenticate_later() ) {
				add_filter( 'rest_authentication_errors', array( __CLASS__, 'filter_rest_authentication_errors' ), PHP_INT_MAX );
				add_action( 'parse_request', array( __CLASS__, 'cease_unless_user_can_view' ), PHP_INT_MAX );
				add_action( 'admin_init', array( __CLASS__, 'cease_unless_user_can_view' ) );
				return;
			}

			do_action( 'qm/cease' );
			return;
		}

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', 1 );
		}

		add_action( 'send_headers', 'nocache_headers' );
	}

	/**
	 * Core only accepts an application password once `REST_REQUEST` is defined, which happens after `init`,
	 * so a request that sends one is treated as logged out until then.
	 */
	protected static function may_authenticate_later(): bool {
		return isset( $_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'] )
			&& ! is_user_logged_in()
			&& wp_is_application_passwords_available()
			&& WP_Application_Passwords::is_in_use();
	}

	/**
	 * @param mixed $errors
	 * @return mixed
	 */
	public static function filter_rest_authentication_errors( $errors ) {
		self::cease_unless_user_can_view();

		return $errors;
	}

	public static function cease_unless_user_can_view(): void {
		if ( ! self::user_can_view() ) {
			do_action( 'qm/cease' );
		}
	}

	/**
	 * @return void
	 */
	protected function before_output() {
	}

	/**
	 * @return void
	 */
	protected function after_output() {
	}

	/**
	 * @return bool
	 */
	public static function user_can_view() {

		if ( ! did_action( 'plugins_loaded' ) ) {
			return false;
		}

		// Core doesn't reset the current user when it clears the auth cookies, for example
		// when wp-login.php is loaded with `reauth=1`, so the user would otherwise still
		// be treated as logged in for the rest of the request.
		if ( ! did_action( 'clear_auth_cookie' ) && current_user_can( 'view_query_monitor' ) ) {
			return true;
		}

		return self::user_verified();

	}

	/**
	 * @return bool
	 */
	public static function user_verified() {
		if ( isset( $_COOKIE[QM_COOKIE] ) ) { // phpcs:ignore
			return self::verify_cookie( wp_unslash( $_COOKIE[QM_COOKIE] ) ); // phpcs:ignore
		}
		return false;
	}

	/**
	 * @deprecated
	 *
	 * @return string
	 */
	public static function editor_cookie() {
		return '';
	}

	/**
	 * @param string $value
	 * @return bool
	 */
	public static function verify_cookie( $value ) {
		$old_user_id = wp_validate_auth_cookie( $value, 'logged_in' );
		if ( $old_user_id ) {
			return user_can( $old_user_id, 'view_query_monitor' );
		}
		return false;
	}

	/**
	 * Attempts to switch to the given locale.
	 *
	 * This is a wrapper around `switch_to_locale()` which is safe to call at any point, even
	 * before the `$wp_locale_switcher` global is initialised.
	 *
	 * @param string $locale The locale.
	 * @return bool True on success, false on failure.
	 */
	public static function switch_to_locale( $locale ) {
		/** @var ?WP_Locale_Switcher $wp_locale_switcher */
		global $wp_locale_switcher;

		if ( $wp_locale_switcher instanceof WP_Locale_Switcher ) {
			return switch_to_locale( $locale );
		}

		return false;
	}

	/**
	 * Attempts to restore the previous locale.
	 *
	 * This is a wrapper around `restore_previous_locale()` which is safe to call at any point, even
	 * before the `$wp_locale_switcher` global is initialised.
	 *
	 * @return string|false Locale on success, false on error.
	 */
	public static function restore_previous_locale() {
		/** @var ?WP_Locale_Switcher $wp_locale_switcher */
		global $wp_locale_switcher;

		if ( $wp_locale_switcher instanceof WP_Locale_Switcher ) {
			return restore_previous_locale();
		}

		return false;
	}
}
}
