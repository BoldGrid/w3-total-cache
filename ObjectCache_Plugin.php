<?php
/**
 * File: ObjectCache_Plugin.php
 *
 * @package W3TC
 *
 * phpcs:disable PSR2.Classes.PropertyDeclaration.Underscore
 */

namespace W3TC;

/**
 * W3 ObjectCache plugin
 */
class ObjectCache_Plugin {
	/**
	 * Config.
	 *
	 * @var Config
	 */
	private $_config = null;

	/**
	 * If the object cache has been flushed.
	 *
	 * @since 2.0.0
	 *
	 * @var boolean
	 */
	private static $flushed = false;

	/**
	 * Tracks options that were in `alloptions` before an update started so autoload transitions
	 * still invalidate `alloptions` when persistent cache writes are bypassed.
	 *
	 * @var array
	 */
	private $autoloaded_options_before_update = array();

	/**
	 * Constructs the ObjectCache_Plugin class and initializes configuration.
	 *
	 * @return void
	 */
	public function __construct() {
		$this->_config = Dispatcher::config();
	}

	/**
	 * Registers necessary actions and filters for object cache functionality.
	 *
	 * phpcs:disable WordPress.WP.CronInterval.ChangeDetected
	 *
	 * @link https://developer.wordpress.org/reference/hooks/updated_option/
	 *
	 * @return void
	 */
	public function run() {
		add_action( 'update_option', array( $this, 'capture_autoloaded_option_before_update' ), 10, 1 );
		add_action( 'updated_option', array( $this, 'delete_option_cache' ), 10, 1 );

		add_filter( 'cron_schedules', array( $this, 'cron_schedules' ) );
		add_action( 'w3tc_objectcache_purge_wpcron', array( $this, 'w3tc_objectcache_purge_wpcron' ) );

		add_filter( 'w3tc_footer_comment', array( $this, 'w3tc_footer_comment' ) );

		if ( 'file' === $this->_config->get_string( 'objectcache.engine' ) ) {
			add_action( 'w3_objectcache_cleanup', array( $this, 'cleanup' ) );
		}

		add_filter( 'w3tc_admin_bar_menu', array( $this, 'w3tc_admin_bar_menu' ) );

		// usage statistics handling.
		add_action( 'w3tc_usage_statistics_of_request', array( $this, 'w3tc_usage_statistics_of_request' ), 10, 1 );
		add_filter( 'w3tc_usage_statistics_metrics', array( $this, 'w3tc_usage_statistics_metrics' ) );
		add_filter( 'w3tc_usage_statistics_sources', array( $this, 'w3tc_usage_statistics_sources' ) );
	}

	/**
	 * Records whether an option is in `alloptions` before WordPress updates it.
	 *
	 * @param string $option Name of the option about to be updated.
	 *
	 * @return void
	 */
	public function capture_autoloaded_option_before_update( $option ) {
		if ( ! $this->is_persistent_write_bypassed() ) {
			return;
		}

		$option = (string) $option;
		if ( '' === $option ) {
			return;
		}

		$alloptions = wp_load_alloptions();
		if ( is_array( $alloptions ) && array_key_exists( $option, $alloptions ) ) {
			$this->autoloaded_options_before_update[ $option ] = true;
		}
	}

	/**
	 * Invalidates the persistent option cache when the current request skips persistent writes.
	 *
	 * When persistent writes are active, WordPress Core has already persisted the updated
	 * option or `alloptions` map via `wp_cache_set()` before `updated_option` fires.
	 * When persistent writes are bypassed (for example in wp-admin with
	 * `objectcache.enabled_for_wp_admin` disabled), only the affected cache key is deleted:
	 * `alloptions` for autoloaded options (and autoload transitions), or the individual
	 * option key for non-autoloaded options.
	 *
	 * @since 2.7.6
	 *
	 * @param string $option Optional. Name of the updated option. When omitted, deletes
	 *                       `alloptions` for backward compatibility with direct callers.
	 *
	 * @return bool True on successful removal, false if no deletion was needed or removal failed.
	 */
	public function delete_option_cache( $option = '' ) {
		$option = (string) $option;

		// Preserve backward compatibility for direct zero-argument callers.
		if ( '' === $option ) {
			return wp_cache_delete( 'alloptions', 'options' );
		}

		$was_autoloaded = isset( $this->autoloaded_options_before_update[ $option ] );
		unset( $this->autoloaded_options_before_update[ $option ] );

		if ( ! $this->is_persistent_write_bypassed() ) {
			return false;
		}

		$alloptions    = wp_load_alloptions();
		$is_autoloaded = is_array( $alloptions ) && array_key_exists( $option, $alloptions );

		if ( $was_autoloaded || $is_autoloaded ) {
			$deleted = wp_cache_delete( 'alloptions', 'options' );

			// Clear the single-option entry as well when autoload status changes.
			if ( $was_autoloaded !== $is_autoloaded ) {
				wp_cache_delete( $option, 'options' );
			}

			return $deleted;
		}

		return wp_cache_delete( $option, 'options' );
	}

	/**
	 * Checks whether persistent object-cache writes for the `options` group are bypassed
	 * in the current request context.
	 *
	 * Mirrors the skip conditions in `ObjectCache_WpObjectCache_Regular::_check_can_cache_runtime()`
	 * and `ObjectCache_WpObjectCache_Regular::is_wpcli_disk()`.
	 *
	 * @return bool True when `wp_cache_set()` does not persist `options` to the backend.
	 */
	protected function is_persistent_write_bypassed() {
		if ( ! $this->_config->getf_boolean( 'objectcache.enabled' ) ) {
			return false;
		}

		if ( defined( 'DONOTCACHEOBJECT' ) && DONOTCACHEOBJECT ) {
			return false;
		}

		if (
			defined( 'WP_CLI' )
			&& \WP_CLI
			&& 'file' === $this->_config->get_string( 'objectcache.engine' )
			&& ! $this->_config->get_boolean( 'objectcache.wpcli_disk' )
		) {
			return true;
		}

		if (
			! $this->_config->get_boolean( 'objectcache.enabled_for_wp_admin' )
			&& defined( 'WP_ADMIN' )
			&& ( ! defined( 'DOING_AJAX' ) || ! DOING_AJAX )
		) {
			return true;
		}

		return false;
	}

	/**
	 * Cleans up object cache files based on the configured time limit.
	 *
	 * @return void
	 */
	public function cleanup() {
		$w3_cache_file_cleaner = new Cache_File_Cleaner(
			array(
				'cache_dir'       => Util_Environment::cache_blog_dir( 'object' ),
				'clean_timelimit' => $this->_config->get_integer( 'timelimit.cache_gc' ),
			)
		);

		$w3_cache_file_cleaner->clean();
	}

	/**
	 * Adds custom cron schedules for object cache cleanup.
	 *
	 * @param array $schedules Existing cron schedules.
	 *
	 * @return array Modified cron schedules.
	 */
	public function cron_schedules( $schedules ) {
		$w3tc_c              = $this->_config;
		$objectcache_enabled = $w3tc_c->get_boolean( 'objectcache.enabled' );
		$w3tc_engine         = $w3tc_c->get_string( 'objectcache.engine' );

		if ( $objectcache_enabled && 'file' === $w3tc_engine ) {
			$interval                            = $w3tc_c->get_integer( 'objectcache.file.gc' );
			$schedules['w3_objectcache_cleanup'] = array(
				'interval' => $interval,
				'display'  => sprintf(
					// translators: 1 interval in seconds.
					__( '[W3TC] Object Cache file GC (every %d seconds)', 'w3-total-cache' ),
					$interval
				),
			);
		}

		return $schedules;
	}

	/**
	 * Purges the object cache via WP-Cron.
	 *
	 * @since 2.8.0
	 *
	 * @return void
	 */
	public function w3tc_objectcache_purge_wpcron() {
		$flusher = Dispatcher::component( 'CacheFlush' );
		$flusher->objectcache_flush();
	}

	/**
	 * Adds an item to the admin bar menu for object cache flushing.
	 *
	 * @param array $menu_items Existing menu items.
	 *
	 * @return array Modified menu items.
	 */
	public function w3tc_admin_bar_menu( $menu_items ) {
		$current_page = Util_Request::get_string( 'page', 'w3tc_dashboard' );

		$menu_items['20410.objectcache'] = array(
			'id'     => 'w3tc_flush_objectcache',
			'parent' => 'w3tc_flush',
			'title'  => __( 'Object Cache', 'w3-total-cache' ),
			'href'   => Util_Nonce::admin_nonce_url(
				admin_url(
					'admin.php?page=' . $current_page . '&amp;w3tc_flush_objectcache'
				),
				'w3tc_flush_objectcache'
			),
		);

		return $menu_items;
	}

	/**
	 * Adds a footer comment related to object cache to the strings.
	 *
	 * @param  array $strings Existing footer strings.
	 * @return array Modified footer strings.
	 */
	public function w3tc_footer_comment( $strings ) {
		$w3tc_o  = Dispatcher::component( 'ObjectCache_WpObjectCache_Regular' );
		$strings = $w3tc_o->w3tc_footer_comment( $strings );

		return $strings;
	}

	/**
	 * Collects usage statistics for the object cache.
	 *
	 * @param mixed $storage Data storage to collect statistics.
	 *
	 * @return void
	 */
	public function w3tc_usage_statistics_of_request( $storage ) {
		$w3tc_o = Dispatcher::component( 'ObjectCache_WpObjectCache_Regular' );
		$w3tc_o->w3tc_usage_statistics_of_request( $storage );
	}

	/**
	 * Adds object cache metrics to the usage statistics.
	 *
	 * @param array $metrics Existing metrics.
	 *
	 * @return array Modified metrics.
	 */
	public function w3tc_usage_statistics_metrics( $metrics ) {
		$metrics = array_merge(
			$metrics,
			array(
				'objectcache_get_total',
				'objectcache_get_hits',
				'objectcache_sets',
				'objectcache_flushes',
				'objectcache_time_ms',
			)
		);

		return $metrics;
	}

	/**
	 * Adds object cache sources to the usage statistics.
	 *
	 * @param array $sources Existing sources.
	 *
	 * @return array Modified sources.
	 */
	public function w3tc_usage_statistics_sources( $sources ) {
		$w3tc_c = Dispatcher::config();
		if ( 'apc' === $w3tc_c->get_string( 'objectcache.engine' ) ) {
			$sources['apc_servers']['objectcache'] = array(
				'name' => __( 'Object Cache', 'w3-total-cache' ),
			);
		} elseif ( 'memcached' === $w3tc_c->get_string( 'objectcache.engine' ) ) {
			$sources['memcached_servers']['objectcache'] = array(
				'servers'         => $w3tc_c->get_array( 'objectcache.memcached.servers' ),
				'username'        => $w3tc_c->get_string( 'objectcache.memcached.username' ),
				'password'        => $w3tc_c->get_string( 'objectcache.memcached.password' ),
				'binary_protocol' => $w3tc_c->get_boolean( 'objectcache.memcached.binary_protocol' ),
				'name'            => __( 'Object Cache', 'w3-total-cache' ),
			);
		} elseif ( 'redis' === $w3tc_c->get_string( 'objectcache.engine' ) ) {
			$sources['redis_servers']['objectcache'] = array(
				'servers'                 => $w3tc_c->get_array( 'objectcache.redis.servers' ),
				'verify_tls_certificates' => $w3tc_c->get_boolean( 'objectcache.redis.verify_tls_certificates' ),
				'username'                => $w3tc_c->get_boolean( 'objectcache.redis.username' ),
				'dbid'                    => $w3tc_c->get_integer( 'objectcache.redis.dbid' ),
				'password'                => $w3tc_c->get_string( 'objectcache.redis.password' ),
				'name'                    => __( 'Object Cache', 'w3-total-cache' ),
			);
		}

		return $sources;
	}
}
