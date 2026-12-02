<?php
/**
 * Nginx minify cache rules for plain (uncompressed) CSS and JS files.
 *
 * @package W3TC\Tests
 */

/**
 * Tests that plain minified CSS and JS files receive the CSS & JS cache policy on nginx.
 *
 * @since X.X.X
 */
class Minify_Nginx_Plain_Cache_Control_Test extends WP_UnitTestCase {

	/**
	 * Builds a config with browser cache enabled and an immutable CSS & JS policy.
	 *
	 * @param bool $gzip   Whether gzip is enabled for CSS & JS.
	 * @param bool $brotli Whether brotli is enabled for CSS & JS.
	 *
	 * @return \W3TC\Config
	 */
	private function config( $gzip = false, $brotli = false ) {
		$config = new \W3TC\Config();
		$config->set( 'browsercache.enabled', true );
		$config->set( 'browsercache.cssjs.cache.control', true );
		$config->set( 'browsercache.cssjs.cache.policy', 'cache_immutable' );
		$config->set( 'browsercache.cssjs.lifetime', 31536000 );
		$config->set( 'browsercache.cssjs.compression', $gzip );
		$config->set( 'browsercache.cssjs.brotli', $brotli );

		return $config;
	}

	/**
	 * Generates the nginx minify rules.
	 *
	 * @param \W3TC\Config $config Config.
	 *
	 * @return string
	 */
	private function generate( $config ) {
		$reflection = new \ReflectionMethod( \W3TC\Minify_Environment::class, 'rules_cache_generate_nginx' );
		$reflection->setAccessible( true );

		return (string) $reflection->invoke( new \W3TC\Minify_Environment(), $config );
	}

	/**
	 * Returns the body of the location block whose regex ends with the given suffix, or null.
	 *
	 * @param string $rules  Generated rules.
	 * @param string $suffix Location regex suffix, e.g. "js$".
	 *
	 * @return string|null
	 */
	private function location_block( $rules, $suffix ) {
		$pattern = '#location ~ (\S+)' . preg_quote( $suffix, '#' ) . ' \{\n(.*?)\n\}#s';

		if ( ! preg_match( $pattern, $rules, $m ) ) {
			return null;
		}

		return $m[2];
	}

	/**
	 * Without compression the plain .js and .css files still get the Cache-Control policy.
	 *
	 * @return void
	 */
	public function test_plain_files_get_cache_control_without_compression() {
		$rules = $this->generate( $this->config() );

		$js = $this->location_block( $rules, '.*js$' );
		$this->assertNotNull( $js, 'No location matches plain .js files.' );
		$this->assertStringContainsString( 'Cache-Control "public, max-age=31536000, immutable"', $js );

		$css = $this->location_block( $rules, '.*css$' );
		$this->assertNotNull( $css, 'No location matches plain .css files.' );
		$this->assertStringContainsString( 'Cache-Control "public, max-age=31536000, immutable"', $css );
	}

	/**
	 * With gzip on, the plain files still get the policy and the gzip locations keep their encoding.
	 *
	 * @return void
	 */
	public function test_plain_files_get_cache_control_with_gzip() {
		$rules = $this->generate( $this->config( true ) );

		$js = $this->location_block( $rules, '.*js$' );
		$this->assertNotNull( $js, 'No location matches plain .js files.' );
		$this->assertStringContainsString( 'Cache-Control "public, max-age=31536000, immutable"', $js );

		$gzip = $this->location_block( $rules, '.*js_gzip$' );
		$this->assertNotNull( $gzip );
		$this->assertStringContainsString( 'add_header Content-Encoding gzip;', $gzip );
		$this->assertStringContainsString( 'Cache-Control "public, max-age=31536000, immutable"', $gzip );
	}

	/**
	 * With brotli on, the plain files still get the policy.
	 *
	 * @return void
	 */
	public function test_plain_files_get_cache_control_with_brotli() {
		$rules = $this->generate( $this->config( false, true ) );

		$js = $this->location_block( $rules, '.*js$' );
		$this->assertNotNull( $js, 'No location matches plain .js files.' );
		$this->assertStringContainsString( 'Cache-Control "public, max-age=31536000, immutable"', $js );
	}

	/**
	 * With browser cache disabled the rules add no plain-file location, so server headers are not replaced.
	 *
	 * @return void
	 */
	public function test_no_plain_location_when_browsercache_disabled() {
		$config = $this->config();
		$config->set( 'browsercache.enabled', false );

		$rules = $this->generate( $config );

		$this->assertNull( $this->location_block( $rules, '.*js$' ) );
		$this->assertNull( $this->location_block( $rules, '.*css$' ) );
	}

	/**
	 * The plain-file location does not swallow the compressed files.
	 *
	 * @return void
	 */
	public function test_plain_location_does_not_match_compressed_names() {
		$rules = $this->generate( $this->config( true, true ) );

		$this->assertNotFalse( strpos( $rules, '.*js_gzip$' ) );
		$this->assertNotFalse( strpos( $rules, '.*js_br$' ) );
		$this->assertNotFalse( strpos( $rules, '.*css_gzip$' ) );
	}
}
