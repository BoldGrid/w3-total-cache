<?php
/**
 * File: Minify_Environment_LiteSpeed.php
 *
 * @package W3TC
 */

namespace W3TC;

/**
 * Class Minify_Environment
 *
 * phpcs:disable Squiz.Strings.DoubleQuoteUsage.NotRequired
 * phpcs:disable WordPress.WP.AlternativeFunctions
 */
class Minify_Environment {
	/**
	 * Constructor for the Minify_Environment class.
	 *
	 * Adds necessary filters during initialization.
	 *
	 * @return void
	 */
	public function __construct() {
		add_filter( 'w3tc_browsercache_rules_section', array( $this, 'w3tc_browsercache_rules_section' ), 10, 3 );
	}

	/**
	 * Fixes issues related to the WordPress admin area requests.
	 *
	 * @param Config $w3tc_config           W3TC Config containing Minify settings.
	 * @param bool   $force_all_checks Whether to force all checks regardless of configuration state.
	 *
	 * @return void
	 *
	 * @throws \Util_Environment_Exceptions If configuration or folder-related errors occur.
	 */
	public function fix_on_wpadmin_request( $w3tc_config, $force_all_checks ) {
		$exs            = new Util_Environment_Exceptions();
		$minify_enabled = $w3tc_config->get_boolean( 'minify.enabled' );
		$w3tc_engine    = $w3tc_config->get_string( 'minify.engine' );
		$rewrite        = $w3tc_config->get_boolean( 'minify.rewrite' );

		$this->fix_folders( $w3tc_config, $exs );

		if ( $w3tc_config->get_boolean( 'config.check' ) || $force_all_checks ) {
			if ( $minify_enabled && Util_Rule::can_check_rules() && $rewrite ) {
				$this->rules_core_add( $w3tc_config, $exs );
			} else {
				$this->rules_core_remove( $exs );
			}

			if ( $minify_enabled && 'file' === $w3tc_engine ) {
				$this->rules_cache_add( $w3tc_config, $exs );
			} else {
				$this->rules_cache_remove( $exs );
			}
		}

		// if no errors so far - check if rewrite actually works.
		if ( count( $exs->exceptions() ) <= 0 ) {
			try {
				if ( $minify_enabled && $rewrite && $w3tc_config->get_boolean( 'minify.debug' ) ) {
					$this->verify_rewrite_working();
				}
			} catch ( \Exception $ex ) {
				$exs->push( $ex );
			}

			if ( $minify_enabled ) {
				$this->verify_engine_working( $w3tc_config, $exs );
			}
		}

		if ( count( $exs->exceptions() ) > 0 ) {
			throw $exs;
		}
	}

	/**
	 * Handles configuration adjustments triggered by events.
	 *
	 * @param Config $w3tc_config     W3TC Config containing Minify settings.
	 * @param string $event      The event that triggered this function.
	 * @param Config $old_config Optional previous W3TC Config for comparison.
	 *
	 * @return void
	 */
	public function fix_on_event( $w3tc_config, $event, $old_config = null ) {
		$minify_enabled = $w3tc_config->get_boolean( 'minify.enabled' );
		$w3tc_engine    = $w3tc_config->get_string( 'minify.engine' );

		// Schedules events.
		if ( $minify_enabled && ( 'file' === $w3tc_engine || 'file_generic' === $w3tc_engine ) ) {
			$new_interval = $w3tc_config->get_integer( 'minify.file.gc' );
			$old_interval = $old_config ? $old_config->get_integer( 'minify.file.gc' ) : -1;

			if ( null !== $old_config && $new_interval !== $old_interval ) {
				$this->unschedule_gc();
			}

			if ( ! wp_next_scheduled( 'w3_minify_cleanup' ) ) {
				wp_schedule_event( time(), 'w3_minify_cleanup', 'w3_minify_cleanup' );
			}
		} else {
			$this->unschedule_gc();
		}
	}

	/**
	 * Executes necessary clean-up actions after the plugin is deactivated.
	 *
	 * @return void
	 *
	 * @throws \Util_Environment_Exceptions If removal of rules or unscheduling fails.
	 */
	public function fix_after_deactivation() {
		$exs = new Util_Environment_Exceptions();

		$this->rules_core_remove( $exs );
		$this->rules_cache_remove( $exs );

		$this->unschedule_gc();
		$this->unschedule_purge_wpcron();

		if ( count( $exs->exceptions() ) > 0 ) {
			throw $exs;
		}
	}

	/**
	 * Retrieves the required rewrite rules based on the current configuration.
	 *
	 * @param Config $w3tc_config W3TC Config containing Minify settings.
	 *
	 * @return array|null Array of rewrite rules or null if Minify is disabled.
	 */
	public function get_required_rules( $w3tc_config ) {
		if ( ! $w3tc_config->get_boolean( 'minify.enabled' ) ) {
			return null;
		}

		$rewrite_rules = array();
		if ( 'file' === $w3tc_config->get_string( 'minify.engine' ) ) {
			$minify_rules_cache_path = Util_Rule::get_minify_rules_cache_path();
			$rewrite_rules[]         = array(
				'filename' => $minify_rules_cache_path,
				'content'  => $this->rules_cache_generate( $w3tc_config ),
			);
		}

		$minify_rules_core_path = Util_Rule::get_minify_rules_core_path();
		$rewrite_rules[]        = array(
			'filename' => $minify_rules_core_path,
			'content'  => $this->rules_core_generate( $w3tc_config ),
			'priority' => 1000,
		);

		return $rewrite_rules;
	}

	/**
	 * Fixes folder-related issues for the Minify engine.
	 *
	 * @param Config $w3tc_config W3TC Config containing Minify settings.
	 * @param object $exs    Collection of exceptions encountered during the process.
	 *
	 * @return void
	 */
	private function fix_folders( $w3tc_config, $exs ) {
		// folder that we delete if exists and not writeable.
		if ( $w3tc_config->get_boolean( 'minify.enabled' ) && 'file' === $w3tc_config->get_string( 'minify.engine' ) ) {
			$dir = W3TC_CACHE_MINIFY_DIR;

			try {
				if ( file_exists( $dir ) && ! is_writeable( $dir ) ) {
					Util_WpFile::delete_folder(
						$dir,
						'',
						isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : ''
					);
				}
			} catch ( Util_WpFile_FilesystemRmdirException $ex ) {
				$exs->push( $ex );
			}
		}
	}

	/**
	 * Verifies that the Minify engine is working correctly.
	 *
	 * @param Config $w3tc_config W3TC Config containing Minify settings.
	 * @param object $exs    Collection of exceptions encountered during the process.
	 *
	 * @return void
	 */
	private function verify_engine_working( $w3tc_config, $exs ) {
		$minifiers_errors = array();

		if ( 'yuijs' === $w3tc_config->get_string( 'minify.js.engine' ) ) {
			$path_java = $w3tc_config->get_string( 'minify.yuijs.path.java' );
			$path_jar  = $w3tc_config->get_string( 'minify.yuijs.path.jar' );

			if ( false === Util_Java::validate( $path_java ) ) {
				$minifiers_errors[] = sprintf( 'YUI Compressor (JS): JAVA executable path was not found or is not allowed. The default minifier JSMin will be used instead.' );
			} elseif ( false === Util_Java::validate_jar( $path_jar ) ) {
				$minifiers_errors[] = sprintf( 'YUI Compressor (JS): JAR file path was not found or is not allowed. The default minifier JSMin will be used instead.' );
			}
		}

		if ( 'yuicss' === $w3tc_config->get_string( 'minify.css.engine' ) ) {
			$path_java = $w3tc_config->get_string( 'minify.yuicss.path.java' );
			$path_jar  = $w3tc_config->get_string( 'minify.yuicss.path.jar' );

			if ( false === Util_Java::validate( $path_java ) ) {
				$minifiers_errors[] = sprintf( 'YUI Compressor (CSS): JAVA executable path was not found or is not allowed. The default CSS minifier will be used instead.' );
			} elseif ( false === Util_Java::validate_jar( $path_jar ) ) {
				$minifiers_errors[] = sprintf( 'YUI Compressor (CSS): JAR file path was not found or is not allowed. The default CSS minifier will be used instead.' );
			}
		}

		if ( 'ccjs' === $w3tc_config->get_string( 'minify.js.engine' ) ) {
			$path_java = $w3tc_config->get_string( 'minify.ccjs.path.java' );
			$path_jar  = $w3tc_config->get_string( 'minify.ccjs.path.jar' );

			if ( false === Util_Java::validate( $path_java ) ) {
				$minifiers_errors[] = sprintf( 'Closure Compiler: JAVA executable path was not found or is not allowed. The default minifier JSMin will be used instead.' );
			} elseif ( false === Util_Java::validate_jar( $path_jar ) ) {
				$minifiers_errors[] = sprintf( 'Closure Compiler: JAR file path was not found or is not allowed. The default minifier JSMin will be used instead.' );
			}
		}

		if ( count( $minifiers_errors ) ) {
			$minify_error = 'The following minifiers cannot be found or are no longer working:</p><ul>';

			foreach ( $minifiers_errors as $minifiers_error ) {
				$minify_error .= '<li>' . $minifiers_error . '</li>';
			}

			$minify_error .= '</ul><p>This message will automatically disappear once the issue is resolved.';

			$exs->push( new Util_Environment_Exception( $minify_error ) );
		}
	}

	/**
	 * Verifies that URL rewriting functionality for Minify is working.
	 *
	 * @return void
	 *
	 * @throws \Util_Environment_Exception If URL rewriting fails.
	 */
	private function verify_rewrite_working() {
		$w3tc_url = Minify_Core::minified_url( wp_rand() . 'w3tc_rewrite_test.css' );

		$w3tc_result = $this->test_rewrite( $w3tc_url );
		if ( 'ok' !== $w3tc_result ) {
			$home_url = get_home_url();

			$tech_message =
				( Util_Environment::is_nginx() ? 'nginx configuration file' : '.htaccess file' ) .
				' contains rules to rewrite url ' . $w3tc_url . '. If handled by plugin, it returns "Minify OK"' .
				' message.<br/>The plugin made a request to ' . $w3tc_url . ' but received: <br />' . $w3tc_result .
				'<br />instead of "Minify OK" response. <br />';

			$error = '<strong>W3 Total Cache error:</strong>It appears Minify ' .
				'<acronym title="Uniform Resource Locator">URL</acronym> rewriting is not working. ';

			if ( Util_Environment::is_nginx() ) {
				$error .= 'Please verify that all configuration files are included in the configuration file ' .
					'(and that you have reloaded / restarted nginx).';
			} else {
				$error .= 'Please verify that the server configuration allows .htaccess';
			}

			$error .= '<br />Unfortunately minification will not function without custom rewrite rules. ' .
				'Please ask your server administrator for assistance. Also refer to <a href="' .
				Util_Ui::admin_url( 'admin.php?page=w3tc_install' ) . '">the install page</a>  for the rules for your server.';

			throw new Util_Environment_Exception(
				esc_html( $error ),
				esc_html( $tech_message )
			);
		}
	}

	/**
	 * Tests the rewrite rules by sending a request to a test Minify URL.
	 *
	 * The probe URL points at the unauthenticated `Minify_Plugin::init`
	 * handler. To stop anonymous callers from triggering the probe, we
	 * issue a one-shot capability token via
	 * {@see Minify_MinifiedFileRequestHandler::issue_probe_token()} and pass
	 * it on the request through the `X-W3TC-Minify-Probe` header. The
	 * handler will only emit `Minify OK` (or honour the `XXX.css` cache-write
	 * probe) when the token matches.
	 *
	 * @since 2.10.0 Authenticated probe via short-lived `X-W3TC-Minify-Probe` token.
	 *
	 * @param string $w3tc_url The URL to test for rewriting functionality.
	 *
	 * @return string 'ok' if successful, or an error message otherwise.
	 */
	private function test_rewrite( $w3tc_url ) {
		$w3tc_key    = sprintf( 'w3tc_rewrite_test_%s', substr( md5( $w3tc_url ), 0, 16 ) );
		$w3tc_result = get_site_transient( $w3tc_key );

		if ( 'ok' !== $w3tc_result ) {
			$probe_token = Minify_MinifiedFileRequestHandler::issue_probe_token();

			$response = Util_Http::get(
				$w3tc_url,
				array(
					'headers' => array(
						'X-W3TC-Minify-Probe' => $probe_token,
					),
				)
			);

			$is_ok = (
				! is_wp_error( $response ) &&
				200 === $response['response']['code'] &&
				'Minify OK' === trim( $response['body'] )
			);

			if ( $is_ok ) {
				$w3tc_result = 'ok';
			} elseif ( is_wp_error( $response ) ) {
				$w3tc_result = $response->get_error_message();
			} else {
				$w3tc_result = '<pre>' . print_r( $response['response'], true ) . '</pre>'; // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r
			}

			set_site_transient( $w3tc_key, $w3tc_result, 30 );
		}

		return $w3tc_result;
	}

	/**
	 * Unschedules the garbage collection event for Minify files.
	 *
	 * @return void
	 */
	private function unschedule_gc() {
		if ( wp_next_scheduled( 'w3_minify_cleanup' ) ) {
			wp_clear_scheduled_hook( 'w3_minify_cleanup' );
		}
	}

	/**
	 * Unschedules the WordPress cron event for purging Minify cache.
	 *
	 * @since 2.8.0
	 *
	 * @return void
	 */
	private function unschedule_purge_wpcron() {
		if ( wp_next_scheduled( 'w3tc_minifycache_purge_wpcron' ) ) {
			wp_clear_scheduled_hook( 'w3tc_minifycache_purge_wpcron' );
		}
	}

	/**
	 * Adds core rewrite rules for Minify.
	 *
	 * @param Config $w3tc_config W3TC Config containing Minify settings.
	 * @param object $exs    Collection of exceptions encountered during the process.
	 *
	 * @return void
	 */
	private function rules_core_add( $w3tc_config, $exs ) {
		Util_Rule::add_rules(
			$exs,
			Util_Rule::get_minify_rules_core_path(),
			$this->rules_core_generate( $w3tc_config ),
			W3TC_MARKER_BEGIN_MINIFY_CORE,
			W3TC_MARKER_END_MINIFY_CORE,
			array(
				W3TC_MARKER_BEGIN_PGCACHE_CORE     => 0,
				W3TC_MARKER_BEGIN_WORDPRESS        => 0,
				W3TC_MARKER_END_BROWSERCACHE_CACHE => strlen( W3TC_MARKER_END_BROWSERCACHE_CACHE ) + 1,
				W3TC_MARKER_END_PGCACHE_CACHE      => strlen( W3TC_MARKER_END_PGCACHE_CACHE ) + 1,
				W3TC_MARKER_END_MINIFY_CACHE       => strlen( W3TC_MARKER_END_MINIFY_CACHE ) + 1,
			)
		);
	}

	/**
	 * Removes core rewrite rules for Minify.
	 *
	 * @param object $exs Collection of exceptions encountered during the process.
	 *
	 * @return void
	 */
	private function rules_core_remove( $exs ) {
		// no need to remove rules for apache - its in cache .htaccess file.
		if ( ! Util_Environment::is_nginx() ) {
			return;
		}

		Util_Rule::remove_rules(
			$exs,
			Util_Rule::get_minify_rules_core_path(),
			W3TC_MARKER_BEGIN_MINIFY_CORE,
			W3TC_MARKER_END_MINIFY_CORE
		);
	}

	/**
	 * Generates the core rewrite rules for Minify based on the server environment.
	 *
	 * @param Config $w3tc_config W3TC Config containing Minify settings.
	 *
	 * @return string The generated rules.
	 */
	public function rules_core_generate( $w3tc_config ) {
		switch ( true ) {
			case Util_Environment::is_apache():
			case Util_Environment::is_litespeed():
				return $this->rules_core_generate_apache( $w3tc_config );

			case Util_Environment::is_nginx():
				return $this->rules_core_generate_nginx( $w3tc_config );
		}

		return '';
	}

	/**
	 * Retrieves the site URI for the current WordPress installation.
	 *
	 * @return string The relative site URI.
	 */
	private function site_uri() {
		$site_uri = rtrim( network_site_url( '', 'relative' ), '/' ) . '/';

		// There is a bug in WP where network_home_url can return a non-relative URI even though scheme is set to relative.
		if ( Util_Environment::is_url( $site_uri ) ) {
			$site_uri = wp_parse_url( $site_uri, PHP_URL_PATH );
		}

		return $site_uri;
	}

	/**
	 * Generates Apache rewrite rules for core minification functionality.
	 *
	 * @param Config $w3tc_config W3TC Config containing relevant settings.
	 *
	 * @return string Generated Apache rewrite rules.
	 */
	public function rules_core_generate_apache( $w3tc_config ) {
		$cache_uri = Util_Environment::url_to_uri( Util_Environment::filename_to_url( W3TC_CACHE_MINIFY_DIR ) ) . '/';
		$site_uri  = $this->site_uri();

		// There is a bug in WP where network_home_url can return a non-relative URI even though scheme is set to relative.
		if ( Util_Environment::is_url( $site_uri ) ) {
			$site_uri = wp_parse_url( $site_uri, PHP_URL_PATH );
		}

		$w3tc_engine  = $w3tc_config->get_string( 'minify.engine' );
		$browsercache = $w3tc_config->get_boolean( 'browsercache.enabled' );

		$brotli = (
			$browsercache &&
			$w3tc_config->get_boolean( 'browsercache.cssjs.brotli' ) &&
			! defined( 'W3TC_PAGECACHE_OUTPUT_COMPRESSION_OFF' )
		);

		$compression = (
			$browsercache &&
			$w3tc_config->get_boolean( 'browsercache.cssjs.compression' ) &&
			! defined( 'W3TC_PAGECACHE_OUTPUT_COMPRESSION_OFF' )
		);

		$rules  = '';
		$rules .= W3TC_MARKER_BEGIN_MINIFY_CORE . "\n";
		$rules .= "<IfModule mod_rewrite.c>\n";
		$rules .= "    RewriteEngine On\n";
		$rules .= "    RewriteBase " . $cache_uri . "\n";

		if ( 'file' === $w3tc_engine ) {
			if ( $brotli ) {
				$rules .= "    RewriteCond %{HTTP:Accept-Encoding} br\n";
				$rules .= "    RewriteRule .* - [E=APPEND_EXT:_br]\n";
				$rules .= "    RewriteCond %{REQUEST_FILENAME}%{ENV:APPEND_EXT} -" . ( $w3tc_config->get_boolean( 'minify.file.nfs' ) ? 'F' : 'f' ) . "\n";
				$rules .= "    RewriteRule (.*) $1%{ENV:APPEND_EXT} [L]\n";
			}

			if ( $compression ) {
				$rules .= "    RewriteCond %{HTTP:Accept-Encoding} gzip\n";
				$rules .= "    RewriteRule .* - [E=APPEND_EXT:_gzip]\n";
				$rules .= "    RewriteCond %{REQUEST_FILENAME}%{ENV:APPEND_EXT} -" . ( $w3tc_config->get_boolean( 'minify.file.nfs' ) ? 'F' : 'f' ) . "\n";
				$rules .= "    RewriteRule (.*) $1%{ENV:APPEND_EXT} [L]\n";
			}

			if ( ! $brotli && ! $compression ) {
				$rules .= "    RewriteCond %{REQUEST_FILENAME} !-f\n";
			}
		}

		$rules .= "    RewriteRule ^(.+\\.(css|js))$ {$site_uri}index.php [L]\n";
		$rules .= "</IfModule>\n";
		$rules .= W3TC_MARKER_END_MINIFY_CORE . "\n";

		return $rules;
	}

	/**
	 * Generates NGINX rewrite rules for core minification functionality.
	 *
	 * @param Config $w3tc_config W3TC Config containing relevant settings.
	 *
	 * @return string Generated NGINX rewrite rules.
	 */
	public function rules_core_generate_nginx( $w3tc_config ) {
		$cache_uri       = Util_Environment::url_to_uri( Util_Environment::filename_to_url( W3TC_CACHE_MINIFY_DIR ) ) . '/';
		$first_regex_var = '$1';

		// for subdir - need to count subdir in url.
		if ( Util_Environment::is_wpmu() && ! Util_Environment::is_wpmu_subdomain() ) {
			// take into accont case when whole subdir wpmu is installed in subdir.
			$home_uri = network_home_url( '', 'relative' );
			if ( substr( $cache_uri, 0, strlen( $home_uri ) ) === $home_uri ) {
				$cache_uri = $home_uri . '([a-z0-9]+/)?' . substr( $cache_uri, strlen( $home_uri ) );
			} else {
				$cache_uri = '(/[a-z0-9]+)?' . $cache_uri;
			}

			$first_regex_var = '$2';
		}

		$minify_uri = $this->site_uri();

		$w3tc_engine  = $w3tc_config->get_string( 'minify.engine' );
		$browsercache = $w3tc_config->get_boolean( 'browsercache.enabled' );

		$brotli = (
			$browsercache &&
			$w3tc_config->get_boolean( 'browsercache.cssjs.brotli' ) &&
			! defined( 'W3TC_PAGECACHE_OUTPUT_COMPRESSION_OFF' )
		);

		$compression = (
			$browsercache &&
			$w3tc_config->get_boolean( 'browsercache.cssjs.compression' ) &&
			! defined( 'W3TC_PAGECACHE_OUTPUT_COMPRESSION_OFF' )
		);

		$rules  = '';
		$rules .= W3TC_MARKER_BEGIN_MINIFY_CORE . "\n";

		if ( 'file' === $w3tc_engine ) {
			$rules .= "set \$w3tc_enc \"\";\n";

			if ( $brotli ) {
				$rules .= "if (\$http_accept_encoding ~ br) {\n";
				$rules .= "    set \$w3tc_enc _br;\n";
				$rules .= "}\n";
			}

			if ( $compression ) {
				$rules .= "if (\$http_accept_encoding ~ gzip) {\n";
				$rules .= "    set \$w3tc_enc _gzip;\n";
				$rules .= "}\n";
			}

			$rules .= "if (-f \$request_filename\$w3tc_enc) {\n";
			$rules .= "    rewrite (.*) $1\$w3tc_enc break;\n";
			$rules .= "}\n";
		}

		$rules .= "rewrite ^$cache_uri {$minify_uri}index.php last;\n";
		$rules .= W3TC_MARKER_END_MINIFY_CORE . "\n";

		return $rules;
	}

	/**
	 * Adds cache rules for minification.
	 *
	 * @param Config $w3tc_config W3TC Config containing relevant settings.
	 * @param array  $exs    Array of existing rules to be modified or added to.
	 *
	 * @return void
	 */
	private function rules_cache_add( $w3tc_config, $exs ) {
		$rules_path = Util_Rule::get_minify_rules_cache_path();

		Util_Rule::add_rules(
			$exs,
			$rules_path,
			$this->rules_cache_filtered( $w3tc_config, $rules_path ),
			W3TC_MARKER_BEGIN_MINIFY_CACHE,
			W3TC_MARKER_END_MINIFY_CACHE,
			array(
				W3TC_MARKER_BEGIN_PGCACHE_CACHE      => 0,
				W3TC_MARKER_BEGIN_BROWSERCACHE_CACHE => 0,
				W3TC_MARKER_BEGIN_MINIFY_CORE        => 0,
				W3TC_MARKER_BEGIN_PGCACHE_CORE       => 0,
				W3TC_MARKER_BEGIN_WORDPRESS          => 0,
			)
		);
	}

	/**
	 * Generates cache rules and applies the `w3tc_environment_get_required_rules` filter to them.
	 *
	 * Scope: the filter receives a single descriptor for this writer's file (`$rules_path`) that carries
	 * `'section' => 'minify_cache'`, plus the context `'minify_cache'` as a third argument. Callbacks may
	 * edit that descriptor's content in place or append descriptors for `$rules_path`. Appended descriptors
	 * are honored on Apache/LiteSpeed when their `filename` matches (the file is dedicated to Minify), and on
	 * nginx only when they also carry `'section' => 'minify_cache'`, because `$rules_path` is then the shared
	 * `nginx.conf` that other filter output may legitimately target. The merged result is always written
	 * between the Minify cache markers so that regenerating the block replaces it instead of duplicating it.
	 *
	 * Fallbacks to the unfiltered rules: the filter returns a non-array, removes the Minify cache
	 * descriptor (no BEGIN/END markers left), or leaves no rule content. Empty unfiltered rules
	 * (removal mode) are never filtered.
	 *
	 * @since 2.11.1
	 *
	 * @param Config       $w3tc_config W3TC Config containing relevant settings.
	 * @param string|false $rules_path  Path of the file the rules are written to.
	 *
	 * @return string Cache rules for the file at $rules_path.
	 */
	private function rules_cache_filtered( $w3tc_config, $rules_path ) {
		$unfiltered = $this->rules_cache_generate( $w3tc_config );

		if ( empty( $unfiltered ) ) {
			return $unfiltered;
		}

		$required_rules = array(
			array(
				'filename' => $rules_path,
				'section'  => 'minify_cache',
				'content'  => $unfiltered,
			),
		);

		/** This filter is documented in Root_Environment.php */
		$descriptors = apply_filters( 'w3tc_environment_get_required_rules', $required_rules, $w3tc_config, 'minify_cache' );

		if ( ! is_array( $descriptors ) ) {
			return $unfiltered;
		}

		$is_nginx = Util_Environment::is_nginx();
		$content  = array();

		foreach ( $descriptors as $descriptor ) {
			if (
				! is_array( $descriptor ) ||
				! isset( $descriptor['filename'], $descriptor['content'] ) ||
				$descriptor['filename'] !== $rules_path ||
				! is_string( $descriptor['content'] )
			) {
				continue;
			}

			if ( $is_nginx && ( ! isset( $descriptor['section'] ) || 'minify_cache' !== $descriptor['section'] ) ) {
				continue;
			}

			if ( ! isset( $descriptor['position'] ) ) {
				$content[] = $descriptor['content'];
			} elseif ( isset( $content[ $descriptor['position'] ] ) ) {
				$content[ $descriptor['position'] ] .= $descriptor['content'];
			} else {
				$content[ $descriptor['position'] ] = $descriptor['content'];
			}
		}

		$merged = implode( '', $content );

		// The Minify cache descriptor was removed or replaced without its markers.
		if ( false === strpos( $merged, W3TC_MARKER_BEGIN_MINIFY_CACHE ) || false === strpos( $merged, W3TC_MARKER_END_MINIFY_CACHE ) ) {
			return $unfiltered;
		}

		// Keep everything inside a single marker block, so add_rules() replaces it as a whole.
		$body = str_replace(
			array(
				W3TC_MARKER_BEGIN_MINIFY_CACHE . "\n",
				W3TC_MARKER_END_MINIFY_CACHE . "\n",
				W3TC_MARKER_BEGIN_MINIFY_CACHE,
				W3TC_MARKER_END_MINIFY_CACHE,
			),
			'',
			$merged
		);

		if ( '' === trim( $body ) ) {
			return $unfiltered;
		}

		if ( "\n" !== substr( $body, -1 ) ) {
			$body .= "\n";
		}

		return W3TC_MARKER_BEGIN_MINIFY_CACHE . "\n" . $body . W3TC_MARKER_END_MINIFY_CACHE . "\n";
	}

	/**
	 * Removes cache rules for minification.
	 *
	 * @param array $exs Array of existing rules to be modified or removed.
	 *
	 * @return void
	 */
	private function rules_cache_remove( $exs ) {
		// apache's cache files are not used when core rules disabled.
		if ( ! Util_Environment::is_nginx() ) {
			return;
		}

		Util_Rule::remove_rules(
			$exs,
			Util_Rule::get_minify_rules_cache_path(),
			W3TC_MARKER_BEGIN_MINIFY_CACHE,
			W3TC_MARKER_END_MINIFY_CACHE
		);
	}

	/**
	 * Generates cache rules based on the server environment.
	 *
	 * @param Config $w3tc_config W3TC Config containing relevant settings.
	 *
	 * @return string Generated cache rules.
	 */
	private function rules_cache_generate( $w3tc_config ) {
		switch ( true ) {
			case Util_Environment::is_apache():
			case Util_Environment::is_litespeed():
				return $this->rules_cache_generate_apache( $w3tc_config );

			case Util_Environment::is_nginx():
				return $this->rules_cache_generate_nginx( $w3tc_config );
		}

		return '';
	}

	/**
	 * Generates Apache cache rules for minification.
	 *
	 * @param Config $w3tc_config W3TC Config containing relevant settings.
	 *
	 * @return string Generated Apache cache rules.
	 */
	private function rules_cache_generate_apache( $w3tc_config ) {
		$browsercache  = $w3tc_config->get_boolean( 'browsercache.enabled' );
		$brotli        = ( $browsercache && $w3tc_config->get_boolean( 'browsercache.cssjs.brotli' ) );
		$compression   = ( $browsercache && $w3tc_config->get_boolean( 'browsercache.cssjs.compression' ) );
		$expires       = ( $browsercache && $w3tc_config->get_boolean( 'browsercache.cssjs.expires' ) );
		$lifetime      = ( $browsercache ? $w3tc_config->get_integer( 'browsercache.cssjs.lifetime' ) : 0 );
		$cache_control = ( $browsercache && $w3tc_config->get_boolean( 'browsercache.cssjs.cache.control' ) );
		$etag          = ( $browsercache && $w3tc_config->get_integer( 'browsercache.html.etag' ) );
		$w3tc          = ( $browsercache && $w3tc_config->get_integer( 'browsercache.cssjs.w3tc' ) );
		$compatibility = $w3tc_config->get_boolean( 'pgcache.compatibility' );

		$rules  = '';
		$rules .= W3TC_MARKER_BEGIN_MINIFY_CACHE . "\n";
		// workaround for .gzip.
		if ( $compatibility ) {
			$rules .= "Options -MultiViews\n";
		}

		if ( $etag ) {
			$rules .= "FileETag MTime Size\n";
		}

		if ( $brotli ) {
			$rules .= "<IfModule mod_mime.c>\n";
			$rules .= "    AddType text/css .css_br\n";
			$rules .= "    AddEncoding br .css_br\n";
			$rules .= "    AddType application/x-javascript .js_br\n";
			$rules .= "    AddEncoding br .js_br\n";
			$rules .= "</IfModule>\n";
			$rules .= "<IfModule mod_deflate.c>\n";
			$rules .= "    <IfModule mod_setenvif.c>\n";
			$rules .= "        SetEnvIfNoCase Request_URI \\.css_br$ no-brotli\n";
			$rules .= "        SetEnvIfNoCase Request_URI \\.js_br$ no-brotli\n";
			$rules .= "    </IfModule>\n";
			$rules .= "</IfModule>\n";
		}

		if ( $compression ) {
			$rules .= "<IfModule mod_mime.c>\n";
			$rules .= "    AddType text/css .css_gzip\n";
			$rules .= "    AddEncoding gzip .css_gzip\n";
			$rules .= "    AddType application/x-javascript .js_gzip\n";
			$rules .= "    AddEncoding gzip .js_gzip\n";
			$rules .= "</IfModule>\n";
			$rules .= "<IfModule mod_deflate.c>\n";
			$rules .= "    <IfModule mod_setenvif.c>\n";
			$rules .= "        SetEnvIfNoCase Request_URI \\.css_gzip$ no-gzip\n";
			$rules .= "        SetEnvIfNoCase Request_URI \\.js_gzip$ no-gzip\n";
			$rules .= "    </IfModule>\n";
			$rules .= "</IfModule>\n";
		}

		if ( $expires ) {
			$rules .= "<IfModule mod_expires.c>\n";
			$rules .= "    ExpiresActive On\n";
			$rules .= "    ExpiresByType text/css A" . $lifetime . "\n";
			$rules .= "    ExpiresByType application/x-javascript A" . $lifetime . "\n";
			$rules .= "</IfModule>\n";
		}

		if ( $w3tc || $brotli || $compression || $cache_control ) {
			$rules .= "<IfModule mod_headers.c>\n";

			if ( $w3tc ) {
				$rules .= "    Header set X-Powered-By \"" . Util_Environment::w3tc_header() . "\"\n";
			}

			if ( $brotli || $compression ) {
				$rules .= "    Header set Vary \"Accept-Encoding\"\n";
			}

			if ( $cache_control ) {
				$cache_policy = $w3tc_config->get_string( 'browsercache.cssjs.cache.policy' );

				switch ( $cache_policy ) {
					case 'cache':
						$rules .= "    Header set Pragma \"public\"\n";
						$rules .= "    Header set Cache-Control \"public\"\n";
						break;

					case 'cache_public_maxage':
						$rules .= "    Header set Pragma \"public\"\n";

						if ( $expires ) {
							$rules .= "    Header append Cache-Control \"public\"\n";
						} else {
							$rules .= "    Header set Cache-Control \"max-age=" . $lifetime . ", public\"\n";
						}
						break;

					case 'cache_validation':
						$rules .= "    Header set Pragma \"public\"\n";
						$rules .= "    Header set Cache-Control \"public, must-revalidate, proxy-revalidate\"\n";
						break;

					case 'cache_noproxy':
						$rules .= "    Header set Pragma \"public\"\n";
						$rules .= "    Header set Cache-Control \"private, must-revalidate\"\n";
						break;

					case 'cache_maxage':
						$rules .= "    Header set Pragma \"public\"\n";

						if ( $expires ) {
							$rules .= "    Header append Cache-Control \"public, must-revalidate, proxy-revalidate\"\n";
						} else {
							$rules .= "    Header set Cache-Control \"max-age=" . $lifetime . ", public, must-revalidate, proxy-revalidate\"\n";
						}
						break;

					case 'no_cache':
						$rules .= "    Header set Pragma \"no-cache\"\n";
						$rules .= "    Header set Cache-Control \"max-age=0, private, no-store, no-cache, must-revalidate\"\n";
						break;

					case 'no_store':
						$rules .= "    Header set Pragma \"no-store\"\n";
						$rules .= "    Header set Cache-Control \"no-store\"\n";
						break;

					case 'cache_immutable':
						$rules .= "    Header set Pragma \"public\"\n";
						$rules .= "    Header set Cache-Control \"public, max-age=" . $lifetime . ", immutable\"\n";
						break;

					case 'cache_immutable_nomaxage':
						$rules .= "    Header set Pragma \"public\"\n";
						$rules .= "    Header set Cache-Control \"public, immutable\"\n";
						break;
				}
			}

			$rules .= "</IfModule>\n";
		}

		$rules .= W3TC_MARKER_END_MINIFY_CACHE . "\n";

		return $rules;
	}

	/**
	 * Generates NGINX cache rules for minification.
	 *
	 * @param Config $w3tc_config W3TC Config containing relevant settings.
	 *
	 * @return string Generated NGINX cache rules.
	 */
	private function rules_cache_generate_nginx( $w3tc_config ) {
		$cache_uri = Util_Environment::url_to_uri( Util_Environment::filename_to_url( W3TC_CACHE_MINIFY_DIR ) ) . '/';

		$browsercache = $w3tc_config->get_boolean( 'browsercache.enabled' );
		$brotli       = ( $browsercache && $w3tc_config->get_boolean( 'browsercache.cssjs.brotli' ) );
		$gzip         = ( $browsercache && $w3tc_config->get_boolean( 'browsercache.cssjs.compression' ) );

		$rules  = '';
		$rules .= W3TC_MARKER_BEGIN_MINIFY_CACHE . "\n";

		$section_rules_a  = Dispatcher::nginx_rules_for_browsercache_section( $w3tc_config, 'cssjs', true );
		$common_rules_a   = $section_rules_a;
		$common_rules_a[] = 'add_header Vary "Accept-Encoding";';

		$common_rules = '    ' . implode( "\n    ", $common_rules_a ) . "\n";

		if ( $brotli ) {
			$rules .= "location ~ " . $cache_uri . ".*js_br$ {\n";
			$rules .= "    brotli off;\n";
			$rules .= "    types {}\n";
			$rules .= "    default_type application/x-javascript;\n";
			$rules .= "    add_header Content-Encoding br;\n";
			$rules .= $common_rules;
			$rules .= "}\n";

			$rules .= "location ~ " . $cache_uri . ".*css_br$ {\n";
			$rules .= "    brotli off;\n";
			$rules .= "    types {}\n";
			$rules .= "    default_type text/css;\n";
			$rules .= "    add_header Content-Encoding br;\n";
			$rules .= $common_rules;
			$rules .= "}\n";
		}

		if ( $gzip ) {
			$rules .= "location ~ " . $cache_uri . ".*js_gzip$ {\n";
			$rules .= "    gzip off;\n";
			$rules .= "    types {}\n";
			$rules .= "    default_type application/x-javascript;\n";
			$rules .= "    add_header Content-Encoding gzip;\n";
			$rules .= $common_rules;
			$rules .= "}\n";

			$rules .= "location ~ " . $cache_uri . ".*css_gzip$ {\n";
			$rules .= "    gzip off;\n";
			$rules .= "    types {}\n";
			$rules .= "    default_type text/css;\n";
			$rules .= "    add_header Content-Encoding gzip;\n";
			$rules .= $common_rules;
			$rules .= "}\n";
		}

		// Plain (uncompressed) files need the CSS & JS policy too. Without this block they get no
		// Cache-Control when gzip and brotli are off. Only emitted when the section has headers,
		// because an add_header in a child location replaces the inherited server headers.
		if ( $browsercache && ! empty( $section_rules_a ) ) {
			$rules .= "location ~ " . $cache_uri . ".*js$ {\n";
			$rules .= $common_rules;
			$rules .= "}\n";

			$rules .= "location ~ " . $cache_uri . ".*css$ {\n";
			$rules .= $common_rules;
			$rules .= "}\n";
		}

		$rules .= W3TC_MARKER_END_MINIFY_CACHE . "\n";

		return $rules;
	}

	/**
	 * Modifies or generates LiteSpeed browser cache rules for a specific section.
	 *
	 * @param string $section_rules Existing rules for the specified section.
	 * @param Config $w3tc_config        W3TC Config containing relevant settings.
	 * @param string $section       Section name to modify or generate rules for.
	 *
	 * @return string Modified or generated rules for the specified section.
	 */
	public function w3tc_browsercache_rules_section( $section_rules, $w3tc_config, $section ) {
		if ( Util_Environment::is_litespeed() ) {
			$w3tc_o        = new Minify_Environment_LiteSpeed( $w3tc_config );
			$section_rules = $w3tc_o->w3tc_browsercache_rules_section( $section_rules, $section );
		}
		return $section_rules;
	}
}
