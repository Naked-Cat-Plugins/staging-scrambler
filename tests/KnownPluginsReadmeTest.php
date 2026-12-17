<?php
/**
 * The table of known plugins in README.md is the one built from data/known-plugins.php.
 *
 * @package NakedCatPlugins\Staging_Scrambler
 */

use NakedCatPlugins\Staging_Scrambler\Tools\Deactivate_Plugins;

require_once dirname( __DIR__ ) . '/bin/known-plugins-table.php';

/**
 * README tests.
 */
class KnownPluginsReadmeTest extends Staging_Scrambler_TestCase {

	/**
	 * The table is up to date: after changing the list, run php bin/known-plugins-table.php --write.
	 */
	public function test_readme_table_is_up_to_date() {
		$path = dirname( __DIR__ ) . '/README.md';
		if ( ! file_exists( $path ) ) {
			$this->markTestSkipped( 'No README.md in this copy.' );
		}
		$known  = require dirname( __DIR__ ) . '/data/known-plugins.php';
		$readme = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertSame( $readme, nss_readme_with_table( $readme, nss_known_plugins_table( $known ) ), 'README.md has the table of data/known-plugins.php: run php bin/known-plugins-table.php --write' );
	}

	/**
	 * Every entry has what the table and the tools need.
	 */
	public function test_entries_are_complete() {
		$known = require dirname( __DIR__ ) . '/data/known-plugins.php';
		$this->assertNotEmpty( $known );
		foreach ( $known as $folder => $entry ) {
			foreach ( array( 'name', 'category', 'reason' ) as $key ) {
				$this->assertNotEmpty( $entry[ $key ], "$folder: $key" );
			}
			$this->assertArrayHasKey( 'default', $entry, "$folder: default" );
			if ( isset( $entry['deactivate'] ) && false === $entry['deactivate'] ) {
				$this->assertFalse( $entry['default'], "$folder: a plugin that is not deactivated is not selected" );
				$this->assertTrue( ! empty( $entry['tables'] ) || ! empty( $entry['user_meta'] ), "$folder: on the list for its data, so it declares some" );
			}
		}
		$this->assertSame( array_diff_key( $known, Deactivate_Plugins::deactivatable() ), array_filter( $known, function ( $entry ) {
			return isset( $entry['deactivate'] ) && false === $entry['deactivate'];
		} ) );
	}
}
