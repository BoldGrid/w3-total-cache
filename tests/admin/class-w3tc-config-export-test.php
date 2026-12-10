<?php
/**
 * Regression tests for settings export response headers.
 *
 * @package W3TC
 * @since X.X.X
 */

namespace W3TC {
	if ( ! \function_exists( __NAMESPACE__ . '\\header' ) ) {
		/**
		 * Captures headers sent from W3TC namespace during export tests and stops before die().
		 *
		 * @since X.X.X
		 *
		 * @param string $header        Header line.
		 * @param bool   $replace       Unused.
		 * @param int    $response_code Unused.
		 * @return void
		 * @throws \RuntimeException When the export disposition header is sent.
		 */
		function header( $header, $replace = true, $response_code = 0 ) {
			\W3tc_Config_Export_Test::$headers[] = $header;
			if ( \is_string( $header ) && ( false !== \stripos( $header, 'filename=' ) || \preg_match( '/[^\x20-\x7E]/', $header ) ) ) {
				throw new \RuntimeException( $header );
			}
		}
	}
}

namespace {
	/**
	 * Tests for Generic_AdminActions_Config::w3tc_config_export().
	 *
	 * @since X.X.X
	 */
	class W3tc_Config_Export_Test extends WP_UnitTestCase {
		/**
		 * Headers captured from the export action.
		 *
		 * @since X.X.X
		 *
		 * @var array
		 */
		public static $headers = array();

		/**
		 * Settings export keeps the ASCII Content-Disposition header name, expected filename, and JSON Content-Type
		 * even when a locale translates the header line.
		 *
		 * @since X.X.X
		 *
		 * @return void
		 */
		public function test_config_export_header_name_is_not_translated() {
			self::$headers     = array();
			$expected_filename = \substr( get_home_url(), \strpos( get_home_url(), '//' ) + 2 );

			add_filter( 'gettext', array( $this, 'translate_disposition' ), 10, 3 );

			try {
				( new \W3TC\Generic_AdminActions_Config() )->w3tc_config_export();
				$this->fail( 'Export did not send a Content-Disposition header.' );
			} catch ( \RuntimeException $ex ) {
				$disposition_header = $ex->getMessage();
			} finally {
				remove_filter( 'gettext', array( $this, 'translate_disposition' ), 10 );
			}

			$this->assertContains( 'Content-Type: application/json; charset=utf-8', self::$headers );
			$this->assertContains( 'X-Content-Type-Options: nosniff', self::$headers );
			$this->assertSame(
				\sprintf( 'Content-Disposition: attachment; filename=%s.json', $expected_filename ),
				$disposition_header
			);
			$this->assertSame( 0, \preg_match( '/[^\x20-\x7E]/', $disposition_header ) );
		}

		/**
		 * Simulates a locale that translates the Content-Disposition header string.
		 *
		 * @since X.X.X
		 *
		 * @param string $translation Current translation.
		 * @param string $text        Original string.
		 * @param string $domain      Text domain.
		 * @return string
		 */
		public function translate_disposition( $translation, $text, $domain ) {
			if ( 'w3-total-cache' === $domain && false !== \strpos( (string) $text, 'Content-Disposition:' ) ) {
				return 'Размещение: attachment; filename=%1$s.json';
			}

			return $translation;
		}
	}
}
