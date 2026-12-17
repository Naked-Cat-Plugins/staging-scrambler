<?php
/**
 * The --network commands (run, status, restore) of the WP-CLI command, run with a stand-in for
 * WP-CLI that records what they print, ask and launch. The tests that need a network are skipped
 * on a single site.
 *
 * @package NakedCatPlugins\Staging_Scrambler
 */

use NakedCatPlugins\Staging_Scrambler\Environment;

require_once __DIR__ . '/fixtures/wp-cli-stub.php';

/**
 * Network CLI tests.
 */
class NetworkCliTest extends Staging_Scrambler_TestCase {

	/**
	 * A clean stand-in for WP-CLI.
	 */
	protected function setUp(): void {
		parent::setUp();
		WP_CLI::reset();
		$this->on_teardown( array( 'WP_CLI', 'reset' ) );
	}

	/**
	 * A network with the main site and one test site, the plugin active on both. A third site
	 * can be added, with the plugin not active.
	 *
	 * @param bool $third Add a third site.
	 * @return int[] The main site ID, the test site ID, and the third site's ID when asked.
	 */
	private function network( $third = false ) {
		$this->require_multisite();
		$site_id  = $this->make_site();
		$other_id = $third ? $this->make_site() : 0;
		$main_id  = get_main_site_id();
		$this->limit_sites( $third ? array( $main_id, $site_id, $other_id ) : array( $main_id, $site_id ) );
		$this->set_active_sites( array( $main_id, $site_id ) );
		return $third ? array( $main_id, $site_id, $other_id ) : array( $main_id, $site_id );
	}

	/**
	 * Run a --network command and return the error it stops with, or '' when it does not.
	 *
	 * @param string $method  The method.
	 * @param array  $args    The arguments of the command.
	 * @return string
	 */
	private function stops_with( $method, $args ) {
		try {
			$this->call_cli( $method, $args );
		} catch ( Nss_WP_CLI_Error $e ) {
			return $e->getMessage();
		}
		return '';
	}

	/**
	 * The commands launched, without the leading space.
	 *
	 * @return string[]
	 */
	private function commands() {
		return array_map(
			function ( $run ) {
				return trim( $run['command'] );
			},
			WP_CLI::$runs
		);
	}

	/**
	 * The address a site is run with: its --url value.
	 *
	 * @param int $site_id The site ID.
	 * @return string
	 */
	private function url( $site_id ) {
		$site = get_site( $site_id );
		return $site->domain . $site->path;
	}

	/**
	 * Every --network command stops on a single site.
	 */
	public function test_refused_on_a_single_site() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Single site only.' );
		}
		foreach ( array( 'run_network', 'status_network', 'restore_network' ) as $method ) {
			$this->assertStringContainsString( 'only works on a multisite network', $this->stops_with( $method, array( 'yes' => true ) ), $method );
		}
		$this->assertSame( array(), WP_CLI::$runs, 'Nothing was launched' );
	}

	/**
	 * A job cannot be resumed or stopped across the network.
	 */
	public function test_run_network_refuses_resume_and_stop() {
		$this->network();
		foreach ( array( 'resume', 'stop' ) as $flag ) {
			$this->assertStringContainsString( '--resume and --stop do not work with --network', $this->stops_with( 'run_network', array( $flag => true ) ), $flag );
		}
		$this->assertSame( array(), WP_CLI::$runs );
	}

	/**
	 * The real run needs the main site's address typed, and a production address for it.
	 */
	public function test_run_network_needs_confirmation_and_production_address() {
		$this->network();
		$main = Environment::current_address();

		$this->assertStringContainsString( $main, $this->stops_with( 'run_network', array( 'production-url' => 'example.com' ) ), 'No address typed' );
		$this->assertStringContainsString( $main, $this->stops_with( 'run_network', array( 'confirm-url' => 'wrong.example.org', 'production-url' => 'example.com' ) ), 'Wrong address typed' );
		$this->assertStringContainsString( '--production-url', $this->stops_with( 'run_network', array( 'confirm-url' => $main ) ), 'No production address' );
		$this->assertSame( array(), WP_CLI::$runs, 'No site was run' );
		$this->assertSame( array(), WP_CLI::$questions, 'Nothing was asked before the checks' );
	}

	/**
	 * The dry run needs no confirmation, shows the plan, and runs every active site as a dry run.
	 */
	public function test_run_network_dry_run() {
		list( $main_id, $site_id, $other_id ) = $this->network( true );

		$this->call_cli( 'run_network', array( 'network' => true, 'dry-run' => true, 'production-url' => 'example.com', 'tools' => 'discourage-search' ) );

		$this->assertSame( array(), WP_CLI::$questions, 'Nothing is asked' );
		$this->assertCount( 1, WP_CLI::$tables );
		$rows = array_column( WP_CLI::$tables[0]['rows'], null, 'site' );
		$this->assertSame( array( $main_id, $site_id, $other_id ), array_keys( $rows ), 'The main site first' );
		$this->assertSame( 'confirmed and armed', $rows[ $main_id ]['plan'] );
		$this->assertSame( 'example.com', $rows[ $main_id ]['production'] );
		$this->assertSame( 'confirmed and armed', $rows[ $site_id ]['plan'] );
		$this->assertSame( 'left out: plugin not active', $rows[ $other_id ]['plan'] );

		$commands = $this->commands();
		$this->assertCount( 2, $commands, 'Only the two active sites are run' );
		$this->assertStringContainsString( "--url='" . $this->url( $main_id ) . "' nakedcat-staging-scrambler run", $commands[0] );
		$this->assertStringContainsString( "--url='" . $this->url( $site_id ) . "' nakedcat-staging-scrambler run", $commands[1] );
		foreach ( $commands as $command ) {
			$this->assertStringContainsString( '--dry-run', $command );
			$this->assertStringContainsString( '--tools=\'discourage-search\'', $command );
			$this->assertStringContainsString( '--skip-unavailable', $command );
			$this->assertStringNotContainsString( '--confirm-url', $command, 'A dry run confirms nothing' );
			$this->assertStringNotContainsString( '--production-url', $command );
			$this->assertStringNotContainsString( '--network', $command, 'A site is not run as a network' );
		}
		$this->assertContains( 'Skipped: Staging Scrambler is not active on this site.', array_map( 'trim', WP_CLI::$lines ) );
		$this->assertSame( array( 'Dry run done on every site.' ), WP_CLI::$successes );
	}

	/**
	 * Without a production address anywhere, the dry run says what it needs.
	 */
	public function test_run_network_dry_run_without_production_address() {
		list( $main_id ) = $this->network();

		$this->call_cli( 'run_network', array( 'dry-run' => true ) );

		$this->assertCount( 1, WP_CLI::$warnings );
		$this->assertStringContainsString( '--production-url', WP_CLI::$warnings[0] );
		$rows = array_column( WP_CLI::$tables[0]['rows'], null, 'site' );
		$this->assertSame( 'no production address yet: add --production-url', $rows[ $main_id ]['plan'] );
	}

	/**
	 * The real run shows the plan and asks before the first site is armed.
	 */
	public function test_run_network_asks_before_arming() {
		$this->network();
		$args = array(
			'confirm-url'    => Environment::current_address(),
			'production-url' => 'example.com',
		);

		try {
			$this->call_cli( 'run_network', $args );
			$this->fail( 'It armed the sites without asking.' );
		} catch ( Nss_WP_CLI_Declined $e ) {
			$this->assertSame( 'Confirm and arm these sites?', $e->getMessage() );
		}
		$this->assertCount( 1, WP_CLI::$tables, 'The plan was shown before the question' );
		$this->assertSame( array(), WP_CLI::$runs, 'No site was armed' );
	}

	/**
	 * With --yes, each site is armed at its own address and production address, and the final
	 * message lists them.
	 */
	public function test_run_network_arms_each_site() {
		list( $main_id, $site_id ) = $this->network();
		$main                      = Environment::current_address();
		$site_address              = $this->on_site( $site_id, array( Environment::class, 'current_address' ) );
		$derived                   = Environment::derive_production_address( $site_address, $main, 'example.com' );

		$this->call_cli(
			'run_network',
			array(
				'network'        => true,
				'confirm-url'    => $main,
				'production-url' => 'example.com',
				'backup'         => true,
				'yes'            => true,
			)
		);

		$this->assertSame( array( 'Confirm and arm these sites?' ), WP_CLI::$questions );
		$commands = $this->commands();
		$this->assertCount( 2, $commands );
		$this->assertStringContainsString( "--url='" . $this->url( $main_id ) . "' nakedcat-staging-scrambler run", $commands[0] );
		$this->assertStringContainsString( "--confirm-url='" . $main . "'", $commands[0] );
		$this->assertStringContainsString( "--production-url='example.com'", $commands[0] );
		$this->assertStringContainsString( "--url='" . $this->url( $site_id ) . "' nakedcat-staging-scrambler run", $commands[1] );
		$this->assertStringContainsString( "--confirm-url='" . $site_address . "'", $commands[1], 'The site is confirmed with its own address' );
		$this->assertStringContainsString( "--production-url='" . $derived . "'", $commands[1], 'And its own production address' );
		foreach ( $commands as $command ) {
			$this->assertStringContainsString( '--backup', $command, 'Other arguments are passed on' );
			$this->assertStringNotContainsString( '--yes', $command );
			$this->assertStringNotContainsString( '--network', $command );
		}
		$this->assertContains( 'Confirmed and armed: ' . $main . ', ' . $site_address, WP_CLI::$lines );
		$this->assertSame( array( 'Done. Guards act from the next request.' ), WP_CLI::$successes );
	}

	/**
	 * A site that cannot be armed is left out and named in the error, and the others still run.
	 */
	public function test_run_network_names_the_sites_it_could_not_arm() {
		list( $main_id, $site_id ) = $this->network();
		$mapped                    = 'mapped-' . strtolower( wp_generate_password( 6, false ) ) . '.test';
		$this->on_site(
			$site_id,
			function () use ( $mapped ) {
				update_option( 'home', 'https://' . $mapped );
				update_option( 'siteurl', 'https://' . $mapped );
			}
		);

		$message = $this->stops_with(
			'run_network',
			array(
				'confirm-url'    => Environment::current_address(),
				'production-url' => 'example.com',
				'yes'            => true,
			)
		);

		$this->assertStringContainsString( 'Some sites did not finish: ' . $mapped, $message );
		$this->assertCount( 1, $this->commands(), 'Only the main site was run' );
		$this->assertStringContainsString( "--url='" . $this->url( $main_id ) . "'", $this->commands()[0] );
		$this->assertStringContainsString( 'No production address for this site', implode( "\n", WP_CLI::$warnings ) );
		$this->assertSame( array(), WP_CLI::$successes, 'It does not report success' );
	}

	/**
	 * A site whose run fails is named in the error, and the other sites still run.
	 */
	public function test_run_network_names_the_sites_that_fail() {
		list( $main_id, $site_id ) = $this->network();
		$site_url                  = $this->url( $site_id );
		WP_CLI::$answer            = function ( $command ) use ( $site_url ) {
			return (object) array(
				'return_code' => false !== strpos( $command, "--url='" . $site_url . "'" ) ? 1 : 0,
				'stdout'      => '',
				'stderr'      => '',
			);
		};

		$message = $this->stops_with(
			'run_network',
			array(
				'confirm-url'    => Environment::current_address(),
				'production-url' => 'example.com',
				'yes'            => true,
			)
		);

		$site_address = $this->on_site( $site_id, array( Environment::class, 'current_address' ) );
		$this->assertSame( 'Some sites did not finish: ' . $site_address . '. See above.', $message );
		$this->assertCount( 2, $this->commands(), 'Both sites were run' );
		$this->assertContains( 'Confirmed and armed: ' . Environment::current_address(), WP_CLI::$lines, 'Only the site that finished is listed as armed' );
	}

	/**
	 * One site's run: its own process, with --url first, its output indented, and whether it
	 * finished.
	 */
	public function test_run_on_site() {
		$this->require_multisite();
		$site_id = $this->make_site();
		$site    = get_site( $site_id );
		WP_CLI::$answer = function () {
			return (object) array(
				'return_code' => 0,
				'stdout'      => "one\ntwo",
				'stderr'      => 'careful',
			);
		};

		$done = $this->call_cli( 'run_on_site', $site, 'run', array( 'url' => 'ignored.example.org', 'dry-run' => true ) );

		$this->assertTrue( $done );
		$command = WP_CLI::$runs[0]['command'];
		$this->assertStringStartsWith( " --url='" . $this->url( $site_id ) . "' nakedcat-staging-scrambler run", $command, 'The site\'s --url goes first, so it wins' );
		$this->assertStringContainsString( '--dry-run', $command );
		$this->assertSame( array( 'launch' => true, 'exit_error' => false, 'return' => 'all' ), WP_CLI::$runs[0]['options'] );
		$this->assertSame( array( "  one\n  two", '  careful' ), WP_CLI::$lines );

		WP_CLI::$answer = function () {
			return (object) array(
				'return_code' => 1,
				'stdout'      => '',
				'stderr'      => '',
			);
		};
		$this->assertFalse( $this->call_cli( 'run_on_site', $site, 'restore', array() ), 'A failed run is reported' );
	}

	/**
	 * Restore has nothing to do when no site has a guard on.
	 */
	public function test_restore_network_with_nothing_to_restore() {
		$this->network();

		$this->call_cli( 'restore_network', array( 'yes' => true ) );

		$this->assertSame( array(), WP_CLI::$runs );
		$this->assertSame( array( 'Nothing to restore.' ), WP_CLI::$successes );
	}

	/**
	 * Restore asks first, then restores only the sites where a guard is on.
	 */
	public function test_restore_network_restores_the_sites_with_a_guard_on() {
		list( $main_id, $site_id ) = $this->network();
		$this->on_site( $site_id, array( $this, 'guard_on' ) );

		try {
			$this->call_cli( 'restore_network', array() );
			$this->fail( 'It restored without asking.' );
		} catch ( Nss_WP_CLI_Declined $e ) {
			$this->assertStringContainsString( 'Restore every site of the network?', $e->getMessage() );
		}
		$this->assertSame( array(), WP_CLI::$runs, 'Nothing is restored before the answer' );

		$this->call_cli( 'restore_network', array( 'yes' => true, 'network' => true ) );

		$commands = $this->commands();
		$this->assertCount( 1, $commands, 'The main site has no guard on, so it is not run' );
		$this->assertStringContainsString( "--url='" . $this->url( $site_id ) . "' nakedcat-staging-scrambler restore", $commands[0] );
		$this->assertStringContainsString( '--yes', $commands[0] );
		$this->assertStringNotContainsString( '--network', $commands[0] );
		$this->assertSame( array( 'Restored.' ), WP_CLI::$successes );
	}

	/**
	 * A site with a guard on where the plugin is no longer active cannot be restored from here:
	 * it is named, and the others are still restored.
	 */
	public function test_restore_network_names_a_site_where_the_plugin_is_not_active() {
		list( $main_id, $site_id ) = $this->network();
		$this->on_site( $main_id, array( $this, 'guard_on' ) );
		$this->on_site( $site_id, array( $this, 'guard_on' ) );
		$this->set_active_sites( array( $main_id ) );

		$message = $this->stops_with( 'restore_network', array( 'yes' => true ) );

		$site_address = $this->on_site( $site_id, array( Environment::class, 'current_address' ) );
		$this->assertSame( 'Some sites were not restored: ' . $site_address . '. See above.', $message );
		$commands = $this->commands();
		$this->assertCount( 1, $commands, 'Only the main site is restored' );
		$this->assertStringContainsString( "--url='" . $this->url( $main_id ) . "'", $commands[0] );
		$this->assertStringContainsString( 'Staging Scrambler is not active on this site', implode( "\n", WP_CLI::$warnings ) );
		$this->assertSame( array(), WP_CLI::$successes );
	}

	/**
	 * Status prints one row per site, or the same rows as JSON.
	 */
	public function test_status_network_output() {
		list( $main_id, $site_id ) = $this->network();
		$this->on_site(
			$main_id,
			function () {
				Environment::confirm( 'example.com' );
				$this->tool( 'discourage-search' )->apply( array() );
			}
		);

		$this->call_cli( 'status_network', array() );

		$this->assertCount( 1, WP_CLI::$tables );
		$rows = array_column( WP_CLI::$tables[0]['rows'], null, 'site' );
		$this->assertSame( array( 'site', 'address', 'production', 'guards', 'on' ), WP_CLI::$tables[0]['fields'] );
		$this->assertSame( array( $main_id, $site_id ), array_keys( $rows ) );
		$this->assertSame( 'acting', $rows[ $main_id ]['guards'] );
		$this->assertStringContainsString( 'discourage-search', $rows[ $main_id ]['on'] );
		$this->assertSame( 'NOT acting, not confirmed', $rows[ $site_id ]['guards'] );

		$this->set_active_sites( array( $main_id ) );
		WP_CLI::reset();
		$this->call_cli( 'status_network', array() );
		$rows = array_column( WP_CLI::$tables[0]['rows'], null, 'site' );
		$this->assertSame( 'plugin not active', $rows[ $site_id ]['guards'] );

		WP_CLI::reset();
		$this->call_cli( 'status_network', array( 'format' => 'json' ) );
		$this->assertSame( array(), WP_CLI::$tables, 'No table in JSON' );
		$json = json_decode( WP_CLI::$lines[0], true );
		$this->assertSame( array( $main_id, $site_id ), array_column( $json, 'site_id' ) );
		$this->assertTrue( $json[0]['armed'] );
		$this->assertFalse( $json[1]['plugin_active'] );
	}

	/**
	 * Confirm the current site and turn a guard on.
	 */
	public function guard_on() {
		Environment::confirm( 'example.com' );
		$this->tool( 'discourage-search' )->apply( array() );
	}
}
