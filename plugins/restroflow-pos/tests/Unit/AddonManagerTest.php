<?php
/**
 * Unit tests for AddonManager contract, compatibility, and hook firing.
 *
 * @package RestroFlow\Tests\Unit
 */

declare(strict_types=1);

namespace RestroFlow\Tests\Unit;

use Brain\Monkey;
use Brain\Monkey\Actions;
use PHPUnit\Framework\TestCase;
use RestroFlow\Core\AddonInterface;
use RestroFlow\Core\AddonManager;

final class AddonManagerTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		if ( class_exists( Monkey::class ) ) {
			Monkey\setUp();
		}
	}

	protected function tearDown(): void {
		if ( class_exists( Monkey::class ) ) {
			Monkey\tearDown();
		}
		parent::tearDown();
	}

	private function make_addon( string $id, bool $compatible = true, ?int &$calls = null ): AddonInterface {
		return new class( $id, $compatible, $calls ) implements AddonInterface {
			public function __construct(
				private string $id,
				private bool $compatible,
				private ?int &$calls
			) {}

			public function get_id(): string {
				return $this->id;
			}
			public function get_name(): string {
				return 'Test ' . $this->id;
			}
			public function get_version(): string {
				return '1.0.0';
			}
			public function is_compatible( string $core_version ): bool {
				return $this->compatible;
			}
			public function register(): void {
				if ( null !== $this->calls ) {
					++$this->calls;
				}
			}
		};
	}

	public function test_registers_valid_addon_and_prevents_duplicates(): void {
		$manager = new AddonManager( '1.0.0' );
		$addon_a = $this->make_addon( 'sample-addon' );
		$addon_b = $this->make_addon( 'sample-addon' );

		$this->assertTrue( $manager->register( $addon_a ) );
		$this->assertFalse( $manager->register( $addon_b ) );
		$this->assertTrue( $manager->has( 'sample-addon' ) );
		$this->assertCount( 1, $manager->all() );
	}

	public function test_rejects_incompatible_addon(): void {
		$manager = new AddonManager( '1.0.0' );
		$addon   = $this->make_addon( 'future-addon', false );

		$this->assertFalse( $manager->register( $addon ) );
		$this->assertFalse( $manager->has( 'future-addon' ) );
	}

	public function test_boot_fires_register_hook_and_invokes_addon_once(): void {
		$calls   = 0;
		$manager = new AddonManager( '1.0.0' );
		$manager->register( $this->make_addon( 'boot-addon', true, $calls ) );

		if ( class_exists( Actions::class ) ) {
			Actions\expectDone( 'restroflow_addons_register' )->once()->with( $manager );
		}

		$manager->boot();
		$this->assertSame( 1, $calls );
	}
}
