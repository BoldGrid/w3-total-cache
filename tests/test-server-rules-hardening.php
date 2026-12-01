<?php
/**
 * Standalone regression test for two server-config hardening fixes:
 *
 *  - rt9-30: Util_Environment::safe_simplexml_load_string() parses XML with
 *    XXE protections (external entities are not expanded), so the sitemap /
 *    Azure-MI XML parsers cannot be coerced into local-file disclosure.
 *  - rt9-32: the vendored lib/S3Compatible.php XML parser is hardened with
 *    the same LIBXML_NONET + entity-loader guard (asserted at source level,
 *    since the call is buried in the request/response flow).
 *  - rt9-209: Util_Rule::is_valid_custom_rules_path() constrains the admin
 *    `config.path` value so the nginx / LiteSpeed rules file cannot be
 *    written to an arbitrary location (e.g. a .php payload in the docroot,
 *    an extensionless /etc/cron.d target, or a server-wide .conf include),
 *    while still allowing .conf paths inside ABSPATH, the site root, the
 *    cache directory or a W3TC_CONFIG_PATH_ALLOWED_DIRS directory.
 *
 * Run with: php tests/test-server-rules-hardening.php
 *
 * Exit code 0 = all pass, non-zero = failures.
 *
 * @package W3TC\Tests
 * @since   2.10.0
 */

// Only run when invoked directly; bail under PHPUnit auto-discovery.
if ( realpath( __FILE__ ) !== realpath( $_SERVER['SCRIPT_FILENAME'] ?? '' ) ) {
	return;
}

require_once \dirname( __DIR__ ) . '/Util_Reflection.php';

$srh_pass  = 0;
$srh_fail  = 0;
$srh_cases = array();

/**
 * Registers a test result.
 *
 * @param string $label       Human-readable description.
 * @param bool   $expectation Condition that should hold.
 * @param string $detail      Optional failure context.
 */
function srh_assert( string $label, bool $expectation, string $detail = '' ): void {
	global $srh_pass, $srh_fail, $srh_cases;
	if ( $expectation ) {
		$srh_cases[] = array( 'PASS', $label );
		++$srh_pass;
	} else {
		$srh_cases[] = array( 'FAIL', $label . ( $detail ? " | $detail" : '' ) );
		++$srh_fail;
	}
}

/**
 * Load the real classes under test. Both are plain `namespace W3TC` class
 * definitions with no load-time side effects; the methods exercised here
 * touch only PHP built-ins (libxml/simplexml) and Util_Environment::normalize_path.
 */
require_once __DIR__ . '/../Util_Environment.php';
require_once __DIR__ . '/../Util_Rule.php';

/**
 * ---------------------------------------------------------------------------
 * RT9-30 — safe_simplexml_load_string() XXE protections.
 * ---------------------------------------------------------------------------
 */

// Valid XML parses into a usable SimpleXMLElement.
$valid = \W3TC\Util_Environment::safe_simplexml_load_string(
	'<?xml version="1.0"?><urlset><url><loc>https://example.com/a</loc></url></urlset>'
);
srh_assert(
	'[1] well-formed sitemap XML parses',
	$valid instanceof \SimpleXMLElement && 'https://example.com/a' === (string) $valid->url->loc,
	'got ' . var_export( $valid, true )
);

/**
 * XXE: an external-entity reference to a local secret file must NOT expand to
 * the file's contents. Proves external entities are not resolved.
 */
$secret_path = sys_get_temp_dir() . '/w3tc_xxe_' . getmypid() . '_' . bin2hex( random_bytes( 4 ) ) . '.txt';
file_put_contents( $secret_path, 'XXE_SECRET_SENTINEL_8675309' );
$xxe_payload = '<?xml version="1.0"?>'
	. '<!DOCTYPE r [ <!ENTITY xxe SYSTEM "file://' . $secret_path . '"> ]>'
	. '<r>&xxe;</r>';
$xxe_result = \W3TC\Util_Environment::safe_simplexml_load_string( $xxe_payload );
$xxe_string = ( $xxe_result instanceof \SimpleXMLElement ) ? (string) $xxe_result : '';
srh_assert(
	'[2] external-entity (file://) is NOT expanded — no local-file disclosure',
	false === strpos( $xxe_string, 'XXE_SECRET_SENTINEL' ),
	'parsed content leaked the file: "' . $xxe_string . '"'
);
unlink( $secret_path );

// Empty / non-string input returns false without warnings.
srh_assert( '[3] empty string returns false', false === \W3TC\Util_Environment::safe_simplexml_load_string( '' ) );
srh_assert( '[4] non-string input returns false', false === \W3TC\Util_Environment::safe_simplexml_load_string( null ) );

// Malformed XML returns false (errors suppressed, no fatal).
srh_assert(
	'[5] malformed XML returns false (errors suppressed)',
	false === \W3TC\Util_Environment::safe_simplexml_load_string( '<r><unclosed>' )
);

// The libxml error state is restored to the caller's prior setting.
$before = libxml_use_internal_errors( false );
\W3TC\Util_Environment::safe_simplexml_load_string( '<r>ok</r>' );
$after = libxml_use_internal_errors( $before );
srh_assert(
	'[6] caller libxml_use_internal_errors state is restored',
	false === $after,
	'expected restored state false, got ' . var_export( $after, true )
);

/**
 * ---------------------------------------------------------------------------
 * RT9-209 — is_valid_custom_rules_path() containment.
 * ---------------------------------------------------------------------------
 */

$srh_options = array(
	'home'    => 'http://example.com',
	'siteurl' => 'http://example.com',
);

if ( ! \function_exists( 'get_option' ) ) {
	/**
	 * Minimal get_option() stub backed by $srh_options.
	 *
	 * @param string $name Option name.
	 *
	 * @return mixed
	 */
	function get_option( $name ) {
		global $srh_options;
		return $srh_options[ $name ] ?? false;
	}
}

if ( ! \function_exists( 'set_url_scheme' ) ) {
	/**
	 * Minimal set_url_scheme() stub.
	 *
	 * @param string $url    URL.
	 * @param string $scheme Scheme, ignored.
	 *
	 * @return string
	 */
	function set_url_scheme( $url, $scheme = null ) {
		return (string) $url;
	}
}

if ( ! \function_exists( 'trailingslashit' ) ) {
	/**
	 * Minimal trailingslashit() stub.
	 *
	 * @param string $value Value.
	 *
	 * @return string
	 */
	function trailingslashit( $value ) {
		return rtrim( $value, '/\\' ) . '/';
	}
}

$srh_root = sys_get_temp_dir() . '/w3tc_srh_' . getmypid() . '_' . bin2hex( random_bytes( 4 ) );
mkdir( $srh_root . '/site/wp-content/cache', 0700, true );
define( 'ABSPATH', $srh_root . '/site/' );
define( 'W3TC_CACHE_DIR', $srh_root . '/site/wp-content/cache' );

$ref = new \ReflectionMethod( '\W3TC\Util_Rule', 'is_valid_custom_rules_path' );
\W3TC\Util_Reflection::set_accessible( $ref );
$valid_path = function ( $p ) use ( $ref ) {
	return (bool) $ref->invoke( null, $p );
};

// Accept: legitimate .conf rules files inside the site or cache directory.
srh_assert( '[7] accepts default-style nginx.conf', true === $valid_path( ABSPATH . 'nginx.conf' ) );
srh_assert( '[8] accepts .conf inside the cache directory', true === $valid_path( W3TC_CACHE_DIR . '/nginx.conf' ) );
srh_assert( '[9] accepts uppercase .CONF extension', true === $valid_path( ABSPATH . 'W3TC.CONF' ) );

// Reject: the documented write-to-RCE targets.
srh_assert( '[10] rejects .php payload in docroot', false === $valid_path( ABSPATH . 'wp-content/shell.php' ) );
srh_assert( '[11] rejects extensionless /etc/cron.d target', false === $valid_path( '/etc/cron.d/pwn' ) );
srh_assert( '[12] rejects /etc/sudoers', false === $valid_path( '/etc/sudoers' ) );
srh_assert( '[13] rejects path traversal sequence', false === $valid_path( ABSPATH . '../../etc/cron.d/x.conf' ) );
srh_assert( '[14] rejects null-byte truncation (shell.php\\0.conf)', false === $valid_path( ABSPATH . "shell.php\0.conf" ) );
srh_assert( '[15] rejects empty value (falls back to default)', false === $valid_path( '' ) );
srh_assert( '[16] rejects non-string value', false === $valid_path( array( 'x' ) ) );
srh_assert( '[16a] rejects external include path /etc/nginx/conf.d/w3tc.conf', false === $valid_path( '/etc/nginx/conf.d/w3tc.conf' ) );
srh_assert( '[16b] rejects .conf outside the site tree', false === $valid_path( $srh_root . '/outside.conf' ) );

// WordPress in its own subdirectory: the site root sits above ABSPATH.
mkdir( $srh_root . '/project/web/wp/wp-admin', 0700, true );
mkdir( $srh_root . '/project/nginx', 0700 );
$srh_options['siteurl']     = 'http://example.com/wp';
$srh_script_filename        = $_SERVER['SCRIPT_FILENAME'];
$_SERVER['SCRIPT_FILENAME'] = $srh_root . '/project/web/wp/wp-admin/admin.php';

srh_assert( '[16c] accepts .conf in the site root above the WordPress directory', true === $valid_path( $srh_root . '/project/web/nginx.conf' ) );
srh_assert( '[16d] rejects .conf above the site root', false === $valid_path( $srh_root . '/project/nginx/w3tc.conf' ) );

define( 'W3TC_CONFIG_PATH_ALLOWED_DIRS', array( $srh_root . '/project/nginx' ) );

srh_assert( '[16e] accepts .conf in a W3TC_CONFIG_PATH_ALLOWED_DIRS directory', true === $valid_path( $srh_root . '/project/nginx/w3tc.conf' ) );
srh_assert( '[16f] still rejects .conf outside every allowed directory', false === $valid_path( $srh_root . '/outside.conf' ) );

$_SERVER['SCRIPT_FILENAME'] = $srh_script_filename;
rmdir( $srh_root . '/project/nginx' );
rmdir( $srh_root . '/project/web/wp/wp-admin' );
rmdir( $srh_root . '/project/web/wp' );
rmdir( $srh_root . '/project/web' );
rmdir( $srh_root . '/project' );

rmdir( W3TC_CACHE_DIR );
rmdir( $srh_root . '/site/wp-content' );
rmdir( $srh_root . '/site' );
rmdir( $srh_root );

/**
 * ---------------------------------------------------------------------------
 * RT9-32 — vendored S3Compatible XML parser hardened (source-level guard).
 * The call is buried in the cURL request/response flow, so we assert the
 * hardening is present in source rather than constructing a full S3 response.
 * ---------------------------------------------------------------------------
 */

$s3_src = file_get_contents( __DIR__ . '/../lib/S3Compatible.php' );

srh_assert(
	'[17] S3Compatible simplexml call passes LIBXML_NONET',
	(bool) preg_match( '/simplexml_load_string\([^;]*LIBXML_NONET/', $s3_src ),
	'expected LIBXML_NONET on the S3 XML parse'
);
srh_assert(
	'[18] S3Compatible has no unhardened simplexml_load_string',
	! preg_match( '/simplexml_load_string\(\s*\$this->response->body\s*\)/', $s3_src ),
	'a bare simplexml_load_string($this->response->body) remains'
);

/**
 * ---------------------------------------------------------------------------
 * Report.
 * ---------------------------------------------------------------------------
 */

echo "\n  Server-config hardening regression (rt9-30 XXE, rt9-209 config.path)\n";
echo '  ' . str_repeat( '-', 70 ) . "\n";
foreach ( $srh_cases as $case ) {
	$mark = 'PASS' === $case[0] ? "\033[32m✔\033[0m" : "\033[31m✗\033[0m";
	printf( "  %s  %-66s %s\n", $mark, $case[1], $case[0] );
}
echo "\n  Total: " . ( $srh_pass + $srh_fail )
	. "  Passed: \033[32m{$srh_pass}\033[0m  Failed: \033[31m{$srh_fail}\033[0m\n\n";

exit( $srh_fail > 0 ? 1 : 0 );
