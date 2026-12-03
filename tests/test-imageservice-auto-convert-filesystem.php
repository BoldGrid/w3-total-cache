<?php
/**
 * Image Service auto-convert and the WordPress filesystem method.
 *
 * @package W3TC
 */

/**
 * Automatic conversion runs while an attachment is being uploaded. It must not
 * end the upload request when the filesystem needs credentials (GitHub #646),
 * while the AJAX conversion actions keep rejecting a request without credentials.
 *
 * @since X.X.X
 */
class ImageService_Auto_Convert_Filesystem_Test extends WP_UnitTestCase {

	/**
	 * Image Service settings before the test.
	 *
	 * @var array
	 */
	private $original_settings = array();

	/**
	 * Enables auto-convert and makes die handlers throw instead of exiting.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$config                   = \W3TC\Dispatcher::config();
		$this->original_settings  = $config->get_array( 'imageservice' );
		$settings                 = $this->original_settings;
		$settings['auto']         = 'enabled';
		$config->set( 'imageservice', $settings );

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', array( $this, 'throwing_ajax_die_handler' ) );
	}

	/**
	 * Restores settings and filters.
	 *
	 * @return void
	 */
	public function tear_down() {
		\W3TC\Dispatcher::config()->set( 'imageservice', $this->original_settings );

		remove_filter( 'filesystem_method', array( $this, 'force_ftp_filesystem' ) );
		remove_filter( 'filesystem_method', array( $this, 'force_direct_filesystem' ) );
		remove_filter( 'wp_doing_ajax', '__return_true' );
		remove_filter( 'wp_die_ajax_handler', array( $this, 'throwing_ajax_die_handler' ) );

		parent::tear_down();
	}

	/**
	 * Forces a filesystem method that needs credentials.
	 *
	 * @since X.X.X
	 *
	 * @return string
	 */
	public function force_ftp_filesystem() {
		return 'ftpext';
	}

	/**
	 * Forces the direct filesystem method.
	 *
	 * @since X.X.X
	 *
	 * @return string
	 */
	public function force_direct_filesystem() {
		return 'direct';
	}

	/**
	 * Turns the AJAX die handler into an exception so the runner stays up.
	 *
	 * @since X.X.X
	 *
	 * @return callable
	 */
	public function throwing_ajax_die_handler() {
		return static function ( $message = '' ) {
			throw new WPDieException( is_scalar( $message ) ? (string) $message : wp_json_encode( $message ) );
		};
	}

	/**
	 * Creates an attachment post.
	 *
	 * @since X.X.X
	 *
	 * @param string $mime_type MIME type.
	 *
	 * @return int
	 */
	private function attachment( $mime_type ) {
		return self::factory()->post->create(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => $mime_type,
				'post_status'    => 'inherit',
			)
		);
	}

	/**
	 * Creates an image attachment backed by a real file.
	 *
	 * @since X.X.X
	 *
	 * @return int
	 */
	private function image_upload() {
		$file = DIR_TESTDATA . '/images/test-image.jpg';

		return self::factory()->attachment->create_upload_object( $file );
	}

	/**
	 * An image upload completes when the filesystem method needs credentials.
	 *
	 * @since X.X.X
	 *
	 * @return void
	 */
	public function test_auto_convert_does_not_abort_upload_without_direct_filesystem() {
		add_filter( 'filesystem_method', array( $this, 'force_ftp_filesystem' ) );

		$admin = new \W3TC\Extension_ImageService_Plugin_Admin();

		// Control: a non-image attachment returns before any filesystem check.
		$checks = 0;
		$count  = static function ( $method ) use ( &$checks ) {
			++$checks;
			return $method;
		};
		add_filter( 'filesystem_method', $count );
		$admin->auto_convert( $this->attachment( 'text/plain' ) );
		remove_filter( 'filesystem_method', $count );
		$this->assertSame( 0, $checks, 'a non-image attachment must not touch the filesystem' );

		$image = $this->image_upload();

		ob_start();
		try {
			$admin->auto_convert( $image );
			ob_end_clean();
		} catch ( WPDieException $aborted ) {
			$response = ob_get_clean();
			$this->fail( 'Automatic conversion aborted the upload. Response: ' . $response . ' ' . $aborted->getMessage() );
		}

		$this->assertSame( 'image/jpeg', get_post_mime_type( $image ) );
		$this->assertEmpty( get_post_meta( $image, 'w3tc_imageservice', true ), 'nothing was submitted for conversion' );
	}

	/**
	 * With a usable filesystem, auto-convert still submits the image.
	 *
	 * @since X.X.X
	 *
	 * @return void
	 */
	public function test_auto_convert_submits_image_with_direct_filesystem() {
		add_filter( 'filesystem_method', array( $this, 'force_direct_filesystem' ) );

		$requests = 0;
		$stub     = static function ( $preempt ) use ( &$requests ) {
			++$requests;
			return new WP_Error( 'stubbed', 'No network in tests.' );
		};
		add_filter( 'pre_http_request', $stub );

		$image = $this->image_upload();

		ob_start();
		try {
			( new \W3TC\Extension_ImageService_Plugin_Admin() )->auto_convert( $image );
		} catch ( WPDieException $ignored ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			unset( $ignored );
		}
		ob_end_clean();
		remove_filter( 'pre_http_request', $stub );

		$this->assertGreaterThan( 0, $requests, 'the image was submitted to the Image Service API' );
	}

	/**
	 * The filesystem helper reports access without sending a response.
	 *
	 * @since X.X.X
	 *
	 * @return void
	 */
	public function test_can_connect_filesystem_reports_access_without_a_response() {
		add_filter( 'filesystem_method', array( $this, 'force_direct_filesystem' ) );
		$this->assertTrue( \W3TC\Util_WpFile::can_connect_filesystem() );
		remove_filter( 'filesystem_method', array( $this, 'force_direct_filesystem' ) );

		add_filter( 'filesystem_method', array( $this, 'force_ftp_filesystem' ) );

		ob_start();
		try {
			$can_connect = \W3TC\Util_WpFile::can_connect_filesystem();
			ob_end_clean();
		} catch ( WPDieException $aborted ) {
			ob_end_clean();
			$this->fail( 'The helper sent a response: ' . $aborted->getMessage() );
		}

		$this->assertFalse( $can_connect );
	}

	/**
	 * The AJAX credential check still rejects a request without credentials.
	 *
	 * @since X.X.X
	 *
	 * @return void
	 */
	public function test_ajax_check_credentials_still_rejects_without_credentials() {
		add_filter( 'filesystem_method', array( $this, 'force_ftp_filesystem' ) );

		$rejected = false;

		ob_start();
		try {
			\W3TC\Util_WpFile::ajax_check_credentials();
		} catch ( WPDieException $aborted ) {
			$rejected = true;
		}
		$response = ob_get_clean();

		$this->assertTrue( $rejected, 'The AJAX credential check must reject a request without credentials.' );
		$this->assertStringContainsString( 'Unable to connect to the filesystem', $response );
	}
}
