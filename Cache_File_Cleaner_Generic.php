<?php
/**
 * File: Cache_File_Cleaner_Generic.php
 *
 * @package W3TC
 */

namespace W3TC;

/**
 * Class Cache_File_Cleaner_Generic
 *
 * phpcs:disable PSR2.Methods.MethodDeclaration.Underscore
 * phpcs:disable PSR2.Classes.PropertyDeclaration.Underscore
 * phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged
 * phpcs:disable WordPress.WP.AlternativeFunctions
 */
class Cache_File_Cleaner_Generic extends Cache_File_Cleaner {
	/**
	 * Number of items processed
	 *
	 * @var integer
	 */
	private $processed_count = 0;

	/**
	 * Cache expire time
	 *
	 * @var int
	 */
	private $_expire = 0;

	/**
	 * Minimum valid time
	 *
	 * @var int
	 */
	private $time_min_valid = -1;

	/**
	 * Old file minimum valid time
	 *
	 * @var int
	 */
	private $old_file_time_min_valid = -1;

	/**
	 * PHP5-style constructor
	 *
	 * @param array $w3tc_config Config.
	 *
	 * @return void
	 */
	public function __construct( $w3tc_config = array() ) {
		parent::__construct( $w3tc_config );

		$this->_expire = ( isset( $w3tc_config['expire'] ) ? (int) $w3tc_config['expire'] : 0 );

		if ( ! $this->_expire ) {
			$this->_expire = 0;
		} elseif ( $this->_expire > W3TC_CACHE_FILE_EXPIRE_MAX ) {
			$this->_expire = W3TC_CACHE_FILE_EXPIRE_MAX;
		}

		if ( ! empty( $w3tc_config['time_min_valid'] ) ) {
			$this->time_min_valid          = $w3tc_config['time_min_valid'];
			$this->old_file_time_min_valid = $w3tc_config['time_min_valid'];
		} elseif ( $this->_expire > 0 ) {
			$this->time_min_valid          = time() - $this->_expire;
			$this->old_file_time_min_valid = time() - $this->_expire * 5;
		}
	}

	/**
	 * Clean
	 *
	 * @param string $path   Path.
	 * @param bool   $remove Remove flag.
	 *
	 * @return void
	 */
	public function _clean( $path, $remove = false ) {
		$dir = false;
		if ( is_dir( $path ) ) {
			$dir = @opendir( $path );
			if ( false === $dir ) {
				// An unreadable directory left in place is a failed removal, not an empty one (ENG3-5129).
				$this->record_if_present( $path );
			}
		}

		if ( $dir ) {
			$w3tc_entry = @readdir( $dir );
			while ( false !== $w3tc_entry ) {
				if ( '.' === $w3tc_entry || '..' === $w3tc_entry ) {
					$w3tc_entry = @readdir( $dir );
					continue;
				}

				$full_path = $path . DIRECTORY_SEPARATOR . $w3tc_entry;

				foreach ( $this->_exclude as $mask ) {
					if ( fnmatch( $mask, basename( $w3tc_entry ) ) ) {
						$w3tc_entry = @readdir( $dir );
						continue 2;
					}
				}

				if ( @is_dir( $full_path ) ) {
					$this->_clean( $full_path );
				} else {
					$this->_clean_file( $w3tc_entry, $full_path );
				}

				$w3tc_entry = @readdir( $dir );
			}

			@closedir( $dir );
			if ( $this->is_empty_dir( $path ) ) {
				@rmdir( $path );
			}
		}
	}

	/**
	 * Clean file
	 *
	 * @param string $w3tc_entry     Entry.
	 * @param string $full_path Full path.
	 *
	 * @return void
	 */
	public function _clean_file( $w3tc_entry, $full_path ) {
		if ( '_old' === substr( $w3tc_entry, -4 ) ) {
			if ( ! $this->is_old_file_valid( $full_path ) ) {
				++$this->processed_count;
				@unlink( $full_path );
				$this->record_if_present( $full_path );
			}
		} elseif ( ! $this->is_valid( $full_path ) ) {
			$old_entry_path = $full_path . '_old';
			++$this->processed_count;
			if ( ! @rename( $full_path, $old_entry_path ) ) {
				// if we can delete old entry - do second attempt to store in old-entry file.
				if ( @unlink( $old_entry_path ) ) {
					if ( ! @rename( $full_path, $old_entry_path ) ) {
						// last attempt - just remove entry.
						@unlink( $full_path );
					}
				}
			}
			$this->record_if_present( $full_path );
		}
	}

	/**
	 * Counts the entry as failed when it still exists after the removal attempts (ENG3-5129).
	 *
	 * An entry that is already gone is not a failure.
	 *
	 * @since 2.11.2
	 *
	 * @param string $full_path Full path.
	 *
	 * @return void
	 */
	protected function record_if_present( $full_path ) {
		clearstatcache( true, $full_path );
		if ( file_exists( $full_path ) ) {
			++$this->failed_count;
		}
	}

	/**
	 * Checks if file is valid
	 *
	 * @param string $w3tc_file File.
	 *
	 * @return bool
	 */
	public function is_valid( $w3tc_file ) {
		if ( $this->time_min_valid > 0 && file_exists( $w3tc_file ) ) {
			$ftime = @filemtime( $w3tc_file );
			if ( $ftime && $ftime >= $this->time_min_valid ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Checks if old file is valid
	 *
	 * @param string $w3tc_file File.
	 *
	 * @return bool
	 */
	public function is_old_file_valid( $w3tc_file ) {
		if ( $this->old_file_time_min_valid > 0 && file_exists( $w3tc_file ) ) {
			$ftime = @filemtime( $w3tc_file );

			if ( $ftime && $ftime >= $this->old_file_time_min_valid ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Checks if directory is empty
	 *
	 * @param string $dir Directory.
	 *
	 * @return bool
	 */
	public function is_empty_dir( $dir ) {
		$files = @scandir( $dir );
		return $files && count( $files ) <= 2;
	}
}
