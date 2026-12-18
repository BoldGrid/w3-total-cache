<?php
/**
 * Standalone test for the wp-content/object-cache.php drop-in fallback.
 *
 * When the drop-in decides not to use the W3 Total Cache object cache, core's wp_start_object_cache()
 * must leave wp_using_ext_object_cache() false and $wp_object_cache as core's WP_Object_Cache, so
 * transients are stored in the database. When the W3 Total Cache object cache is used, the flag must
 * be true and $wp_object_cache must be the W3 Total Cache object.
 *
 * Each case runs in a fresh PHP process with its own empty WP_CONTENT_DIR and the real core
 * wp_start_object_cache().
 *
 * Run with: WP_CORE_DIR=/path/to/wordpress php tests/test-object-cache-dropin-fallback.php
 *
 * Exit code 0 = all pass (or skipped), non-zero = failures.
 *
 * @package W3TC\Tests
 * @since   2.11.1
 */

namespace W3TC {
	if ( \realpath( __FILE__ ) !== \realpath( $_SERVER['SCRIPT_FILENAME'] ?? '' ) ) {
		return;
	}

	/**
	 * Declares the W3 Total Cache stubs the drop-in relies on.
	 *
	 * Declared inside a function so the classes only exist when a case asks for them.
	 *
	 * @since 2.11.1
	 *
	 * @return void
	 */
	function ocdf_declare_stubs() {
		/**
		 * Config stub backed by the case configuration.
		 *
		 * @since 2.11.1
		 */
		class OcdfConfigStub { // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
			/**
			 * Reads a value from the case configuration.
			 *
			 * @since 2.11.1
			 *
			 * @param string|array $key Config key.
			 *
			 * @return mixed
			 */
			private function value( $key ) {
				$key = \is_array( $key ) ? \implode( '.', $key ) : $key;

				return isset( $GLOBALS['ocdf_config'][ $key ] ) ? $GLOBALS['ocdf_config'][ $key ] : null;
			}

			/**
			 * Boolean getter that ignores the master switch.
			 *
			 * @since 2.11.1
			 *
			 * @param string $key Config key.
			 *
			 * @return bool
			 */
			public function getf_boolean( $key ) {
				return (bool) $this->value( $key );
			}

			/**
			 * Boolean getter.
			 *
			 * @since 2.11.1
			 *
			 * @param string $key Config key.
			 *
			 * @return bool
			 */
			public function get_boolean( $key ) {
				return (bool) $this->value( $key );
			}

			/**
			 * String getter.
			 *
			 * @since 2.11.1
			 *
			 * @param string|array $key Config key.
			 *
			 * @return string
			 */
			public function get_string( $key ) {
				return (string) $this->value( $key );
			}

			/**
			 * Reports whether an extension is active.
			 *
			 * @since 2.11.1
			 *
			 * @param string $extension_id Extension ID.
			 *
			 * @return bool
			 */
			public function is_extension_active( $extension_id ) {
				return (bool) $this->value( $extension_id . '.active' );
			}

			/**
			 * Reports whether an extension is active on the front end.
			 *
			 * @since 2.11.1
			 *
			 * @param string $extension_id Extension ID.
			 *
			 * @return bool
			 */
			public function is_extension_active_frontend( $extension_id ) {
				return (bool) $this->value( $extension_id . '.frontend' );
			}
		}

		/**
		 * Dispatcher stub.
		 *
		 * @since 2.11.1
		 */
		class Dispatcher { // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
			/**
			 * Returns the config stub.
			 *
			 * @since 2.11.1
			 *
			 * @return OcdfConfigStub
			 */
			public function config() {
				return new OcdfConfigStub();
			}

			/**
			 * Returns the object cache stub.
			 *
			 * @since 2.11.1
			 *
			 * @param string $class_name Component name.
			 *
			 * @return ObjectCache_WpObjectCache
			 */
			public static function component( $class_name ) {
				return new ObjectCache_WpObjectCache();
			}
		}

		/**
		 * Object cache stub.
		 *
		 * @since 2.11.1
		 */
		class ObjectCache_WpObjectCache { // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound, PEAR.NamingConventions.ValidClassName.Invalid
			/**
			 * Accepts global groups.
			 *
			 * @since 2.11.1
			 *
			 * @param array $groups Groups.
			 *
			 * @return void
			 */
			public function add_global_groups( $groups ) {
			}

			/**
			 * Accepts non-persistent groups.
			 *
			 * @since 2.11.1
			 *
			 * @param array $groups Groups.
			 *
			 * @return void
			 */
			public function add_nonpersistent_groups( $groups ) {
			}
		}
	}
}

namespace {
	/**
	 * Returns the test cases.
	 *
	 * Keys: label, expect ('core' or 'w3tc'), plugin_dir, admin, dispatcher, wp_cli, config, notice.
	 *
	 * @since 2.11.1
	 *
	 * @return array
	 */
	function ocdf_cases() {
		$defaults = array(
			'plugin_dir' => true,
			'admin'      => false,
			'dispatcher' => true,
			'wp_cli'     => false,
			'config'     => array(),
			'notice'     => false,
		);

		$cases = array(
			'missing-dir-frontend'         => array(
				'label'      => 'Fallback: plugin directory missing, front end',
				'expect'     => 'core',
				'plugin_dir' => false,
				'dispatcher' => false,
			),
			'missing-dir-admin'            => array(
				'label'      => 'Fallback: plugin directory missing, WP_ADMIN defined',
				'expect'     => 'core',
				'plugin_dir' => false,
				'admin'      => true,
				'dispatcher' => false,
				'notice'     => true,
			),
			'dispatcher-not-loaded'        => array(
				'label'      => 'Fallback: Dispatcher not loaded before the drop-in, objectcache disabled',
				'expect'     => 'core',
				'dispatcher' => false,
			),
			'objectcache-disabled'         => array(
				'label'  => 'Fallback: Dispatcher loaded, objectcache disabled, fragment cache inactive',
				'expect' => 'core',
				'config' => array(
					'objectcache.enabled' => false,
					'objectcache.engine'  => 'redis',
				),
			),
			'wpcli-file-engine-no-disk'    => array(
				'label'  => 'Fallback: WP-CLI, objectcache enabled, engine file, wpcli_disk false',
				'expect' => 'core',
				'wp_cli' => true,
				'config' => array(
					'objectcache.enabled'    => true,
					'objectcache.engine'     => 'file',
					'objectcache.wpcli_disk' => false,
				),
			),
			'wpcli-no-advanced-cache'      => array(
				'label'      => 'W3TC: WP-CLI, Dispatcher not loaded before the drop-in, objectcache enabled, engine redis',
				'expect'     => 'w3tc',
				'dispatcher' => false,
				'wp_cli'     => true,
				'config'     => array(
					'objectcache.enabled' => true,
					'objectcache.engine'  => 'redis',
				),
			),
			'objectcache-enabled'          => array(
				'label'  => 'W3TC: Dispatcher loaded, objectcache enabled, engine redis',
				'expect' => 'w3tc',
				'config' => array(
					'objectcache.enabled' => true,
					'objectcache.engine'  => 'redis',
				),
			),
			'wpcli-file-engine-disk'       => array(
				'label'  => 'W3TC: WP-CLI, objectcache enabled, engine file, wpcli_disk true',
				'expect' => 'w3tc',
				'wp_cli' => true,
				'config' => array(
					'objectcache.enabled'    => true,
					'objectcache.engine'     => 'file',
					'objectcache.wpcli_disk' => true,
				),
			),
			'fragmentcache-frontend'       => array(
				'label'  => 'W3TC: objectcache disabled, fragment cache active on the front end with an engine',
				'expect' => 'w3tc',
				'config' => array(
					'objectcache.enabled'    => false,
					'fragmentcache.active'   => true,
					'fragmentcache.engine'   => 'file',
					'fragmentcache.frontend' => true,
				),
			),
		);

		foreach ( $cases as $name => $case ) {
			$cases[ $name ] = \array_merge( $defaults, $case );
		}

		return $cases;
	}

	/**
	 * Lists the core files the harness needs.
	 *
	 * @since 2.11.1
	 *
	 * @return array
	 */
	function ocdf_core_files() {
		return array(
			'wp-includes/plugin.php',
			'wp-includes/class-wp-hook.php',
			'wp-includes/load.php',
			'wp-includes/cache.php',
			'wp-includes/class-wp-object-cache.php',
			'wp-includes/cache-compat.php',
		);
	}

	/**
	 * Recursively removes a directory.
	 *
	 * @since 2.11.1
	 *
	 * @param string $dir Directory.
	 *
	 * @return void
	 */
	function ocdf_remove_dir( $dir ) {
		if ( ! \is_dir( $dir ) ) {
			return;
		}

		foreach ( \scandir( $dir ) as $entry ) {
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}

			$path = $dir . '/' . $entry;
			if ( \is_dir( $path ) && ! \is_link( $path ) ) {
				ocdf_remove_dir( $path );
			} else {
				\unlink( $path );
			}
		}

		\rmdir( $dir );
	}

	/**
	 * Creates an empty temporary WP_CONTENT_DIR holding the repository drop-in and a fake plugin directory.
	 *
	 * @since 2.11.1
	 *
	 * @param bool $plugin_dir Whether to create the fake plugin directory.
	 *
	 * @return string Directory path, or an empty string on failure.
	 */
	function ocdf_make_content_dir( $plugin_dir ) {
		$base = \tempnam( \sys_get_temp_dir(), 'w3tc-ocdf-' );
		if ( false === $base ) {
			return '';
		}

		\unlink( $base );
		if ( ! \mkdir( $base, 0700 ) ) {
			return '';
		}

		$ok = \copy( \dirname( __DIR__ ) . '/wp-content/object-cache.php', $base . '/object-cache.php' );

		if ( $ok && $plugin_dir ) {
			$ok = \mkdir( $base . '/plugins/w3-total-cache', 0700, true )
				&& false !== \file_put_contents( $base . '/plugins/w3-total-cache/w3-total-cache-api.php', "<?php\n\\W3TC\\ocdf_declare_stubs();\n" );
		}

		if ( ! $ok ) {
			ocdf_remove_dir( $base );
			return '';
		}

		return $base;
	}

	/**
	 * Child process: runs core's wp_start_object_cache() for one case and prints a JSON result.
	 *
	 * @since 2.11.1
	 *
	 * @param string $case_name   Case key.
	 * @param string $content_dir Temporary WP_CONTENT_DIR.
	 * @param string $core_dir    Core directory with trailing slash.
	 *
	 * @return int Exit code.
	 */
	function ocdf_child( $case_name, $content_dir, $core_dir ) {
		$cases = ocdf_cases();
		if ( ! isset( $cases[ $case_name ] ) ) {
			\fwrite( \STDERR, "Unknown case: $case_name\n" );
			return 2;
		}

		$case = $cases[ $case_name ];

		\error_reporting( \E_ALL );
		\ini_set( 'display_errors', 'stderr' );

		\define( 'ABSPATH', $core_dir );
		\define( 'WPINC', 'wp-includes' );
		\define( 'WP_CONTENT_DIR', $content_dir );

		if ( $case['admin'] ) {
			\define( 'WP_ADMIN', true );
		}

		if ( $case['wp_cli'] ) {
			\define( 'WP_CLI', true );
		}

		require ABSPATH . WPINC . '/plugin.php';
		require ABSPATH . WPINC . '/load.php';

		$GLOBALS['_wp_using_ext_object_cache'] = false;
		$GLOBALS['ocdf_config']                = $case['config'];

		if ( $case['dispatcher'] ) {
			require_once WP_CONTENT_DIR . '/plugins/w3-total-cache/w3-total-cache-api.php';
		}

		\ob_start();
		\wp_start_object_cache();
		$output = \ob_get_clean();

		$cache = isset( $GLOBALS['wp_object_cache'] ) ? $GLOBALS['wp_object_cache'] : null;

		echo \json_encode(
			array(
				'flag'    => \wp_using_ext_object_cache(),
				'class'   => \is_object( $cache ) ? \get_class( $cache ) : \gettype( $cache ),
				'is_core' => $cache instanceof \WP_Object_Cache,
				'output'  => $output,
			)
		);

		return 0;
	}

	/**
	 * Parent: runs one case in a fresh PHP process.
	 *
	 * @since 2.11.1
	 *
	 * @param string $case_name Case key.
	 * @param string $core_dir  Core directory with trailing slash.
	 *
	 * @return array Keys: error (string, empty on success), result (array), stderr (string).
	 */
	function ocdf_run_case( $case_name, $core_dir ) {
		$cases       = ocdf_cases();
		$content_dir = ocdf_make_content_dir( $cases[ $case_name ]['plugin_dir'] );
		if ( '' === $content_dir ) {
			return array(
				'error'  => 'could not create temporary WP_CONTENT_DIR',
				'result' => array(),
				'stderr' => '',
			);
		}

		$out = array(
			'error'  => '',
			'result' => array(),
			'stderr' => '',
		);

		$proc = \proc_open(
			array( \PHP_BINARY, __FILE__, '--child', $case_name, $content_dir, $core_dir ),
			array(
				1 => array( 'pipe', 'w' ),
				2 => array( 'pipe', 'w' ),
			),
			$pipes
		);

		if ( ! \is_resource( $proc ) ) {
			$out['error'] = 'could not start child process';
			ocdf_remove_dir( $content_dir );
			return $out;
		}

		$stdout        = \stream_get_contents( $pipes[1] );
		$out['stderr'] = \stream_get_contents( $pipes[2] );
		\fclose( $pipes[1] );
		\fclose( $pipes[2] );
		$code = \proc_close( $proc );

		ocdf_remove_dir( $content_dir );

		$decoded = \json_decode( (string) $stdout, true );
		if ( 0 !== $code || ! \is_array( $decoded ) ) {
			$out['error'] = 'child exited with code ' . $code . '; stdout: ' . \var_export( $stdout, true );
			return $out;
		}

		$out['result'] = $decoded;

		return $out;
	}

	/**
	 * Checks a child result against the case expectation.
	 *
	 * @since 2.11.1
	 *
	 * @param array $case   Case definition.
	 * @param array $result Child result.
	 *
	 * @return array List of failure descriptions; empty when the case passes.
	 */
	function ocdf_check( array $case, array $result ) {
		$problems = array();
		$flag     = isset( $result['flag'] ) ? $result['flag'] : null;
		$class    = isset( $result['class'] ) ? $result['class'] : '';
		$output   = isset( $result['output'] ) ? $result['output'] : '';

		if ( 'core' === $case['expect'] ) {
			if ( $flag ) {
				$problems[] = 'wp_using_ext_object_cache() is ' . \var_export( $flag, true ) . ', expected false';
			}

			if ( empty( $result['is_core'] ) ) {
				$problems[] = '$wp_object_cache is ' . $class . ', expected an instance of WP_Object_Cache';
			}
		} else {
			if ( true !== $flag ) {
				$problems[] = 'wp_using_ext_object_cache() is ' . \var_export( $flag, true ) . ', expected true';
			}

			if ( 'W3TC\ObjectCache_WpObjectCache' !== $class ) {
				$problems[] = '$wp_object_cache is ' . $class . ', expected W3TC\ObjectCache_WpObjectCache';
			}
		}

		if ( $case['notice'] && false === \strpos( $output, 'W3 Total Cache Error' ) ) {
			$problems[] = 'expected the drop-in error notice in the output, got ' . \var_export( $output, true );
		} elseif ( ! $case['notice'] && '' !== $output ) {
			$problems[] = 'unexpected output: ' . \var_export( $output, true );
		}

		return $problems;
	}

	/**
	 * Parent entry point.
	 *
	 * @since 2.11.1
	 *
	 * @return int Exit code.
	 */
	function ocdf_main() {
		$core_dir = \getenv( 'WP_CORE_DIR' );
		if ( false === $core_dir || '' === $core_dir ) {
			echo "SKIP: set WP_CORE_DIR to a WordPress core checkout.\n";
			return 0;
		}

		$core_dir = \rtrim( $core_dir, '/' ) . '/';
		foreach ( ocdf_core_files() as $file ) {
			if ( ! \is_file( $core_dir . $file ) ) {
				echo 'FAIL: ' . $file . " not found under WP_CORE_DIR.\n";
				return 1;
			}
		}

		if ( ! \is_file( \dirname( __DIR__ ) . '/wp-content/object-cache.php' ) ) {
			echo "FAIL: wp-content/object-cache.php not found.\n";
			return 1;
		}

		$failures = 0;
		$number   = 0;

		foreach ( ocdf_cases() as $name => $case ) {
			++$number;
			$label = $number . '. ' . $case['label'] . ' [' . $name . ']';
			$run   = ocdf_run_case( $name, $core_dir );

			if ( '' !== $run['error'] ) {
				++$failures;
				echo 'FAIL: ' . $label . "\n";
				echo '  Harness error: ' . $run['error'] . "\n";
				if ( '' !== $run['stderr'] ) {
					echo '  stderr: ' . \trim( $run['stderr'] ) . "\n";
				}
				continue;
			}

			$problems = ocdf_check( $case, $run['result'] );
			if ( empty( $problems ) ) {
				echo 'PASS: ' . $label . "\n";
				continue;
			}

			++$failures;
			echo 'FAIL: ' . $label . "\n";
			foreach ( $problems as $problem ) {
				echo '  ' . $problem . "\n";
			}
			if ( '' !== $run['stderr'] ) {
				echo '  stderr: ' . \trim( $run['stderr'] ) . "\n";
			}
		}

		echo "\n" . ( $number - $failures ) . ' passed, ' . $failures . " failed\n";

		return $failures > 0 ? 1 : 0;
	}

	if ( isset( $argv[1] ) && '--child' === $argv[1] ) {
		exit( ocdf_child( (string) $argv[2], (string) $argv[3], (string) $argv[4] ) );
	}

	exit( ocdf_main() );
}
