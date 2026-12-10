<?php
/**
 * Disk: Enhanced stores and purges both percent-encoding hex spellings on nginx.
 *
 * @package W3TC
 */

/**
 * Verifies that Disk: Enhanced on nginx stores both lowercase and uppercase
 * percent-encoded hex spellings, and that purge, AlwaysCached, and the cache
 * primer keep both spellings in sync.
 *
 * @since X.X.X
 */
class PgCache_Percent_Case_Both_Test extends WP_UnitTestCase {

	/**
	 * Original page cache engine.
	 *
	 * @var string
	 */
	private $original_engine = '';

	/**
	 * Original browsercache.html.compression setting.
	 *
	 * @var bool
	 */
	private $original_html_compression = false;

	/**
	 * Original SERVER_SOFTWARE value.
	 *
	 * @var string|null
	 */
	private $original_server_software = null;

	/**
	 * Saves global config and server state.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->original_engine           = \W3TC\Dispatcher::config()->get_string( 'pgcache.engine' );
		$this->original_html_compression = \W3TC\Dispatcher::config()->get_boolean( 'browsercache.html.compression' );
		$this->original_server_software  = isset( $_SERVER['SERVER_SOFTWARE'] ) ? $_SERVER['SERVER_SOFTWARE'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

		\W3TC\Dispatcher::config()->set( 'browsercache.html.compression', false );
	}

	/**
	 * Restores global config, server state, and hooks.
	 *
	 * @return void
	 */
	public function tear_down() {
		\W3TC\Dispatcher::config()->set( 'pgcache.engine', $this->original_engine );
		\W3TC\Dispatcher::config()->set( 'browsercache.html.compression', $this->original_html_compression );

		if ( null === $this->original_server_software ) {
			unset( $_SERVER['SERVER_SOFTWARE'] );
		} else {
			$_SERVER['SERVER_SOFTWARE'] = $this->original_server_software;
		}

		global $w3tc_actions;
		unset( $w3tc_actions['pagecache_percent_case_both'] );

		\remove_all_filters( 'pre_http_request' );
		\remove_all_filters( 'w3tc_can_cache' );

		parent::tear_down();
	}

	/**
	 * Builds a grabber subclass wired to a spy cache.
	 *
	 * @since X.X.X
	 *
	 * @param object $cache  Spy cache instance.
	 * @param string $engine Page cache engine.
	 *
	 * @return \W3TC\PgCache_ContentGrabber
	 */
	private function make_grabber( $cache, $engine = 'file_generic' ) {
		\W3TC\Dispatcher::config()->set( 'pgcache.engine', $engine );

		return new class( $cache ) extends \W3TC\PgCache_ContentGrabber {
			/**
			 * Spy cache.
			 *
			 * @var object
			 */
			private $spy_cache;

			/**
			 * Constructor.
			 *
			 * @param object $spy_cache Spy cache instance.
			 */
			public function __construct( $spy_cache ) {
				parent::__construct();
				$this->spy_cache = $spy_cache;
			}

			/**
			 * Returns the spy cache.
			 *
			 * @param string $w3tc_group Cache group.
			 *
			 * @return object
			 */
			public function _get_cache( $w3tc_group = '*' ) {
				return $this->spy_cache;
			}

			/**
			 * Suppresses header output during tests.
			 *
			 * @param bool   $is_404         Whether 404.
			 * @param int    $time           Timestamp.
			 * @param string $etag           ETag.
			 * @param mixed  $compression    Compression.
			 * @param array  $custom_headers Headers.
			 *
			 * @return bool
			 */
			public function _send_headers( $is_404, $time, $etag, $compression, $custom_headers = array() ) {
				return true;
			}

			/**
			 * Suppresses raw header emission during tests.
			 *
			 * @param array $headers Headers.
			 *
			 * @return bool
			 */
			public function _headers( $headers ) {
				return true;
			}
		};
	}

	/**
	 * Builds a PgCache_Flush subclass wired to a spy cache.
	 *
	 * @since X.X.X
	 *
	 * @param object $cache  Spy cache instance.
	 * @param string $engine Page cache engine.
	 *
	 * @return \W3TC\PgCache_Flush
	 */
	private function make_flusher( $cache, $engine = 'file_generic' ) {
		\W3TC\Dispatcher::config()->set( 'pgcache.engine', $engine );

		return new class( $cache ) extends \W3TC\PgCache_Flush {
			/**
			 * Spy cache.
			 *
			 * @var object
			 */
			private $spy_cache;

			/**
			 * Constructor.
			 *
			 * @param object $spy_cache Spy cache instance.
			 */
			public function __construct( $spy_cache ) {
				parent::__construct();
				$this->spy_cache = $spy_cache;
			}

			/**
			 * Returns the spy cache.
			 *
			 * @param string $w3tc_group Cache group.
			 *
			 * @return object
			 */
			public function _get_cache( $w3tc_group = '*' ) {
				return $this->spy_cache;
			}
		};
	}

	/**
	 * Builds an in-memory spy cache implementing set, delete, hard_delete, and exists.
	 *
	 * @since X.X.X
	 *
	 * @param string|null $fail_set_key Optional key for which set() returns false.
	 *
	 * @return object
	 */
	private function make_spy_cache( $fail_set_key = null ) {
		return new class( $fail_set_key ) {
			/**
			 * Stored entries keyed by cache key.
			 *
			 * @var array
			 */
			public $stored = array();

			/**
			 * Keys passed to set().
			 *
			 * @var array
			 */
			public $set_keys = array();

			/**
			 * Keys passed to delete().
			 *
			 * @var array
			 */
			public $deleted_keys = array();

			/**
			 * Keys passed to hard_delete().
			 *
			 * @var array
			 */
			public $hard_deleted_keys = array();

			/**
			 * Key to fail on set().
			 *
			 * @var string|null
			 */
			private $fail_set_key;

			/**
			 * Constructor.
			 *
			 * @param string|null $fail_set_key Key to fail on set().
			 */
			public function __construct( $fail_set_key = null ) {
				$this->fail_set_key = $fail_set_key;
			}

			/**
			 * Stores a value.
			 *
			 * @param string $key    Key.
			 * @param mixed  $value  Value.
			 * @param int    $expire Expire.
			 * @param string $group  Group.
			 *
			 * @return bool
			 */
			public function set( $key, $value, $expire = 0, $group = '' ) {
				$this->set_keys[] = $key;
				if ( null !== $this->fail_set_key && $this->fail_set_key === $key ) {
					return false;
				}
				$this->stored[ $key ] = $value;
				return true;
			}

			/**
			 * Deletes a key.
			 *
			 * @param string $key   Key.
			 * @param string $group Group.
			 *
			 * @return bool
			 */
			public function delete( $key, $group = '' ) {
				$this->deleted_keys[] = $key;
				unset( $this->stored[ $key ] );
				return true;
			}

			/**
			 * Hard-deletes a key.
			 *
			 * @param string $key   Key.
			 * @param string $group Group.
			 *
			 * @return bool
			 */
			public function hard_delete( $key, $group = '' ) {
				$this->hard_deleted_keys[] = $key;
				unset( $this->stored[ $key ] );
				return true;
			}

			/**
			 * Checks if a key exists.
			 *
			 * @param string $key   Key.
			 * @param string $group Group.
			 *
			 * @return bool
			 */
			public function exists( $key, $group = '' ) {
				return isset( $this->stored[ $key ] );
			}

			/**
			 * Flushes a group (no-op for spy).
			 *
			 * @param string $group Group.
			 *
			 * @return bool
			 */
			public function flush( $group = '' ) {
				return true;
			}
		};
	}

	/**
	 * Configures grabber request properties and invokes _maybe_save_cached_result().
	 *
	 * @since X.X.X
	 *
	 * @param \W3TC\PgCache_ContentGrabber $grabber          Grabber instance.
	 * @param string                       $host             Request host.
	 * @param string                       $path             Request path.
	 * @param string                       $group            Cache group.
	 * @param array                        $response_headers Response headers.
	 * @param string                       $buffer           HTML body.
	 *
	 * @return string
	 */
	private function save_page( $grabber, $host, $path, $group = '', $response_headers = array(), $buffer = '<html>ok</html>' ) {
		$this->set_property(
			$grabber,
			'_request_url_fragments',
			array(
				'host'        => $host,
				'path'        => $path,
				'querystring' => '',
			)
		);
		$this->set_property( $grabber, '_request_uri', $path );
		$this->set_property(
			$grabber,
			'_page_key_extension',
			array(
				'useragent'    => '',
				'referrer'     => '',
				'cookie'       => '',
				'encryption'   => '',
				'compression'  => false,
				'group'        => $group,
				'content_type' => 'text/html',
			)
		);
		$this->set_property( $grabber, '_page_group', $group );
		$this->set_property( $grabber, '_late_init', true );

		if ( empty( $response_headers ) ) {
			$response_headers = array(
				'plain' => array(
					array(
						'name'  => 'Content-Type',
						'value' => 'text/html; charset=UTF-8',
					),
				),
				'kv'    => array(
					'content-type' => 'text/html; charset=UTF-8',
				),
			);
		}

		$method = new \ReflectionMethod( \W3TC\PgCache_ContentGrabber::class, '_maybe_save_cached_result' );
		$method->setAccessible( true );

		return (string) $method->invoke( $grabber, $buffer, $response_headers, false );
	}

	/**
	 * Sets a private or protected property on an object.
	 *
	 * @since X.X.X
	 *
	 * @param object $target   Target object.
	 * @param string $property Property name.
	 * @param mixed  $value    Property value.
	 *
	 * @return void
	 */
	private function set_property( $target, $property, $value ) {
		$ref = new \ReflectionProperty( \W3TC\PgCache_ContentGrabber::class, $property );
		$ref->setAccessible( true );
		$ref->setValue( $target, $value );
	}

	/**
	 * Generates the Disk: Enhanced nginx core rules and extracts the lookup segment.
	 *
	 * @since X.X.X
	 *
	 * @param string $request_uri Request URI.
	 *
	 * @return string
	 */
	private function nginx_lookup_segment( $request_uri ) {
		$method = new \ReflectionMethod( \W3TC\PgCache_Environment::class, 'rules_core_generate_nginx' );
		$method->setAccessible( true );
		$rules = (string) $method->invoke( new \W3TC\PgCache_Environment(), \W3TC\Dispatcher::config() );

		$this->assertSame(
			1,
			\preg_match( '/if \(\$(?:request_uri|w3tc_request_uri) ~ (\S+)\) \{\n    set \$w3tc_uri_path_slash \$1\/;/', $rules, $rule ),
			'nginx rules capture the request URI into $w3tc_uri_path_slash'
		);
		$this->assertSame( 1, \preg_match( '#' . $rule[1] . '#', $request_uri, $match ) );

		return $match[1] . '/';
	}

	/**
	 * Storing a non-ASCII page on nginx writes both lowercase and uppercase hex spellings,
	 * and the nginx lookup for an uppercase request matches the stored uppercase key.
	 *
	 * @since X.X.X
	 *
	 * @return void
	 */
	public function test_nginx_enhanced_store_writes_both_hex_spellings_and_matches_nginx_lookup() {
		$_SERVER['SERVER_SOFTWARE'] = 'nginx/1.24.0';

		$cache   = $this->make_spy_cache();
		$grabber = $this->make_grabber( $cache, 'file_generic' );

		$this->save_page( $grabber, 'example.org', '/%e6%82%a8/' );

		$lower_key = 'example.org/%e6%82%a8/_index_slash.html';
		$upper_key = 'example.org/%E6%82%A8/_index_slash.html';

		$this->assertArrayHasKey( $lower_key, $cache->stored );
		$this->assertArrayHasKey( $upper_key, $cache->stored );
		$this->assertCount( 2, $cache->stored );

		$segment = $this->nginx_lookup_segment( '/%E6%82%A8/' );
		$this->assertArrayHasKey( 'example.org/' . $segment . '_index_slash.html', $cache->stored );
	}

	/**
	 * A redirect response hard-deletes both hex spellings.
	 *
	 * @since X.X.X
	 *
	 * @return void
	 */
	public function test_nginx_enhanced_redirect_hard_deletes_both_hex_spellings() {
		$_SERVER['SERVER_SOFTWARE'] = 'nginx/1.24.0';

		$cache   = $this->make_spy_cache();
		$grabber = $this->make_grabber( $cache, 'file_generic' );

		$lower_key = 'example.org/%e6%82%a8/_index_slash.html';
		$upper_key = 'example.org/%E6%82%A8/_index_slash.html';

		$cache->stored[ $lower_key ] = array( 'content' => 'old' );
		$cache->stored[ $upper_key ] = array( 'content' => 'old' );

		$this->save_page(
			$grabber,
			'example.org',
			'/%e6%82%a8/',
			'',
			array(
				'plain' => array(),
				'kv'    => array( 'location' => 'https://example.org/new/' ),
			)
		);

		$this->assertArrayNotHasKey( $lower_key, $cache->stored );
		$this->assertArrayNotHasKey( $upper_key, $cache->stored );
		$this->assertContains( $lower_key, $cache->hard_deleted_keys );
		$this->assertContains( $upper_key, $cache->hard_deleted_keys );
	}

	/**
	 * A rejected page with an existing cache entry hard-deletes both hex spellings.
	 *
	 * @since X.X.X
	 *
	 * @return void
	 */
	public function test_nginx_enhanced_reject_hard_deletes_both_hex_spellings() {
		$_SERVER['SERVER_SOFTWARE'] = 'nginx/1.24.0';

		$cache   = $this->make_spy_cache();
		$grabber = $this->make_grabber( $cache, 'file_generic' );

		$lower_key = 'example.org/%e6%82%a8/_index_slash.html';
		$upper_key = 'example.org/%E6%82%A8/_index_slash.html';

		$cache->stored[ $lower_key ] = array( 'content' => 'old' );
		$cache->stored[ $upper_key ] = array( 'content' => 'old' );

		$this->set_property(
			$grabber,
			'_request_url_fragments',
			array(
				'host'        => 'example.org',
				'path'        => '/%e6%82%a8/',
				'querystring' => '',
			)
		);
		$this->set_property( $grabber, '_request_uri', '/%e6%82%a8/' );
		$this->set_property(
			$grabber,
			'_page_key_extension',
			array(
				'useragent'    => '',
				'referrer'     => '',
				'cookie'       => '',
				'encryption'   => '',
				'compression'  => false,
				'group'        => '',
				'content_type' => 'text/html',
			)
		);
		$this->set_property( $grabber, '_page_group', '' );
		$this->set_property( $grabber, '_caching', true );
		$this->set_property( $grabber, '_old_exists', true );
		\add_filter( 'w3tc_can_cache', '__return_false' );

		$grabber->ob_callback( '<html>rejected</html>' );

		$this->assertArrayNotHasKey( $lower_key, $cache->stored );
		$this->assertArrayNotHasKey( $upper_key, $cache->stored );
	}

	/**
	 * Purging a URL removes both hex spellings whether invoked with lowercase or uppercase hex,
	 * and even when SERVER_SOFTWARE is unset (WP-CLI / cron).
	 *
	 * @since X.X.X
	 *
	 * @return void
	 */
	public function test_flush_url_deletes_both_hex_spellings_for_lower_and_upper_urls() {
		unset( $_SERVER['SERVER_SOFTWARE'] );

		$lower_key = 'example.org/%e6%82%a8/_index_slash.html';
		$upper_key = 'example.org/%E6%82%A8/_index_slash.html';

		foreach ( array( 'http://example.org/%e6%82%a8/', 'http://example.org/%E6%82%A8/' ) as $url ) {
			$cache   = $this->make_spy_cache();
			$flusher = $this->make_flusher( $cache, 'file_generic' );

			$cache->stored[ $lower_key ] = array( 'content' => 'cached' );
			$cache->stored[ $upper_key ] = array( 'content' => 'cached' );

			$flusher->flush_url( $url );
			$flusher->flush_post_cleanup();

			$this->assertArrayNotHasKey( $lower_key, $cache->stored, 'Lowercase key purged for ' . $url );
			$this->assertArrayNotHasKey( $upper_key, $cache->stored, 'Uppercase key purged for ' . $url );
			$this->assertContains( $lower_key, $cache->deleted_keys, 'Lowercase delete called for ' . $url );
			$this->assertContains( $upper_key, $cache->deleted_keys, 'Uppercase delete called for ' . $url );
		}
	}

	/**
	 * AlwaysCached queues a page when only the uppercase spelling exists, and worker
	 * regeneration writes both spellings.
	 *
	 * @since X.X.X
	 *
	 * @return void
	 */
	public function test_alwayscached_queues_uppercase_only_page_and_worker_writes_both_spellings() {
		$_SERVER['SERVER_SOFTWARE'] = 'nginx/1.24.0';

		\W3TC\Extension_AlwaysCached_Queue::create_table();
		\W3TC\Extension_AlwaysCached_Queue::empty();

		$cache   = $this->make_spy_cache();
		$flusher = $this->make_flusher( $cache, 'file_generic' );

		$host      = (string) \wp_parse_url( \home_url(), PHP_URL_HOST );
		$url       = \home_url( '/%E6%82%A8/' );
		$lower_key = \strtolower( $host ) . '/%e6%82%a8/_index_slash.html';
		$upper_key = \strtolower( $host ) . '/%E6%82%A8/_index_slash.html';

		// Only the uppercase spelling exists on disk.
		$cache->stored[ $upper_key ] = array( 'content' => 'stale-upper' );

		$plugin = new \W3TC\Extension_AlwaysCached_Plugin();
		$plugin->w3tc_pagecache_flush_url(
			array(
				'url'             => $url,
				'cache'           => $cache,
				'mobile_groups'   => array( '' ),
				'referrer_groups' => array( '' ),
				'cookies'         => array( '' ),
				'encryptions'     => array( '' ),
				'compressions'    => array( false ),
				'group'           => '',
				'parent'          => $flusher,
			)
		);

		$queued = \W3TC\Extension_AlwaysCached_Queue::get_by_url( $url );
		$this->assertNotEmpty( $queued, 'AlwaysCached queued uppercase-only page' );

		// Simulate worker regeneration fetching the uppercase URL through the store path.
		$regen_cache = $this->make_spy_cache();
		$grabber     = $this->make_grabber( $regen_cache, 'file_generic' );

		\add_filter(
			'pre_http_request',
			function ( $pre, $args, $request_url ) use ( $grabber, $host ) {
				$path = (string) \wp_parse_url( $request_url, PHP_URL_PATH );
				$this->save_page( $grabber, $host, $path );

				return array(
					'headers'  => array( 'w3tcalwayscached' => 'ok' ),
					'body'     => '<html>ok</html>',
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
				);
			},
			10,
			3
		);

		$result = \W3TC\Extension_AlwaysCached_Worker::process_item( $queued, true );

		$this->assertSame( 'ok', $result );
		$this->assertArrayHasKey( $lower_key, $regen_cache->stored );
		$this->assertArrayHasKey( $upper_key, $regen_cache->stored );

		\W3TC\Extension_AlwaysCached_Queue::empty();
	}

	/**
	 * A cache primer request for an uppercase percent-encoded URL writes both spellings.
	 *
	 * @since X.X.X
	 *
	 * @return void
	 */
	public function test_primer_uppercase_request_writes_both_hex_spellings() {
		$_SERVER['SERVER_SOFTWARE'] = 'nginx/1.24.0';

		$cache   = $this->make_spy_cache();
		$grabber = $this->make_grabber( $cache, 'file_generic' );

		$host      = (string) \wp_parse_url( \home_url(), PHP_URL_HOST );
		$url       = \home_url( '/%E6%82%A8/' );
		$lower_key = \strtolower( $host ) . '/%e6%82%a8/_index_slash.html';
		$upper_key = \strtolower( $host ) . '/%E6%82%A8/_index_slash.html';

		\add_filter(
			'pre_http_request',
			function ( $pre, $args, $request_url ) use ( $grabber, $host ) {
				$path = (string) \wp_parse_url( $request_url, PHP_URL_PATH );
				$this->save_page( $grabber, $host, $path );

				return array(
					'headers'  => array(),
					'body'     => '<html>primed</html>',
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
				);
			},
			10,
			3
		);

		\W3TC\Util_Http::get( $url, array( 'user-agent' => 'WordPress' ) );

		$this->assertArrayHasKey( $lower_key, $cache->stored );
		$this->assertArrayHasKey( $upper_key, $cache->stored );
	}

	/**
	 * Guards: ASCII paths, digits-only escapes, Apache, non-enhanced engines, grouped keys,
	 * hook opt-out, and mixed-case hex.
	 *
	 * @since X.X.X
	 *
	 * @return void
	 */
	public function test_guards_single_spelling_for_non_matching_cases() {
		$_SERVER['SERVER_SOFTWARE'] = 'nginx/1.24.0';

		// ASCII-only path.
		$ascii_cache = $this->make_spy_cache();
		$this->save_page( $this->make_grabber( $ascii_cache, 'file_generic' ), 'example.org', '/hello/' );
		$this->assertCount( 1, $ascii_cache->set_keys );

		// Digits-only percent-encoding (%20) has identical upper/lower spellings.
		$digits_cache = $this->make_spy_cache();
		$this->save_page( $this->make_grabber( $digits_cache, 'file_generic' ), 'example.org', '/hello%20world/' );
		$this->assertCount( 1, $digits_cache->set_keys );

		// Mixed-case hex produces only the two canonical spellings (never a third mixed-case file).
		$mixed_cache = $this->make_spy_cache();
		$this->save_page( $this->make_grabber( $mixed_cache, 'file_generic' ), 'example.org', '/%E6%82%a8/' );
		$this->assertCount( 2, $mixed_cache->set_keys );
		$this->assertContains( 'example.org/%e6%82%a8/_index_slash.html', $mixed_cache->set_keys );
		$this->assertContains( 'example.org/%E6%82%A8/_index_slash.html', $mixed_cache->set_keys );

		// Grouped keys (rest, sitemaps) stay single spelling.
		$group_cache = $this->make_spy_cache();
		$this->save_page( $this->make_grabber( $group_cache, 'file_generic' ), 'example.org', '/%e6%82%a8/', 'rest' );
		$this->assertCount( 1, $group_cache->set_keys );

		// Non-enhanced engines and nginx_memcached stay single spelling.
		foreach ( array( 'file', 'memcached', 'redis', 'nginx_memcached' ) as $engine ) {
			$engine_cache = $this->make_spy_cache();
			$this->save_page( $this->make_grabber( $engine_cache, $engine ), 'example.org', '/%e6%82%a8/' );
			$this->assertCount( 1, $engine_cache->set_keys, $engine . ' writes only one spelling' );
		}

		// Apache stays single spelling on store.
		$_SERVER['SERVER_SOFTWARE'] = 'Apache/2.4.58';
		$apache_cache               = $this->make_spy_cache();
		$this->save_page( $this->make_grabber( $apache_cache, 'file_generic' ), 'example.org', '/%e6%82%a8/' );
		$this->assertCount( 1, $apache_cache->set_keys );

		// Hook pagecache_percent_case_both returning false disables the second spelling.
		$_SERVER['SERVER_SOFTWARE'] = 'nginx/1.24.0';
		\w3tc_add_action( 'pagecache_percent_case_both', '__return_false' );
		$hook_cache = $this->make_spy_cache();
		$this->save_page( $this->make_grabber( $hook_cache, 'file_generic' ), 'example.org', '/%e6%82%a8/' );
		$this->assertCount( 1, $hook_cache->set_keys );
	}

	/**
	 * If writing one spelling fails, the other spelling is still written and the request succeeds.
	 *
	 * @since X.X.X
	 *
	 * @return void
	 */
	public function test_one_spelling_write_failure_still_writes_other_spelling() {
		$_SERVER['SERVER_SOFTWARE'] = 'nginx/1.24.0';

		$lower_key = 'example.org/%e6%82%a8/_index_slash.html';
		$upper_key = 'example.org/%E6%82%A8/_index_slash.html';

		$cache   = $this->make_spy_cache( $lower_key );
		$grabber = $this->make_grabber( $cache, 'file_generic' );

		$body = $this->save_page( $grabber, 'example.org', '/%e6%82%a8/' );

		$this->assertSame( '<html>ok</html>', $body );
		$this->assertArrayNotHasKey( $lower_key, $cache->stored );
		$this->assertArrayHasKey( $upper_key, $cache->stored );
	}
}
