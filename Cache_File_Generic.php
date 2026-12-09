<?php
/**
 * File: Cache_File_Generic.php
 *
 * @package W3TC
 */

namespace W3TC;

/**
 * Class Cache_File_Generic
 *
 * Disk:Enhanced file cache
 *
 * phpcs:disable PSR2.Methods.MethodDeclaration.Underscore
 * phpcs:disable PSR2.Classes.PropertyDeclaration.Underscore
 * phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged
 * phpcs:disable Squiz.Strings.DoubleQuoteUsage.NotRequired
 * phpcs:disable WordPress.WP.AlternativeFunctions
 */
class Cache_File_Generic extends Cache_File {
	/**
	 * Expire
	 *
	 * @var integer
	 */
	private $_expire = 0;

	/**
	 * PHP5-style constructor
	 *
	 * @param Config $w3tc_config Config.
	 *
	 * @return void
	 */
	public function __construct( $w3tc_config = array() ) {
		parent::__construct( $w3tc_config );

		$this->_expire = ( isset( $w3tc_config['expire'] ) ? (int) $w3tc_config['expire'] : 0 );

		if ( ! $this->_expire || $this->_expire > W3TC_CACHE_FILE_EXPIRE_MAX ) {
			$this->_expire = W3TC_CACHE_FILE_EXPIRE_MAX;
		}
	}

	/**
	 * Resolve a cache key to an absolute path under the cache root.
	 *
	 * Rejects parent-directory segments, NUL bytes, absolute paths, and drive
	 * prefixes. Walks existing ancestors with realpath() so symlink escapes
	 * outside `_cache_dir` (and `W3TC_CACHE_DIR` when defined) are refused —
	 * including when the final directory already exists. When the cache root
	 * is not on disk yet, confinement uses the normalized `W3TC_CACHE_DIR`
	 * string so callers can recreate it.
	 *
	 * @since 2.10.5
	 *
	 * @param string $w3tc_key   Key.
	 * @param string $w3tc_group Group.
	 *
	 * @return string|false Absolute path under `_cache_dir`, or false when rejected.
	 */
	private function _resolve_path( $w3tc_key, $w3tc_group = '' ) {
		if ( ! \is_string( $w3tc_key ) || '' === $w3tc_key || false !== \strpos( $w3tc_key, "\0" ) ) {
			return false;
		}

		if ( ! \is_string( $w3tc_group ) || false !== \strpos( $w3tc_group, "\0" ) ) {
			return false;
		}

		$key_norm   = \str_replace( '\\', '/', $w3tc_key );
		$group_norm = \str_replace( '\\', '/', $w3tc_group );

		if ( false !== \strpos( $key_norm, '..' ) || false !== \strpos( $group_norm, '..' ) ) {
			return false;
		}

		if ( '' !== $key_norm && ( '/' === $key_norm[0] || \preg_match( '#^[a-zA-Z]:/#', $key_norm ) ) ) {
			return false;
		}

		if ( '' !== $group_norm && ( '/' === $group_norm[0] || \preg_match( '#^[a-zA-Z]:/#', $group_norm ) ) ) {
			return false;
		}

		$sub_path = ( '' === $group_norm ? '' : $group_norm . '/' ) . $key_norm;

		$w3tc_norm = null;
		if ( \defined( 'W3TC_CACHE_DIR' ) ) {
			$w3tc_base = \realpath( W3TC_CACHE_DIR );
			if ( false !== $w3tc_base ) {
				$w3tc_norm = \rtrim( \str_replace( '\\', '/', $w3tc_base ), '/' );
			} else {
				$w3tc_norm = \rtrim( \str_replace( '\\', '/', Util_Environment::realpath( W3TC_CACHE_DIR ) ), '/' );
				if ( '' === $w3tc_norm ) {
					return false;
				}
			}
		}

		$base = \realpath( $this->_cache_dir );
		if ( false === $base ) {
			if ( null === $w3tc_norm ) {
				return false;
			}

			$w3tc_prefix = $w3tc_norm . '/';
			$cache_norm  = \rtrim( \str_replace( '\\', '/', $this->_cache_dir ), '/' );

			if ( $cache_norm !== $w3tc_norm && 0 !== \strpos( $cache_norm, $w3tc_prefix ) ) {
				return false;
			}

			$candidate   = $cache_norm . '/' . \ltrim( $sub_path, '/' );
			$candidate_n = \str_replace( '\\', '/', $candidate );
			if ( $candidate_n !== $w3tc_norm && 0 !== \strpos( $candidate_n, $w3tc_prefix ) ) {
				return false;
			}

			$base_norm   = $w3tc_norm;
			$base_prefix = $w3tc_prefix;
		} else {
			$base_norm   = \rtrim( \str_replace( '\\', '/', $base ), '/' );
			$base_prefix = $base_norm . '/';

			if ( null !== $w3tc_norm ) {
				$w3tc_prefix = $w3tc_norm . '/';
				if ( $base_norm !== $w3tc_norm && 0 !== \strpos( $base_norm, $w3tc_prefix ) ) {
					return false;
				}
			}

			$candidate = $base_prefix . \ltrim( $sub_path, '/' );
		}

		$probe = $candidate;
		while ( true ) {
			$fs = \realpath( $probe );
			if ( false !== $fs ) {
				$resolved = \str_replace( '\\', '/', $fs );
				if ( $resolved === $base_norm || 0 === \strpos( $resolved, $base_prefix ) ) {
					break;
				}

				$probe_norm = \str_replace( '\\', '/', $probe );
				if ( $probe_norm === $base_norm || 0 === \strpos( $probe_norm, $base_prefix ) ) {
					return false;
				}

				$candidate_n = \str_replace( '\\', '/', $candidate );
				if ( $candidate_n !== $base_norm && 0 !== \strpos( $candidate_n, $base_prefix ) ) {
					return false;
				}
				break;
			}

			$parent = \dirname( $probe );
			if ( $parent === $probe || '' === $parent ) {
				$candidate_n = \str_replace( '\\', '/', $candidate );
				if ( $candidate_n !== $base_norm && 0 !== \strpos( $candidate_n, $base_prefix ) ) {
					return false;
				}
				break;
			}
			$probe = $parent;
		}

		return $candidate;
	}

	/**
	 * Keeps a stored page when the new content is identical, instead of replacing it.
	 *
	 * Apache builds ETag and Last-Modified from the file mtime (`FileETag MTime Size`), so a
	 * rewrite of unchanged HTML makes browsers download it again. The same mtime is the
	 * freshness clock for Cache_File_Cleaner_Generic, and the one the Always Cached
	 * ahead-generation clean compares with `before_time`. An old file is only kept while
	 * enough of the lifetime is left, so a regenerated page is not expired right after it
	 * was written; otherwise the file is rewritten with a new mtime.
	 *
	 * Pages are compared without the trailing W3TC footer comment, see {@see self::strip_footer()},
	 * since its "Served from" time differs on every render. When only the footer differs the stored
	 * file, with its old footer, stays.
	 *
	 * The current file is checked first, then `$path . '_old'`, which a purge, flush or garbage
	 * collection pass leaves behind. A matching `_old` file is moved back with its mtime.
	 *
	 * @since 2.11.1
	 *
	 * @param string $path    Absolute cache file path.
	 * @param string $content New content, not empty.
	 * @param int    $expire  Lifetime in seconds, 0 for the configured one.
	 * @param array  $data    Cache entry. An optional `before_time` is the oldest mtime the ahead-generation clean keeps. An optional `c` is the compression of `content`.
	 *
	 * @return bool True when a file with this content is in place at $path.
	 */
	private function keep_identical_file( $path, $content, $expire, $data ) {
		$lifetime = $expire > 0 ? min( $expire, W3TC_CACHE_FILE_EXPIRE_MAX ) : $this->_expire;
		$min_time = time() - intdiv( $lifetime, 2 );

		if ( ! empty( $data['before_time'] ) ) {
			$min_time = max( $min_time, (int) $data['before_time'] );
		}

		$compression = isset( $data['c'] ) ? (string) $data['c'] : '';
		$decoded     = $this->decode_content( $content, $compression );
		$body        = false === $decoded ? null : $this->strip_footer( $decoded );

		if ( $this->file_matches( $path, $content, $min_time, $compression, $body ) ) {
			return true;
		}

		$path_old = $path . '_old';
		if ( ! $this->file_matches( $path_old, $content, $min_time, $compression, $body ) ) {
			return false;
		}

		@unlink( $path );

		return @rename( $path_old, $path );
	}

	/**
	 * Checks whether a file holds this content, ignoring the footer comment, and is recent enough.
	 *
	 * @since 2.11.1
	 *
	 * @param string      $file        File path.
	 * @param string      $content     New content, as stored.
	 * @param int         $min_time    Oldest accepted mtime.
	 * @param string      $compression Compression of the content: gzip, deflate, br or empty.
	 * @param string|null $body        New content without its footer, null when it has no footer.
	 *
	 * @return bool
	 */
	private function file_matches( $file, $content, $min_time, $compression, $body ) {
		if ( ! is_file( $file ) ) {
			return false;
		}

		$mtime = @filemtime( $file );
		if ( ! $mtime || $mtime < $min_time ) {
			return false;
		}

		// Without a footer on the new page only identical bytes count.
		if ( null === $body ) {
			return @filesize( $file ) === strlen( $content ) && @file_get_contents( $file ) === $content;
		}

		$stored = @file_get_contents( $file );
		if ( ! is_string( $stored ) ) {
			return false;
		}

		if ( $stored === $content ) {
			return true;
		}

		$stored = $this->decode_content( $stored, $compression );
		if ( false === $stored ) {
			return false;
		}

		return $this->strip_footer( $stored ) === $body;
	}

	/**
	 * Returns the uncompressed form of stored page content.
	 *
	 * @since 2.11.1
	 *
	 * @param string $content     Content as stored.
	 * @param string $compression Compression: gzip, deflate, br or empty.
	 *
	 * @return string|false The HTML, or false when the content cannot be decoded here.
	 */
	private function decode_content( $content, $compression ) {
		switch ( $compression ) {
			case '':
				return $content;

			case 'gzip':
				return function_exists( 'gzdecode' ) ? @gzdecode( $content ) : false;

			case 'deflate':
				return function_exists( 'gzinflate' ) ? @gzinflate( $content ) : false;

			case 'br':
				return function_exists( 'brotli_uncompress' ) ? @brotli_uncompress( $content ) : false;

			default:
				return false;
		}
	}

	/**
	 * Removes the W3TC footer comment that ends a page.
	 *
	 * Generic_Plugin::ob_callback() appends one comment, `\r\n<!--\r\n...\r\n\r\nServed from: host @ date by W3 Total Cache\r\n-->`,
	 * before the page cache stores the page. Other `w3tc_footer_comment` lines (page cache engine, debug info,
	 * minify, CDN, object cache) are inside the same comment, so the whole block goes. Only a last comment that
	 * holds the "Served from" line is removed, and only when nothing but whitespace follows it.
	 *
	 * @since 2.11.1
	 *
	 * @param string $html Uncompressed page.
	 *
	 * @return string|null The page without the footer, null when it does not end with the footer.
	 */
	private function strip_footer( $html ) {
		$trimmed = rtrim( $html );
		if ( '-->' !== substr( $trimmed, -3 ) ) {
			return null;
		}

		$start = strrpos( $trimmed, '<!--' );
		if ( false === $start ) {
			return null;
		}

		$comment = substr( $trimmed, $start );
		if ( strpos( $comment, '-->' ) !== strlen( $comment ) - 3
			|| ! preg_match( '/Served from: [^\r\n]* @ [^\r\n]* by W3 Total Cache\s*-->$/', $comment )
		) {
			return null;
		}

		return substr( $trimmed, 0, $start );
	}

	/**
	 * Sets data
	 *
	 * @param string $w3tc_key    Key.
	 * @param string $w3tc_value  Value.
	 * @param int    $expire Time to expire.
	 * @param string $w3tc_group  Used to differentiate between groups of cache values.
	 *
	 * @return boolean
	 */
	public function set( $w3tc_key, $w3tc_value, $expire = 0, $w3tc_group = '' ) {
		$w3tc_key = $this->get_item_key( $w3tc_key );
		$path     = $this->_resolve_path( $w3tc_key, $w3tc_group );
		if ( false === $path ) {
			return false;
		}

		$dir = dirname( $path );

		if ( ! @is_dir( $dir ) ) {
			if ( \defined( 'W3TC_CACHE_DIR' ) && ! @is_dir( W3TC_CACHE_DIR ) ) {
				if ( ! Util_File::mkdir_from_safe( W3TC_CACHE_DIR, \dirname( W3TC_CACHE_DIR ) ) ) {
					return false;
				}
			}

			if ( ! Util_File::mkdir_from_safe( $dir, W3TC_CACHE_DIR ) ) {
				return false;
			}
		}

		$content = (string) $w3tc_value['content'];

		// Identical bytes keep the stored file, so its mtime (the ETag and Last-Modified Apache sends) stays the same.
		if ( '' !== $content && $this->keep_identical_file( $path, $content, (int) $expire, $w3tc_value ) ) {
			// some hostings create files with restrictive permissions not allowing apache to read it later.
			@chmod( $path, 0644 );
		} else {
			$tmppath = $path . '.' . getmypid();

			$fp = @fopen( $tmppath, 'wb' );
			if ( ! $fp ) {
				return false;
			}

			if ( $this->_locking ) {
				@flock( $fp, LOCK_EX );
			}

			@fputs( $fp, $content );

			if ( $this->_locking ) {
				@\fflush( $fp );
				@flock( $fp, LOCK_UN );
			}

			@fclose( $fp );

			$chmod = 0644;
			if ( defined( 'FS_CHMOD_FILE' ) ) {
				$chmod = FS_CHMOD_FILE;
			}

			@chmod( $tmppath, $chmod );

			// some hostings create files with restrictive permissions not allowing apache to read it later.
			@chmod( $path, 0644 );

			if ( @filesize( $tmppath ) > 0 ) {
				@unlink( $path );
				@rename( $tmppath, $path );
			}

			@unlink( $tmppath );
		}

		$old_entry_path = $path . '_old';
		@unlink( $old_entry_path );

		// Runs even without header rules, so a re-cache can remove .htaccess left by an earlier write.
		if ( Util_Environment::is_apache() ) {
			$rules = '';

			if ( isset( $w3tc_value['headers']['Content-Type'] ) && 'text/xml' === substr( $w3tc_value['headers']['Content-Type'], 0, 8 ) ) {

				$rules .= "<IfModule mod_mime.c>\n";
				$rules .= "    RemoveType .html_gzip\n";
				$rules .= "    AddType text/xml .html_gzip\n";
				$rules .= "    RemoveType .html\n";
				$rules .= "    AddType text/xml .html\n";
				$rules .= "</IfModule>\n";
			}

			if ( isset( $w3tc_value['headers'] ) ) {
				$headers = array();
				foreach ( $w3tc_value['headers'] as $h ) {
					if ( isset( $h['n'] ) && isset( $h['v'] ) ) {
						$h2 = apply_filters( 'w3tc_pagecache_set_header', $h, $h, 'file_generic' );

						if ( ! empty( $h2 ) ) {
							$name_escaped = $this->escape_header_name( $h2['n'] );
							if ( ! isset( $headers[ $name_escaped ] ) ) {
								$headers[ $name_escaped ] = array(
									'values'      => array(),
									'files_match' => $h2['files_match'],
								);
							}

							$value_escaped = $this->escape_header_value( $h2['v'] );
							if ( ! empty( $value_escaped ) ) {
								$headers[ $name_escaped ]['values'][] =
									"        Header add " .
									$name_escaped .
									" '" . $value_escaped . "'\n";
							}
						}
					}
				}

				$header_rules = '';
				foreach ( $headers as $name_escaped => $w3tc_value ) {
					// Link header doesnt apply to .xml assets.
					$header_rules .= '    <FilesMatch "' . $w3tc_value['files_match'] . "\">\n";
					$header_rules .= "        Header unset $name_escaped\n";
					$header_rules .= implode( "\n", $w3tc_value['values'] );
					$header_rules .= "    </FilesMatch>\n";
				}

				if ( ! empty( $header_rules ) ) {
					$rules .= "<IfModule mod_headers.c>\n";
					$rules .= $header_rules;
					$rules .= "</IfModule>\n";
				}
			}

			$htaccess_path = dirname( $path ) . DIRECTORY_SEPARATOR . '.htaccess';

			$htaccess_dir = \realpath( dirname( $path ) );
			$base_path    = \realpath( $this->_cache_dir );
			if ( false !== $htaccess_dir && false !== $base_path ) {
				$base_norm     = \rtrim( \str_replace( '\\', '/', $base_path ), '/' );
				$base_prefix   = $base_norm . '/';
				$htaccess_norm = \str_replace( '\\', '/', $htaccess_dir );
				$htaccess_ok   = ( $htaccess_norm === $base_norm || 0 === \strpos( $htaccess_norm, $base_prefix ) );

				if ( $htaccess_ok ) {
					if ( empty( $rules ) ) {
						// No rules now: drop the file an earlier write left, so its stale headers stop applying.
						if ( file_exists( $htaccess_path ) && ! $this->is_pgcache_rules_file( $htaccess_path ) ) {
							@unlink( $htaccess_path );
						}
					} else {
						@file_put_contents( $htaccess_path, $rules );

						$chmod = 0644;
						if ( defined( 'FS_CHMOD_FILE' ) ) {
							$chmod = FS_CHMOD_FILE;
						}

						@chmod( $htaccess_path, $chmod );
					}
				}
			}
		}

		return true;
	}

	/**
	 * Checks whether a .htaccess file holds the page cache rules block.
	 *
	 * On multisite each site's home page is cached in the folder that also holds that site's page cache rules.
	 *
	 * @since X.X.X
	 *
	 * @param string $htaccess_path Path to the .htaccess file.
	 *
	 * @return bool
	 */
	private function is_pgcache_rules_file( $htaccess_path ) {
		if ( ! \defined( 'W3TC_MARKER_BEGIN_PGCACHE_CACHE' ) ) {
			return false;
		}

		$contents = @\file_get_contents( $htaccess_path );

		return \is_string( $contents ) && false !== \strpos( $contents, W3TC_MARKER_BEGIN_PGCACHE_CACHE );
	}

	/**
	 * Escape header name
	 *
	 * @param string $v Value.
	 *
	 * @return array
	 */
	private function escape_header_name( $v ) {
		return preg_replace( '~[^0-9A-Za-z\-]~m', '_', $v );
	}

	/**
	 * Escape header value for Apache single-quoted Header directives.
	 *
	 * Strips CR/LF/NUL while preserving double quotes and Link angle
	 * brackets so HTTP/2 preload values (`<uri>; rel=preload; as=…`) stay
	 * RFC-valid inside the single-quoted Apache `Header add` context.
	 * Angle-bracket stripping belongs on directive tokens
	 * ({@see Util_Rule::sanitize_directive_value()}), not quoted header values.
	 *
	 * @param string $v Value.
	 *
	 * @return string
	 */
	private function escape_header_value( $v ) {
		if ( ! \is_string( $v ) ) {
			return '';
		}

		$v = \preg_replace( '/[\r\n\x00]/', '', \trim( $v ) );

		return \str_replace(
			"'",
			"\\'",
			\str_replace(
				'\\',
				'\\\\\\', // htaccess need escape of \ to \\\.
				$v
			)
		);
	}

	/**
	 * Returns data
	 *
	 * @param string $w3tc_key   Key.
	 * @param string $w3tc_group Used to differentiate between groups of cache values.
	 *
	 * @return array
	 */
	public function get_with_old( $w3tc_key, $w3tc_group = '' ) {
		$has_old_data = false;
		$w3tc_key     = $this->get_item_key( $w3tc_key );
		$path         = $this->_resolve_path( $w3tc_key, $w3tc_group );
		if ( false === $path ) {
			return array( null, $has_old_data );
		}

		$w3tc_data = $this->_read( $path );
		if ( null !== $w3tc_data ) {
			return array( $w3tc_data, $has_old_data );
		}

		/**
		 * Skip serving _old cache files when disabled
		 *
		 * On flush we trigger Elementor flush (if detected) which removes CSS/JS assets needed for _old files.
		 */
		if ( ! $this->_use_expired_data ) {
			return array( null, $has_old_data );
		}

		$path_old     = $path . '_old';
		$too_old_time = time() - 30;

		$exists = file_exists( $path_old );
		if ( $exists ) {
			$file_time = @filemtime( $path_old );
			if ( $file_time ) {
				if ( $file_time > $too_old_time ) {
					// return old data.
					$has_old_data = true;
					return array( $this->_read( $path_old ), $has_old_data );

				}

				// use old enough time to cause recalculation on next call.
				@touch( $path_old, 1479904835 );
			}
		}
		$has_old_data = $exists;

		return array( null, $has_old_data );
	}

	/**
	 * Reads file
	 *
	 * @param string $path Path.
	 *
	 * @return array
	 */
	private function _read( $path ) {
		// Canonicalize path to avoid unexpected variants.
		$path = realpath( $path );

		if ( ! is_readable( $path ) ) {
			return null;
		}

		// make sure reading from cache folder canonicalize to avoid unexpected variants.
		$base_path = realpath( $this->_cache_dir );

		if ( strlen( $base_path ) <= 0 || substr( $path, 0, strlen( $base_path ) ) !== $base_path ) {
			return null;
		}

		$fp = @fopen( $path, 'rb' );
		if ( ! $fp ) {
			return null;
		}

		if ( $this->_locking ) {
			@flock( $fp, LOCK_SH );
		}

		$var = '';

		while ( ! @feof( $fp ) ) {
			$var .= @fread( $fp, 4096 );
		}

		if ( $this->_locking ) {
			@flock( $fp, LOCK_UN );
		}

		@fclose( $fp );

		$headers = array();
		if ( '.xml' === substr( $path, -4 ) ) {
			$headers['Content-type'] = 'text/xml';
		}

		return array(
			'404'     => false,
			'headers' => $headers,
			'time'    => null,
			'content' => $var,
		);
	}

	/**
	 * Deletes data
	 *
	 * @param string $w3tc_key   Key.
	 * @param string $w3tc_group Used to differentiate between groups of cache values.
	 *
	 * @return boolean
	 */
	public function delete( $w3tc_key, $w3tc_group = '' ) {
		$w3tc_key = $this->get_item_key( $w3tc_key );
		$path     = $this->_resolve_path( $w3tc_key, $w3tc_group );
		if ( false === $path ) {
			return false;
		}

		if ( ! file_exists( $path ) ) {
			return true;
		}

		$dir = dirname( $path );
		if ( file_exists( $dir . DIRECTORY_SEPARATOR . '.htaccess' ) ) {
			@unlink( $dir . DIRECTORY_SEPARATOR . '.htaccess' );
		}

		/**
		 * Delete cache file directly instead of renaming to _old
		 *
		 * On flush we trigger Elementor flush (if detected) which removes CSS/JS assets needed for _old files.
		 */
		if ( ! $this->_use_expired_data ) {
			return @unlink( $path );
		}

		$old_entry_path = $path . '_old';
		if ( ! @rename( $path, $old_entry_path ) ) {
			// if we can delete old entry - do second attempt to store in old-entry file.
			if ( ! @unlink( $old_entry_path ) || ! @rename( $path, $old_entry_path ) ) {
				return @unlink( $path );
			}
		}

		/**
		 * Disabling this as we don't want to immediately hard-expire _old cache files as there is a
		 * 30 second window where they are still served via get_with_old calls. During AWS testing on
		 * WP 5.9/6.3 this was resulting in the _old file immediately being removed during the clean
		 * operation, resulting in failed automated tests (8/1/2023)
		 */
		// @touch( $old_entry_path, 1479904835 ); phpcs:ignore Squiz.PHP.CommentedOutCode.Found
		return true;
	}

	/**
	 * Checks if entry exists
	 *
	 * @param string $w3tc_key Key.
	 * @param string $w3tc_group Used to differentiate between groups of cache values.
	 * @return boolean true if exists, false otherwise
	 */
	public function exists( $w3tc_key, $w3tc_group = '' ) {
		$w3tc_key = $this->get_item_key( $w3tc_key );
		$path     = $this->_resolve_path( $w3tc_key, $w3tc_group );
		if ( false === $path ) {
			return false;
		}

		return file_exists( $path );
	}

	/**
	 * Key to delete, deletes _old and primary if exists.
	 *
	 * @param string $w3tc_key   Key.
	 * @param string $w3tc_group Group.
	 *
	 * @return bool
	 */
	public function hard_delete( $w3tc_key, $w3tc_group = '' ) {
		$w3tc_key = $this->get_item_key( $w3tc_key );
		$path     = $this->_resolve_path( $w3tc_key, $w3tc_group );
		if ( false === $path ) {
			return false;
		}

		$old_entry_path = $path . '_old';
		@unlink( $old_entry_path );

		if ( ! file_exists( $path ) ) {
			return true;
		}

		@unlink( $path );

		return true;
	}

	/**
	 * Flushes all data
	 *
	 * @param string $w3tc_group Used to differentiate between groups of cache values.
	 *
	 * @return boolean
	 */
	public function flush( $w3tc_group = '' ) {
		if ( 'sitemaps' === $w3tc_group ) {
			$w3tc_config   = Dispatcher::config();
			$sitemap_regex = $w3tc_config->get_string( 'pgcache.purge.sitemap_regex' );
			$this->_flush_based_on_regex( $sitemap_regex );
		} else {
			$dir = $this->_flush_dir;
			if ( ! empty( $w3tc_group ) ) {
				$w3tc_c = new Cache_File_Cleaner_Generic_HardDelete(
					array(
						'cache_dir'       => $this->_flush_dir . DIRECTORY_SEPARATOR . $w3tc_group,
						'exclude'         => $this->_exclude, // phpcs:ignore WordPressVIPMinimum
						'clean_timelimit' => $this->_flush_timelimit,
					)
				);
			} else {
				$w3tc_c = new Cache_File_Cleaner_Generic(
					array(
						'cache_dir'       => $this->_flush_dir,
						'exclude'         => $this->_exclude, // phpcs:ignore WordPressVIPMinimum
						'clean_timelimit' => $this->_flush_timelimit,
					)
				);
			}

			$w3tc_c->clean();

			// A cache file that is still present after the removal attempts is a failed flush (ENG3-5129).
			if ( $w3tc_c->failed_count() > 0 ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Gets a key extension for "ahead generation" mode.
	 * Used by AlwaysCached functionality to regenerate content
	 *
	 * @param string $w3tc_group Used to differentiate between groups of cache values.
	 *
	 * @return array
	 */
	public function get_ahead_generation_extension( $w3tc_group ) {
		return array(
			'before_time' => time(),
		);
	}

	/**
	 * Flushes group with before condition
	 *
	 * @param string $w3tc_group Used to differentiate between groups of cache values.
	 * @param array  $w3tc_extension Used to set a condition what version to flush.
	 *
	 * @return void
	 */
	public function flush_group_after_ahead_generation( $w3tc_group, $w3tc_extension ) {
		$dir = $this->_flush_dir;
		if ( ! empty( $w3tc_group ) ) {
			$w3tc_c = new Cache_File_Cleaner_Generic_HardDelete(
				array(
					'cache_dir'       => $this->_flush_dir . DIRECTORY_SEPARATOR . $w3tc_group,
					'exclude'         => $this->_exclude, // phpcs:ignore WordPressVIPMinimum
					'clean_timelimit' => $this->_flush_timelimit,
					'time_min_valid'  => $w3tc_extension['before_time'],
				)
			);
		} else {
			$w3tc_c = new Cache_File_Cleaner_Generic(
				array(
					'cache_dir'       => $this->_flush_dir,
					'exclude'         => $this->_exclude, // phpcs:ignore WordPressVIPMinimum
					'clean_timelimit' => $this->_flush_timelimit,
					'time_min_valid'  => $w3tc_extension['before_time'],
				)
			);
		}

		$w3tc_c->clean();
	}

	/**
	 * Returns cache file path by key
	 *
	 * @param string $w3tc_key   Key.
	 * @param string $w3tc_group Group.
	 *
	 * @return string
	 */
	public function _get_path( $w3tc_key, $w3tc_group = '' ) {
		return ( empty( $w3tc_group ) ? '' : $w3tc_group . DIRECTORY_SEPARATOR ) . $w3tc_key;
	}

	/**
	 * Returns item key
	 *
	 * @param string $w3tc_key Key.
	 *
	 * @return string
	 */
	public function get_item_key( $w3tc_key ) {
		return $w3tc_key;
	}

	/**
	 * Flush cache based on regex
	 *
	 * @param string $regex Regex.
	 *
	 * @return void
	 */
	private function _flush_based_on_regex( $regex ) {
		if ( Util_Environment::is_wpmu() && ! Util_Environment::is_wpmu_subdomain() ) {
			$domain    = get_home_url();
			$parsed    = wp_parse_url( $domain );
			$host      = $parsed['host'];
			$path      = isset( $parsed['path'] ) ? '/' . trim( $parsed['path'], '/' ) : '';
			$flush_dir = W3TC_CACHE_PAGE_ENHANCED_DIR . DIRECTORY_SEPARATOR . $host . $path;
		} else {
			$flush_dir = W3TC_CACHE_PAGE_ENHANCED_DIR . DIRECTORY_SEPARATOR . Util_Environment::host();
		}

		$dir = @opendir( $flush_dir );
		if ( $dir ) {
			$w3tc_entry = @readdir( $dir );
			while ( false !== $w3tc_entry ) {
				if ( '.' === $w3tc_entry || '..' === $w3tc_entry ) {
					$w3tc_entry = @readdir( $dir );
					continue;
				}

				if ( preg_match( '~' . $regex . '~', basename( $w3tc_entry ) ) ) {
					Util_File::rmdir( $flush_dir . DIRECTORY_SEPARATOR . $w3tc_entry );
				}

				$w3tc_entry = @readdir( $dir );
			}

			@closedir( $dir );
		}
	}
}
