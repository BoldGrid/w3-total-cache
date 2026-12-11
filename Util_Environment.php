<?php
/**
 * File: Util_Environment.php
 *
 * @package W3TC
 */

namespace W3TC;

/**
 * Class: Util_Environment
 *
 * phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged
 * phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter
 */
class Util_Environment {
	/**
	 * Is using ,aster config.
	 *
	 * @since 0.14.2
	 *
	 * @var bool
	 *
	 * @static
	 */
	private static $is_using_master_config = null;

	/**
	 * Extend the request time limit when the host allows it.
	 *
	 * PHP 8 raises an Error when set_time_limit() is listed in
	 * disable_functions. function_exists() stays true in that case, and
	 * the error suppressor does not catch the Error, so the call is
	 * skipped and the request keeps its existing limit.
	 *
	 * @since 2.11.1
	 *
	 * @param int $seconds Time limit in seconds. 0 means unlimited.
	 *
	 * @return void
	 */
	public static function set_time_limit( $seconds ) {
		if ( ! self::can_set_time_limit() ) {
			return;
		}

		try {
			@set_time_limit( $seconds ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
		} catch ( \Throwable $e ) {
			unset( $e );
		}
	}

	/**
	 * Whether set_time_limit() may be called on this host.
	 *
	 * function_exists() is true for a function listed in
	 * disable_functions, so the ini list is checked as well. A name is
	 * matched whole, after trimming, so a longer name does not count.
	 *
	 * @since 2.11.1
	 *
	 * @param string|null $disabled disable_functions list. Null reads the current ini value.
	 *
	 * @return bool True when the function exists and is not disabled.
	 */
	public static function can_set_time_limit( $disabled = null ) {
		if ( ! function_exists( 'set_time_limit' ) ) {
			return false;
		}

		if ( null === $disabled ) {
			$disabled = ini_get( 'disable_functions' );
		}

		if ( ! is_string( $disabled ) || '' === $disabled ) {
			return true;
		}

		foreach ( explode( ',', strtolower( $disabled ) ) as $name ) {
			if ( 'set_time_limit' === trim( $name ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Formats URL.
	 *
	 * @static
	 *
	 * @param string $w3tc_url        URL.
	 * @param array  $params     Parameters.
	 * @param bool   $skip_empty Skip empty.
	 * @param string $separator  Separate.
	 *
	 * @return string
	 */
	public static function url_format( $w3tc_url = '', $params = array(), $skip_empty = false, $separator = '&' ) {
		if ( ! empty( $w3tc_url ) ) {
			$parse_url = @parse_url( $w3tc_url ); // phpcs:ignore
			$w3tc_url  = '';

			if ( ! empty( $parse_url['scheme'] ) ) {
				$w3tc_url .= $parse_url['scheme'] . '://';

				if ( ! empty( $parse_url['user'] ) ) {
					$w3tc_url .= $parse_url['user'];

					if ( ! empty( $parse_url['pass'] ) ) {
						$w3tc_url .= ':' . $parse_url['pass'];
					}
				}

				if ( ! empty( $parse_url['host'] ) ) {
					$w3tc_url .= $parse_url['host'];
				}

				if ( ! empty( $parse_url['port'] ) && 80 !== $parse_url['port'] ) {
					$w3tc_url .= ':' . (int) $parse_url['port'];
				}
			}

			if ( ! empty( $parse_url['path'] ) ) {
				$w3tc_url .= $parse_url['path'];
			}

			if ( ! empty( $parse_url['query'] ) ) {
				$old_params = array();
				parse_str( $parse_url['query'], $old_params );

				$params = array_merge( $old_params, $params );
			}

			$query = self::url_query( $params );

			if ( ! empty( $query ) ) {
				$w3tc_url .= '?' . $query;
			}

			if ( ! empty( $parse_url['fragment'] ) ) {
				$w3tc_url .= '#' . $parse_url['fragment'];
			}
		} else {
			$query = self::url_query( $params, $skip_empty, $separator );

			if ( ! empty( $query ) ) {
				$w3tc_url = '?' . $query;
			}
		}

		return $w3tc_url;
	}

	/**
	 * Formats query string.
	 *
	 * @static
	 *
	 * @param array  $params     Parameters.
	 * @param bool   $skip_empty Skip empty.
	 * @param string $separator  Separator.
	 *
	 * @return string
	 */
	public static function url_query( $params = array(), $skip_empty = false, $separator = '&' ) {
		$str          = '';
		static $stack = array();

		foreach ( (array) $params as $w3tc_key => $w3tc_value ) {
			if ( $skip_empty && empty( $w3tc_value ) ) {
				continue;
			}

			array_push( $stack, $w3tc_key );

			if ( is_array( $w3tc_value ) ) {
				if ( count( $w3tc_value ) ) {
					$str .= ( ! empty( $str ) ? '&' : '' ) .
						self::url_query( $w3tc_value, $skip_empty, $separator );
				}
			} else {
				$w3tc_name = '';

				foreach ( $stack as $w3tc_key ) {
					$w3tc_name .= ( ! empty( $w3tc_name ) ? '[' . $w3tc_key . ']' : $w3tc_key );
				}
				$str .= ( ! empty( $str ) ? $separator : '' ) . $w3tc_name . '=' . rawurlencode( $w3tc_value );
			}

			array_pop( $stack );
		}

		return $str;
	}

	/**
	 * Returns URL from filename/dirname.
	 *
	 * @static
	 *
	 * @param string $filename Filename.
	 * @param bool   $use_site_url Use siteurl.
	 *
	 * @return string
	 */
	public static function filename_to_url( $filename, $use_site_url = false ) {
		/**
		 * Using wp-content instead of document_root as known dir since dirbased
		 * multisite wp adds blogname to the path inside site_url.
		 */
		if ( substr( $filename, 0, strlen( WP_CONTENT_DIR ) ) === WP_CONTENT_DIR ) {
			// This is the default location of the wp-content/cache directory.
			$location = WP_CONTENT_DIR;
		} elseif ( substr( $filename, 0, strlen( W3TC_CACHE_DIR ) ) === W3TC_CACHE_DIR ) {
			// This is needed in the event the cache directory is moved outside of wp-content and replace with a symbolic link.
			$location = substr( W3TC_CACHE_DIR, 0, -strlen( '/cache' ) );
		} elseif ( substr( $filename, 0, strlen( W3TC_CONFIG_DIR ) ) === W3TC_CONFIG_DIR ) {
			// This is needed in the event the cache directory is moved outside of wp-content and replace with a symbolic link.
			$location = substr( W3TC_CONFIG_DIR, 0, -strlen( '/w3tc-config' ) );
		} else {
			return '';
		}

		$uri_from_location = substr( $filename, strlen( $location ) );

		if ( '/' !== DIRECTORY_SEPARATOR ) {
			$uri_from_location = str_replace( DIRECTORY_SEPARATOR, '/', $uri_from_location );
		}

		$w3tc_url = content_url( $uri_from_location );
		$w3tc_url = apply_filters( 'w3tc_filename_to_url', $w3tc_url );

		return $w3tc_url;
	}

	/**
	 * Returns true if database cluster is used.
	 *
	 * @static
	 *
	 * @param Config $w3tc_config Config.
	 *
	 * @return bool
	 */
	public static function is_dbcluster( $w3tc_config = null ) {
		if ( is_null( $w3tc_config ) ) {
			// fallback for compatibility with older wp-content/db.php.
			$w3tc_config = \W3TC\Dispatcher::config();
		}

		if ( ! self::is_w3tc_pro( $w3tc_config ) ) {
			return false;
		}

		if ( isset( $GLOBALS['w3tc_dbcluster_config'] ) ) {
			return true;
		}

		return defined( 'W3TC_FILE_DB_CLUSTER_CONFIG' ) &&
			@file_exists( W3TC_FILE_DB_CLUSTER_CONFIG ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	/**
	 * Returns true if WPMU uses vhosts.
	 *
	 * @static
	 *
	 * @return bool
	 */
	public static function is_wpmu_subdomain() {
		return (
			( defined( 'SUBDOMAIN_INSTALL' ) && SUBDOMAIN_INSTALL ) ||
			( defined( 'VHOST' ) && 'yes' === VHOST )
		);
	}

	/**
	 * Returns if there is multisite mode.
	 *
	 * @static
	 *
	 * @return bool
	 */
	public static function is_wpmu() {
		static $wpmu = null;

		if ( null === $wpmu ) {
			$wpmu = (
				file_exists( ABSPATH . 'wpmu-settings.php' ) ||
				( defined( 'MULTISITE' ) && MULTISITE ) ||
				defined( 'SUNRISE' ) ||
				self::is_wpmu_subdomain()
			);
		}

		return $wpmu;
	}

	/**
	 * Is using master config.
	 *
	 * @static
	 *
	 * @return bool
	 */
	public static function is_using_master_config() {
		if ( is_null( self::$is_using_master_config ) ) {
			if ( ! self::is_wpmu() ) {
				self::$is_using_master_config = true;
			} elseif ( is_network_admin() ) {
				self::$is_using_master_config = true;
			} else {
				$blog_data = Util_WpmuBlogmap::get_current_blog_data();
				if ( is_null( $blog_data ) ) {
					self::$is_using_master_config = true;
				} else {
					self::$is_using_master_config = ( 'm' === $blog_data[0] );
				}
			}
		}

		return self::$is_using_master_config;
	}

	/**
	 * Returns header W3TC adds to responses powered by itself.
	 *
	 * Previously this returned `W3 Total Cache/<W3TC_VERSION>`
	 * , which placed the exact plugin version in every
	 * `X-Powered-By` response header (and in every emitted `.htaccess`
	 * / nginx.conf `add_header` rule). The brand alone is enough for
	 * support and legitimate identification; the build version belongs
	 * in the plugin's own settings page, not in every outbound response.
	 *
	 * @static
	 *
	 * @return string
	 */
	public static function w3tc_header() {
		return W3TC_POWERED_BY;
	}

	/**
	 * Check if URL is valid.
	 *
	 * @static
	 *
	 * @param string $w3tc_url URL.
	 *
	 * @return bool
	 */
	public static function is_url( $w3tc_url ) {
		return preg_match( '~^(https?:)?//~', $w3tc_url );
	}

	/**
	 * Returns true if current connection is secure.
	 *
	 * X-Forwarded-Proto (and Forwarded proto=) are honored only when
	 * the TCP peer is a configured trusted proxy. Untrusted clients
	 * cannot flip the scheme by sending those headers.
	 *
	 * @static
	 *
	 * @since 2.10.6
	 *
	 * @param array|null $server Optional server array; defaults to $_SERVER.
	 * @return bool
	 */
	public static function is_https( $server = null ) {
		$server = self::server_vars( $server );

		$https       = isset( $server['HTTPS'] ) ? (string) $server['HTTPS'] : '';
		$server_port = isset( $server['SERVER_PORT'] ) ? (string) $server['SERVER_PORT'] : '';

		if ( self::to_boolean( $https ) || 443 === (int) $server_port ) {
			return true;
		}

		if ( ! self::is_trusted_proxy( self::get_connecting_ip( $server ) ) ) {
			return false;
		}

		$proto = self::forwarded_proto( $server );
		return 'https' === $proto;
	}

	/**
	 * Moves user to preview-mode or opposite.
	 *
	 * @param bool $is_enabled Is enabled.
	 *
	 * @static
	 */
	public static function set_preview( $is_enabled ) {
		if ( $is_enabled ) {
			Util_Cookie::set( 'w3tc_preview', '*', 0, '/' );
		} else {
			Util_Cookie::clear( 'w3tc_preview', '/' );
		}
	}

	/**
	 * Retuns true if preview settings active.
	 *
	 * @static
	 *
	 * @return bool
	 */
	public static function is_preview_mode() {
		return ! empty( $_COOKIE['w3tc_preview'] );
	}

	/**
	 * Returns true if server is Apache.
	 *
	 * @static
	 *
	 * @return bool
	 */
	public static function is_apache() {
		// Assume apache when unknown, since most common.
		if ( empty( $_SERVER['SERVER_SOFTWARE'] ) ) {
			return true;
		}

		return isset( $_SERVER['SERVER_SOFTWARE'] ) && stristr( htmlspecialchars( stripslashes( $_SERVER['SERVER_SOFTWARE'] ) ), 'Apache' ) !== false; // phpcs:ignore
	}


	/**
	 * Check whether server is LiteSpeed.
	 *
	 * @static
	 *
	 * @return bool
	 */
	public static function is_litespeed() {
		return isset( $_SERVER['SERVER_SOFTWARE'] ) && stristr( htmlspecialchars( stripslashes( $_SERVER['SERVER_SOFTWARE'] ) ), 'LiteSpeed' ) !== false; // phpcs:ignore
	}

	/**
	 * Check whether Elementor is enabled.
	 *
	 * @since 2.8.11
	 *
	 * @static
	 *
	 * @return bool
	 */
	public static function is_elementor() {
		// If WordPress functions are available, use the standard plugin check.
		if ( function_exists( 'get_option' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';

			if ( is_plugin_active( 'Elementor\Plugin' ) || is_plugin_active( 'elementor/elementor.php' ) ) {
				return true;
			}
		}

		/**
		 * Fallback: Check if Elementor class is loaded (works during early page cache processing).
		 * If Elementor is active, WordPress would have loaded its main class.
		 */
		if ( class_exists( '\Elementor\Plugin' ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Returns true if server is nginx.
	 *
	 * @static
	 *
	 * @return bool
	 */
	public static function is_nginx() {
		return isset( $_SERVER['SERVER_SOFTWARE'] ) && stristr( htmlspecialchars( stripslashes( $_SERVER['SERVER_SOFTWARE'] ) ), 'nginx' ) !== false; // phpcs:ignore
	}

	/**
	 * Returns true if server is nginx.
	 *
	 * @static
	 *
	 * @return bool
	 */
	public static function is_iis() {
		return isset( $_SERVER['SERVER_SOFTWARE'] ) && stristr( htmlspecialchars( stripslashes( $_SERVER['SERVER_SOFTWARE'] ) ), 'IIS' ) !== false; // phpcs:ignore
	}

	/**
	 * Returns host/domain from URL.
	 *
	 * @static
	 *
	 * @param string $w3tc_url URL.
	 *
	 * @return string
	 */
	public static function url_to_host( $w3tc_url ) {
		$w3tc_a = parse_url( $w3tc_url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url

		if ( isset( $w3tc_a['host'] ) ) {
			return $w3tc_a['host'];
		}

		return '';
	}

	/**
	 * Returns path from URL. Without trailing slash.
	 *
	 * @static
	 *
	 * @param string $w3tc_url URL.
	 */
	public static function url_to_uri( $w3tc_url ) {
		$uri = @wp_parse_url( $w3tc_url, PHP_URL_PATH );

		// Convert FALSE and other return values to string.
		if ( empty( $uri ) ) {
			return '';
		}

		return rtrim( $uri, '/' );
	}

	/**
	 * Returns current blog ID.
	 *
	 * @static
	 *
	 * @return int
	 */
	public static function blog_id() {
		global $w3tc_w3_current_blog_id;

		if ( ! is_null( $w3tc_w3_current_blog_id ) ) {
			return $w3tc_w3_current_blog_id;
		}

		if ( ! self::is_wpmu() || is_network_admin() ) {
			$w3tc_w3_current_blog_id = 0;
			return $w3tc_w3_current_blog_id;
		}

		$blog_data = Util_WpmuBlogmap::get_current_blog_data();

		if ( ! is_null( $blog_data ) ) {
			$w3tc_w3_current_blog_id = substr( $blog_data, 1 );
		} else {
			$w3tc_w3_current_blog_id = 0;
		}

		return $w3tc_w3_current_blog_id;
	}

	/**
	 * Memoized version of wp_upload_dir. That function is quite slow
	 * for a number of times CDN calls it.
	 *
	 * @static
	 *
	 * @return string
	 */
	public static function wp_upload_dir() {
		static $values_by_blog = array();

		$blog_id = self::blog_id();

		if ( ! isset( $values_by_blog[ $blog_id ] ) ) {
			$values_by_blog[ $blog_id ] = wp_upload_dir();
		}

		return $values_by_blog[ $blog_id ];
	}

	/**
	 * Returns path to section's cache dir.
	 *
	 * @static
	 *
	 * @param string $section Section.
	 *
	 * @return string
	 */
	public static function cache_dir( $section ) {
		return W3TC_CACHE_DIR . DIRECTORY_SEPARATOR . $section;
	}

	/**
	 * Returns path to blog's cache dir.
	 *
	 * @static
	 *
	 * @param string $section  Section.
	 * @param int    $blog_id Blog id.
	 *
	 * @return string
	 */
	public static function cache_blog_dir( $section, $blog_id = null ) {
		if ( ! self::is_wpmu() ) {
			$postfix = '';
		} else {
			if ( is_null( $blog_id ) ) {
				$blog_id = self::blog_id();
			}

			$postfix = DIRECTORY_SEPARATOR . sprintf( '%d', $blog_id );

			if ( defined( 'W3TC_BLOG_LEVELS' ) ) {
				for ( $n = 0; $n < W3TC_BLOG_LEVELS; $n++ ) {
					$postfix = DIRECTORY_SEPARATOR .
						substr( $postfix, strlen( $postfix ) - 1 - $n, 1 ) .
						$postfix;
				}
			}
		}

		return self::cache_dir( $section ) . $postfix;
	}

	/**
	 * Cache blog minify directory.
	 *
	 * @static
	 *
	 * @return string
	 */
	public static function cache_blog_minify_dir() {
		/**
		 * When minify manual used with a shared config - shared
		 * minify urls has to be used too, since CDN upload is possible
		 * only from network admin.
		 */
		if ( self::is_wpmu() && self::is_using_master_config() && ! Dispatcher::config()->get_boolean( 'minify.auto' ) ) {
			$path = self::cache_blog_dir( 'minify', 0 );
		} else {
			$path = self::cache_blog_dir( 'minify' );
		}

		return $path;
	}

	/**
	 * Returns URL regexp from URL.
	 *
	 * @static
	 *
	 * @param string $w3tc_url URL.
	 *
	 * @return string
	 */
	public static function get_url_regexp( $w3tc_url ) {
		$w3tc_url = preg_replace( '~(https?:)?//~i', '', $w3tc_url );
		$w3tc_url = preg_replace( '~^www\.~i', '', $w3tc_url );

		$regexp = '(https?:)?//(www\.)?' . self::preg_quote( $w3tc_url );

		return $regexp;
	}

	/**
	 * Returns SSL URL if current connection is https.
	 *
	 * @static
	 *
	 * @param string $w3tc_url URL.
	 *
	 * @return string
	 */
	public static function url_to_maybe_https( $w3tc_url ) {
		if ( self::is_https() ) {
			$w3tc_url = str_replace( 'http://', 'https://', $w3tc_url );
		}

		return $w3tc_url;
	}

	/**
	 * Get domain URL.
	 *
	 * @static
	 *
	 * @return string
	 */
	public static function home_domain_root_url() {
		$home_url  = get_home_url();
		$parse_url = @parse_url( $home_url ); // phpcs:ignore

		if ( $parse_url && isset( $parse_url['scheme'] ) && isset( $parse_url['host'] ) ) {
			$scheme     = $parse_url['scheme'];
			$host       = $parse_url['host'];
			$port       = ( isset( $parse_url['port'] ) && 80 != $parse_url['port'] ? ':' . (int) $parse_url['port'] : '' ); // phpcs:ignore
			$domain_url = sprintf( '%s://%s%s', $scheme, $host, $port );

			return $domain_url;
		}

		return false;
	}

	/**
	 * Returns domain url regexp.
	 *
	 * @static
	 *
	 * @return string
	 */
	public static function home_domain_root_url_regexp() {
		$domain_url = self::home_domain_root_url();
		$regexp     = self::get_url_regexp( $domain_url );

		return $regexp;
	}

	/**
	 * Returns SSL home url.
	 *
	 * @static
	 *
	 * @return string
	 */
	public static function home_url_maybe_https() {
		$home_url = get_home_url();
		$ssl      = self::url_to_maybe_https( $home_url );

		return $ssl;
	}

	/**
	 * Returns home url regexp.
	 *
	 * @static
	 *
	 * @return string
	 */
	public static function home_url_regexp() {
		$home_url = get_home_url();
		$regexp   = self::get_url_regexp( $home_url );

		return $regexp;
	}

	/**
	 * Copy of WordPress get_home_path, but accessible not only for wp-admin
	 * Get the absolute filesystem path to the root of the WordPress installation
	 * (i.e. filesystem path of siteurl).
	 *
	 * @static
	 *
	 * @return string Full filesystem path to the root of the WordPress installation.
	 */
	public static function site_path() {
		$home    = set_url_scheme( get_option( 'home' ), 'http' );
		$siteurl = set_url_scheme( get_option( 'siteurl' ), 'http' );

		$home_path = ABSPATH;
		if ( ! empty( $home ) && 0 !== strcasecmp( $home, $siteurl ) ) {
			$wp_path_rel_to_home = str_ireplace( $home, '', $siteurl ); // $siteurl - $home.

			// fix of get_home_path, used when index.php is moved outside of wp folder.
			$script_filename = isset( $_SERVER['SCRIPT_FILENAME'] ) ?
				htmlspecialchars( stripslashes( $_SERVER['SCRIPT_FILENAME'] ) ) : ''; // phpcs:ignore

			$pos = strripos(
				str_replace( '\\', '/', $script_filename ),
				trailingslashit( $wp_path_rel_to_home )
			);

			if ( false !== $pos ) {
				$home_path = substr( $script_filename, 0, $pos );
				$home_path = trailingslashit( $home_path );
			} elseif ( defined( 'WP_CLI' ) ) {
				$pos = strripos(
					str_replace( '\\', '/', ABSPATH ),
					trailingslashit( $wp_path_rel_to_home )
				);

				if ( false !== $pos ) {
					$home_path = substr( ABSPATH, 0, $pos );
					$home_path = trailingslashit( $home_path );
				}
			}
		}

		return str_replace( '\\', DIRECTORY_SEPARATOR, $home_path );
	}

	/**
	 * Returns absolute path to document root.
	 * No trailing slash!
	 *
	 * @static
	 *
	 * @return string
	 */
	public static function document_root() {
		static $document_root = null;

		if ( ! is_null( $document_root ) ) {
			return $document_root;
		}

		$w3tc_c      = Dispatcher::config();
		$docroot_fix = $w3tc_c->get_boolean( 'docroot_fix.enable' );

		if ( $docroot_fix ) {
			$document_root = untrailingslashit( ABSPATH );
			return $document_root;
		}

		if ( ! empty( $_SERVER['SCRIPT_FILENAME'] ) && ! empty( $_SERVER['PHP_SELF'] ) ) {
			$script_filename = self::normalize_path(
				htmlspecialchars( stripslashes( $_SERVER['SCRIPT_FILENAME'] ) ) // phpcs:ignore
			);
			$php_self        = self::normalize_path(
				htmlspecialchars( stripslashes( $_SERVER['PHP_SELF'] ) ) // phpcs:ignore
			);
			if ( substr( $script_filename, -strlen( $php_self ) ) === $php_self ) {
				$document_root = substr( $script_filename, 0, -strlen( $php_self ) );
				$document_root = realpath( $document_root );
				return $document_root;
			}
		}

		if ( ! empty( $_SERVER['PATH_TRANSLATED'] ) && ! empty( $_SERVER['PHP_SELF'] ) ) {
			$document_root = substr(
				self::normalize_path( htmlspecialchars( stripslashes( $_SERVER['PATH_TRANSLATED'] ) ) ), // phpcs:ignore
				0,
				-strlen( self::normalize_path( htmlspecialchars( stripslashes( $_SERVER['PHP_SELF'] ) ) ) ) // phpcs:ignore
			);
		} elseif ( ! empty( $_SERVER['DOCUMENT_ROOT'] ) ) {
			$document_root = self::normalize_path( htmlspecialchars( stripslashes( $_SERVER['DOCUMENT_ROOT'] ) ) ); // phpcs:ignore
		} else {
			$document_root = ABSPATH;
		}

		$document_root = realpath( $document_root );
		return $document_root;
	}

	/**
	 * Returns absolute path to blog install dir
	 *
	 * Example:
	 *
	 * DOCUMENT_ROOT=/var/www/vhosts/domain.com
	 * install dir=/var/www/vhosts/domain.com/site/blog
	 * return /var/www/vhosts/domain.com/site/blog
	 *
	 * No trailing slash!
	 *
	 * @static
	 *
	 * @return string
	 */
	public static function site_root() {
		$site_root = ABSPATH;
		$site_root = realpath( $site_root );
		$site_root = self::normalize_path( $site_root );

		return $site_root;
	}

	/**
	 * Returns blog path.
	 *
	 * Example:
	 *
	 * siteurl=http://domain.com/site/blog
	 * return /site/blog/
	 *
	 * With trailing slash!
	 *
	 * @static
	 *
	 * @return string
	 */
	public static function site_url_uri() {
		return self::url_to_uri( site_url() ) . '/';
	}

	/**
	 * Returns home domain.
	 *
	 * @static
	 *
	 * @return string
	 */
	public static function home_url_host() {
		$home_url  = get_home_url();
		$parse_url = @parse_url( $home_url ); // phpcs:ignore

		if ( $parse_url && isset( $parse_url['host'] ) ) {
			return $parse_url['host'];
		}

		return self::host();
	}

	/**
	 * Returns home path.
	 *
	 * Example:
	 *
	 * home=http://domain.com/site/
	 * siteurl=http://domain.com/site/blog
	 * return /site/
	 *
	 * With trailing slash!
	 *
	 * @static
	 *
	 * @return string
	 */
	public static function home_url_uri() {
		return self::url_to_uri( get_home_url() ) . '/';
	}

	/**
	 * Network home URL.
	 *
	 * @static
	 *
	 * @return string
	 */
	public static function network_home_url_uri() {
		$uri = network_home_url( '', 'relative' );

		/*
		 * There is a bug in WP where network_home_url can return
		 * a non-relative URI even though scheme is set to relative.
		 */
		if ( self::is_url( $uri ) ) {
			$uri = wp_parse_url( $uri, PHP_URL_PATH );
		}

		if ( empty( $uri ) ) {
			return '/';
		}

		return $uri;
	}

	/**
	 * Returns server hostname with port.
	 *
	 * @static
	 *
	 * @return string
	 */
	public static function host_port() {
		static $host = null;

		if ( null === $host ) {
			if ( ! empty( $_SERVER['HTTP_HOST'] ) ) {
				// HTTP_HOST sometimes is not set causing warning.
				$host = htmlspecialchars( stripslashes( $_SERVER['HTTP_HOST'] ) ); // phpcs:ignore
			} else {
				$host = '';
			}
		}

		return $host;
	}

	/**
	 * Host.
	 *
	 * @static
	 *
	 * @return string
	 */
	public static function host() {
		$host_port = self::host_port();

		$pos = strpos( $host_port, ':' );

		if ( false === $pos ) {
			return $host_port;
		}

		return substr( $host_port, 0, $pos );
	}

	/**
	 * Returns WP config file path.
	 *
	 * @static
	 *
	 * @return string
	 */
	public static function wp_config_path() {
		$search = array(
			ABSPATH . 'wp-config.php',
			dirname( ABSPATH ) . DIRECTORY_SEPARATOR . 'wp-config.php',
		);

		foreach ( $search as $path ) {
			if ( file_exists( $path ) ) {
				return $path;
			}
		}

		return false;
	}

	/**
	 * Parses path.
	 *
	 * @static
	 *
	 * @param string $path Path.
	 *
	 * @return mixed
	 */
	public static function parse_path( $path ) {
		$path = str_replace(
			array(
				'%BLOG_ID%',
				'%POST_ID%',
				'%BLOG_ID%',
				'%HOST%',
			),
			array(
				( isset( $GLOBALS['blog_id'] ) && is_numeric( $GLOBALS['blog_id'] ) ? (int) $GLOBALS['blog_id'] : 0 ),
				( isset( $GLOBALS['post_id'] ) && is_numeric( $GLOBALS['post_id'] ) ?
					(int) $GLOBALS['post_id'] : 0 ),
				self::blog_id(),
				self::host(),
			),
			$path
		);

		return $path;
	}

	/**
	 * Normalizes file name.
	 *
	 * Relative to site root!
	 *
	 * @static
	 *
	 * @param string $w3tc_file File path.
	 *
	 * @return string
	 */
	public static function normalize_file( $w3tc_file ) {
		if ( self::is_url( $w3tc_file ) ) {
			if ( strstr( $w3tc_file, '?' ) === false ) {
				$home_url_regexp = '~' . self::home_url_regexp() . '~i';
				$w3tc_file       = preg_replace( $home_url_regexp, '', $w3tc_file );
			}
		}

		if ( ! self::is_url( $w3tc_file ) ) {
			$w3tc_file = self::normalize_path( $w3tc_file );
			$w3tc_file = str_replace( self::site_root(), '', $w3tc_file );
			$w3tc_file = ltrim( $w3tc_file, '/' );
		}

		return $w3tc_file;
	}

	/**
	 * Normalizes file name for minify.
	 *
	 * Relative to document root!
	 *
	 * @static
	 *
	 * @param string $w3tc_file File.
	 *
	 * @return string
	 */
	public static function normalize_file_minify( $w3tc_file ) {
		if ( self::is_url( $w3tc_file ) ) {
			if ( strstr( $w3tc_file, '?' ) === false ) {
				$domain_url_regexp = '~' . self::home_domain_root_url_regexp() . '~i';
				$w3tc_file         = preg_replace( $domain_url_regexp, '', $w3tc_file );
			}
		}

		if ( ! self::is_url( $w3tc_file ) ) {
			$w3tc_file = self::normalize_path( $w3tc_file );
			$w3tc_file = str_replace( self::document_root(), '', $w3tc_file );
			$w3tc_file = ltrim( $w3tc_file, '/' );
		}

		return $w3tc_file;
	}

	/**
	 * Normalizes file name for minify.
	 * Relative to document root!
	 *
	 * @static
	 *
	 * @param string $w3tc_url URL.
	 *
	 * @return string
	 */
	public static function url_to_docroot_filename( $w3tc_url ) {
		$w3tc_data = array(
			'home_url' => get_home_url(),
			'url'      => $w3tc_url,
		);

		$w3tc_data = apply_filters( 'w3tc_url_to_docroot_filename', $w3tc_data );

		$home_url       = $w3tc_data['home_url'];
		$normalized_url = $w3tc_data['url'];
		$normalized_url = self::remove_query_all( $normalized_url );

		// Cut protocol.
		$normalized_url = preg_replace( '~^http(s)?://~', '//', $normalized_url );
		$home_url       = preg_replace( '~^http(s)?://~', '//', $home_url );

		if ( substr( $normalized_url, 0, strlen( $home_url ) ) !== $home_url ) {
			// Not a home url, return unchanged since cant be converted to filename.
			return null;
		}

		$path_relative_to_home = str_replace( $home_url, '', $normalized_url );
		$home                  = set_url_scheme( get_option( 'home' ), 'http' );
		$siteurl               = set_url_scheme( get_option( 'siteurl' ), 'http' );
		$home_path             = rtrim( self::site_path(), '/' );

		// Adjust home_path if site is not is home.
		if ( ! empty( $home ) && 0 !== strcasecmp( $home, $siteurl ) ) {
			// $siteurl - $home/
			$wp_path_rel_to_home = rtrim( str_ireplace( $home, '', $siteurl ), '/' );

			if ( substr( $home_path, -strlen( $wp_path_rel_to_home ) ) === $wp_path_rel_to_home ) {
				$home_path = substr( $home_path, 0, -strlen( $wp_path_rel_to_home ) );
			}
		}

		// Common encoded characters.
		$path_relative_to_home = str_replace( '%20', ' ', $path_relative_to_home );

		$full_filename = $home_path . DIRECTORY_SEPARATOR .
			trim( $path_relative_to_home, DIRECTORY_SEPARATOR );

		$docroot = self::document_root();

		if ( substr( $full_filename, 0, strlen( $docroot ) ) === $docroot ) {
			$docroot_filename = substr( $full_filename, strlen( $docroot ) );
		} else {
			$docroot_filename = $path_relative_to_home;
		}

		/*
		 * Sometimes urls (coming from other plugins/themes)
		 * contain multiple "/" like "my-folder//myfile.js" which
		 * fails to recognize by filesystem, while url is accessible.
		 */
		$docroot_filename = str_replace( '//', DIRECTORY_SEPARATOR, $docroot_filename );

		return ltrim( $docroot_filename, DIRECTORY_SEPARATOR );
	}

	/**
	 * Document root to full filename.
	 *
	 * @static
	 *
	 * @param string $docroot_filename Document filename.
	 *
	 * @return string
	 */
	public static function docroot_to_full_filename( $docroot_filename ) {
		return rtrim( self::document_root(), DIRECTORY_SEPARATOR ) .
			DIRECTORY_SEPARATOR . $docroot_filename;
	}

	/**
	 * Removes WP query string from URL.
	 *
	 * @static
	 *
	 * @param string $w3tc_url URL.
	 *
	 * @return string
	 */
	public static function remove_query( $w3tc_url ) {
		$w3tc_url = preg_replace( '~(\?|&amp;|&#038;|&)+ver=[a-z0-9-_\.]+~i', '', $w3tc_url );

		return $w3tc_url;
	}

	/**
	 * Removes all query strings from url.
	 *
	 * @static
	 *
	 * @param string $w3tc_url URL.
	 *
	 * @return string
	 */
	public static function remove_query_all( $w3tc_url ) {
		$pos = strpos( $w3tc_url, '?' );
		if ( false === $pos ) {
			return $w3tc_url;
		}

		return substr( $w3tc_url, 0, $pos );
	}

	/**
	 * Converts win path to unix.
	 *
	 * @static
	 *
	 * @param string $path Path.
	 *
	 * @return string
	 */
	public static function normalize_path( $path ) {
		$path = preg_replace( '~[/\\\]+~', '/', $path );
		$path = rtrim( $path, '/' );

		return $path;
	}

	/**
	 * Returns real path of given path.
	 *
	 * @static
	 *
	 * @param string $path Path.
	 *
	 * @return string
	 */
	public static function realpath( $path ) {
		$path      = self::normalize_path( $path );
		$parts     = explode( '/', $path );
		$absolutes = array();

		foreach ( $parts as $part ) {
			if ( '.' === $part ) {
				continue;
			}

			if ( '..' === $part ) {
				array_pop( $absolutes );
			} else {
				$absolutes[] = $part;
			}
		}

		return implode( '/', $absolutes );
	}

	/**
	 * Parses an XML string with external-entity (XXE) protections.
	 *
	 * Modern libxml (>= 2.9, PHP's bundled version for years) disables
	 * external entity substitution by default, and PHP 8.0+ removed the
	 * ability to re-enable it. This helper hardens the remaining cases:
	 *
	 *  - Passes LIBXML_NONET so the parser never performs network access
	 *    while resolving a document (blocks `SYSTEM "http://..."` entities
	 *    and XInclude over the network).
	 *  - On PHP < 8.0 with an older libxml, calls
	 *    libxml_disable_entity_loader() so `file://` and `http://`
	 *    external entities are refused regardless of the build default.
	 *    The call is deprecated / a no-op on PHP 8.0+, so it is guarded by
	 *    a version check to avoid emitting a deprecation notice.
	 *
	 * libxml parse warnings are suppressed and the previous error state
	 * restored, so callers receive a clean SimpleXMLElement|false.
	 *
	 * @static
	 *
	 * @since 2.10.0
	 *
	 * @param string $xml_string XML document.
	 *
	 * @return \SimpleXMLElement|false Parsed element, or false on failure.
	 */
	public static function safe_simplexml_load_string( $xml_string ) {
		if ( ! is_string( $xml_string ) || '' === $xml_string ) {
			return false;
		}

		$entity_loader_changed = false;
		if ( PHP_VERSION_ID < 80000 && function_exists( 'libxml_disable_entity_loader' ) ) {
			// phpcs:ignore Generic.PHP.DeprecatedFunctions.Deprecated -- guarded by PHP_VERSION_ID < 80000; needed to refuse external entities on older libxml builds.
			$previous_loader       = libxml_disable_entity_loader( true );
			$entity_loader_changed = true;
		}

		$previous_errors = libxml_use_internal_errors( true );

		$xml = simplexml_load_string( $xml_string, 'SimpleXMLElement', LIBXML_NONET );

		libxml_clear_errors();
		libxml_use_internal_errors( $previous_errors );

		if ( $entity_loader_changed ) {
			// phpcs:ignore Generic.PHP.DeprecatedFunctions.Deprecated -- guarded by PHP_VERSION_ID < 80000; restores prior loader state set above.
			libxml_disable_entity_loader( $previous_loader );
		}

		return $xml;
	}

	/**
	 * Returns real path of given path.
	 *
	 * @static
	 *
	 * @param string $path Path.
	 *
	 * @return string
	 */
	public static function path_remove_dots( $path ) {
		$parts     = explode( '/', $path );
		$absolutes = array();

		foreach ( $parts as $part ) {
			if ( '.' === $part ) {
				continue;
			}
			if ( '..' === $part ) {
				array_pop( $absolutes );
			} else {
				$absolutes[] = $part;
			}
		}

		return implode( '/', $absolutes );
	}

	/**
	 * Returns full URL from relative one.
	 *
	 * @static
	 *
	 * @param string $relative_url Relative URL.
	 *
	 * @return string
	 */
	public static function url_relative_to_full( $relative_url ) {
		$relative_url = self::path_remove_dots( $relative_url );

		if ( version_compare( PHP_VERSION, '5.4.7' ) < 0 ) {
			if ( substr( $relative_url, 0, 2 ) === '//' ) {
				$relative_url = ( self::is_https() ? 'https' : 'http' ) . ':' . $relative_url;
			}
		}

		$rel = wp_parse_url( $relative_url );
		// it's full url already.
		if ( isset( $rel['scheme'] ) || isset( $rel['host'] ) ) {
			return $relative_url;
		}

		if ( ! isset( $rel['host'] ) ) {
			$home_parsed = wp_parse_url( get_home_url() );
			$rel['host'] = $home_parsed['host'];
			if ( isset( $home_parsed['port'] ) ) {
				$rel['port'] = $home_parsed['port'];
			}
		}

		$scheme = isset( $rel['scheme'] ) ? $rel['scheme'] . '://' : '//';
		$host   = isset( $rel['host'] ) ? $rel['host'] : '';
		$port   = isset( $rel['port'] ) ? ':' . $rel['port'] : '';
		$path   = isset( $rel['path'] ) ? $rel['path'] : '';
		$query  = isset( $rel['query'] ) ? '?' . $rel['query'] : '';
		return "$scheme$host$port$path$query";
	}

	/**
	 * Redirects to URL.
	 *
	 * @static
	 *
	 * @param string $w3tc_url    URL.
	 * @param array  $params Parameters.
	 *
	 * @return void
	 */
	public static function redirect( $w3tc_url = '', $params = array() ) {
		$w3tc_url = self::url_format( $w3tc_url, $params );
		if ( function_exists( 'do_action' ) ) {
			do_action( 'w3tc_redirect' );
		}

		@header( 'Location: ' . $w3tc_url ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		exit();
	}

	/**
	 * Redirects to URL.
	 *
	 * @since 0.10.0
	 *
	 * @static
	 *
	 * @param string $w3tc_url           URL.
	 * @param array  $params        Parameters.
	 * @param bool   $safe_redirect Safe redirect or not.
	 *
	 * @return void
	 */
	public static function safe_redirect_temp( $w3tc_url = '', $params = array(), $safe_redirect = false ) {
		$w3tc_url = self::url_format( $w3tc_url, $params );

		if ( function_exists( 'do_action' ) ) {
			do_action( 'w3tc_redirect' );
		}

		$status_code = 302;

		$protocol = isset( $_SERVER['SERVER_PROTOCOL'] ) ?
			htmlspecialchars( stripslashes( $_SERVER['SERVER_PROTOCOL'] ) ) : ''; // phpcs:ignore

		if ( 'HTTP/1.1' === $protocol ) {
			$status_code = 307;
		}

		$text = get_status_header_desc( $status_code );
		if ( ! empty( $text ) ) {
			$status_header = "$protocol $status_code $text";
			@header( $status_header, true, $status_code );
		}

		add_action(
			'wp_safe_redirect_fallback',
			array( '\W3TC\Util_Environment', 'wp_safe_redirect_fallback' )
		);

		@header( 'Cache-Control: no-cache' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		wp_safe_redirect( $w3tc_url, $status_code );
		exit();
	}

	/**
	 * Fallback for wp_sfe_redirect().
	 *
	 * @since 0.10.0
	 *
	 * @static
	 *
	 * @param string $w3tc_url URL.
	 *
	 * @return string
	 */
	public static function wp_safe_redirect_fallback( $w3tc_url ) {
		return home_url( '?w3tc_repeat=invalid' );
	}

	/**
	 * Detects post ID.
	 *
	 * @static
	 *
	 * @return int
	 */
	public static function detect_post_id() {
		global $posts, $comment_post_ID, $post_ID; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase

		$p_val = Util_Request::get_integer( 'p' );

		if ( $post_ID ) {
			return $post_ID;
		} elseif ( $comment_post_ID ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
			return $comment_post_ID; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
		} elseif ( ( is_single() || is_page() ) && is_array( $posts ) && isset( $posts[0]->ID ) ) {
			return $posts[0]->ID;
		} elseif ( isset( $posts->ID ) ) {
			return $posts->ID;
		} elseif ( ! empty( $p_val ) ) {
			return $p_val;
		}

		return 0;
	}

	/**
	 * Get W3TC instance id.
	 *
	 * @static
	 *
	 * @return int
	 */
	public static function instance_id() {
		if ( defined( 'W3TC_INSTANCE_ID' ) ) {
			return W3TC_INSTANCE_ID;
		}

		static $instance_id;

		if ( ! isset( $instance_id ) ) {
			$w3tc_config = Dispatcher::config();
			$instance_id = $w3tc_config->get_integer( 'common.instance_id', 0 );
		}

		return $instance_id;
	}

	/**
	 * Get W3TC edition.
	 *
	 * @static
	 *
	 * @param Config $w3tc_config Config.
	 *
	 * @return string
	 */
	public static function w3tc_edition( $w3tc_config = null ) {
		if ( self::is_w3tc_pro( $w3tc_config ) && self::is_w3tc_pro_dev() ) {
			return 'pro development';
		}

		if ( self::is_w3tc_pro( $w3tc_config ) ) {
			return 'pro';
		}

		return 'community';
	}

	/**
	 * Is W3TC Pro.
	 *
	 * @static
	 *
	 * @param Config $w3tc_config Config.
	 *
	 * @return bool
	 */
	public static function is_w3tc_pro( $w3tc_config = null ) {
		if ( is_object( $w3tc_config ) ) {
			$plugin_type = $w3tc_config->get_string( 'plugin.type' );

			if ( 'pro' === $plugin_type || 'pro_dev' === $plugin_type ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether Pro REST response caching is active.
	 *
	 * REST caching is a Pro mode. A retained `cache` value after Pro is no
	 * longer active must not keep those responses in the page cache.
	 *
	 * @since 2.11.0
	 *
	 * @static
	 *
	 * @param Config|null $w3tc_config Config.
	 *
	 * @return bool
	 */
	public static function is_rest_cache_active( $w3tc_config = null ) {
		if ( ! is_object( $w3tc_config ) ) {
			return false;
		}

		return 'cache' === $w3tc_config->get_string( 'pgcache.rest' )
			&& self::is_w3tc_pro( $w3tc_config );
	}

	/**
	 * Enable Pro Dev mode support.
	 *
	 * @static
	 *
	 * @return bool
	 */
	public static function is_w3tc_pro_dev() {
		return defined( 'W3TC_PRO_DEV_MODE' ) && W3TC_PRO_DEV_MODE;
	}

	/**
	 * Pro constants?
	 *
	 * @since 2.8.3
	 *
	 * @static
	 *
	 * @param Config $w3tc_config Config.
	 *
	 * @return bool
	 */
	public static function is_pro_constant( $w3tc_config = null ) {
		return ( defined( 'W3TC_PRO' ) && W3TC_PRO ) || ( defined( 'W3TC_ENTERPRISE' ) && W3TC_ENTERPRISE );
	}

	/**
	 * Quotes regular expression string.
	 *
	 * @static
	 *
	 * @param string $string_value String.
	 * @param string $delimiter    Delimeter.
	 *
	 * @return string
	 */
	public static function preg_quote( $string_value, $delimiter = '~' ) {
		$string_value = preg_quote( $string_value, $delimiter );
		$string_value = strtr(
			$string_value,
			array( ' ' => '\ ' )
		);

		return $string_value;
	}

	/**
	 * Returns true if zlib output compression is enabled otherwise false.
	 *
	 * @static
	 *
	 * @return bool
	 */
	public static function is_zlib_enabled() {
		return self::to_boolean( ini_get( 'zlib.output_compression' ) );
	}

	/**
	 * Recursive strips slahes from the var.
	 *
	 * @static
	 *
	 * @param mixed $w3tc_value Value.
	 *
	 * @return mixed
	 */
	public static function stripslashes( $w3tc_value ) {
		if ( is_string( $w3tc_value ) ) {
			return stripslashes( $w3tc_value );
		} elseif ( is_array( $w3tc_value ) ) {
			$w3tc_value = array_map( array( '\W3TC\Util_Environment', 'stripslashes' ), $w3tc_value );
		}

		return $w3tc_value;
	}

	/**
	 * Checks if post should be flushed or not. Returns true if it should not be flushed.
	 *
	 * @static
	 *
	 * @param object $post Post object.
	 * @param string $w3tc_module Which cache module to check against (pgcache, varnish, dbcache or objectcache).
	 * @param Config $w3tc_config Config.
	 *
	 * @return bool
	 */
	public static function is_flushable_post( $post, $w3tc_module, $w3tc_config ) {
		if ( is_numeric( $post ) ) {
			$post = get_post( $post );
		}

		$post_status = array( 'publish' );

		/**
		 * Dont flush when we have post "attachment"
		 * its child of the post and is flushed always when post is published, while not changed in fact.
		 */
		$post_type = array( 'revision', 'attachment' );
		switch ( $w3tc_module ) {
			case 'pgcache':
			case 'varnish':
			case 'posts':   // Means html content of post pages.
				if ( ! $w3tc_config->get_boolean( 'pgcache.reject.logged' ) ) {
					$post_status[] = 'private';
				}
				break;
			case 'dbcache':
				if ( ! $w3tc_config->get_boolean( 'dbcache.reject.logged' ) ) {
					$post_status[] = 'private';
				}
				break;
		}

		$flushable = is_object( $post ) && ! in_array( $post->post_type, $post_type, true ) && in_array( $post->post_status, $post_status, true );

		return apply_filters( 'w3tc_flushable_post', $flushable, $post, $w3tc_module );
	}

	/**
	 * Checks if post belongs to a custom post type.
	 *
	 * @since 2.1.7
	 *
	 * @static
	 *
	 * @param object $post Post object.
	 *
	 * @return bool
	 */
	public static function is_custom_post_type( $post ) {
		$post_type = get_post_type_object( $post->post_type );

		// post type not found belongs to default post type(s).
		if ( empty( $post_type ) ) {
			return false;
		}

		// check if custom.
		if ( false === $post_type->_builtin ) {
			return true;
		}

		return false;
	}

	/**
	 * Converts value to boolean.
	 *
	 * @static
	 *
	 * @param mixed $w3tc_value Value.
	 *
	 * @return bool
	 */
	public static function to_boolean( $w3tc_value ) {
		if ( is_string( $w3tc_value ) ) {
			switch ( strtolower( $w3tc_value ) ) {
				case '+':
				case '1':
				case 'y':
				case 'on':
				case 'yes':
				case 'true':
				case 'enabled':
					return true;

				case '-':
				case '0':
				case 'n':
				case 'no':
				case 'off':
				case 'false':
				case 'disabled':
					return false;
			}
		}

		return (bool) $w3tc_value;
	}

	/**
	 * Returns the apache, nginx version.
	 *
	 * @static
	 *
	 * @return string
	 */
	public static function get_server_version() {
		$sig     = explode(
			'/',
			isset( $_SERVER['SERVER_SOFTWARE'] ) ?
				htmlspecialchars( stripslashes( $_SERVER['SERVER_SOFTWARE'] ) ) : '' // phpcs:ignore
		);
		$temp    = isset( $sig[1] ) ? explode( ' ', $sig[1] ) : array( '0' );
		$version = $temp[0];

		return $version;
	}

	/**
	 * Checks if current request is REST REQUEST.
	 *
	 * @static
	 *
	 * @param string $w3tc_url URL.
	 *
	 * @return string
	 */
	public static function is_rest_request( $w3tc_url ) {
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return true;
		}

		/**
		 * In case when called before constant is set
		 * wp filters are not available in that case.
		 */
		return preg_match( '~' . W3TC_WP_JSON_URI . '~', $w3tc_url );
	}

	/**
	 * Reset microcache.
	 *
	 * @since 0.14.2
	 *
	 * @static
	 *
	 * @return void
	 */
	public static function reset_microcache() {
		global $w3tc_w3_current_blog_id;
		$w3tc_w3_current_blog_id = null;

		self::$is_using_master_config = null;
	}

	/**
	 * Removes blank lines, trim values, removes duplicates, and sorts array.
	 *
	 * @since 2.4.3
	 *
	 * @param array $values Array of values.
	 *
	 * @return array
	 */
	public static function clean_array( $values ) {
		if ( ! empty( $values ) && is_array( $values ) ) {
			$values = array_unique(
				array_filter(
					array_map(
						'trim',
						$values
					),
					'strlen'
				)
			);
			sort( $values );
		}

		return $values;
	}

	/**
	 * Parses textarea setting value from string to array.
	 *
	 * @since 2.4.3
	 *
	 * @param string $w3tc_value Value.
	 *
	 * @return array
	 */
	public static function textarea_to_array( $w3tc_value ) {
		$values_array = array();

		if ( ! empty( $w3tc_value ) ) {
			$values_array = self::clean_array(
				preg_split(
					'/\R/',
					$w3tc_value,
					0,
					PREG_SPLIT_NO_EMPTY
				)
			);
		}

		return $values_array;
	}

	/**
	 * Is there a partial array intersections match?
	 *
	 * Returns true if any entries between the tewo arrays match string endings or in whole.
	 *
	 * @since  2.7.4
	 *
	 * @static
	 *
	 * @param array $array1 Array 1.
	 * @param array $array2 Array 2.
	 *
	 * @return bool
	 */
	public static function array_intersect_partial( array $array1, array $array2 ): bool {
		foreach ( $array1 as $url1 ) {
			foreach ( $array2 as $url2 ) {
				/**
				 * Parse array1 URLs to handle both full URLs and relative paths.
				 * If homepage then 'path' will be null, set to '/'.
				 */
				$parsed_url1         = \wp_parse_url( \trim( $url1, '/' ) );
				$parsed_url1['path'] = $parsed_url1['path'] ?? '/';

				/**
				 * Parse array2 URLs to handle both full URLs and relative paths.
				 * If value is '/' for homepage then don't trim, otherwise tirm.
				 */
				$parsed_url2 = \wp_parse_url( '/' === $url2 ? '/' : \trim( $url2, '/' ) );

				$is_host_set = isset( $parsed_url1['host'], $parsed_url2['host'] );

				if ( $url1 === $url2 ) {
					// Direct comparison for full URLs that are identical.
					return true;
				} elseif (
					isset( $parsed_url1['path'], $parsed_url2['path'] )
					&& (
						\substr( $parsed_url1['path'], -\strlen( $parsed_url2['path'] ) ) === $parsed_url2['path'] ||
						\substr( $parsed_url2['path'], -\strlen( $parsed_url1['path'] ) ) === $parsed_url1['path']
					) && ( ! $is_host_set || ( $is_host_set && $parsed_url1['host'] === $parsed_url2['host'] ) )
				) {
					/**
					 * Check if both parsed URLs have 'path' and 'host' component and if they match.
					 * If either 'host' is not set but 'path' matches, consider it a match.
					 */
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Generates an appropriate timestamp for WP cron using a selected time during the day in the form of an integer.
	 * Adjusts for discrepacy in timezones between WP and system and adds a day if the result is in the past.
	 *
	 * @since  2.8.0
	 *
	 * @static
	 *
	 * @param int $cron_time Cron schedule time.
	 *
	 * @return int
	 */
	public static function get_cron_schedule_time( int $cron_time = 0 ): int {
		// Get the current time in WordPress timezone.
		$current_time_wp = new \DateTime( 'now', wp_timezone() );

		// Convert the selected cron time into hours and minutes.
		$w3tc_hour   = floor( $cron_time / 60 );
		$w3tc_minute = $cron_time % 60;

		// Create a DateTime for today at the specified hour and minute in the user's timezone.
		$scheduled_time_user = new \DateTime( 'today', wp_timezone() );
		$scheduled_time_user->setTime( $w3tc_hour, $w3tc_minute );

		// Convert the user's scheduled time to UTC for WordPress.
		$scheduled_time_utc = clone $scheduled_time_user;
		$scheduled_time_utc->setTimezone( new \DateTimeZone( 'UTC' ) );

		// If the selected time has already passed today in UTC, schedule for tomorrow.
		if ( $scheduled_time_utc <= $current_time_wp ) {
			$scheduled_time_utc->modify( '+1 day' );
		}

		return $scheduled_time_utc->getTimestamp();
	}

	/**
	 * Tests the WP Cron spawning system and reports back its status.
	 *
	 * This command tests the spawning system by performing the following steps:
	 *
	 * * Checks to see if the `DISABLE_WP_CRON` constant is set; errors if true
	 * because WP-Cron is disabled.
	 * * Checks to see if the `ALTERNATE_WP_CRON` constant is set; warns if true.
	 * * Attempts to spawn WP-Cron over HTTP; warns if non 200 response code is
	 * returned.
	 *
	 * @since 2.8.0
	 *
	 * @link  https://github.com/wp-cli/cron-command/blob/v2.3.1/src/Cron_Command.php#L14-L55
	 *
	 * @return bool
	 */
	public static function is_wpcron_working(): bool {
		if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) {
			$errormsg = 'The DISABLE_WP_CRON constant is set to true. WP-Cron spawning is disabled.';
			return false;
		}

		if ( defined( 'ALTERNATE_WP_CRON' ) && ALTERNATE_WP_CRON ) {
			$errormsg = 'The ALTERNATE_WP_CRON constant is set to true. WP-Cron spawning is not asynchronous.';
			return false;
		}

		$spawn = self::get_cron_spawn();

		if ( is_wp_error( $spawn ) ) {
			$errormsg = sprintf( 'WP-Cron spawn failed with error: %s', $spawn->get_error_message() );
			return false;
		}

		$code         = wp_remote_retrieve_response_code( $spawn );
		$w3tc_message = wp_remote_retrieve_response_message( $spawn );

		if ( 200 === $code ) {
			// WP-Cron spawning is working as expected.
			return true;
		} else {
			$errormsg = sprintf( 'WP-Cron spawn returned HTTP status code: %1$s %2$s', $code, $w3tc_message );
			return false;
		}
	}

	/**
	 * Spawns a request to `wp-cron.php` and return the response.
	 *
	 * This function is designed to mimic the functionality in `spawn_cron()`
	 * with the addition of returning the result of the `wp_remote_post()`
	 * request.
	 *
	 * @since 2.8.0
	 *
	 * @link  https://github.com/wp-cli/cron-command/blob/v2.3.1/src/Cron_Command.php#L57-L91
	 *
	 * @return WP_Error|array The response or WP_Error on failure.
	 */
	protected static function get_cron_spawn() {
		$sslverify     = false;
		$doing_wp_cron = sprintf( '%.22F', microtime( true ) );

		$cron_request_array = array(
			'url'  => site_url( 'wp-cron.php?doing_wp_cron=' . $doing_wp_cron ),
			'key'  => $doing_wp_cron,
			'args' => array(
				'timeout'   => 3,
				'blocking'  => true,
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Calling native WordPress hook.
				'sslverify' => apply_filters( 'https_local_ssl_verify', $sslverify ),
			),
		);

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Calling native WordPress hook.
		$cron_request = apply_filters( 'cron_request', $cron_request_array );

		// Enforce a blocking request in case something that's hooked onto the 'cron_request' filter sets it to false.
		$cron_request['args']['blocking'] = true;

		$w3tc_result = wp_remote_post( $cron_request['url'], $cron_request['args'] );

		return $w3tc_result;
	}

	/**
	 * Validated client IP for the current request.
	 *
	 * Forwarded headers are ignored unless the TCP peer is inside
	 * `common.trusted_proxies` (plus Cloudflare ranges when that
	 * extension is active). Precedence when the peer is trusted:
	 * CF-Connecting-IP, X-Real-IP, X-Forwarded-For (right-to-left,
	 * skip trusted hops), Forwarded for= (same walk), then the peer.
	 *
	 * Malformed hops are skipped. Direct / untrusted requests return
	 * the validated REMOTE_ADDR (or empty when it is not an IP).
	 *
	 * @since 2.10.6
	 *
	 * @param array|null $server Optional server array; defaults to $_SERVER.
	 * @return string Valid IP or empty string.
	 */
	public static function get_client_ip( $server = null ) {
		$server = self::server_vars( $server );
		$peer   = self::get_connecting_ip( $server );

		if ( '' === $peer || ! self::is_trusted_proxy( $peer ) ) {
			return $peer;
		}

		if ( self::ip_in_cidrs( $peer, self::cloudflare_proxy_cidrs() ) ) {
			$cf = self::parse_ip_token( isset( $server['HTTP_CF_CONNECTING_IP'] ) ? $server['HTTP_CF_CONNECTING_IP'] : '' );
			if ( '' !== $cf ) {
				return $cf;
			}
		}

		$real = self::parse_ip_token( isset( $server['HTTP_X_REAL_IP'] ) ? $server['HTTP_X_REAL_IP'] : '' );
		if ( '' !== $real ) {
			return $real;
		}

		$from_xff = self::client_ip_from_chain(
			isset( $server['HTTP_X_FORWARDED_FOR'] ) ? (string) $server['HTTP_X_FORWARDED_FOR'] : ''
		);
		if ( '' !== $from_xff ) {
			return $from_xff;
		}

		$from_fwd = self::client_ip_from_forwarded(
			isset( $server['HTTP_FORWARDED'] ) ? (string) $server['HTTP_FORWARDED'] : ''
		);
		if ( '' !== $from_fwd ) {
			return $from_fwd;
		}

		$remote = self::parse_ip_token( isset( $server['REMOTE_ADDR'] ) ? $server['REMOTE_ADDR'] : '' );
		if ( '' !== $remote ) {
			return $remote;
		}

		return $peer;
	}

	/**
	 * TCP peer IP (pre-rewrite REMOTE_ADDR when stashed).
	 *
	 * @since 2.10.6
	 *
	 * @param array|null $server Optional server array.
	 * @return string Valid IP or empty string.
	 */
	public static function get_connecting_ip( $server = null ) {
		$server = self::server_vars( $server );
		if ( ! empty( $server['W3TC_CONNECTING_ADDR'] ) ) {
			$stashed = self::parse_ip_token( $server['W3TC_CONNECTING_ADDR'] );
			if ( '' !== $stashed ) {
				return $stashed;
			}
		}

		return self::parse_ip_token( isset( $server['REMOTE_ADDR'] ) ? $server['REMOTE_ADDR'] : '' );
	}

	/**
	 * Whether $ip is inside a trusted-proxy CIDR (config + filter).
	 *
	 * @since 2.10.6
	 *
	 * @param string $ip Candidate IP.
	 * @return bool
	 */
	public static function is_trusted_proxy( $ip ) {
		$ip = self::parse_ip_token( $ip );
		if ( '' === $ip ) {
			return false;
		}

		return self::ip_in_cidrs( $ip, self::trusted_proxy_cidrs() );
	}

	/**
	 * Normalize a header token to a canonical IP, or empty if invalid.
	 *
	 * Accepts IPv4, IPv6, dotted-quad:port, and bracketed IPv6.
	 *
	 * @since 2.10.6
	 *
	 * @param mixed $token Raw header hop.
	 * @return string
	 */
	public static function parse_ip_token( $token ) {
		if ( ! \is_scalar( $token ) ) {
			return '';
		}

		$token = \trim( (string) $token );
		if ( \function_exists( 'wp_unslash' ) ) {
			$token = (string) \wp_unslash( $token );
		} else {
			$token = \stripslashes( $token );
		}
		$token = \trim( $token, " \t\"'" );

		if ( '' === $token ) {
			return '';
		}

		if ( '[' === $token[0] ) {
			$end = \strpos( $token, ']' );
			if ( false === $end ) {
				return '';
			}
			$token = \substr( $token, 1, $end - 1 );
		} elseif ( \substr_count( $token, ':' ) === 1 && false !== \strpos( $token, '.' ) ) {
			$token = \substr( $token, 0, (int) \strrpos( $token, ':' ) );
		}

		if ( false === \filter_var( $token, FILTER_VALIDATE_IP ) ) {
			return '';
		}

		return $token;
	}

	/**
	 * True when $ip is inside any CIDR or exact address in $cidrs.
	 * Malformed prefixes (empty, non-digit, or bits < 1) are ignored.
	 *
	 * @since 2.10.6
	 *
	 * @param string $ip    Candidate IP.
	 * @param array  $cidrs CIDR or exact IPs.
	 * @return bool
	 */
	public static function ip_in_cidrs( $ip, $cidrs ) {
		$packed = \inet_pton( $ip );
		if ( false === $packed ) {
			return false;
		}

		foreach ( (array) $cidrs as $cidr ) {
			if ( ! \is_scalar( $cidr ) ) {
				continue;
			}
			$cidr = \trim( (string) $cidr );
			if ( '' === $cidr ) {
				continue;
			}

			$slash = \strpos( $cidr, '/' );
			if ( false === $slash ) {
				$net_packed = \inet_pton( $cidr );
				if ( false !== $net_packed && $net_packed === $packed ) {
					return true;
				}
				continue;
			}

			$net    = \substr( $cidr, 0, $slash );
			$prefix = \trim( \substr( $cidr, $slash + 1 ) );
			if ( '' === $prefix || ! \ctype_digit( $prefix ) ) {
				continue;
			}
			$bits = (int) $prefix;
			$netp = \inet_pton( $net );
			if ( false === $netp || \strlen( $netp ) !== \strlen( $packed ) ) {
				continue;
			}

			$max = \strlen( $packed ) * 8;
			if ( $bits < 1 || $bits > $max ) {
				continue;
			}

			$full_bytes = (int) \floor( $bits / 8 );
			$rem        = $bits % 8;
			if ( 0 !== \substr_compare( $packed, $netp, 0, $full_bytes ) ) {
				continue;
			}
			if ( 0 === $rem ) {
				return true;
			}

			$mask = 0xff << ( 8 - $rem ) & 0xff;
			if ( ( \ord( $packed[ $full_bytes ] ) & $mask ) === ( \ord( $netp[ $full_bytes ] ) & $mask ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Stash the TCP peer before rewriting REMOTE_ADDR.
	 *
	 * @since 2.10.6
	 *
	 * @param string $peer Connecting IP already validated.
	 * @return void
	 */
	public static function stash_connecting_ip( $peer ) {
		$peer = self::parse_ip_token( $peer );
		if ( '' === $peer ) {
			return;
		}
		if ( empty( $_SERVER['W3TC_CONNECTING_ADDR'] ) ) {
			$_SERVER['W3TC_CONNECTING_ADDR'] = $peer;
		}
	}

	/**
	 * Returns the provided server array, falling back to $_SERVER.
	 *
	 * @since 2.10.6
	 *
	 * @param array|null $server Server array.
	 * @return array
	 */
	private static function server_vars( $server ) {
		if ( \is_array( $server ) ) {
			return $server;
		}

		return isset( $_SERVER ) && \is_array( $_SERVER ) ? $_SERVER : array();
	}

	/**
	 * Configured trusted-proxy CIDRs, including Cloudflare ranges when
	 * that extension is active. Filter: `w3tc_trusted_proxies`.
	 *
	 * @since 2.10.6
	 *
	 * @return array
	 */
	private static function trusted_proxy_cidrs() {
		$cidrs = array();

		if ( \class_exists( __NAMESPACE__ . '\\Dispatcher' ) ) {
			try {
				$config = Dispatcher::config();
				$cidrs  = $config->get_array( 'common.trusted_proxies' );
				if ( ! \is_array( $cidrs ) ) {
					$cidrs = array();
				}
			} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				$cidrs = array();
			}
		}

		$cidrs = \array_merge( $cidrs, self::cloudflare_proxy_cidrs() );

		if ( \function_exists( 'apply_filters' ) ) {
			$cidrs = \apply_filters( 'w3tc_trusted_proxies', $cidrs );
		}

		return \is_array( $cidrs ) ? $cidrs : array();
	}

	/**
	 * Cloudflare edge CIDRs from ConfigState (where the admin refresh
	 * writes them), with config nested keys as fallback. Filter:
	 * `w3tc_cloudflare_proxy_cidrs`.
	 *
	 * CF-Connecting-IP is ignored unless the TCP peer is in this list
	 * (not merely common.trusted_proxies).
	 *
	 * @since 2.10.6
	 *
	 * @return array
	 */
	private static function cloudflare_proxy_cidrs() {
		$cidrs = array();

		if ( \class_exists( __NAMESPACE__ . '\\Dispatcher' ) ) {
			try {
				$config = Dispatcher::config();
				if ( \method_exists( $config, 'is_extension_active' )
					&& $config->is_extension_active( 'cloudflare' ) ) {
					$state = Dispatcher::config_state_master();
					$cidrs = \array_merge(
						(array) $state->get_array( 'extension.cloudflare.ips.ip4' ),
						(array) $state->get_array( 'extension.cloudflare.ips.ip6' ),
						(array) $config->get_array( array( 'cloudflare', 'ips.ip4' ) ),
						(array) $config->get_array( array( 'cloudflare', 'ips.ip6' ) )
					);
				}
			} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				$cidrs = array();
			}
		}

		if ( \function_exists( 'apply_filters' ) ) {
			$cidrs = \apply_filters( 'w3tc_cloudflare_proxy_cidrs', $cidrs );
		}

		return \is_array( $cidrs ) ? $cidrs : array();
	}

	/**
	 * First untrusted valid hop walking X-Forwarded-For right-to-left.
	 *
	 * @since 2.10.6
	 *
	 * @param string $header Raw header.
	 * @return string
	 */
	private static function client_ip_from_chain( $header ) {
		$hops = \array_reverse( \explode( ',', $header ) );
		foreach ( $hops as $hop ) {
			$ip = self::parse_ip_token( $hop );
			if ( '' === $ip ) {
				continue;
			}
			if ( ! self::is_trusted_proxy( $ip ) ) {
				return $ip;
			}
		}

		return '';
	}

	/**
	 * First untrusted valid for= hop in RFC 7239 Forwarded.
	 *
	 * @since 2.10.6
	 *
	 * @param string $header Raw header.
	 * @return string
	 */
	private static function client_ip_from_forwarded( $header ) {
		if ( ! \preg_match_all( '/for=("[^"]{1,80}"|[^;,\s]{1,80})/i', $header, $matches ) ) {
			return '';
		}

		$hops = \array_reverse( $matches[1] );
		foreach ( $hops as $hop ) {
			$ip = self::parse_ip_token( $hop );
			if ( '' === $ip ) {
				continue;
			}
			if ( ! self::is_trusted_proxy( $ip ) ) {
				return $ip;
			}
		}

		return '';
	}

	/**
	 * Scheme advertised by a trusted proxy. Last valid hop wins
	 * (closest proxy), matching X-Forwarded-For right-to-left.
	 *
	 * @since 2.10.6
	 *
	 * @param array $server Server array.
	 * @return string `http`, `https`, or empty.
	 */
	private static function forwarded_proto( $server ) {
		if ( ! empty( $server['HTTP_X_FORWARDED_PROTO'] ) ) {
			$hops = \array_reverse( \explode( ',', (string) $server['HTTP_X_FORWARDED_PROTO'] ) );
			foreach ( $hops as $hop ) {
				$token = \strtolower( \trim( $hop ) );
				$token = \preg_replace( '/[^a-z0-9]/', '', $token );
				if ( 'https' === $token || 'http' === $token ) {
					return $token;
				}
			}
		}

		if ( ! empty( $server['HTTP_FORWARDED'] )
			&& \preg_match_all( '/(?:^|[,;\\s])proto=(https|http)\b/i', (string) $server['HTTP_FORWARDED'], $m ) ) {
			return \strtolower( $m[1][ \count( $m[1] ) - 1 ] );
		}

		return '';
	}

	/**
	 * Gets the BoldGrid API URL
	 *
	 * This URL can be overridden by defining W3TC_API2_URL. Overrides
	 * must be https on `w3-edge.com` / `*.w3-edge.com`; anything else
	 * falls back to the production default.
	 *
	 * @since 2.8.3
	 *
	 * @return string The API URL to use for requests.
	 */
	public static function get_api_base_url() {
		$default = 'https://api2.w3-edge.com';

		if ( ! \defined( 'W3TC_API2_URL' ) || ! W3TC_API2_URL ) {
			return $default;
		}

		$candidate = W3TC_API2_URL;
		if ( ! Util_Url::is_https_host_allowlisted( $candidate, array( 'w3-edge.com' ), array( '.w3-edge.com' ) ) ) {
			return $default;
		}

		$sanitized = \esc_url( $candidate, array( 'https' ), '' );
		return ( \is_string( $sanitized ) && '' !== $sanitized ) ? $sanitized : $default;
	}

	/**
	 * Headers for an Always Cached regeneration request.
	 *
	 * A configured worker secret is sent as a Bearer token. Otherwise the
	 * worker stores a one-time proof in the shared options table, because the
	 * callback may be handled by a different app server than the worker.
	 *
	 * @since 2.11.1
	 *
	 * @param string $item_key Queue item key carried in the regeneration header.
	 *
	 * @return array Empty when a proof could not be issued.
	 */
	public static function alwayscached_request_headers( $item_key ) {
		$headers = array(
			'w3tcalwayscached' => (string) $item_key,
		);

		if ( \defined( 'W3TC_WORKER_SECRET' ) && '' !== \W3TC_WORKER_SECRET ) {
			$headers['Authorization'] = 'Bearer ' . \W3TC_WORKER_SECRET;
			return $headers;
		}

		$token = self::alwayscached_issue_proof();
		if ( '' === $token ) {
			return array();
		}

		$headers['Authorization'] = 'Bearer ' . $token;
		return $headers;
	}

	/**
	 * Whether a Bearer token matches a fresh Always Cached worker proof.
	 *
	 * The mac is checked before any database query. A stale, unknown, or
	 * forged token is rejected. A valid proof is single-use.
	 *
	 * @since 2.11.1
	 *
	 * @param string $token Presented bearer token.
	 *
	 * @return bool
	 */
	public static function alwayscached_consume_proof( $token ) {
		$nonce = self::alwayscached_proof_nonce( $token );
		if ( '' === $nonce ) {
			return false;
		}

		$name = self::alwayscached_proof_name( $nonce );

		return (bool) self::alwayscached_proof_call(
			static function ( $db, $table ) use ( $name ) {
				$row = $db->get_row(
					$db->prepare(
						"SELECT option_value FROM `$table` WHERE option_name = %s LIMIT 1",
						$name
					)
				);

				$db->query(
					$db->prepare(
						"DELETE FROM `$table` WHERE option_name = %s",
						$name
					)
				);

				if ( ! \is_object( $row ) || ! isset( $row->option_value ) ) {
					return false;
				}

				$issued = (int) $row->option_value;

				return $issued > 0 && ( \time() - $issued ) <= 120;
			}
		);
	}

	/**
	 * Writes a short-lived unguessable proof for one worker callback.
	 *
	 * The row lives in the base options table so every app server can read it.
	 *
	 * @since 2.11.1
	 *
	 * @return string Token, or empty when the proof could not be stored.
	 */
	private static function alwayscached_issue_proof() {
		$key = self::alwayscached_proof_key();
		if ( '' === $key ) {
			return '';
		}

		try {
			$nonce = \bin2hex( \random_bytes( 16 ) );
		} catch ( \Exception $e ) {
			return '';
		}

		$token  = $nonce . '.' . \substr( \hash_hmac( 'sha256', $nonce, $key ), 0, 32 );
		$name   = self::alwayscached_proof_name( $nonce );
		$issued = (string) \time();
		$stored = self::alwayscached_proof_call(
			static function ( $db, $table ) use ( $name, $issued ) {
				$db->query(
					$db->prepare(
						"DELETE FROM `$table` WHERE option_name LIKE %s AND option_value+0 < %d",
						'w3tc-worker-proof-%',
						\time() - 120
					)
				);

				$inserted = $db->query(
					$db->prepare(
						"INSERT INTO `$table` (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
						$name,
						$issued
					)
				);

				return false !== $inserted;
			}
		);

		return $stored ? $token : '';
	}

	/**
	 * Option name for a proof nonce. The bearer token itself is not stored.
	 *
	 * @since 2.11.1
	 *
	 * @param string $nonce Proof nonce.
	 *
	 * @return string
	 */
	private static function alwayscached_proof_name( $nonce ) {
		return 'w3tc-worker-proof-' . \hash( 'sha256', $nonce );
	}

	/**
	 * Nonce from a bearer token whose mac matches this site's AUTH_KEY.
	 *
	 * @since 2.11.1
	 *
	 * @param string $token Presented bearer token.
	 *
	 * @return string Empty when the token is forged or unsigned.
	 */
	private static function alwayscached_proof_nonce( $token ) {
		if ( ! \is_string( $token ) || ! \preg_match( '/^([a-f0-9]{32})\.([a-f0-9]{32})$/', $token, $matches ) ) {
			return '';
		}

		$key = self::alwayscached_proof_key();
		if ( '' === $key ) {
			return '';
		}

		$expected = \substr( \hash_hmac( 'sha256', $matches[1], $key ), 0, 32 );
		if ( ! \hash_equals( $expected, $matches[2] ) ) {
			return '';
		}

		return $matches[1];
	}

	/**
	 * Site key used to authenticate a worker proof before opening the database.
	 *
	 * @since 2.11.1
	 *
	 * @return string Empty when AUTH_KEY is unavailable.
	 */
	private static function alwayscached_proof_key() {
		if ( ! \defined( 'AUTH_KEY' ) || ! \is_string( \AUTH_KEY ) || '' === \AUTH_KEY ) {
			return '';
		}

		return \AUTH_KEY;
	}

	/**
	 * Base options table shared by the worker and the early page cache.
	 *
	 * @since 2.11.1
	 *
	 * @return string Empty when the table name is not a safe identifier.
	 */
	private static function alwayscached_proof_table() {
		global $wpdb, $table_prefix;

		$prefix = ( isset( $wpdb->base_prefix ) && \is_string( $wpdb->base_prefix ) && '' !== $wpdb->base_prefix ) ? $wpdb->base_prefix : $table_prefix;
		$table  = $prefix . 'options';

		if ( ! \is_string( $table ) || ! \preg_match( '/^[A-Za-z0-9_]+$/', $table ) ) {
			return '';
		}

		return $table;
	}

	/**
	 * Runs a proof query with the loaded database, or an early connection.
	 *
	 * Page cache authentication runs before WordPress creates `$wpdb`.
	 *
	 * @since 2.11.1
	 *
	 * @param callable $callback Receives the database handle and options table.
	 *
	 * @return mixed False when no database is available.
	 */
	private static function alwayscached_proof_call( $callback ) {
		$table = self::alwayscached_proof_table();
		if ( '' === $table ) {
			return false;
		}

		global $wpdb;
		if ( isset( $wpdb ) && ! empty( $wpdb->ready ) ) {
			return $callback( $wpdb, $table );
		}

		if ( ! \defined( 'DB_USER' ) || ! \defined( 'DB_PASSWORD' ) || ! \defined( 'DB_NAME' ) || ! \defined( 'DB_HOST' ) ) {
			return false;
		}

		if ( ! \class_exists( __NAMESPACE__ . '\\_WpdbEssentials', false ) ) {
			require_once __DIR__ . '/ConfigDbStorage.php';
		}

		$db = new _WpdbEssentials( \DB_USER, \DB_PASSWORD, \DB_NAME, \DB_HOST );
		if ( empty( $db->ready ) ) {
			return false;
		}

		try {
			return $callback( $db, $table );
		} finally {
			$db->close();
		}
	}
}
