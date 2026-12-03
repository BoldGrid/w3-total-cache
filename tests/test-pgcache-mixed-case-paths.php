<?php
/**
 * Disk: Enhanced cache keys keep the case of the request path's letters.
 *
 * @package W3TC
 */

/**
 * The web server looks up the request path exactly as sent. PHP must store the
 * page under that same path, or a mixed-case URL falls through to PHP on every
 * request (GitHub #679).
 *
 * Percent-encoded octets stay lowercase (%e6) as WordPress writes permalinks, so
 * a non-ASCII page keeps one cached file for purging and for the AlwaysCached
 * worker and cache primer, which request the URL with uppercase hex.
 *
 * @since X.X.X
 */
class PgCache_Mixed_Case_Paths_Test extends WP_UnitTestCase {

	/**
	 * Page cache engine before the test.
	 *
	 * @var string
	 */
	private $original_engine = '';

	/**
	 * Saves the engine.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->original_engine = \W3TC\Dispatcher::config()->get_string( 'pgcache.engine' );
	}

	/**
	 * Restores the engine and removes test hooks.
	 *
	 * @return void
	 */
	public function tear_down() {
		\W3TC\Dispatcher::config()->set( 'pgcache.engine', $this->original_engine );
		global $w3tc_actions;
		unset( $w3tc_actions['pagecache_preserve_path_case'] );

		parent::tear_down();
	}

	/**
	 * Builds a grabber for a page cache engine.
	 *
	 * @since X.X.X
	 *
	 * @param string $engine Page cache engine.
	 *
	 * @return \W3TC\PgCache_ContentGrabber
	 */
	private function grabber( $engine = 'file_generic' ) {
		\W3TC\Dispatcher::config()->set( 'pgcache.engine', $engine );

		return new \W3TC\PgCache_ContentGrabber();
	}

	/**
	 * Page-key extension for an HTML response.
	 *
	 * @since X.X.X
	 *
	 * @param string $group Cache group.
	 *
	 * @return array
	 */
	private function extension( $group = '' ) {
		return array(
			'useragent'    => '',
			'referrer'     => '',
			'cookie'       => '',
			'encryption'   => '',
			'compression'  => '',
			'group'        => $group,
			'content_type' => 'text/html',
		);
	}

	/**
	 * Generates the Disk: Enhanced nginx core rules.
	 *
	 * @since X.X.X
	 *
	 * @return string
	 */
	private function nginx_core_rules() {
		$method = new \ReflectionMethod( \W3TC\PgCache_Environment::class, 'rules_core_generate_nginx' );
		$method->setAccessible( true );

		return (string) $method->invoke( new \W3TC\PgCache_Environment(), \W3TC\Dispatcher::config() );
	}

	/**
	 * Applies the generated nginx path capture to a request URI.
	 *
	 * @since X.X.X
	 *
	 * @param string $rules       Generated nginx rules.
	 * @param string $request_uri Request URI.
	 *
	 * @return string Path segment plus the trailing slash the rule appends.
	 */
	private function nginx_lookup_segment( $rules, $request_uri ) {
		$this->assertSame(
			1,
			preg_match( '/if \(\$(?:request_uri|w3tc_request_uri) ~ (\S+)\) \{\n    set \$w3tc_uri_path_slash \$1\/;/', $rules, $rule ),
			'nginx rules capture the request URI into $w3tc_uri_path_slash'
		);
		$this->assertSame( 1, preg_match( '#' . $rule[1] . '#', $request_uri, $match ) );

		return $match[1] . '/';
	}

	/**
	 * A mixed-case path is stored under the case the visitor requested.
	 *
	 * @since X.X.X
	 *
	 * @return void
	 */
	public function test_enhanced_key_keeps_path_case() {
		$grabber = $this->grabber();

		$lower = $grabber->_get_page_key( $this->extension(), 'http://example.org/hello/' );
		$mixed = $grabber->_get_page_key( $this->extension(), 'http://example.org/Hello/' );

		$this->assertStringContainsString( 'example.org/hello/_index_slash.html', $lower );
		$this->assertStringContainsString( 'example.org/Hello/_index_slash.html', $mixed );
		$this->assertNotSame( $lower, $mixed );
	}

	/**
	 * The host stays lowercase, only the path keeps its case.
	 *
	 * @since X.X.X
	 *
	 * @return void
	 */
	public function test_enhanced_key_lowercases_host_only() {
		$grabber = $this->grabber();

		$key = $grabber->_get_page_key( $this->extension(), 'http://Example.ORG:8080/Blog/Post/' );

		$this->assertStringContainsString( 'example.org:8080/Blog/Post/_index_slash.html', $key );
	}

	/**
	 * Percent-encoded octets are never decoded and stay lowercase, whatever case was sent.
	 *
	 * @since X.X.X
	 *
	 * @return void
	 */
	public function test_enhanced_key_keeps_percent_encoding_lowercase_without_decoding() {
		$grabber = $this->grabber();

		$lower_hex = $grabber->_get_page_key( $this->extension(), 'http://example.org/%e6%82%a8/' );
		$upper_hex = $grabber->_get_page_key( $this->extension(), 'http://example.org/%E6%82%A8/' );
		$mixed     = $grabber->_get_page_key( $this->extension(), 'http://example.org/Caf%C3%A9/' );

		$this->assertStringContainsString( 'example.org/%e6%82%a8/_index_slash.html', $lower_hex );
		$this->assertSame( $lower_hex, $upper_hex );
		$this->assertStringContainsString( 'example.org/Caf%c3%a9/_index_slash.html', $mixed );
		$this->assertStringNotContainsString( '您', $lower_hex );
		$this->assertStringNotContainsString( '您', $upper_hex );
	}

	/**
	 * The path nginx looks up for letter case is the path PHP stored.
	 *
	 * @since X.X.X
	 *
	 * @return void
	 */
	public function test_nginx_lookup_matches_stored_key() {
		$grabber = $this->grabber();
		$rules   = $this->nginx_core_rules();

		foreach ( array( '/hello/', '/Hello/', '/Blog/Post/', '/HELLO/World/', '/%e6%82%a8/' ) as $request_uri ) {
			$key     = $grabber->_get_page_key( $this->extension(), 'http://example.org' . $request_uri );
			$segment = $this->nginx_lookup_segment( $rules, $request_uri );

			$this->assertStringContainsString(
				'example.org/' . $segment . '_index_slash.html',
				$key,
				'nginx looks up ' . $request_uri . ' where PHP stored it'
			);
		}
	}

	/**
	 * A request for index.php still collapses to its directory, whatever the case.
	 *
	 * @since X.X.X
	 *
	 * @return void
	 */
	public function test_enhanced_key_collapses_index_php_case_insensitively() {
		$grabber = $this->grabber();

		$lower = $grabber->_get_page_key( $this->extension(), 'http://example.org/Blog/index.php' );
		$upper = $grabber->_get_page_key( $this->extension(), 'http://example.org/Blog/Index.PHP' );

		$this->assertStringContainsString( 'example.org/Blog/_index_slash.html', $lower );
		$this->assertSame( $lower, $upper );
	}

	/**
	 * Parent-directory segments and backslashes are still refused.
	 *
	 * @since X.X.X
	 *
	 * @return void
	 */
	public function test_enhanced_key_still_refuses_parent_directory_segments() {
		$grabber = $this->grabber();

		$this->assertSame( '', $grabber->_get_page_key( $this->extension(), 'http://example.org/a/../B/' ) );
		$this->assertSame( '', $grabber->_get_page_key( $this->extension(), 'http://example.org/a\\B/' ) );
	}

	/**
	 * Engines other than Disk: Enhanced keep one key for every case.
	 *
	 * @since X.X.X
	 *
	 * @return void
	 */
	public function test_other_engines_keep_case_insensitive_keys() {
		foreach ( array( 'file', 'memcached', 'redis', 'nginx_memcached' ) as $engine ) {
			$grabber = $this->grabber( $engine );

			$this->assertSame(
				$grabber->_get_page_key( $this->extension(), 'http://example.org/hello/' ),
				$grabber->_get_page_key( $this->extension(), 'http://example.org/Hello/' ),
				$engine . ' keeps one key for case variants'
			);
		}
	}

	/**
	 * Grouped keys (REST, sitemaps) keep one key for every case.
	 *
	 * @since X.X.X
	 *
	 * @return void
	 */
	public function test_grouped_enhanced_keys_keep_case_insensitive_keys() {
		$grabber = $this->grabber();

		$this->assertSame(
			$grabber->_get_page_key( $this->extension( 'rest' ), 'http://example.org/wp-json/wp/v2/posts' ),
			$grabber->_get_page_key( $this->extension( 'rest' ), 'http://example.org/WP-JSON/wp/v2/posts' )
		);
	}

	/**
	 * Sites can switch back to the lowercased Disk: Enhanced key.
	 *
	 * @since X.X.X
	 *
	 * @return void
	 */
	public function test_hook_restores_lowercase_enhanced_key() {
		w3tc_add_action( 'pagecache_preserve_path_case', '__return_false' );

		$grabber = $this->grabber();
		$mixed   = $grabber->_get_page_key( $this->extension(), 'http://example.org/Hello/' );

		$this->assertStringContainsString( 'example.org/hello/_index_slash.html', $mixed );
		$this->assertSame(
			$grabber->_get_page_key( $this->extension(), 'http://example.org/hello/' ),
			$mixed
		);
	}
}
