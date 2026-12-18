<?php
/**
 * Regression test: the Apache Public-Key-Pins header carries the configured pins.
 *
 * @package W3TC
 */

declare( strict_types = 1 );

use W3TC\BrowserCache_Environment;
use W3TC\Config;

/**
 * Apache HPKP header test (ENG3-5172).
 */
class W3tc_Browsercache_Apache_Pkp_Test extends WP_UnitTestCase {
	/**
	 * The Apache rule quotes the whole value and contains both pins, not the literal text `$pin`.
	 *
	 * @return void
	 */
	public function test_apache_hpkp_rule_uses_the_configured_pins() {
		$config = new Config();
		$config->set( 'browsercache.enabled', true );
		$config->set( 'browsercache.security.pkp', true );
		$config->set( 'browsercache.security.pkp.pin', 'abc123pin' );
		$config->set( 'browsercache.security.pkp.pin.backup', 'def456bak' );
		$config->set( 'browsercache.security.pkp.extra', 'maxage' );
		$config->set( 'browsercache.security.pkp.report.only', '0' );
		$config->set( 'browsercache.security.pkp.report.url', 'https://example.test/report' );
		$config->set( 'browsercache.other.lifetime', 31536000 );

		$apache = $this->apache_rules( $config );

		$this->assertStringContainsString(
			'Header set Public-Key-Pins "pin-sha256=\"abc123pin\"; pin-sha256=\"def456bak\"; max-age=31536000; report-uri=\"https://example.test/report\""',
			$apache
		);
		$this->assertStringNotContainsString( '$pin', $apache );
	}

	/**
	 * The report-only variant uses the same quoting.
	 *
	 * @return void
	 */
	public function test_apache_hpkp_report_only_rule_is_one_quoted_value() {
		$config = new Config();
		$config->set( 'browsercache.enabled', true );
		$config->set( 'browsercache.security.pkp', true );
		$config->set( 'browsercache.security.pkp.pin', 'abc123pin' );
		$config->set( 'browsercache.security.pkp.pin.backup', 'def456bak' );
		$config->set( 'browsercache.security.pkp.extra', 'maxageinc' );
		$config->set( 'browsercache.security.pkp.report.only', '1' );
		$config->set( 'browsercache.other.lifetime', 3600 );

		$apache = $this->apache_rules( $config );

		$this->assertStringContainsString(
			'Header set Public-Key-Pins-Report-Only "pin-sha256=\"abc123pin\"; pin-sha256=\"def456bak\"; max-age=3600; includeSubDomains"',
			$apache
		);
	}

	/**
	 * @param Config $config Config.
	 * @return string
	 */
	private function apache_rules( Config $config ) {
		$env    = new BrowserCache_Environment();
		$method = new ReflectionMethod( $env, 'rules_cache_generate_apache' );
		$method->setAccessible( true );
		return $method->invoke( $env, $config );
	}
}
