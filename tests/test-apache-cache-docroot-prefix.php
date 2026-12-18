<?php
/**
 * Apache page cache rules must not repeat the document root for a cache directory outside ABSPATH.
 *
 * @package W3TC\Tests
 */

use W3TC\PgCache_Environment;
use W3TC\Util_Environment;
use W3TC\Util_Rule;

/**
 * Regression tests for PgCache_Environment::apache_cache_uri_path() (ENG3-4955).
 *
 * ENG3-4955: WordPress lives in <docroot>/wp and wp-content outside ABSPATH. Apache expands
 * %{DOCUMENT_ROOT} to the server docroot, so the cache path must be relative to that root.
 */
class Apache_Cache_Docroot_Prefix_Test extends WP_UnitTestCase {
	/**
	 * Server DOCUMENT_ROOT before the test.
	 *
	 * @var string|null
	 */
	private $document_root = null;

	/**
	 * Save the server docroot and set a Bedrock-style one.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->document_root = isset( $_SERVER['DOCUMENT_ROOT'] ) ? wp_unslash( $_SERVER['DOCUMENT_ROOT'] ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$_SERVER['DOCUMENT_ROOT'] = '/var/www/shared/web';
	}

	/**
	 * Restore the server docroot and drop the subdomain variable used by one test.
	 *
	 * @return void
	 */
	public function tear_down() {
		if ( null === $this->document_root ) {
			unset( $_SERVER['DOCUMENT_ROOT'] );
		} else {
			$_SERVER['DOCUMENT_ROOT'] = $this->document_root;
		}
		unset( $_SERVER['SUBDOMAIN_DOCUMENT_ROOT'] );

		parent::tear_down();
	}

	/**
	 * A cache directory under the server docroot but outside ABSPATH gives a docroot-relative web path.
	 *
	 * The RewriteCond then uses %{DOCUMENT_ROOT}/app/cache/page_enhanced with no repeated root.
	 *
	 * @return void
	 */
	public function test_cache_outside_abspath_is_relative_to_server_docroot() {
		$env  = new PgCache_Environment();
		$path = $env->apache_cache_uri_path( '/var/www/shared/web/app/cache/page_enhanced' );

		$this->assertSame( '/app/cache/page_enhanced', $path );
	}

	/**
	 * The composed RewriteCond does not repeat the server docroot.
	 *
	 * @return void
	 */
	public function test_rewrite_cond_does_not_double_document_root() {
		$env  = new PgCache_Environment();
		$doc  = Util_Rule::apache_docroot_variable();
		$path = $env->apache_cache_uri_path( '/var/www/shared/web/app/cache/page_enhanced' );

		$rule = 'RewriteCond "' . $doc . $path . '/%{HTTP_HOST}/%{REQUEST_URI}/_index.html" -f';

		$this->assertSame(
			'RewriteCond "%{DOCUMENT_ROOT}/app/cache/page_enhanced/%{HTTP_HOST}/%{REQUEST_URI}/_index.html" -f',
			$rule
		);
		$this->assertStringNotContainsString( '/var/www/shared/web', $rule );
	}

	/**
	 * The subdomain docroot variable is the one stripped when it is the rule's variable.
	 *
	 * @return void
	 */
	public function test_subdomain_document_root_variable_is_stripped() {
		$_SERVER['SUBDOMAIN_DOCUMENT_ROOT'] = '/var/www/shared/web';
		$_SERVER['DOCUMENT_ROOT']           = '/var/www/shared/other';

		$env  = new PgCache_Environment();
		$doc  = Util_Rule::apache_docroot_variable();
		$path = $env->apache_cache_uri_path( '/var/www/shared/web/app/cache/page_enhanced' );

		$this->assertSame( '%{ENV:SUBDOMAIN_DOCUMENT_ROOT}', $doc );
		$this->assertSame( '/app/cache/page_enhanced', $path );
	}

	/**
	 * A cache directory inside a normal ABSPATH install still yields a web path with no doubled root.
	 *
	 * Control case, unchanged by the fix.
	 *
	 * @return void
	 */
	public function test_cache_inside_abspath_has_no_doubled_root() {
		$env       = new PgCache_Environment();
		$cache_dir = Util_Environment::normalize_path( W3TC_CACHE_PAGE_ENHANCED_DIR );
		$abspath   = untrailingslashit( realpath( ABSPATH ) );

		$path = $env->apache_cache_uri_path( $cache_dir );

		$expected = Util_Environment::url_to_uri( network_site_url( '/' ) ) . substr( $cache_dir, strlen( $abspath ) );
		$this->assertSame( $expected, $path );
		$this->assertStringNotContainsString( '/var/www/shared/web', $path );
	}
}
