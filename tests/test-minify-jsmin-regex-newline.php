<?php
/**
 * File: test-minify-jsmin-regex-newline.php
 *
 * Regression tests for JSMin newline handling after regex literals.
 *
 * @package    W3TC
 * @subpackage W3TC/tests
 * @since      X.X.X
 */

declare( strict_types = 1 );

/**
 * Class: W3tc_Minify_Jsmin_Regex_Newline_Test
 *
 * @since X.X.X
 */
class W3tc_Minify_Jsmin_Regex_Newline_Test extends WP_UnitTestCase {

	/**
	 * Regex literal without a semicolon followed by a newline and `if` keeps the separator.
	 *
	 * @since X.X.X
	 *
	 * @return void
	 */
	public function test_regex_literal_followed_by_newline_and_if_keeps_separator() {
		$cases = array(
			'newline before if'           => array(
				"var reParamSearch = /([?&])_=[^&]*/\nif (true) {}",
				"var reParamSearch=/([?&])_=[^&]*/\nif(true){}",
			),
			'trailing spaces before if'   => array(
				"var reParamSearch = /([?&])_=[^&]*/   \nif (true) {}",
				"var reParamSearch=/([?&])_=[^&]*/\nif(true){}",
			),
			'crlf and indent before if'   => array(
				"var reParamSearch = /([?&])_=[^&]*/\r\n    if (true) {}",
				"var reParamSearch=/([?&])_=[^&]*/\nif(true){}",
			),
			'line comment before if'      => array(
				"var reParamSearch = /([?&])_=[^&]*/ // comment\nif (true) {}",
				"var reParamSearch=/([?&])_=[^&]*/\nif(true){}",
			),
			'newline before var no semi'  => array(
				"var reParamSearch = /([?&])_=[^&]*/\nvar ok = 1;",
				"var reParamSearch=/([?&])_=[^&]*/\nvar ok=1;",
			),
			'newline before unary bang'   => array(
				"var re = /foo/\n!function(){}();",
				"var re=/foo/\n!function(){}();",
			),
		);

		foreach ( $cases as $label => $pair ) {
			list( $source, $expected ) = $pair;
			$actual                    = \W3TCL\Minify\JSMin::minify( $source );
			$this->assertSame( $expected, $actual, $label );
		}
	}

	/**
	 * Semicolon-terminated regexes, flagged regexes, and division remain valid.
	 *
	 * @since X.X.X
	 *
	 * @return void
	 */
	public function test_regex_controls_and_division_remain_valid() {
		$cases = array(
			'semicolon before if'         => array(
				"var reParamSearch = /([?&])_=[^&]*/;\nif (true) {}",
				'var reParamSearch=/([?&])_=[^&]*/;if(true){}',
			),
			'compact semicolon before if' => array(
				"var reParamSearch=/([?&])_=[^&]*/;\nif(true){}",
				'var reParamSearch=/([?&])_=[^&]*/;if(true){}',
			),
			'semicolon before var'        => array(
				"var reParamSearch=/([?&])_=[^&]*/;\nvar ok=1;",
				'var reParamSearch=/([?&])_=[^&]*/;var ok=1;',
			),
			'regex with flags before if'  => array(
				"var re = /foo/gi\nif (true) {}",
				"var re=/foo/gi\nif(true){}",
			),
			'division before newline'     => array(
				"var x = a /\nb;",
				"var x=a/\nb;",
			),
			'newline then division is not a regex' => array(
				"var a = b\n/ 2;",
				'var a=b/2;',
			),
		);

		foreach ( $cases as $label => $pair ) {
			list( $source, $expected ) = $pair;
			$actual                    = \W3TCL\Minify\JSMin::minify( $source );
			$this->assertSame( $expected, $actual, $label );
		}
	}
}
