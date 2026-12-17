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

use NakedCatPlugins\Staging_Scrambler\CLI;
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
	 * A new site of the network, deleted after the test: a subdomain or a subdirectory of the main
	 * site, as the network is set up.
	 *
	 * @return int The site ID.
	 */
	protected function make_site() {
		$network = get_network();
		$slug    = 'nss-test-' . strtolower( wp_generate_password( 6, false ) );
		$address = is_subdomain_install()
			? array(
				'domain' => $slug . '.' . preg_replace( '/^www\./', '', $network->domain ),
				'path'   => $network->path,
			)
			: array(
				'domain' => $network->domain,
				'path'   => $network->path . $slug . '/',
			);
		$site_id = wp_insert_site(
			array_merge(
				$address,
				array(
					'network_id' => (int) $network->id,
					'title'      => 'Staging Scrambler test',
				)
			)
		);
		$this->assertIsInt( $site_id, 'Site created' );
		$this->on_teardown(
			function () use ( $site_id ) {
				wp_delete_site( $site_id );
			}
		);
		return $site_id;
	}

	/**
	 * Run a callback on another site of the network, and come back.
	 *
	 * @param int      $site_id  The site ID.
	 * @param callable $callback The callback.
	 * @return mixed What the callback returns.
	 */
	protected function on_site( $site_id, $callback ) {
		switch_to_blog( $site_id );
		try {
			return call_user_func( $callback );
		} finally {
			restore_current_blog();
		}
	}

	/**
	 * Skip the test unless it runs on the main site of a multisite network.
	 */
	protected function require_multisite() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs a multisite network.' );
		}
		if ( ! is_main_site() ) {
			$this->markTestSkipped( 'Needs to run on the main site of the network.' );
		}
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

	/**
	 * Make the plugin active on these sites only, for this test.
	 *
	 * @param int[] $site_ids Site IDs.
	 */
	protected function set_active_sites( $site_ids ) {
		$basename = plugin_basename( NAKEDCAT_STAGING_SCRAMBLER_FILE );
		add_filter(
			'pre_option_active_plugins',
			function () use ( $site_ids, $basename ) {
				return in_array( get_current_blog_id(), $site_ids, true ) ? array( $basename ) : array();
			}
		);
		add_filter(
			'pre_site_option_active_sitewide_plugins',
			function () {
				return array();
			}
		);
	}

	/**
	 * Call a protected method of the WP-CLI command, which runs without WP-CLI loaded.
	 *
	 * @param string $method  Method name.
	 * @param mixed  ...$args Arguments.
	 * @return mixed
	 */
	protected function call_cli( $method, ...$args ) {
		$cli = new CLI( $this->plugin() );
		return Closure::bind(
			function () use ( $method, $args ) {
				return $this->$method( ...$args );
			},
			$cli,
			CLI::class
		)();
	}

	/**
	 * Make the network's site list this one, as the WP-CLI commands see it: the main site and
	 * these sites, so a real site of the install is never run, and the output is the same
	 * everywhere.
	 *
	 * @param int[] $site_ids Site IDs, the main site first.
	 */
	protected function limit_sites( $site_ids ) {
		add_filter(
			'sites_pre_query',
			function ( $site_data, $query ) use ( $site_ids ) {
				return 'ids' === $query->query_vars['fields'] ? $site_ids : array_map( 'get_site', $site_ids );
			},
			10,
			2
		);
	}
}
