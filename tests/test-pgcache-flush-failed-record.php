<?php
/**
 * File: test-pgcache-flush-failed-record.php
 *
 * Page cache flush failure bookkeeping (ENG3-5129).
 *
 * @package W3TC\Tests
 * @since   2.11.2
 */

/**
 * Only an explicit false from a cache engine marks the page cache flush as failed.
 *
 * @since 2.11.2
 */
class PgCache_Flush_Failed_Record_Test extends WP_UnitTestCase {
	/**
	 * Calls the private record_cache_flush() on a fresh PgCache_Flush.
	 *
	 * @since 2.11.2
	 *
	 * @param mixed $result Result passed to record_cache_flush().
	 *
	 * @return \W3TC\PgCache_Flush
	 */
	private function record( $result ) {
		$flush  = new \W3TC\PgCache_Flush();
		$method = new ReflectionMethod( $flush, 'record_cache_flush' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}
		$method->invoke( $flush, $result );

		return $flush;
	}

	/**
	 * A fresh flusher has not failed.
	 *
	 * @since 2.11.2
	 *
	 * @return void
	 */
	public function test_fresh_flusher_has_not_failed() {
		$flush = new \W3TC\PgCache_Flush();

		$this->assertFalse( $flush->flush_failed() );
	}

	/**
	 * An explicit false marks the flush as failed.
	 *
	 * @since 2.11.2
	 *
	 * @return void
	 */
	public function test_explicit_false_marks_flush_failed() {
		$this->assertTrue( $this->record( false )->flush_failed() );
	}

	/**
	 * True and engines that return nothing (null) do not mark the flush as failed.
	 *
	 * @since 2.11.2
	 *
	 * @return void
	 */
	public function test_true_and_null_do_not_mark_flush_failed() {
		$this->assertFalse( $this->record( true )->flush_failed() );
		$this->assertFalse( $this->record( null )->flush_failed() );
	}

	/**
	 * Starting a new post cleanup clears an earlier failure.
	 *
	 * @since 2.11.2
	 *
	 * @return void
	 */
	public function test_flush_post_cleanup_clears_earlier_failure() {
		$flush = $this->record( false );
		$this->assertTrue( $flush->flush_failed() );

		$flush->flush_post_cleanup();

		$this->assertFalse( $flush->flush_failed() );
	}
}
