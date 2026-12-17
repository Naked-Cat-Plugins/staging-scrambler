<?php
/**
 * Multisite networks: only the scrambling is refused, and each site is confirmed and guarded on
 * its own. The tests that need a network are skipped on a single site.
 *
 * @package NakedCatPlugins\Staging_Scrambler
 */

use NakedCatPlugins\Staging_Scrambler\Admin;
use NakedCatPlugins\Staging_Scrambler\CLI;
use NakedCatPlugins\Staging_Scrambler\Environment;
use NakedCatPlugins\Staging_Scrambler\Plugin;
use NakedCatPlugins\Staging_Scrambler\Runner;
use NakedCatPlugins\Staging_Scrambler\Settings;
use NakedCatPlugins\Staging_Scrambler\Tools\Login_Wall;
use NakedCatPlugins\Staging_Scrambler\Tools\Scramble_Tool;

/**
 * Multisite tests.
 */
class MultisiteTest extends Staging_Scrambler_TestCase {

	/**
	 * A site's production address is worked out from the main site's, for subdirectory and
	 * subdomain sites only.
	 */
	public function test_derive_production_address() {
		$main       = 'staging.example.com';
		$production = 'example.com';
		$this->assertSame( 'example.com', Environment::derive_production_address( 'https://staging.example.com/', $main, $production ), 'Main site' );
		$this->assertSame( 'example.com/shop', Environment::derive_production_address( 'staging.example.com/shop', $main, $production ), 'Subdirectory' );
		$this->assertSame( 'shop.example.com', Environment::derive_production_address( 'shop.staging.example.com', $main, $production ), 'Subdomain' );
		$this->assertSame( 'shop.example.com', Environment::derive_production_address( 'shop.staging.example.com', $main, 'https://www.example.com/' ), 'Subdomain, production with www.' );
		$this->assertSame( 'example.com/net/shop', Environment::derive_production_address( 'staging.example.com/net/shop', 'staging.example.com/net', 'example.com/net' ), 'Network in a folder' );
		$this->assertSame( '', Environment::derive_production_address( 'shop.test', $main, $production ), 'Mapped domain' );
		$this->assertSame( '', Environment::derive_production_address( 'staging.example.community/shop', $main, $production ), 'Another domain that starts the same' );
		$this->assertSame( '', Environment::derive_production_address( 'other-staging.example.com', $main, $production ), 'Another host that ends the same' );
		$this->assertSame( '', Environment::derive_production_address( 'shop.staging.example.com', $main, '' ), 'No production address' );
	}

	/**
	 * On a single site, nothing changes: every tool can be used and the bypass cookie keeps its name.
	 */
	public function test_single_site_unchanged() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Single site only.' );
		}
		$this->assertSame( '', $this->tool( 'scramble-users-orders' )->unavailable_reason() );
		$this->assertSame( '', $this->tool( 'scramble-comments' )->unavailable_reason() );
		$this->assertSame( '', $this->tool( 'environment-type' )->unavailable_reason() );
		$this->assertSame( Login_Wall::COOKIE, Login_Wall::cookie_name() );
	}

	/**
	 * On a network, the tools are no longer refused as a whole: only the scrambling tools are.
	 */
	public function test_only_scrambling_refused() {
		$this->require_multisite();
		$this->assertSame( '', Environment::refusal_reason(), 'No refusal for the network itself' );
		foreach ( $this->plugin()->tools() as $id => $tool ) {
			if ( $tool instanceof Scramble_Tool ) {
				$this->assertNotSame( '', $tool->unavailable_reason(), "$id is unavailable" );
				$this->assertSame( array( $tool->unavailable_reason() ), $tool->dry_run( array() ), "$id dry run gives the reason" );
			} elseif ( 'payments' !== $id ) {
				$this->assertSame( '', $tool->unavailable_reason(), "$id can be used on the main site" );
			}
		}

		$runner  = new Runner( $this->plugin() );
		$request = array(
			'tools'            => array( 'discourage-search' ),
			'confirm_url'      => Environment::current_address(),
			'production_url'   => 'example.com',
			'backup_confirmed' => true,
		);
		$this->assertSame( array(), $runner->validate( $request ), 'A guard can run' );

		$request['tools'] = array( 'scramble-comments' );
		$errors           = $runner->validate( $request );
		$this->assertNotEmpty( $errors, 'Scrambling is refused' );
		$this->assertStringContainsString( $this->tool( 'scramble-comments' )->unavailable_reason(), implode( ' ', $errors ) );

		$runner->run( array_merge( $request, array( 'tools' => array( 'discourage-search' ) ) ), array(), 'cli' );
		$this->assertTrue( Environment::is_armed(), 'The guards act on the confirmed site' );
	}

	/**
	 * Each site is confirmed at its own address and keeps its own production address and guards.
	 */
	public function test_armed_per_site() {
		$this->require_multisite();
		$site_id = $this->make_site();
		Environment::confirm( 'example.com' );
		$this->tool( 'discourage-search' )->apply( array() );
		$this->assertTrue( Environment::is_armed(), 'Main site armed' );

		$this->on_site(
			$site_id,
			function () {
				$this->assertFalse( Environment::is_confirmed(), 'Not confirmed on the other site' );
				$this->assertFalse( Environment::is_armed(), 'Not armed on the other site' );
				$this->assertFalse( Environment::was_moved() );
				$this->assertSame( '', Environment::production_address() );
				$this->assertFalse( $this->tool( 'discourage-search' )->is_enabled(), 'Guards are per site' );
			}
		);

		$this->on_site(
			$site_id,
			function () {
				Environment::confirm( 'shop.example.com' );
				$this->assertTrue( Environment::is_armed(), 'Armed once confirmed at its own address' );
				$this->assertSame( 'shop.example.com', Environment::production_address() );

				// The same site at another address: the guards stop.
				$this->add_test_filter(
					'nakedcat_staging_scrambler_fingerprint_path',
					function () {
						return '/some/other/folder';
					}
				);
				$this->assertFalse( Environment::is_armed() );
				$this->assertTrue( Environment::was_moved() );
			}
		);

		$this->assertSame( 'example.com', Environment::production_address(), 'The main site keeps its own production address' );
		$this->assertArrayHasKey( 'staging', Settings::all() );
	}

	/**
	 * A site that is used at its production address refuses, while the others go on.
	 */
	public function test_production_address_per_site() {
		$this->require_multisite();
		$site_id = $this->make_site();
		Environment::confirm( 'example.com' );
		$this->on_site(
			$site_id,
			function () {
				Environment::confirm( 'https://' . Environment::current_address() . '/' );
				$this->assertTrue( Environment::is_production_address() );
				$this->assertNotSame( '', Environment::refusal_reason() );
				$this->assertFalse( Environment::is_armed() );
			}
		);
		$this->assertSame( '', Environment::refusal_reason() );
		$this->assertTrue( Environment::is_armed() );
	}

	/**
	 * wp-config.php is shared, so the environment type is set from the main site only, and each
	 * site has its own bypass cookie.
	 */
	public function test_network_wide_tools() {
		$this->require_multisite();
		$site_id = $this->make_site();
		$main    = Login_Wall::cookie_name();
		$this->assertSame( '', $this->tool( 'environment-type' )->unavailable_reason() );
		$this->assertStringStartsWith( Login_Wall::COOKIE, $main );
		$this->on_site(
			$site_id,
			function () use ( $main ) {
				$this->assertNotSame( '', $this->tool( 'environment-type' )->unavailable_reason() );
				$this->assertNotContains( 'environment-type', ( new Runner( $this->plugin() ) )->default_tool_ids() );
				$this->assertStringStartsWith( Login_Wall::COOKIE, Login_Wall::cookie_name() );
				$this->assertNotSame( $main, Login_Wall::cookie_name() );
			}
		);
	}

	/**
	 * On a network, the screen is for super admins only.
	 */
	public function test_capability() {
		$this->assertSame( is_multisite() ? 'manage_network_options' : 'manage_options', Admin::capability() );
	}

	/**
	 * The plugin is active on a site when it is activated there, or on a network when it is
	 * network activated.
	 */
	public function test_is_active_on_site() {
		$basename  = plugin_basename( NAKEDCAT_STAGING_SCRAMBLER_FILE );
		$site_list = array();
		$sitewide  = array();
		add_filter(
			'pre_option_active_plugins',
			function () use ( &$site_list ) {
				return $site_list;
			}
		);
		add_filter(
			'pre_site_option_active_sitewide_plugins',
			function () use ( &$sitewide ) {
				return $sitewide;
			}
		);
		$this->assertFalse( Plugin::is_active_on_site(), 'Not active' );

		$site_list = array( $basename );
		$this->assertTrue( Plugin::is_active_on_site(), 'Active on the site' );

		$site_list = array();
		$sitewide  = array( $basename => time() );
		$this->assertSame( is_multisite(), Plugin::is_active_on_site(), 'Network activated counts on a network only' );
	}

	/**
	 * The plan of run --network: which sites are armed, at which production address.
	 */
	public function test_network_plan() {
		$this->require_multisite();
		$site_id      = $this->make_site();
		$main_id      = get_main_site_id();
		$main_address = Environment::current_address();
		$site_address = $this->on_site( $site_id, array( Environment::class, 'current_address' ) );
		$derived      = Environment::derive_production_address( $site_address, $main_address, 'example.com' );
		$this->assertNotSame( '', $derived, 'The test site gets a production address from the main site\'s' );
		$this->set_active_sites( array( $main_id, $site_id ) );

		$plan = $this->network_plan( $main_address, '', false );
		$this->assertSame( $main_id, (int) reset( $plan )['site']->blog_id, 'The main site comes first' );
		$this->assertSame( 'needs-production', $plan[ $main_id ]['plan'], 'Fresh copy: the main site needs --production-url' );
		$this->assertSame( 'needs-production', $plan[ $site_id ]['plan'], 'Fresh copy: the other sites need it too' );

		$plan = $this->network_plan( $main_address, 'example.com', true );
		$this->assertSame( array( 'example.com', 'arm' ), array( $plan[ $main_id ]['production'], $plan[ $main_id ]['plan'] ), 'Main site armed at the typed address' );
		$this->assertSame( array( $derived, 'arm' ), array( $plan[ $site_id ]['production'], $plan[ $site_id ]['plan'] ), 'Other site armed at the derived address' );

		$this->on_site(
			$site_id,
			function () {
				Environment::confirm( 'saved.example.com' );
			}
		);
		$plan = $this->network_plan( $main_address, 'example.com', false );
		$this->assertSame( 'saved.example.com', $plan[ $site_id ]['production'], 'Without --production-url, the saved address stays' );
		$plan = $this->network_plan( $main_address, 'example.com', true );
		$this->assertSame( $derived, $plan[ $site_id ]['production'], 'With --production-url, the derived address replaces the saved one' );

		$plan = $this->network_plan( 'unrelated.example.org', 'example.com', true );
		$this->assertSame( 'no-production', $plan[ $main_id ]['plan'], 'No address can be worked out: left out' );

		$this->set_active_sites( array( $main_id ) );
		$plan = $this->network_plan( $main_address, 'example.com', true );
		$this->assertSame( 'inactive', $plan[ $site_id ]['plan'], 'Plugin not active: left out' );
	}

	/**
	 * The rows of status --network show each site's own state.
	 */
	public function test_network_status() {
		$this->require_multisite();
		$site_id = $this->make_site();
		$main_id = get_main_site_id();
		$this->set_active_sites( array( $main_id, $site_id ) );
		Environment::confirm( 'example.com' );
		$this->tool( 'discourage-search' )->apply( array() );

		$rows = $this->call_cli( 'network_status' );
		$this->assertSame( $main_id, reset( $rows )['site_id'], 'The main site comes first' );
		$rows = array_column( $rows, null, 'site_id' );

		$main = $rows[ $main_id ];
		$this->assertSame( Environment::current_address(), $main['address'] );
		$this->assertSame( 'example.com', $main['production_address'] );
		$this->assertTrue( $main['plugin_active'] );
		$this->assertTrue( $main['confirmed'] );
		$this->assertTrue( $main['armed'] );
		$this->assertSame( '', $main['refusal_reason'] );
		$this->assertContains( 'discourage-search', $main['guards_on'] );

		$site = $rows[ $site_id ];
		$this->assertSame( '', $site['production_address'] );
		$this->assertFalse( $site['confirmed'] );
		$this->assertFalse( $site['armed'] );
		$this->assertSame( array(), $site['guards_on'], 'Guards are per site' );
	}

	/**
	 * Uninstalling removes the plugin's options from every site of the network.
	 */
	public function test_uninstall_every_site() {
		global $wpdb;
		$this->require_multisite();
		$originals = $wpdb->prefix . 'nakedcat_staging_scrambler_originals';
		$found     = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $originals ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( null !== $found ) {
			$this->markTestSkipped( 'A scrambling job keeps its table on this install.' );
		}
		if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( 'nakedcat_staging_scrambler_batch', null, 'nakedcat-staging-scrambler' ) ) {
			$this->markTestSkipped( 'A scrambling job is scheduled on this install.' );
		}
		$site_id = $this->make_site();
		$sites   = array( get_main_site_id(), $site_id );

		// Uninstall walks every site: keep it to the main site, whose options are put aside, and the test site.
		add_filter(
			'sites_pre_query',
			function ( $site_data, $query ) use ( $sites ) {
				return 'ids' === $query->query_vars['fields'] ? $sites : $site_data;
			},
			10,
			2
		);
		foreach ( $sites as $id ) {
			$this->on_site(
				$id,
				function () {
					Environment::confirm( 'example.com' );
					update_option( 'nakedcat_staging_scrambler_outbound_log', array( 'test' ) );
				}
			);
		}

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', plugin_basename( NAKEDCAT_STAGING_SCRAMBLER_FILE ) );
		}
		require dirname( __DIR__ ) . '/uninstall.php';

		foreach ( $sites as $id ) {
			$this->on_site(
				$id,
				function () use ( $id ) {
					$this->assertSame( '', Environment::production_address(), "Site $id: production address removed" );
					$this->assertFalse( get_option( 'nakedcat_staging_scrambler_outbound_log' ), "Site $id: outbound log removed" );
				}
			);
		}
	}

	/**
	 * Make the plugin active on these sites only, for this test.
	 *
	 * @param int[] $site_ids Site IDs.
	 */
	private function set_active_sites( $site_ids ) {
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
	 * The plan of run --network, keyed by site ID.
	 *
	 * @param string $main_address    The main site's address.
	 * @param string $main_production The main site's production address.
	 * @param bool   $typed           Whether --production-url was given.
	 * @return array[]
	 */
	private function network_plan( $main_address, $main_production, $typed ) {
		$plan = array();
		foreach ( $this->call_cli( 'network_plan', $main_address, $main_production, $typed ) as $row ) {
			$plan[ (int) $row['site']->blog_id ] = $row;
		}
		return $plan;
	}

	/**
	 * Call a protected method of the WP-CLI command, which runs without WP-CLI loaded.
	 *
	 * @param string $method  Method name.
	 * @param mixed  ...$args Arguments.
	 * @return mixed
	 */
	private function call_cli( $method, ...$args ) {
		$cli = new CLI( $this->plugin() );
		return Closure::bind(
			function () use ( $method, $args ) {
				return $this->$method( ...$args );
			},
			$cli,
			CLI::class
		)();
	}
}
