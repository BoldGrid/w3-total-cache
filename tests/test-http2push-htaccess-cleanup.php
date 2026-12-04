<?php
/**
 * ENG3-4951: turning off minify HTTP/2 push or minify removes nested page-cache preload .htaccess files.
 *
 * @package W3TC\Tests
 */

use W3TC\Generic_AdminActions_Default;

/**
 * Tests for Generic_AdminActions_Default::_delete_all_htaccess_files().
 */
class Http2Push_Htaccess_Cleanup_Test extends WP_UnitTestCase {
	/**
	 * Scratch cache root for the test, inside the checkout and removed afterwards.
	 *
	 * @var string
	 */
	private $cache_root = '';

	/**
	 * Preload header line, as Cache_File_Generic writes it.
	 *
	 * @var string
	 */
	private $link_line = "Header add Link \"</wp-content/cache/minify/abc.css>; rel=preload; as=style\"\n";

	/**
	 * Create the scratch cache root.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		// Writes must stay under W3TC_CACHE_DIR, so the scratch root lives there.
		$this->cache_root = W3TC_CACHE_DIR . '/http2push-cleanup-' . getmypid();
		wp_mkdir_p( $this->cache_root );
	}

	/**
	 * Remove the scratch tree.
	 *
	 * @return void
	 */
	public function tear_down() {
		$this->remove_tree( $this->cache_root );

		parent::tear_down();
	}

	/**
	 * Nested preload .htaccess files are removed, the cached HTML file is kept.
	 *
	 * ENG3-4951 (GitHub #729): the cleaner only looked in the top directory, so nested files stayed.
	 *
	 * @return void
	 */
	public function test_removes_nested_link_htaccess_and_keeps_html() {
		$nested = $this->cache_root . '/example.org/hello';
		wp_mkdir_p( $nested );

		$top   = $this->cache_root . '/.htaccess';
		$child = $nested . '/.htaccess';
		$keep  = $nested . '/_index_slash.html';
		file_put_contents( $top, $this->link_line );
		file_put_contents( $child, $this->link_line );
		file_put_contents( $keep, '<html></html>' );

		$this->clean( $this->cache_root );

		$this->assertFileDoesNotExist( $top, 'Top-level preload .htaccess must be removed.' );
		$this->assertFileDoesNotExist( $child, 'Nested preload .htaccess must be removed.' );
		$this->assertFileExists( $keep, 'Cached HTML file must be kept.' );
	}

	/**
	 * A deeper nested directory (host, path, sub-path) is cleaned too.
	 *
	 * @return void
	 */
	public function test_removes_deeply_nested_link_htaccess() {
		$deep = $this->cache_root . '/example.org/a/b/c';
		wp_mkdir_p( $deep );

		$child = $deep . '/.htaccess';
		file_put_contents( $child, $this->link_line );

		$this->clean( $this->cache_root );

		$this->assertFileDoesNotExist( $child );
		$this->assertDirectoryExists( $deep, 'Directories are kept; only the .htaccess files go.' );
	}

	/**
	 * The page-cache rules file (carries the W3TC page cache marker) is kept, at the top and nested.
	 *
	 * A .htaccess that holds the page-cache rules is not removed.
	 *
	 * @return void
	 */
	public function test_keeps_page_cache_rules_file_at_top_and_nested() {
		$nested = $this->cache_root . '/example.org/hello';
		wp_mkdir_p( $nested );

		$rules_top    = $this->cache_root . '/.htaccess';
		$rules_nested = $nested . '/.htaccess';
		$rules        = W3TC_MARKER_BEGIN_PGCACHE_CACHE . "\n" . $this->link_line . W3TC_MARKER_END_PGCACHE_CACHE . "\n";
		file_put_contents( $rules_top, $rules );
		file_put_contents( $rules_nested, $rules );

		$this->clean( $this->cache_root );

		$this->assertFileExists( $rules_top, 'Top-level page cache rules file must be kept.' );
		$this->assertFileExists( $rules_nested, 'Nested page cache rules file must be kept.' );
	}

	/**
	 * Symlinked directories are not followed, so the cleaner stays inside the cache directory.
	 *
	 * @return void
	 */
	public function test_does_not_follow_symlinked_directories() {
		if ( ! function_exists( 'symlink' ) ) {
			$this->markTestSkipped( 'symlink() unavailable.' );
		}

		$outside = W3TC_CACHE_DIR . '/http2push-outside-' . getmypid();
		wp_mkdir_p( $outside );
		$outside_htaccess = $outside . '/.htaccess';
		file_put_contents( $outside_htaccess, $this->link_line );

		$link = $this->cache_root . '/linked';
		if ( ! @symlink( $outside, $link ) ) {
			$this->remove_tree( $outside );
			$this->markTestSkipped( 'Could not create symlink.' );
		}

		$this->clean( $this->cache_root );

		$this->assertFileExists( $outside_htaccess, 'A .htaccess reached through a symlink is outside the cache and must not be removed.' );

		$this->remove_tree( $outside );
	}

	/**
	 * Call the private cleaner.
	 *
	 * @param string $dir Directory to clean.
	 * @return void
	 */
	private function clean( $dir ) {
		$method = new ReflectionMethod( Generic_AdminActions_Default::class, '_delete_all_htaccess_files' );
		$method->setAccessible( true );
		$method->invoke( new Generic_AdminActions_Default(), $dir );
	}

	/**
	 * Recursively remove a scratch directory.
	 *
	 * @param string $path Path to remove.
	 * @return void
	 */
	private function remove_tree( $path ) {
		if ( '' === $path || ! is_dir( $path ) ) {
			return;
		}

		foreach ( scandir( $path ) as $entry ) {
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}
			$child = $path . '/' . $entry;
			if ( is_dir( $child ) && ! is_link( $child ) ) {
				$this->remove_tree( $child );
			} else {
				unlink( $child );
			}
		}

		rmdir( $path );
	}
}
