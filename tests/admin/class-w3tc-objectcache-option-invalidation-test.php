<?php
/**
 * File: class-w3tc-objectcache-option-invalidation-test.php
 *
 * @package    W3TC
 * @subpackage W3TC/tests/admin
 */

declare( strict_types = 1 );

use W3TC\ObjectCache_Plugin;

/**
 * Targeted option-cache invalidation in ObjectCache_Plugin.
 */
class W3tc_Objectcache_Option_Invalidation_Test extends WP_UnitTestCase {
	/**
	 * Builds an ObjectCache_Plugin test double with explicit persistent-write bypass state.
	 *
	 * @param bool $bypassed Whether persistent writes are bypassed.
	 *
	 * @return ObjectCache_Plugin
	 */
	private function make_plugin( bool $bypassed ): ObjectCache_Plugin {
		return new class( $bypassed ) extends ObjectCache_Plugin {
			/**
			 * Simulated bypass state.
			 *
			 * @var bool
			 */
			private $bypassed;

			/**
			 * Constructor.
			 *
			 * @param bool $bypassed Whether persistent writes are bypassed.
			 */
			public function __construct( bool $bypassed ) {
				parent::__construct();
				$this->bypassed = $bypassed;
			}

			/**
			 * Returns simulated bypass state.
			 *
			 * @return bool
			 */
			protected function is_persistent_write_bypassed() {
				return $this->bypassed;
			}
		};
	}

	/**
	 * When persistent writes are active, updated_option must not evict `alloptions` or single keys.
	 *
	 * @return void
	 */
	public function test_active_persistent_writes_preserve_alloptions_and_option_cache() {
		$plugin      = $this->make_plugin( false );
		$option_name = 'w3tc_test_non_autoload_' . uniqid( '', true );

		wp_load_alloptions();
		wp_cache_set( $option_name, 'fresh-value', 'options' );

		$this->assertNotFalse( wp_cache_get( 'alloptions', 'options' ) );

		$plugin->capture_autoloaded_option_before_update( $option_name );
		$result_non_autoload = $plugin->delete_option_cache( $option_name );

		$plugin->capture_autoloaded_option_before_update( 'blogname' );
		$result_autoload = $plugin->delete_option_cache( 'blogname' );

		$this->assertFalse( $result_non_autoload );
		$this->assertFalse( $result_autoload );
		$this->assertNotFalse( wp_cache_get( 'alloptions', 'options' ) );
		$this->assertSame( 'fresh-value', wp_cache_get( $option_name, 'options' ) );
	}

	/**
	 * When persistent writes are bypassed, updating a non-autoloaded option deletes only that option key.
	 *
	 * @return void
	 */
	public function test_bypassed_writes_delete_only_non_autoloaded_option_key() {
		$plugin      = $this->make_plugin( true );
		$option_name = 'w3tc_test_non_autoload_' . uniqid( '', true );

		add_option( $option_name, 'initial', '', 'no' );
		wp_load_alloptions();
		wp_cache_set( $option_name, 'stale-value', 'options' );

		$plugin->capture_autoloaded_option_before_update( $option_name );
		$deleted = $plugin->delete_option_cache( $option_name );

		$this->assertTrue( $deleted );
		$this->assertFalse( wp_cache_get( $option_name, 'options' ) );
		$this->assertNotFalse( wp_cache_get( 'alloptions', 'options' ) );

		delete_option( $option_name );
	}

	/**
	 * When persistent writes are bypassed, updating an autoloaded option invalidates `alloptions`.
	 *
	 * @return void
	 */
	public function test_bypassed_writes_delete_alloptions_for_autoloaded_option() {
		$plugin      = $this->make_plugin( true );
		$option_name = 'w3tc_test_autoload_' . uniqid( '', true );

		add_option( $option_name, 'initial', '', 'yes' );
		$alloptions = wp_load_alloptions();
		$this->assertArrayHasKey( $option_name, $alloptions );

		$plugin->capture_autoloaded_option_before_update( $option_name );
		$deleted = $plugin->delete_option_cache( $option_name );

		$this->assertTrue( $deleted );
		$this->assertFalse( wp_cache_get( 'alloptions', 'options' ) );

		delete_option( $option_name );
	}

	/**
	 * Autoload transitions (yes -> no) still clear both `alloptions` and the individual option key.
	 *
	 * @return void
	 */
	public function test_bypassed_writes_clear_alloptions_and_option_when_autoload_turns_off() {
		$plugin      = $this->make_plugin( true );
		$option_name = 'w3tc_test_transition_off_' . uniqid( '', true );

		add_option( $option_name, 'initial', '', 'yes' );
		$alloptions = wp_load_alloptions();
		$this->assertArrayHasKey( $option_name, $alloptions );

		// Capture before WordPress moves the option out of `alloptions`.
		$plugin->capture_autoloaded_option_before_update( $option_name );

		unset( $alloptions[ $option_name ] );
		wp_cache_set( 'alloptions', $alloptions, 'options' );
		wp_cache_set( $option_name, 'updated', 'options' );

		$deleted = $plugin->delete_option_cache( $option_name );

		$this->assertTrue( $deleted );
		$this->assertFalse( wp_cache_get( 'alloptions', 'options' ) );
		$this->assertFalse( wp_cache_get( $option_name, 'options' ) );

		delete_option( $option_name );
	}

	/**
	 * Autoload transitions (no -> yes) clear both `alloptions` and the individual option key.
	 *
	 * @return void
	 */
	public function test_bypassed_writes_clear_alloptions_and_option_when_autoload_turns_on() {
		$plugin      = $this->make_plugin( true );
		$option_name = 'w3tc_test_transition_on_' . uniqid( '', true );

		add_option( $option_name, 'initial', '', 'no' );
		$alloptions = wp_load_alloptions();
		$this->assertArrayNotHasKey( $option_name, $alloptions );
		wp_cache_set( $option_name, 'initial', 'options' );

		$plugin->capture_autoloaded_option_before_update( $option_name );

		$alloptions[ $option_name ] = 'updated';
		wp_cache_set( 'alloptions', $alloptions, 'options' );

		$deleted = $plugin->delete_option_cache( $option_name );

		$this->assertTrue( $deleted );
		$this->assertFalse( wp_cache_get( 'alloptions', 'options' ) );
		$this->assertFalse( wp_cache_get( $option_name, 'options' ) );

		delete_option( $option_name );
	}

	/**
	 * Direct zero-argument calls keep backward compatibility and delete `alloptions`.
	 *
	 * @return void
	 */
	public function test_zero_argument_call_deletes_alloptions_for_backward_compatibility() {
		$plugin = $this->make_plugin( false );
		wp_load_alloptions();
		$this->assertNotFalse( wp_cache_get( 'alloptions', 'options' ) );

		$this->assertTrue( $plugin->delete_option_cache() );
		$this->assertFalse( wp_cache_get( 'alloptions', 'options' ) );
	}
}
