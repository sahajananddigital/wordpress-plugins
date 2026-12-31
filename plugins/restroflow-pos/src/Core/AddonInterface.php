<?php
/**
 * Add-on contract interface.
 *
 * @package RestroFlow\Core
 */

declare(strict_types=1);

namespace RestroFlow\Core;

/**
 * Contract implemented by all RestroFlow POS add-ons.
 */
interface AddonInterface {

	/**
	 * Unique machine-readable add-on ID.
	 */
	public function get_id(): string;

	/**
	 * Human-readable add-on name.
	 */
	public function get_name(): string;

	/**
	 * Semantic version string.
	 */
	public function get_version(): string;

	/**
	 * Whether this add-on is compatible with the given core version.
	 *
	 * @param string $core_version RestroFlow core version string.
	 */
	public function is_compatible( string $core_version ): bool;

	/**
	 * Register WordPress hooks and integrations.
	 */
	public function register(): void;
}
