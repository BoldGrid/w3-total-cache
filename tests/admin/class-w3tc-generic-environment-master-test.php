<?php
/**
 * Tests for an existing master.php that cannot be replaced while wp-admin is opened (ENG3-5117).
 *
 * @package W3TC\Tests
 * @since   2.11.1
 */

/**
 * An unwritable master.php must be reported as an environment notice, not abort the admin request.
 *
 * @since 2.11.1
 */
class Generic_Environment_Master_Unwritable_Test extends WP_UnitTestCase {
	/**
	 * Scratch master.php path while the filename filter is active.
	 *
	 * @since 2.11.1
	 *
	 * @var string|null
	 */
	public static $master_path = null;

	/**
	 * Points master.php at the scratch file.
	 *
	 * @since 2.11.1
	 *
	 * @param array $data Filter payload.
	 *
	 * @return array
	 */
	public static function redirect_master( $data ) {
		if ( is_array( $data ) && self::$master_path && (int) $data['blog_id'] <= 0 && empty( $data['preview'] ) ) {
			$data['filename'] = self::$master_path;
		}

		return $data;
	}

	/**
	 * Scratch directory and master.php for one test.
	 *
	 * @since 2.11.1
	 *
	 * @var string
	 */
	private $dir;

	/**
	 * Master config file path inside $dir.
	 *
	 * @since 2.11.1
	 *
	 * @var string
	 */
	private $file;

	/**
	 * Original value of the compiled flag on the master config.
	 *
	 * @since 2.11.1
	 *
	 * @var bool
	 */
	private $compiled_before;

	/**
	 * Reflection on the master config's compiled flag.
	 *
	 * @since 2.11.1
	 *
	 * @var \ReflectionProperty
	 */
	private $compiled_prop;

	/**
	 * Sets up a scratch master.php and redirects the master config to it.
	 *
	 * @since 2.11.1
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->dir  = W3TC_CACHE_DIR . '/eng3-5117-' . getmypid() . '-' . $this->getName( false );
		$this->file = $this->dir . '/master.php';

		$master               = \W3TC\Dispatcher::config_master();
		$this->compiled_prop  = new ReflectionProperty( \W3TC\Config::class, '_compiled' );
		$this->compiled_prop->setAccessible( true );
		$this->compiled_before = $this->compiled_prop->getValue( $master );

		self::$master_path = $this->file;
		w3tc_add_action( 'config_filename', array( __CLASS__, 'redirect_master' ) );
	}

	/**
	 * Restores permissions, the compiled flag, and removes the scratch file.
	 *
	 * @since 2.11.1
	 *
	 * @return void
	 */
	public function tear_down() {
		$this->compiled_prop->setValue( \W3TC\Dispatcher::config_master(), $this->compiled_before );
		self::$master_path = null;

		if ( is_dir( $this->dir ) ) {
			chmod( $this->dir, 0755 );
			if ( is_file( $this->file ) ) {
				unlink( $this->file );
			}
			rmdir( $this->dir );
		}

		parent::tear_down();
	}

	/**
	 * Writes a master.php with the given stored version into the scratch directory.
	 *
	 * @since 2.11.1
	 *
	 * @param string $version Stored config version.
	 *
	 * @return string File body that was written.
	 */
	private function write_master( $version ) {
		$body = "<?php exit; ?>\n" . wp_json_encode( array( 'version' => $version ) ) . "\n";

		$this->assertTrue( is_dir( $this->dir ) || mkdir( $this->dir, 0755, true ) );
		$this->assertNotFalse( file_put_contents( $this->file, $body ) );

		return $body;
	}

	/**
	 * Opens wp-admin with the given compiled state against the scratch master.php.
	 *
	 * @since 2.11.1
	 *
	 * @param bool $compiled Whether the master config is marked as compiled (version-mismatch load).
	 *
	 * @return void
	 */
	private function open_admin( $compiled ) {
		$this->compiled_prop->setValue( \W3TC\Dispatcher::config_master(), $compiled );

		$env = new \W3TC\Generic_Environment();
		$env->fix_on_wpadmin_request( \W3TC\Dispatcher::config(), false );
	}

	/**
	 * A master.php whose stored version matches is not rewritten when wp-admin opens.
	 *
	 * @since 2.11.1
	 *
	 * @return void
	 */
	public function test_matching_version_master_is_not_rewritten_on_admin_open() {
		$body = $this->write_master( W3TC_VERSION );

		$this->open_admin( false );

		$this->assertSame( $body, file_get_contents( $this->file ) );
	}

	/**
	 * A writable, version-mismatched master.php is still upgraded when wp-admin opens.
	 *
	 * @since 2.11.1
	 *
	 * @return void
	 */
	public function test_writable_mismatched_master_is_upgraded_on_admin_open() {
		$this->write_master( '0.0.0' );

		$this->open_admin( true );

		$this->assertStringContainsString( W3TC_VERSION, file_get_contents( $this->file ) );
	}

	/**
	 * An existing master.php that cannot be replaced is reported as an environment exception.
	 *
	 * Only Util_Environment_Exceptions may leave fix_on_wpadmin_request(). Root_AdminActivation shows those as
	 * notices. A raw exception would reach error_on_exception() and render the fatal page.
	 *
	 * @since 2.11.1
	 *
	 * @return void
	 */
	public function test_unwritable_mismatched_master_is_reported_as_environment_exception() {
		if ( function_exists( 'posix_geteuid' ) && 0 === posix_geteuid() ) {
			$this->markTestSkipped( 'Root can write to a read-only directory.' );
		}

		$body = $this->write_master( '0.0.0' );
		$this->assertTrue( chmod( $this->dir, 0555 ) );
		clearstatcache();

		try {
			$this->open_admin( true );
			$this->fail( 'An unwritable existing master.php must be reported as an environment exception.' );
		} catch ( \W3TC\Util_Environment_Exceptions $ex ) {
			$this->assertNotEmpty( $ex->exceptions() );
			$this->assertStringContainsString( 'master.php', $ex->exceptions()[0]->getMessage() );
		}

		$this->assertSame( $body, file_get_contents( $this->file ) );
	}
}
