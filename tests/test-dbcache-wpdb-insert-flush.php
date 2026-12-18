<?php
/**
 * Database Cache must drop cached reads when a row is added with $wpdb->insert().
 *
 * @package W3TC\Tests
 */

use W3TC\DbCache_WpdbInjection;
use W3TC\DbCache_WpdbInjection_QueryCaching;
use W3TC\DbCache_WpdbNew;
use W3TC\_CallUnderlying;

/**
 * In-memory cache that records every group flush.
 */
class Dbcache_Insert_Flush_Cache {
	/**
	 * Stored entries by group, then key.
	 *
	 * @var array
	 */
	public $store = array();

	/**
	 * Groups flushed, in order.
	 *
	 * @var array
	 */
	public $flushed = array();

	/**
	 * Read an entry.
	 *
	 * @param string $key   Cache key.
	 * @param string $group Cache group.
	 *
	 * @return mixed
	 */
	public function get( $key, $group ) {
		return isset( $this->store[ $group ][ $key ] ) ? $this->store[ $group ][ $key ] : false;
	}

	/**
	 * Store an entry.
	 *
	 * @param string $key        Cache key.
	 * @param mixed  $data       Cached data.
	 * @param int    $expiration Lifetime.
	 * @param string $group      Cache group.
	 *
	 * @return bool
	 */
	public function set( $key, $data, $expiration, $group ) {
		unset( $expiration );
		$this->store[ $group ][ $key ] = $data;
		return true;
	}

	/**
	 * Flush a group.
	 *
	 * @param string $group Cache group.
	 *
	 * @return bool
	 */
	public function flush( $group ) {
		$this->flushed[] = $group;
		unset( $this->store[ $group ] );
		return true;
	}

	/**
	 * Whether a group holds any entry.
	 *
	 * @param string $group Cache group.
	 *
	 * @return bool
	 */
	public function has_group( $group ) {
		return ! empty( $this->store[ $group ] );
	}
}

/**
 * Query caching injection that caches reads in memory.
 */
class Dbcache_Insert_Flush_Injection extends DbCache_WpdbInjection_QueryCaching {
	/**
	 * Cache double.
	 *
	 * @var Dbcache_Insert_Flush_Cache
	 */
	public $fake_cache;

	/**
	 * Cache SELECT statements only.
	 *
	 * @param string $sql                 SQL.
	 * @param string $cache_reject_reason Reject reason.
	 *
	 * @return bool
	 */
	public function _can_cache( $sql, &$cache_reject_reason ) {
		unset( $cache_reject_reason );
		return (bool) preg_match( '~^\s*select\b~i', $sql );
	}

	/**
	 * Return the cache double.
	 *
	 * @return Dbcache_Insert_Flush_Cache
	 */
	public function _get_cache() {
		return $this->fake_cache;
	}
}

/**
 * Tests for the table cache group flush on insert.
 */
class Dbcache_Wpdb_Insert_Flush_Test extends WP_UnitTestCase {
	/**
	 * Database mediator wired the way DbCache_Wpdb::instance() wires it.
	 *
	 * @var DbCache_WpdbNew
	 */
	private $db;

	/**
	 * Cache double.
	 *
	 * @var Dbcache_Insert_Flush_Cache
	 */
	private $cache;

	/**
	 * Option name written by the tests.
	 *
	 * @var string
	 */
	private $option_name = 'w3tc_dbcache_insert_flush_probe';

	/**
	 * Meta key written by the tests.
	 *
	 * @var string
	 */
	private $meta_key = 'w3tc_dbcache_insert_flush_probe';

	/**
	 * Build the injection chain on its own database connection.
	 *
	 * @return void
	 */
	public function set_up() {
		global $wpdb;

		parent::set_up();

		$this->cache             = new Dbcache_Insert_Flush_Cache();
		$caching                 = new Dbcache_Insert_Flush_Injection();
		$caching->fake_cache     = $this->cache;
		$processors              = array( $caching, new DbCache_WpdbInjection() );
		$this->db                = new DbCache_WpdbNew( $processors );
		$next_injection          = new _CallUnderlying( $this->db );
		$this->db->dbuser        = DB_USER;
		$this->db->dbpassword    = DB_PASSWORD;
		$this->db->dbname        = DB_NAME;
		$this->db->dbhost        = DB_HOST;

		foreach ( $processors as $processor ) {
			$processor->initialize_injection( $this->db, $next_injection );
		}

		$this->db->db_connect();
		$this->db->set_prefix( $wpdb->base_prefix );
		$this->db->initialize();

		$this->assertTrue( $this->db->ready, 'control: the second connection is usable' );

		$this->remove_probe_rows();
	}

	/**
	 * Remove rows the tests committed on the second connection.
	 *
	 * @return void
	 */
	public function tear_down() {
		$this->remove_probe_rows();

		parent::tear_down();
	}

	/**
	 * Delete the probe rows without going through the cache double.
	 *
	 * @return void
	 */
	private function remove_probe_rows() {
		$this->db->query( $this->db->prepare( "DELETE FROM {$this->db->prefix}options WHERE option_name = %s", $this->option_name ) );
		$this->db->query( $this->db->prepare( "DELETE FROM {$this->db->prefix}postmeta WHERE meta_key = %s", $this->meta_key ) );
		$this->cache->store   = array();
		$this->cache->flushed = array();
	}

	/**
	 * SQL counting the probe rows in postmeta.
	 *
	 * @return string
	 */
	private function count_meta_sql() {
		return $this->db->prepare( "SELECT COUNT(*) FROM {$this->db->prefix}postmeta WHERE meta_key = %s", $this->meta_key );
	}

	/**
	 * A cached read of the table is dropped and the next read sees the new row.
	 *
	 * @return void
	 */
	public function test_insert_drops_cached_read_of_that_table() {
		$sql = $this->count_meta_sql();

		$this->assertSame( '0', $this->db->get_var( $sql ) );
		$this->assertSame( '0', $this->db->get_var( $sql ) );
		$this->assertTrue( $this->cache->has_group( 'singletables' ), 'control: the read is cached' );
		$this->assertSame( array(), $this->cache->flushed, 'control: reads do not flush' );

		$this->assertSame(
			1,
			$this->db->insert(
				$this->db->prefix . 'postmeta',
				array(
					'post_id'    => 1,
					'meta_key'   => $this->meta_key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value' => 'a', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				)
			)
		);

		$this->assertFalse( $this->cache->has_group( 'singletables' ), 'insert drops the cached read' );
		$this->assertSame( '1', $this->db->get_var( $sql ), 'the read after insert sees the new row' );
	}

	/**
	 * Insert flushes the same groups update does for the same table.
	 *
	 * @return void
	 */
	public function test_insert_flushes_the_same_groups_as_update() {
		$table = $this->db->prefix . 'postmeta';

		$this->db->update( $table, array( 'meta_value' => 'b' ), array( 'meta_key' => $this->meta_key ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		$update_groups        = $this->cache->flushed;
		$this->cache->flushed = array();

		$this->db->insert(
			$table,
			array(
				'post_id'    => 1,
				'meta_key'   => $this->meta_key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => 'a', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);

		$this->assertNotEmpty( $update_groups, 'control: update flushes' );
		$this->assertSame( $update_groups, $this->cache->flushed );
	}

	/**
	 * Update, replace and delete keep flushing.
	 *
	 * @return void
	 */
	public function test_update_replace_and_delete_still_flush() {
		$table = $this->db->prefix . 'options';

		$this->db->insert( $table, array( 'option_name' => $this->option_name, 'option_value' => 'a' ) );

		$this->cache->flushed = array();
		$this->db->update( $table, array( 'option_value' => 'b' ), array( 'option_name' => $this->option_name ) );
		$this->assertSame( array( 'options' ), $this->cache->flushed, 'update flushes the options group' );

		$this->cache->flushed = array();
		$this->db->replace( $table, array( 'option_name' => $this->option_name, 'option_value' => 'c' ) );
		$this->assertSame( array( 'options' ), $this->cache->flushed, 'replace flushes the options group' );

		$this->cache->flushed = array();
		$this->db->delete( $table, array( 'option_name' => $this->option_name ) );
		$this->assertSame( array( 'options' ), $this->cache->flushed, 'delete flushes the options group' );
	}

	/**
	 * An insert leaves cached reads in unrelated groups alone.
	 *
	 * @return void
	 */
	public function test_insert_leaves_other_groups_unchanged() {
		$options_sql  = $this->db->prepare( "SELECT option_value FROM {$this->db->prefix}options WHERE option_name = %s", $this->option_name );
		$comments_sql = "SELECT COUNT(*) FROM {$this->db->prefix}comments WHERE comment_ID = 0";

		$this->assertNull( $this->db->get_var( $options_sql ) );
		$this->assertSame( '0', $this->db->get_var( $comments_sql ) );
		$this->assertTrue( $this->cache->has_group( 'options' ), 'control: options read is cached' );
		$this->assertTrue( $this->cache->has_group( 'comments' ), 'control: comments read is cached' );

		$this->db->insert( $this->db->prefix . 'options', array( 'option_name' => $this->option_name, 'option_value' => 'a' ) );

		$this->assertSame( array( 'options' ), $this->cache->flushed );
		$this->assertFalse( $this->cache->has_group( 'options' ), 'the inserted table group is dropped' );
		$this->assertTrue( $this->cache->has_group( 'comments' ), 'an unrelated group is kept' );
		$this->assertSame( 'a', $this->db->get_var( $options_sql ), 'the read after insert sees the new row' );
	}
}
