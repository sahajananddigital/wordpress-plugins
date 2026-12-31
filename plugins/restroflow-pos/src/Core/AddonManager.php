<?php
/**
 * Singleton add-on registry and lifecycle manager.
 *
 * @package RestroFlow\Core
 */

declare(strict_types=1);

namespace RestroFlow\Core;

/**
 * Manages registration, compatibility checks, and initialization of add-ons.
 */
final class AddonManager {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Registered add-ons keyed by ID.
	 *
	 * @var array<string, AddonInterface>
	 */
	private array $addons = array();

	/**
	 * IDs of add-ons whose register() method has already been invoked.
	 *
	 * @var array<string, bool>
	 */
	private array $registered = array();

	/**
	 * Core version string used for compatibility checks.
	 *
	 * @var string
	 */
	private string $core_version;

	/**
	 * Constructor.
	 *
	 * @param string $core_version Optional core version override for tests.
	 */
	public function __construct( string $core_version = '' ) {
		if ( '' !== $core_version ) {
			$this->core_version = $core_version;
		} elseif ( defined( 'RESTROFLOW_VERSION' ) ) {
			$this->core_version = RESTROFLOW_VERSION;
		} else {
			$this->core_version = '1.0.0';
		}
	}

	/**
	 * Return singleton instance.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Register an add-on instance if unique and compatible.
	 *
	 * @param AddonInterface $addon Add-on instance.
	 * @return bool True when registered, false if duplicate or incompatible.
	 */
	public function register( AddonInterface $addon ): bool {
		$id = $addon->get_id();

		if ( '' === $id || isset( $this->addons[ $id ] ) ) {
			return false;
		}

		if ( ! $addon->is_compatible( $this->core_version ) ) {
			return false;
		}

		$this->addons[ $id ] = $addon;

		return true;
	}

	/**
	 * Fire restroflow_addons_register hook and invoke register() on all accepted add-ons.
	 */
	public function boot(): void {
		if ( function_exists( 'do_action' ) ) {
			/**
			 * Allows third-party add-ons to register themselves with the AddonManager.
			 *
			 * @param AddonManager $manager Active add-on manager instance.
			 */
			do_action( 'restroflow_addons_register', $this );
		}

		foreach ( $this->addons as $id => $addon ) {
			if ( isset( $this->registered[ $id ] ) ) {
				continue;
			}
			$addon->register();
			$this->registered[ $id ] = true;
		}
	}

	/**
	 * Fetch a registered add-on by ID.
	 *
	 * @param string $id Add-on ID.
	 */
	public function get( string $id ): ?AddonInterface {
		return $this->addons[ $id ] ?? null;
	}

	/**
	 * Return all registered add-ons.
	 *
	 * @return array<string, AddonInterface>
	 */
	public function all(): array {
		return $this->addons;
	}

	/**
	 * Check whether an add-on ID is currently registered.
	 *
	 * @param string $id Add-on ID.
	 */
	public function has( string $id ): bool {
		return isset( $this->addons[ $id ] );
	}
}
