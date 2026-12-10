<?php
/**
 * Set WP_ENVIRONMENT_TYPE to "staging" in wp-config.php.
 *
 * The define is wrapped in a check on the folder wp-config.php is in, so the same file copied to
 * production defines nothing there. When wp-config.php cannot be written, the lines to add by
 * hand are shown instead. Restore removes exactly the block that was added.
 *
 * On a multisite network, wp-config.php is shared by every site, so the tool runs on the main site
 * only, and its block makes the whole network "staging".
 */

namespace NakedCatPlugins\Staging_Scrambler\Tools;

use NakedCatPlugins\Staging_Scrambler\Ledger;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Environment type tool.
 */
class Environment_Type extends Tool {

	/**
	 * First line of the block.
	 */
	const BEGIN = '// BEGIN Staging Scrambler';

	/**
	 * Last line of the block.
	 */
	const END = '// END Staging Scrambler';

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'environment-type';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label() {
		return __( 'Set the environment type to staging', 'nakedcat-staging-scrambler' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'Adds WP_ENVIRONMENT_TYPE "staging" to wp-config.php, only for this folder, so plugins that check it behave as on a staging site. If wp-config.php cannot be written, shows the lines to add by hand.', 'nakedcat-staging-scrambler' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function unavailable_reason() {
		if ( is_multisite() && ! is_main_site() ) {
			return __( 'wp-config.php is shared by every site of the network: run this tool on the main site.', 'nakedcat-staging-scrambler' );
		}
		return '';
	}

	/**
	 * The wp-config.php file, where WordPress itself looks for it.
	 *
	 * @return string The path, or an empty string.
	 */
	public static function config_file() {
		/**
		 * Filters the wp-config.php file the tool writes to.
		 *
		 * @param string $file The path.
		 */
		$file = '';
		if ( file_exists( ABSPATH . 'wp-config.php' ) ) {
			$file = ABSPATH . 'wp-config.php';
		} elseif ( file_exists( dirname( ABSPATH ) . '/wp-config.php' ) && ! file_exists( dirname( ABSPATH ) . '/wp-settings.php' ) ) {
			$file = dirname( ABSPATH ) . '/wp-config.php';
		}
		return (string) apply_filters( 'nakedcat_staging_scrambler_config_file', $file );
	}

	/**
	 * The block to add.
	 *
	 * @param string $file The wp-config.php path.
	 * @return string
	 */
	public static function block( $file ) {
		// __DIR__ is the resolved path, so a symlinked folder must be compared resolved too.
		$real = realpath( dirname( $file ) );
		$dir  = wp_normalize_path( false !== $real ? $real : dirname( $file ) );
		return self::BEGIN . ' (' . gmdate( 'Y-m-d' ) . '): this copy only, does nothing in any other folder.' . "\n"
			. "if ( ! defined( 'WP_ENVIRONMENT_TYPE' ) && str_replace( '\\\\', '/', __DIR__ ) === " . var_export( $dir, true ) . " ) {\n" // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export
			. "\tdefine( 'WP_ENVIRONMENT_TYPE', 'staging' );\n"
			. "}\n"
			. self::END . "\n";
	}

	/**
	 * Add the block to wp-config.php contents, before the line that loads wp-settings.php.
	 *
	 * @param string $contents The file contents.
	 * @param string $block    The block.
	 * @return string|false The new contents, or false when there is no place to add it.
	 */
	public static function insert_block( $contents, $block ) {
		foreach ( array( "/* That's all, stop editing!", "require_once ABSPATH . 'wp-settings.php'", 'wp-settings.php' ) as $marker ) {
			$position = strpos( $contents, $marker );
			if ( false !== $position ) {
				$line_start = strrpos( substr( $contents, 0, $position ), "\n" );
				$line_start = false === $line_start ? 0 : $line_start + 1;
				return substr( $contents, 0, $line_start ) . $block . "\n" . substr( $contents, $line_start );
			}
		}
		return false;
	}

	/**
	 * Remove the block from wp-config.php contents.
	 *
	 * @param string $contents The file contents.
	 * @return string
	 */
	public static function remove_block( $contents ) {
		return (string) preg_replace( '#' . preg_quote( self::BEGIN, '#' ) . '.*?' . preg_quote( self::END, '#' ) . '\\R(\\R)?#s', '', $contents );
	}

	/**
	 * Whether wp-config.php already defines the environment type outside our block.
	 *
	 * @param string $contents The file contents.
	 * @return bool
	 */
	public static function defines_environment( $contents ) {
		return (bool) preg_match( '/define\s*\(\s*[\'"]WP_ENVIRONMENT_TYPE[\'"]/', self::remove_block( $contents ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $options The options.
	 */
	public function apply( $options ) {
		$file = self::config_file();
		if ( '' === $file ) {
			return $this->manual( __( 'wp-config.php was not found.', 'nakedcat-staging-scrambler' ), '' );
		}
		$contents = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false !== strpos( $contents, self::BEGIN ) ) {
			$this->save_enabled( array() );
			return array(
				'ok'       => true,
				'messages' => array( __( 'wp-config.php already has the block.', 'nakedcat-staging-scrambler' ) ),
			);
		}
		if ( self::defines_environment( $contents ) ) {
			$this->save_enabled( array() );
			return array(
				'ok'       => true,
				/* translators: %s: environment type */
				'messages' => array( sprintf( __( 'wp-config.php already defines WP_ENVIRONMENT_TYPE ("%s"): left as it is.', 'nakedcat-staging-scrambler' ), wp_get_environment_type() ) ),
			);
		}
		$block        = self::block( $file );
		$new_contents = self::insert_block( $contents, $block );
		if ( false === $new_contents ) {
			return $this->manual( __( 'No place to add the lines was found in wp-config.php.', 'nakedcat-staging-scrambler' ), $block );
		}
		if ( ! wp_is_writable( $file ) || false === file_put_contents( $file, $new_contents, LOCK_EX ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			return $this->manual( __( 'wp-config.php cannot be written.', 'nakedcat-staging-scrambler' ), $block );
		}
		Ledger::set( $this->id(), array( 'file' => $file ) );
		$this->save_enabled( array() );
		return array(
			'ok'       => true,
			'messages' => array( __( 'WP_ENVIRONMENT_TYPE "staging" added to wp-config.php. It applies from the next request.', 'nakedcat-staging-scrambler' ) ),
		);
	}

	/**
	 * Result when the lines must be added by hand.
	 *
	 * @param string $reason Why.
	 * @param string $block  The lines, or empty to build them for ABSPATH.
	 * @return array
	 */
	protected function manual( $reason, $block ) {
		if ( '' === $block ) {
			$block = self::block( ABSPATH . 'wp-config.php' );
		}
		return array(
			'ok'       => false,
			'messages' => array(
				$reason . ' ' . __( 'Add these lines to wp-config.php, above the line that loads wp-settings.php:', 'nakedcat-staging-scrambler' ),
				$block,
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function restore() {
		$changes = Ledger::get( $this->id() );
		$file    = isset( $changes['file'] ) ? $changes['file'] : '';
		$result  = array(
			'ok'       => true,
			'messages' => array(),
		);
		if ( '' !== $file && file_exists( $file ) ) {
			$contents     = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$new_contents = self::remove_block( $contents );
			if ( $new_contents !== $contents ) {
				if ( wp_is_writable( $file ) && false !== file_put_contents( $file, $new_contents, LOCK_EX ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
					$result['messages'][] = __( 'WP_ENVIRONMENT_TYPE removed from wp-config.php.', 'nakedcat-staging-scrambler' );
				} else {
					$result['ok']         = false;
					$result['messages'][] = __( 'wp-config.php cannot be written: remove the Staging Scrambler lines by hand.', 'nakedcat-staging-scrambler' );
					return $result;
				}
			}
		}
		Ledger::set( $this->id(), array() );
		$this->save_disabled();
		return $result;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $options The options.
	 */
	public function dry_run( $options ) {
		$file = self::config_file();
		if ( '' === $file ) {
			return array( __( 'wp-config.php was not found: the lines to add by hand will be shown.', 'nakedcat-staging-scrambler' ) );
		}
		$contents = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false !== strpos( $contents, self::BEGIN ) ) {
			return array( __( 'wp-config.php already has the block.', 'nakedcat-staging-scrambler' ) );
		}
		if ( self::defines_environment( $contents ) ) {
			return array( __( 'wp-config.php already defines WP_ENVIRONMENT_TYPE: it is left as it is.', 'nakedcat-staging-scrambler' ) );
		}
		if ( ! wp_is_writable( $file ) ) {
			return array( __( 'wp-config.php cannot be written: the lines to add by hand will be shown.', 'nakedcat-staging-scrambler' ) );
		}
		return array( __( 'WP_ENVIRONMENT_TYPE "staging" will be added to wp-config.php, for this folder only.', 'nakedcat-staging-scrambler' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function status() {
		/* translators: %s: environment type */
		return parent::status() . ', ' . sprintf( __( 'environment type now "%s"', 'nakedcat-staging-scrambler' ), wp_get_environment_type() );
	}
}
