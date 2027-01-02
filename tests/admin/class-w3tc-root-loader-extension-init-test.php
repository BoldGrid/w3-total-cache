<?php
/**
 * File: class-w3tc-root-loader-extension-init-test.php
 *
 * @package    W3TC
 * @subpackage W3TC/tests/admin
 */

declare( strict_types = 1 );

use W3TC\Root_Loader;

/**
 * Verifies Root_Loader::run_extensions() defers extension load hooks until `init` priority 0.
 */
class W3tc_Root_Loader_Extension_Init_Test extends WP_UnitTestCase {
	/**
	 * When `init` has not fired yet, extension load hooks are deferred to `init` priority 0.
	 *
	 * @return void
	 */
	public function test_run_extensions_defers_extension_hooks_until_init_priority_zero() {
		global $wp_actions, $wp_filter, $w3tc_actions;

		$saved_init_count   = isset( $wp_actions['init'] ) ? $wp_actions['init'] : null;
		$saved_init_filter  = isset( $wp_filter['init'] ) ? $wp_filter['init'] : null;
		$saved_w3tc_actions = isset( $w3tc_actions ) ? $w3tc_actions : null;

		$wp_loaded_calls      = 0;
		$extension_load_calls = 0;

		$on_extension_load = static function () use ( &$extension_load_calls ) {
			++$extension_load_calls;
		};

		try {
			unset( $wp_actions['init'] );
			$wp_filter['init'] = new \WP_Hook();
			$w3tc_actions      = array();

			w3tc_add_action(
				'wp_loaded',
				static function () use ( &$wp_loaded_calls ) {
					++$wp_loaded_calls;
				}
			);
			add_action( 'w3tc_extension_load', $on_extension_load );

			$loader = new Root_Loader();
			$loader->run_extensions();

			// Hooks must not run before `init`.
			$this->assertSame( 0, $wp_loaded_calls );
			$this->assertSame( 0, $extension_load_calls );
			$this->assertArrayHasKey( 0, $wp_filter['init']->callbacks );

			// Firing `init` dispatches the deferred extension hooks.
			do_action( 'init' );

			$this->assertSame( 1, $wp_loaded_calls );
			$this->assertSame( 1, $extension_load_calls );
		} finally {
			remove_action( 'w3tc_extension_load', $on_extension_load );

			if ( null === $saved_init_count ) {
				unset( $wp_actions['init'] );
			} else {
				$wp_actions['init'] = $saved_init_count;
			}

			if ( null === $saved_init_filter ) {
				unset( $wp_filter['init'] );
			} else {
				$wp_filter['init'] = $saved_init_filter;
			}

			if ( null === $saved_w3tc_actions ) {
				unset( $w3tc_actions );
			} else {
				$w3tc_actions = $saved_w3tc_actions;
			}
		}
	}

	/**
	 * When `init` has already fired, extension load hooks execute immediately.
	 *
	 * @return void
	 */
	public function test_run_extensions_dispatches_immediately_when_init_already_fired() {
		global $w3tc_actions;

		$saved_w3tc_actions   = isset( $w3tc_actions ) ? $w3tc_actions : null;
		$wp_loaded_calls      = 0;
		$extension_load_calls = 0;

		$on_extension_load = static function () use ( &$extension_load_calls ) {
			++$extension_load_calls;
		};

		try {
			$this->assertGreaterThan( 0, did_action( 'init' ) );
			$w3tc_actions = array();

			w3tc_add_action(
				'wp_loaded',
				static function () use ( &$wp_loaded_calls ) {
					++$wp_loaded_calls;
				}
			);
			add_action( 'w3tc_extension_load', $on_extension_load );

			$loader = new Root_Loader();
			$loader->run_extensions();

			$this->assertSame( 1, $wp_loaded_calls );
			$this->assertSame( 1, $extension_load_calls );
		} finally {
			remove_action( 'w3tc_extension_load', $on_extension_load );

			if ( null === $saved_w3tc_actions ) {
				unset( $w3tc_actions );
			} else {
				$w3tc_actions = $saved_w3tc_actions;
			}
		}
	}
}
