<?php
/**
 * File: class-w3tc-lazyload-embed-script-test.php
 *
 * @package    W3TC
 * @subpackage W3TC/tests/admin
 * @since      2.11.2
 */

declare( strict_types = 1 );

/**
 * Class: W3tc_Lazyload_Embed_Script_Test
 *
 * The lazy load script embed must only emit valid HTML. A link element
 * needs a rel attribute, so the async_head method must not emit a bare
 * link in the head.
 *
 * @since 2.11.2
 */
class W3tc_Lazyload_Embed_Script_Test extends WP_UnitTestCase {

	/**
	 * Minimal page used as the buffer.
	 *
	 * @since 2.11.2
	 *
	 * @var string
	 */
	const PAGE = '<html><head><title>t</title></head><body><img class="lazy"></body></html>';

	/**
	 * Original lazyload.embed_method value.
	 *
	 * @since 2.11.2
	 *
	 * @var string
	 */
	private $embed_method;

	/**
	 * Saves the embed method so tests cannot leak it.
	 *
	 * @since 2.11.2
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		$this->embed_method = \W3TC\Dispatcher::config()->get_string( 'lazyload.embed_method' );
	}

	/**
	 * Restores the embed method.
	 *
	 * @since 2.11.2
	 *
	 * @return void
	 */
	public function tear_down() {
		\W3TC\Dispatcher::config()->set( 'lazyload.embed_method', $this->embed_method );

		parent::tear_down();
	}

	/**
	 * Runs the private embed_script() for an embed method.
	 *
	 * @since 2.11.2
	 *
	 * @param string $method Embed method.
	 *
	 * @return string
	 */
	private function embed( $method ) {
		\W3TC\Dispatcher::config()->set( 'lazyload.embed_method', $method );

		$plugin = new \W3TC\UserExperience_LazyLoad_Plugin();
		$call   = new ReflectionMethod( $plugin, 'embed_script' );
		$call->setAccessible( true );

		return (string) $call->invoke( $plugin, self::PAGE );
	}

	/**
	 * Script URL used by the embed.
	 *
	 * @since 2.11.2
	 *
	 * @return string
	 */
	private function js_url() {
		return esc_url( plugins_url( 'pub/js/lazyload.min.js', W3TC_FILE ) );
	}

	/**
	 * async_head emits no link element, in particular none without rel.
	 *
	 * @since 2.11.2
	 */
	public function test_async_head_emits_no_link_without_rel() {
		$html = $this->embed( 'async_head' );

		$this->assertDoesNotMatchRegularExpression( '/<link\b(?![^>]*\brel=)[^>]*>/i', $html );
		$this->assertStringNotContainsString( '<link', $html );
	}

	/**
	 * async_head keeps the style, one async footer script and the init code.
	 *
	 * @since 2.11.2
	 */
	public function test_async_head_keeps_style_and_footer_script() {
		$html   = $this->embed( 'async_head' );
		$script = '<script async src="' . $this->js_url() . '"></script>';

		$this->assertStringContainsString( '<head><style>img.lazy{min-height:1px}</style>', $html );
		$this->assertSame( 1, substr_count( $html, $script ) );
		$this->assertLessThan( strpos( $html, '</body>' ), strpos( $html, $script ) );
		$this->assertStringContainsString( 'window.lazyLoadOptions=', $html );
		$this->assertStringContainsString( 'LazyLoad::Initialized', $html );
	}

	/**
	 * sync_head loads the script from the head and initializes in the footer.
	 *
	 * @since 2.11.2
	 */
	public function test_sync_head_embed_is_unchanged() {
		$html = $this->embed( 'sync_head' );

		$this->assertStringContainsString(
			'<head><style>img.lazy{min-height:1px}</style><script src="' . $this->js_url() . '"></script>',
			$html
		);
		$this->assertStringContainsString( 'new LazyLoad(', $html );
		$this->assertStringNotContainsString( '<link', $html );
	}

	/**
	 * inline_footer embeds the script inline without links or external scripts.
	 *
	 * @since 2.11.2
	 */
	public function test_inline_footer_embed_is_unchanged() {
		$html = $this->embed( 'inline_footer' );

		$this->assertStringNotContainsString( '<link', $html );
		$this->assertDoesNotMatchRegularExpression( '/<script\b[^>]*\bsrc=[^>]*lazyload\.min\.js/i', $html );
		$this->assertStringContainsString( 'new LazyLoad(', $html );
	}
}
