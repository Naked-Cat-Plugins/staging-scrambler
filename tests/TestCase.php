<?php
/**
 * Base test case.
 *
 * The test install may be a shared one with real data: no test runs a tool for real against it.
 * Every test starts as if the plugin had never been used (its options are put aside and written
 * back after), and every hook a guard adds is removed after the test.
 *
 * @package NakedCatPlugins\Staging_Scrambler
 */

use NakedCatPlugins\Staging_Scrambler\Plugin;

/**
 * Base test case.
 */
abstract class Staging_Scrambler_TestCase extends NakedCat_Tests_TestCase {

	/**
	 * Hooks as they were before the test.
	 *
	 * @var array
	 */
	private $saved_hooks = array();

	/**
	 * Put the plugin's options aside and remember the hooks.
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->forget_options( 'nakedcat_staging_scrambler_' );
		$this->saved_hooks = array();
		foreach ( $GLOBALS['wp_filter'] as $hook => $wp_hook ) {
			$this->saved_hooks[ $hook ] = clone $wp_hook;
		}
		$this->on_teardown(
			function () {
				$GLOBALS['wp_filter'] = $this->saved_hooks; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			}
		);
	}

	/**
	 * The plugin.
	 *
	 * @return Plugin
	 */
	protected function plugin() {
		return Plugin::instance();
	}

	/**
	 * A tool.
	 *
	 * @param string $id Tool ID.
	 * @return \NakedCatPlugins\Staging_Scrambler\Tools\Tool
	 */
	protected function tool( $id ) {
		$tool = $this->plugin()->tool( $id );
		$this->assertNotNull( $tool, "Tool $id exists" );
		return $tool;
	}

	/**
	 * A temporary folder, removed after the test.
	 *
	 * @return string
	 */
	protected function temp_dir() {
		$dir = wp_normalize_path( sys_get_temp_dir() . '/nss-test-' . wp_generate_password( 8, false ) );
		wp_mkdir_p( $dir );
		$this->on_teardown(
			function () use ( $dir ) {
				foreach ( (array) glob( $dir . '/*' ) as $file ) {
					wp_delete_file( $file );
				}
				rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			}
		);
		return $dir;
	}
}
