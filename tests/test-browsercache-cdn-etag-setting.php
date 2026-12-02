<?php
/**
 * CDN header config reads the entity-tag setting for each browser cache section.
 *
 * @package W3TC\Tests
 */

/**
 * Tests that the "Set entity tag (eTag)" checkbox reaches the CDN header config.
 *
 * @since X.X.X
 */
class BrowserCache_Cdn_Etag_Setting_Test extends WP_UnitTestCase {

	/**
	 * Builds the section config for one browser cache section.
	 *
	 * @param string $section Section name, e.g. "cssjs".
	 * @param bool   $etag    Value of the entity-tag checkbox.
	 *
	 * @return array
	 */
	private function section_config( $section, $etag ) {
		$config = new \W3TC\Config();
		$config->set( 'browsercache.enabled', true );
		$config->set( 'browsercache.' . $section . '.etag', $etag );

		$plugin   = new \W3TC\BrowserCache_Plugin();
		$property = new \ReflectionProperty( \W3TC\BrowserCache_Plugin::class, '_config' );
		$property->setAccessible( true );
		$property->setValue( $plugin, $config );

		$method = new \ReflectionMethod( \W3TC\BrowserCache_Plugin::class, 'w3tc_cdn_config_headers_section' );
		$method->setAccessible( true );

		return $method->invoke( $plugin, $section );
	}

	/**
	 * An enabled CSS & JS entity-tag checkbox sets etag in the CDN header config.
	 *
	 * @return void
	 */
	public function test_cssjs_etag_enabled_reaches_cdn_config() {
		$section = $this->section_config( 'cssjs', true );

		$this->assertTrue( $section['etag'] );
	}

	/**
	 * A disabled CSS & JS entity-tag checkbox leaves etag false.
	 *
	 * @return void
	 */
	public function test_cssjs_etag_disabled_stays_false() {
		$section = $this->section_config( 'cssjs', false );

		$this->assertFalse( $section['etag'] );
	}

	/**
	 * HTML and other sections read their own entity-tag checkbox.
	 *
	 * @return void
	 */
	public function test_html_and_other_etag_reach_cdn_config() {
		$this->assertTrue( $this->section_config( 'html', true )['etag'] );
		$this->assertTrue( $this->section_config( 'other', true )['etag'] );
	}
}
