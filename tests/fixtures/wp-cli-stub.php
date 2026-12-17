<?php
/**
 * A stand-in for WP-CLI, so the plugin's command class can run under PHPUnit: it records what the
 * command logs, asks and runs, and raises an exception where WP-CLI would stop.
 *
 * @package NakedCatPlugins\Staging_Scrambler
 */

namespace {

	if ( ! class_exists( 'WP_CLI' ) ) {

		/**
		 * WP_CLI::error() was called.
		 */
		class Nss_WP_CLI_Error extends Exception {}

		/**
		 * WP_CLI::confirm() was asked and not answered with --yes.
		 */
		class Nss_WP_CLI_Declined extends Exception {}

		/**
		 * The WP-CLI methods the command uses.
		 */
		class WP_CLI {

			/**
			 * Everything logged, warnings and successes included, in order.
			 *
			 * @var string[]
			 */
			public static $lines = array();

			/**
			 * Warnings.
			 *
			 * @var string[]
			 */
			public static $warnings = array();

			/**
			 * Successes.
			 *
			 * @var string[]
			 */
			public static $successes = array();

			/**
			 * Questions asked with confirm().
			 *
			 * @var string[]
			 */
			public static $questions = array();

			/**
			 * Tables printed: fields and rows.
			 *
			 * @var array[]
			 */
			public static $tables = array();

			/**
			 * The commands run with runcommand(): command and options.
			 *
			 * @var array[]
			 */
			public static $runs = array();

			/**
			 * What runcommand() answers: a callable taking the command, returning an object with
			 * return_code, stdout and stderr. The default is a clean run with no output.
			 *
			 * @var callable|null
			 */
			public static $answer = null;

			/**
			 * Forget everything.
			 */
			public static function reset() {
				self::$lines     = array();
				self::$warnings  = array();
				self::$successes = array();
				self::$questions = array();
				self::$tables    = array();
				self::$runs      = array();
				self::$answer    = null;
			}

			/**
			 * Log a line.
			 *
			 * @param string $message The message.
			 */
			public static function log( $message ) {
				self::$lines[] = (string) $message;
			}

			/**
			 * Log a warning.
			 *
			 * @param string $message The message.
			 */
			public static function warning( $message ) {
				self::$warnings[] = (string) $message;
				self::$lines[]    = 'Warning: ' . $message;
			}

			/**
			 * Log a success.
			 *
			 * @param string $message The message.
			 */
			public static function success( $message ) {
				self::$successes[] = (string) $message;
				self::$lines[]     = 'Success: ' . $message;
			}

			/**
			 * Stop with an error.
			 *
			 * @param string $message The message.
			 * @throws Nss_WP_CLI_Error Always.
			 */
			public static function error( $message ) {
				self::$lines[] = 'Error: ' . $message;
				throw new Nss_WP_CLI_Error( (string) $message );
			}

			/**
			 * Ask, unless --yes is given.
			 *
			 * @param string $question   The question.
			 * @param array  $assoc_args The command's arguments.
			 * @throws Nss_WP_CLI_Declined When --yes is not given.
			 */
			public static function confirm( $question, $assoc_args = array() ) {
				self::$questions[] = (string) $question;
				if ( empty( $assoc_args['yes'] ) ) {
					throw new Nss_WP_CLI_Declined( (string) $question );
				}
			}

			/**
			 * Take the colour codes out.
			 *
			 * @param string $string The string.
			 * @return string
			 */
			public static function colorize( $string ) {
				return preg_replace( '/%[A-Za-z]/', '', (string) $string );
			}

			/**
			 * Record a command.
			 *
			 * @param string $command The command.
			 * @param array  $options The options.
			 * @return object
			 */
			public static function runcommand( $command, $options = array() ) {
				self::$runs[] = array(
					'command' => $command,
					'options' => $options,
				);
				if ( self::$answer ) {
					return call_user_func( self::$answer, $command );
				}
				return (object) array(
					'return_code' => 0,
					'stdout'      => '',
					'stderr'      => '',
				);
			}
		}
	}
}

namespace WP_CLI\Utils {

	if ( ! function_exists( 'WP_CLI\Utils\assoc_args_to_str' ) ) {

		/**
		 * Arguments as a command line, as WP-CLI writes them.
		 *
		 * @param array $assoc_args The arguments.
		 * @return string
		 */
		function assoc_args_to_str( $assoc_args = array() ) {
			$str = '';
			foreach ( $assoc_args as $key => $value ) {
				if ( true === $value ) {
					$str .= " --$key";
				} elseif ( false !== $value ) {
					$str .= " --$key=" . escapeshellarg( (string) $value );
				}
			}
			return $str;
		}
	}

	if ( ! function_exists( 'WP_CLI\Utils\format_items' ) ) {

		/**
		 * Record a table.
		 *
		 * @param string $format The format.
		 * @param array  $items  The rows.
		 * @param array  $fields The columns.
		 */
		function format_items( $format, $items, $fields ) {
			\WP_CLI::$tables[] = array(
				'format' => $format,
				'fields' => $fields,
				'rows'   => array_values( $items ),
			);
		}
	}
}
