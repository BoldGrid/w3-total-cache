<?php
/**
 * Sitemap purge for the Disk page cache engines.
 *
 * @package W3TC\Tests
 * @since   X.X.X
 */

use W3TC\Cache_File;
use W3TC\Cache_File_Generic;
use W3TC\Dispatcher;
use W3TC\Util_Environment;

/**
 * Class W3tc_Cache_File_Sitemap_Flush_Test
 *
 * @since X.X.X
 */
class W3tc_Cache_File_Sitemap_Flush_Test extends WP_UnitTestCase {
	/**
	 * Home URL used by the test, or null when the stored option is used.
	 *
	 * @var string|null
	 */
	private $home_url = null;

	/**
	 * Host directory under the page cache for this test.
	 *
	 * @var string
	 */
	private $host_dir = '';

	/**
	 * Sets up the page cache directory.
	 *
	 * @since X.X.X
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->host_dir = W3TC_CACHE_PAGE_ENHANCED_DIR . DIRECTORY_SEPARATOR . Util_Environment::host();
		$this->remove_tree( $this->host_dir );
		$this->assertNotSame( '', Util_Environment::host() );
		$this->assertNotSame( '', Dispatcher::config()->get_string( 'pgcache.purge.sitemap_regex' ) );

		add_filter( 'pre_option_home', array( $this, 'filter_home' ) );
	}

	/**
	 * Removes cached files and filters.
	 *
	 * @since X.X.X
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_filter( 'pre_option_home', array( $this, 'filter_home' ) );
		$this->remove_tree( $this->host_dir );

		parent::tear_down();
	}

	/**
	 * Overrides the home option.
	 *
	 * @since X.X.X
	 *
	 * @param mixed $value Stored value.
	 *
	 * @return mixed
	 */
	public function filter_home( $value ) {
		return null === $this->home_url ? $value : $this->home_url;
	}

	/**
	 * Engines that purge sitemaps.
	 *
	 * @since X.X.X
	 *
	 * @return array
	 */
	public function engine_provider() {
		return array(
			'Disk: Enhanced' => array( Cache_File_Generic::class ),
			'Disk'           => array( Cache_File::class ),
		);
	}

	/**
	 * A sitemap cached under the home path of a single site is purged.
	 *
	 * @dataProvider engine_provider
	 *
	 * @since X.X.X
	 *
	 * @param string $engine Cache engine class.
	 *
	 * @return void
	 */
	public function test_sitemap_under_single_site_home_path_is_purged( $engine ) {
		$this->assertFalse( Util_Environment::is_wpmu(), 'control: this install is a single site' );
		$this->home_url = 'https://' . Util_Environment::host() . '/blog';

		$root   = $this->make_entry( 'sitemap_index.xml' );
		$nested = $this->make_entry( 'blog/post-sitemap.xml' );
		$styled = $this->make_entry( 'blog/main-sitemap.xsl' );
		$keep   = $this->make_entry( 'blog/hello-world' );
		$other  = $this->make_entry( 'about' );

		$this->flush_sitemaps( $engine );

		$this->assertFalse( is_dir( $root ), 'a sitemap at the host root is purged' );
		$this->assertFalse( is_dir( $nested ), 'a sitemap under the home path is purged' );
		$this->assertFalse( is_dir( $styled ), 'a sitemap stylesheet under the home path is purged' );
		$this->assertTrue( is_dir( $keep ), 'a non-sitemap entry under the home path is kept' );
		$this->assertTrue( is_dir( $other ), 'a non-sitemap entry at the host root is kept' );
	}

	/**
	 * A nested home path is followed segment by segment.
	 *
	 * @since X.X.X
	 *
	 * @return void
	 */
	public function test_sitemap_under_multi_segment_home_path_is_purged() {
		$this->assertFalse( Util_Environment::is_wpmu(), 'control: this install is a single site' );
		$this->home_url = 'https://' . Util_Environment::host() . '/sites/blog/';

		$nested = $this->make_entry( 'sites/blog/post-sitemap.xml' );
		$keep   = $this->make_entry( 'sites/blog/hello-world' );

		$this->flush_sitemaps( Cache_File_Generic::class );

		$this->assertFalse( is_dir( $nested ) );
		$this->assertTrue( is_dir( $keep ) );
	}

	/**
	 * Home URL paths that the page cache key normalizes to the stored directory.
	 *
	 * @since X.X.X
	 *
	 * @return array
	 */
	public function normalized_home_path_provider() {
		$engines = array( Cache_File_Generic::class, Cache_File::class );
		$cases   = array(
			'mixed case'                 => array( '/Blog', 'blog' ),
			'percent-encoded'            => array( '/%E6%97%A5', '%e6%97%a5' ),
			'repeated slashes'           => array( '//blog//sub///', 'blog/sub' ),
			'mixed case, nested, slashes' => array( '/Sites//Blog/', 'sites/blog' ),
		);
		$data    = array();

		foreach ( $cases as $name => $case ) {
			foreach ( $engines as $engine ) {
				$data[ $name . ', ' . $engine ] = array( $engine, $case[0], $case[1] );
			}
		}

		return $data;
	}

	/**
	 * A home path is purged where the lowercased page key stores it.
	 *
	 * @dataProvider normalized_home_path_provider
	 *
	 * @since X.X.X
	 *
	 * @param string $engine   Cache engine class.
	 * @param string $home     Home URL path.
	 * @param string $key_path Directory path under the host the page cache uses.
	 *
	 * @return void
	 */
	public function test_sitemap_under_normalized_home_path_is_purged( $engine, $home, $key_path ) {
		$this->assertFalse( Util_Environment::is_wpmu(), 'control: this install is a single site' );
		$this->home_url = 'https://' . Util_Environment::host() . $home;

		$nested = $this->make_entry( $key_path . '/post-sitemap.xml' );
		$keep   = $this->make_entry( $key_path . '/hello-world' );

		$this->flush_sitemaps( $engine );

		$this->assertFalse( is_dir( $nested ), 'the sitemap under the stored key path is purged' );
		$this->assertTrue( is_dir( $keep ), 'a non-sitemap entry is kept' );
	}

	/**
	 * Home URL paths the page cache refuses to store.
	 *
	 * @since X.X.X
	 *
	 * @return array
	 */
	public function unsafe_home_path_provider() {
		$engines = array( Cache_File_Generic::class, Cache_File::class );
		$cases   = array(
			'parent segment'        => '/../other.example',
			'nested parent segment' => '/blog/../../other.example',
			'backslash'             => '/..\\other.example',
			'backslash only'        => '/blog\\x',
			'NUL byte and parent'   => "/blog\0/../other.example",
			'trailing parent'       => '/blog/..',
		);
		$data    = array();

		foreach ( $cases as $name => $home ) {
			foreach ( $engines as $engine ) {
				$data[ $name . ', ' . $engine ] = array( $engine, $home );
			}
		}

		return $data;
	}

	/**
	 * An unsafe home path never widens the purge to another host directory.
	 *
	 * @dataProvider unsafe_home_path_provider
	 *
	 * @since X.X.X
	 *
	 * @param string $engine Cache engine class.
	 * @param string $home   Home URL path.
	 *
	 * @return void
	 */
	public function test_unsafe_home_path_does_not_purge_another_host( $engine, $home ) {
		$this->assertFalse( Util_Environment::is_wpmu(), 'control: this install is a single site' );
		$this->home_url = 'https://' . Util_Environment::host() . $home;

		$other_dir = W3TC_CACHE_PAGE_ENHANCED_DIR . DIRECTORY_SEPARATOR . 'other.example';
		$this->remove_tree( $other_dir );
		wp_mkdir_p( $other_dir . DIRECTORY_SEPARATOR . 'post-sitemap.xml' );
		file_put_contents( $other_dir . DIRECTORY_SEPARATOR . 'post-sitemap.xml' . DIRECTORY_SEPARATOR . '_index.html', 'cached' ); // phpcs:ignore WordPress.WP.AlternativeFunctions

		$root = $this->make_entry( 'sitemap_index.xml' );

		$this->flush_sitemaps( $engine );

		$survived = is_dir( $other_dir . DIRECTORY_SEPARATOR . 'post-sitemap.xml' );
		$this->remove_tree( $other_dir );

		$this->assertTrue( $survived, 'a sitemap of another host is not purged' );
		$this->assertFalse( is_dir( $root ), 'the host root is still purged' );
	}

	/**
	 * A home URL without a path keeps purging the host root only.
	 *
	 * @dataProvider engine_provider
	 *
	 * @since X.X.X
	 *
	 * @param string $engine Cache engine class.
	 *
	 * @return void
	 */
	public function test_sitemap_at_host_root_is_purged_without_home_path( $engine ) {
		$this->assertFalse( Util_Environment::is_wpmu(), 'control: this install is a single site' );
		$this->home_url = 'https://' . Util_Environment::host();

		$root  = $this->make_entry( 'sitemap_index.xml' );
		$deep  = $this->make_entry( 'blog/post-sitemap.xml' );
		$other = $this->make_entry( 'about' );

		$this->flush_sitemaps( $engine );

		$this->assertFalse( is_dir( $root ) );
		$this->assertTrue( is_dir( $deep ), 'a sitemap outside the home path is not scanned' );
		$this->assertTrue( is_dir( $other ) );
	}

	/**
	 * A subdirectory multisite keeps purging the site path only.
	 *
	 * @group multisite
	 *
	 * @since X.X.X
	 *
	 * @return void
	 */
	public function test_subdirectory_multisite_sitemap_purge_is_unchanged() {
		$this->assertTrue( Util_Environment::is_wpmu(), 'control: this install is a multisite' );
		$this->assertFalse( Util_Environment::is_wpmu_subdomain(), 'control: subdirectory network' );

		$this->home_url = 'https://' . Util_Environment::host() . '/site2';

		$site    = $this->make_entry( 'site2/post-sitemap.xml' );
		$keep    = $this->make_entry( 'site2/hello-world' );
		$unscope = $this->make_entry( 'sitemap_index.xml' );

		$this->flush_sitemaps( Cache_File_Generic::class );

		$this->assertFalse( is_dir( $site ), 'the site path sitemap is purged' );
		$this->assertTrue( is_dir( $keep ), 'a non-sitemap entry is kept' );
		$this->assertTrue( is_dir( $unscope ), 'a sitemap outside the site path is not scanned' );
	}

	/**
	 * Directory resolution for each install layout.
	 *
	 * @dataProvider sitemap_flush_dirs_provider
	 *
	 * @since X.X.X
	 *
	 * @param string   $request_host     Request host.
	 * @param string   $home_url         Home URL.
	 * @param bool     $subdir_multisite Whether this is a subdirectory multisite.
	 * @param string[] $expected         Expected paths under the page cache root.
	 *
	 * @return void
	 */
	public function test_sitemap_flush_dirs( $request_host, $home_url, $subdir_multisite, $expected ) {
		$method = new ReflectionMethod( Cache_File::class, 'get_sitemap_flush_dirs' );
		$method->setAccessible( true );

		$this->assertSame(
			array_map(
				static function ( $path ) {
					return '/cache' . $path;
				},
				$expected
			),
			$method->invoke( null, '/cache', $request_host, $home_url, $subdir_multisite )
		);
	}

	/**
	 * Install layouts for directory resolution.
	 *
	 * @since X.X.X
	 *
	 * @return array
	 */
	public function sitemap_flush_dirs_provider() {
		return array(
			'single site, root home'              => array( 'example.org', 'https://example.org', false, array( '/example.org' ) ),
			'single site, root home with slash'   => array( 'example.org', 'https://example.org/', false, array( '/example.org' ) ),
			'single site, home path'              => array( 'example.org', 'https://example.org/blog', false, array( '/example.org', '/example.org/blog' ) ),
			'single site, home path with slash'   => array( 'example.org', 'https://example.org/blog/', false, array( '/example.org', '/example.org/blog' ) ),
			'single site, nested home path'       => array( 'example.org', 'http://example.org/a/b', false, array( '/example.org', '/example.org/a/b' ) ),
			'single site, home on another host'   => array( 'example.org', 'https://www.example.org/blog', false, array( '/example.org', '/example.org/blog' ) ),
			'subdirectory multisite, site path'   => array( 'example.org', 'https://example.org/site2', true, array( '/example.org/site2' ) ),
			'subdirectory multisite, root site'   => array( 'example.org', 'https://example.org/', true, array( '/example.org' ) ),
			'subdirectory multisite, home host'   => array( 'example.org', 'https://www.example.org/site2/', true, array( '/www.example.org/site2' ) ),
			'subdomain multisite, subdomain site' => array( 'one.example.org', 'https://one.example.org', false, array( '/one.example.org' ) ),
			'single site, mixed case path'        => array( 'example.org', 'https://example.org/Blog', false, array( '/example.org', '/example.org/blog' ) ),
			'single site, percent-encoded path'   => array( 'example.org', 'https://example.org/%E6%97%A5', false, array( '/example.org', '/example.org/%e6%97%a5' ) ),
			'single site, repeated slashes'       => array( 'example.org', 'https://example.org//a///b//', false, array( '/example.org', '/example.org/a/b' ) ),
			'single site, parent segment'         => array( 'example.org', 'https://example.org/../other.example', false, array( '/example.org' ) ),
			'single site, trailing parent'        => array( 'example.org', 'https://example.org/blog/../..', false, array( '/example.org' ) ),
			'single site, backslash'              => array( 'example.org', 'https://example.org/a\\b', false, array( '/example.org' ) ),
			'single site, not a URL'              => array( 'example.org', 'http:///', false, array( '/example.org' ) ),
			'subdirectory multisite, mixed case'  => array( 'example.org', 'https://Example.org/Site2/', true, array( '/example.org/site2' ) ),
			'subdirectory multisite, parent path' => array( 'example.org', 'https://example.org/../other.example', true, array() ),
			'subdirectory multisite, backslash'   => array( 'example.org', 'https://example.org/a\\b', true, array() ),
		);
	}

	/**
	 * Creates a cached page directory with one file.
	 *
	 * @since X.X.X
	 *
	 * @param string $relative Path under the host directory.
	 *
	 * @return string Directory path.
	 */
	private function make_entry( $relative ) {
		$dir = $this->host_dir . DIRECTORY_SEPARATOR . str_replace( '/', DIRECTORY_SEPARATOR, $relative );
		wp_mkdir_p( $dir );
		file_put_contents( $dir . DIRECTORY_SEPARATOR . '_index.html', 'cached' ); // phpcs:ignore WordPress.WP.AlternativeFunctions

		return $dir;
	}

	/**
	 * Runs the sitemap purge through a cache engine.
	 *
	 * @since X.X.X
	 *
	 * @param string $engine Cache engine class.
	 *
	 * @return void
	 */
	private function flush_sitemaps( $engine ) {
		$cache = new $engine(
			array(
				'blog_id'   => 0,
				'cache_dir' => W3TC_CACHE_PAGE_ENHANCED_DIR,
				'section'   => 'page',
			)
		);

		$cache->flush( 'sitemaps' );
	}

	/**
	 * Removes a directory tree.
	 *
	 * @since X.X.X
	 *
	 * @param string $path Directory.
	 *
	 * @return void
	 */
	private function remove_tree( $path ) {
		if ( ! is_dir( $path ) ) {
			return;
		}

		$items = scandir( $path );
		if ( ! is_array( $items ) ) {
			return;
		}

		foreach ( $items as $item ) {
			if ( '.' === $item || '..' === $item ) {
				continue;
			}

			$child = $path . DIRECTORY_SEPARATOR . $item;
			if ( is_dir( $child ) ) {
				$this->remove_tree( $child );
			} else {
				unlink( $child ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
		}

		rmdir( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
}
