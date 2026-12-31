<?php
/**
 * Base abstract add-on class.
 *
 * @package RestroFlow\Core
 */

declare(strict_types=1);

namespace RestroFlow\Core;

/**
 * Shared helpers for option prefixing, capability checks, and safe hook registration.
 */
abstract class AbstractAddon implements AddonInterface {

	/**
	 * Minimum compatible RestroFlow core version.
	 *
	 * @var string
	 */
	protected string $min_core_version = '1.0.0';

	/**
	 * Default compatibility check using version_compare().
	 *
	 * @param string $core_version RestroFlow core version string.
	 */
	public function is_compatible( string $core_version ): bool {
		return version_compare( $core_version, $this->min_core_version, '>=' );
	}

	/**
	 * Build an add-on-scoped WordPress option key.
	 *
	 * @param string $key Short option key.
	 */
	protected function option_key( string $key ): string {
		return 'restroflow_addon_' . sanitize_key( $this->get_id() ) . '_' . sanitize_key( $key );
	}

	/**
	 * Read an add-on-scoped option.
	 *
	 * @param string $key           Short option key.
	 * @param mixed  $default_value Default fallback value.
	 * @return mixed
	 */
	protected function get_option( string $key, mixed $default_value = null ): mixed {
		return get_option( $this->option_key( $key ), $default_value );
	}

	/**
	 * Persist an add-on-scoped option.
	 *
	 * @param string $key   Short option key.
	 * @param mixed  $value Value to store.
	 */
	protected function update_option( string $key, mixed $value ): bool {
		return update_option( $this->option_key( $key ), $value );
	}

	/**
	 * Check whether the current user holds a capability.
	 *
	 * @param string $capability Capability slug.
	 */
	protected function user_can( string $capability ): bool {
		return function_exists( 'current_user_can' ) && current_user_can( $capability );
	}

	/**
	 * Safely register a WordPress action.
	 *
	 * @param string   $hook          Hook name.
	 * @param callable $callback      Callback function.
	 * @param int      $priority      Hook priority.
	 * @param int      $accepted_args Accepted argument count.
	 */
	protected function add_action( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): void {
		add_action( $hook, $callback, $priority, $accepted_args );
	}

	/**
	 * Safely register a WordPress filter.
	 *
	 * @param string   $hook          Hook name.
	 * @param callable $callback      Callback function.
	 * @param int      $priority      Hook priority.
	 * @param int      $accepted_args Accepted argument count.
	 */
	protected function add_filter( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): void {
		add_filter( $hook, $callback, $priority, $accepted_args );
	}
}
