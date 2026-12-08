<?php
/**
 * PHPUnit bootstrap: the Naked Cat Plugins test library loads WordPress. Its folder is given in
 * NAKEDCAT_TESTS_LIB, which its runner sets.
 *
 * @package NakedCatPlugins\Staging_Scrambler
 */

$nakedcat_staging_scrambler_tests_lib = (string) getenv( 'NAKEDCAT_TESTS_LIB' );
if ( '' === $nakedcat_staging_scrambler_tests_lib || ! file_exists( $nakedcat_staging_scrambler_tests_lib . '/php/bootstrap.php' ) ) {
	fwrite( STDERR, "The test library was not found. Set NAKEDCAT_TESTS_LIB.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
	exit( 1 );
}
require $nakedcat_staging_scrambler_tests_lib . '/php/bootstrap.php';

require_once __DIR__ . '/TestCase.php';
