<?php declare(strict_types = 1);
/**
 * Hooks and actions collector.
 *
 * @package query-monitor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @extends QM_DataCollector<QM_Data_Hooks>
 */
class QM_Collector_Hooks extends QM_DataCollector {

	/**
	 * @var string
	 */
	public $id = 'hooks';

	/**
	 * @var bool
	 */
	protected static $hide_core;

	#[\Override]
	public function get_storage(): QM_Data {
		return new QM_Data_Hooks();
	}

	/**
	 * @return void
	 */
	#[\Override]
	public function process() {
		/**
		 * @var array<string, int> $wp_actions
		 * @var array<string, WP_Hook> $wp_filter
		 */
		global $wp_actions, $wp_filter;

		self::$hide_qm = self::hide_qm();
		self::$hide_core = ( defined( 'QM_HIDE_CORE_ACTIONS' ) && QM_HIDE_CORE_ACTIONS );

		$hooks = array();

		if ( has_action( 'all' ) ) {
			$hooks[] = QM_Hook::process( 'all', 'action', $wp_filter['all'] ?? null, self::$hide_qm, self::$hide_core );
		}

		$this->data->all_hooks = $this->show_all_hooks();

		if ( $this->data->all_hooks ) {
			// Show all hooks. $wp_filter is in the order callbacks were first added, so list
			// actions in the order they fired, followed by hooks that didn't fire.
			$hook_names = array_merge(
				array_keys( $wp_actions ),
				array_keys( array_diff_key( $wp_filter, $wp_actions ) )
			);
		} else {
			// Only show action hooks that have been called at least once
			$hook_names = array_keys( $wp_actions );
		}

		foreach ( $hook_names as $name ) {
			$type = 'action';

			if ( $this->data->all_hooks ) {
				$type = array_key_exists( $name, $wp_actions ) ? 'action' : 'filter';
			}

			$hook = QM_Hook::process( $name, $type, $wp_filter[ $name ] ?? null, self::$hide_qm, self::$hide_core );
			$hooks[] = $hook;
		}

		$this->data->hooks = $hooks;
		$this->data->php_int_max = PHP_INT_MAX;
		$this->data->php_int_min = PHP_INT_MIN;
	}

	protected function show_all_hooks(): bool {
		return defined( 'QM_SHOW_ALL_HOOKS' ) && QM_SHOW_ALL_HOOKS;
	}

}

# Load early to catch all hooks
QM_Collectors::add( new QM_Collector_Hooks() );
