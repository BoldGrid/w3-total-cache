<?php
/**
 * Disk: Enhanced flush must report failure when a cache file cannot be removed (ENG3-5129).
 *
 * @package W3TC\Tests
 * @since   2.11.2
 */

use W3TC\Cache_File_Cleaner_Generic;
use W3TC\Cache_File_Generic;

/**
 * Regression tests for flush results of the Disk: Enhanced cache file engine.
 *
 * @since 2.11.2
 */
class Cache_File_Flush_Failure_Test extends WP_UnitTestCase {
	/**
	 * Scratch directories created by the current test.
	 *
	 * @since 2.11.2
	 *
	 * @var string[]
	 */
	private $dirs = array();

	/**
	 * Creates a scratch directory under the W3TC cache directory.
	 *
	 * @since 2.11.2
	 *
	 * @param string $name Name suffix.
	 *
	 * @return string
	 */
	private function scratch_dir( $name ) {
		$dir = W3TC_CACHE_DIR . '/eng3-5129-' . getmypid() . '-' . $name;
		$this->assertTrue( is_dir( $dir ) || mkdir( $dir, 0755, true ) );
		$this->dirs[] = $dir;

		return $dir;
	}

	/**
	 * Builds a Disk: Enhanced engine that flushes the given directory.
	 *
	 * @since 2.11.2
	 *
	 * @param string $dir Directory.
	 *
	 * @return Cache_File_Generic
	 */
	private function cache( $dir ) {
		return new Cache_File_Generic(
			array(
				'blog_id'   => 0,
				'cache_dir' => $dir,
				'flush_dir' => $dir,
			)
		);
	}

	/**
	 * Restores permissions and removes scratch files.
	 *
	 * @since 2.11.2
	 *
	 * @return void
	 */
	public function tear_down() {
		foreach ( $this->dirs as $dir ) {
			if ( ! is_dir( $dir ) ) {
				continue;
			}
			chmod( $dir, 0755 );
			foreach ( (array) glob( $dir . '/*' ) as $file ) {
				if ( is_file( $file ) ) {
					unlink( $file );
				}
			}
			rmdir( $dir );
		}

		parent::tear_down();
	}

	/**
	 * A removable cache file is purged and the flush reports success (control).
	 *
	 * @since 2.11.2
	 *
	 * @return void
	 */
	public function test_flush_purges_removable_file_and_returns_true() {
		$dir  = $this->scratch_dir( 'ok' );
		$file = $dir . '/page.html';
		$this->assertNotFalse( file_put_contents( $file, 'cached' ) );

		$result = $this->cache( $dir )->flush();

		$this->assertTrue( $result );
		$this->assertFileDoesNotExist( $file );
	}

	/**
	 * A cache file that cannot be removed makes the flush report failure.
	 *
	 * @since 2.11.2
	 *
	 * @return void
	 */
	public function test_flush_reports_failure_when_file_cannot_be_removed() {
		if ( function_exists( 'posix_geteuid' ) && 0 === posix_geteuid() ) {
			$this->markTestSkipped( 'Root can remove files in a read-only directory.' );
		}

		$dir  = $this->scratch_dir( 'bad' );
		$file = $dir . '/page.html';
		$this->assertNotFalse( file_put_contents( $file, 'cached' ) );
		$this->assertTrue( chmod( $dir, 0555 ) );
		clearstatcache();

		$result = $this->cache( $dir )->flush();

		$this->assertFalse( $result, 'Flush reported success while the cache file was still present.' );
		$this->assertFileExists( $file );
	}

	/**
	 * A cache subdirectory that cannot be read makes the flush report failure.
	 *
	 * @since 2.11.2
	 *
	 * @return void
	 */
	public function test_flush_reports_failure_for_unreadable_subdirectory() {
		if ( function_exists( 'posix_geteuid' ) && 0 === posix_geteuid() ) {
			$this->markTestSkipped( 'Root can read a mode 0000 directory.' );
		}

		$dir = $this->scratch_dir( 'subdir' );
		$sub = $dir . '/unreadable';
		$this->assertTrue( mkdir( $sub, 0755 ) );
		$this->assertNotFalse( file_put_contents( $sub . '/page.html', 'cached' ) );
		$this->assertTrue( chmod( $sub, 0000 ) );
		clearstatcache();

		try {
			$result = $this->cache( $dir )->flush();

			$this->assertFalse( $result, 'Flush reported success while an unreadable cache subdirectory remained.' );
		} finally {
			chmod( $sub, 0755 );
			if ( is_file( $sub . '/page.html' ) ) {
				unlink( $sub . '/page.html' );
			}
			rmdir( $sub );
		}
	}

	/**
	 * A group flush uses the hard-delete cleaner, and an entry it cannot remove makes the flush report failure.
	 *
	 * @since 2.11.2
	 *
	 * @return void
	 */
	public function test_group_flush_hard_delete_reports_failure_when_file_cannot_be_removed() {
		if ( function_exists( 'posix_geteuid' ) && 0 === posix_geteuid() ) {
			$this->markTestSkipped( 'Root can remove files in a read-only directory.' );
		}

		$dir   = $this->scratch_dir( 'group' );
		$group = $dir . '/grp';
		$this->assertTrue( mkdir( $group, 0755 ) );
		$file = $group . '/page.html';
		$this->assertNotFalse( file_put_contents( $file, 'cached' ) );
		$this->assertTrue( chmod( $group, 0555 ) );
		clearstatcache();

		try {
			$result = $this->cache( $dir )->flush( 'grp' );

			$this->assertFalse( $result, 'Group flush reported success while the cache file was still present.' );
			$this->assertFileExists( $file );
		} finally {
			chmod( $group, 0755 );
			if ( is_file( $file ) ) {
				unlink( $file );
			}
			rmdir( $group );
		}
	}

	/**
	 * An entry that is already gone is not a flush failure.
	 *
	 * @since 2.11.2
	 *
	 * @return void
	 */
	public function test_entry_already_removed_is_not_a_failure() {
		$dir     = $this->scratch_dir( 'gone' );
		$cleaner = new Cache_File_Cleaner_Generic(
			array(
				'cache_dir'       => $dir,
				'exclude'         => array(),
				'clean_timelimit' => 0,
			)
		);

		$cleaner->_clean_file( 'missing.html', $dir . '/missing.html' );

		$this->assertSame( 0, $cleaner->failed_count() );
	}
}
