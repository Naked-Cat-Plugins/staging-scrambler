<?php
/**
 * Class autoloader.
 *
 * Maps NakedCatPlugins\Staging_Scrambler\Some_Class to includes/class-some-class.php and
 * NakedCatPlugins\Staging_Scrambler\Tools\Some_Tool to includes/tools/class-some-tool.php.
 */

namespace NakedCatPlugins\Staging_Scrambler;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

spl_autoload_register(
	function ( $class_name ) {
		$prefix = __NAMESPACE__ . '\\';
		if ( strpos( $class_name, $prefix ) !== 0 ) {
			return;
		}
		$parts = explode( '\\', substr( $class_name, strlen( $prefix ) ) );
		$name  = array_pop( $parts );
		$dir   = __DIR__ . '/' . ( $parts ? strtolower( implode( '/', $parts ) ) . '/' : '' );
		$slug  = strtolower( str_replace( '_', '-', $name ) );
		$file  = $dir . 'class-' . $slug . '.php';
		if ( file_exists( $file ) ) {
			require_once $file;
		}
	}
);
