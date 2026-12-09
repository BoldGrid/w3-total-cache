<?php
/**
 * Manual minify groups without a generated id must not emit an empty minify query URL (ENG3-5132).
 *
 * @package W3TC\Tests
 * @since   2.11.2
 */

use W3TC\Dispatcher;
use W3TC\Minify_Core;
use W3TC\Minify_Plugin;

/**
 * Regression tests for the minify manual URL with an empty filename.
 *
 * @since 2.11.2
 */
class Minify_Manual_Url_Empty_Group_Test extends WP_UnitTestCase {
	/**
	 * Restores the rewrite setting after each test.
	 *
	 * @since 2.11.2
	 *
	 * @var mixed
	 */
	private $rewrite_before;

	/**
	 * Original minify.css.groups setting.
	 *
	 * @since 2.11.2
	 *
	 * @var array
	 */
	private $groups_before;

	/**
	 * Saves the rewrite setting before each test.
	 *
	 * @since 2.11.2
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->rewrite_before = Dispatcher::config()->get_boolean( 'minify.rewrite' );
		$this->groups_before  = Dispatcher::config()->get_array( 'minify.css.groups' );
	}

	/**
	 * Restores the settings changed by the tests.
	 *
	 * @since 2.11.2
	 *
	 * @return void
	 */
	public function tear_down() {
		Dispatcher::config()->set( 'minify.rewrite', $this->rewrite_before );
		Dispatcher::config()->set( 'minify.css.groups', $this->groups_before );

		parent::tear_down();
	}

	/**
	 * With rewrite off, a real filename is still placed in the query string (control).
	 *
	 * @since 2.11.2
	 *
	 * @return void
	 */
	public function test_minify_query_url_keeps_filename_when_rewrite_is_off() {
		Dispatcher::config()->set( 'minify.rewrite', false );

		$url = Minify_Core::minified_url( 'abc123.css' );

		$this->assertStringContainsString( 'w3tc_minify=abc123.css', $url );
	}

	/**
	 * A manual group with no generated id must not produce an empty minify query URL.
	 *
	 * @since 2.11.2
	 *
	 * @return void
	 */
	public function test_manual_url_for_missing_group_has_no_empty_query() {
		Dispatcher::config()->set( 'minify.rewrite', false );

		$manual = ( new Minify_Plugin() )->get_minify_manual_url( 'missing-theme', 'missing-template', 'missing-location', 'css' );

		$this->assertSame( '', (string) $manual );
		$this->assertDoesNotMatchRegularExpression( '/[?&]w3tc_minify=?($|&)/', (string) $manual );
	}

	/**
	 * The group list must not contain an empty URL entry for a group without an id.
	 *
	 * @since 2.11.2
	 *
	 * @return void
	 */
	public function test_get_urls_skips_group_without_id() {
		Dispatcher::config()->set( 'minify.rewrite', false );
		Dispatcher::config()->set(
			'minify.css.groups',
			array(
				'missing-theme' => array(
					'missing-template' => array(
						'missing-location' => array( 'files' => array( 'a.css' ) ),
					),
				),
			)
		);

		$urls = ( new Minify_Plugin() )->get_urls();

		$this->assertSame( array(), $urls, 'A group without a generated id has no file to list.' );
	}
}
