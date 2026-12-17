<?php
/**
 * Running and restoring tools. Only tools that write nothing outside the plugin's own settings
 * are run here.
 *
 * @package NakedCatPlugins\Staging_Scrambler
 */

use NakedCatPlugins\Staging_Scrambler\Environment;
use NakedCatPlugins\Staging_Scrambler\Ledger;
use NakedCatPlugins\Staging_Scrambler\Runner;

/**
 * Runner tests.
 */
class RunnerTest extends Staging_Scrambler_TestCase {

	/**
	 * A valid request.
	 *
	 * @param array $changes Changes.
	 * @return array
	 */
	protected function request( $changes = array() ) {
		return array_merge(
			array(
				'tools'            => array( 'discourage-search' ),
				'confirm_url'      => Environment::current_address(),
				'production_url'   => 'example.com',
				'backup_confirmed' => false,
			),
			$changes
		);
	}

	/**
	 * Every tool is on by default, and every ID is unique. On a multisite network, the scrambling
	 * tools cannot be used, so they are not selected.
	 */
	public function test_default_tools() {
		$runner   = new Runner( $this->plugin() );
		$expected = array( 'scramble-users-orders', 'scramble-comments', 'block-email', 'block-outbound', 'payments', 'hold-scheduled-tasks', 'deactivate-plugins', 'discourage-search', 'login-wall', 'environment-type' );
		if ( is_multisite() ) {
			$expected = array_values( array_diff( $expected, array( 'scramble-users-orders', 'scramble-comments' ) ) );
		}
		$this->assertSame( $expected, $runner->default_tool_ids() );
	}

	/**
	 * A valid request has no errors.
	 */
	public function test_valid() {
		$this->assertSame( array(), ( new Runner( $this->plugin() ) )->validate( $this->request() ) );
	}

	/**
	 * Each missing confirmation is an error.
	 *
	 * @param array $changes Changes to the valid request.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'invalid_requests' )]
	public function test_invalid( $changes ) {
		if ( isset( $changes['production_url'] ) && 'CURRENT' === $changes['production_url'] ) {
			$changes['production_url'] = Environment::current_address();
		}
		$this->assertNotEmpty( ( new Runner( $this->plugin() ) )->validate( $this->request( $changes ) ) );
	}

	/**
	 * Invalid requests.
	 *
	 * @return array
	 */
	public static function invalid_requests() {
		return array(
			'no tools'               => array( array( 'tools' => array() ) ),
			'unknown tool'           => array( array( 'tools' => array( 'nope' ) ) ),
			'wrong address'          => array( array( 'confirm_url' => 'example.org' ) ),
			'no address'             => array( array( 'confirm_url' => '' ) ),
			'no production address'  => array( array( 'production_url' => '' ) ),
			'production is the copy' => array( array( 'production_url' => 'CURRENT' ) ),
		);
	}

	/**
	 * The production address may be left out once one is saved.
	 */
	public function test_saved_production() {
		Environment::confirm( 'example.com' );
		$this->assertSame( array(), ( new Runner( $this->plugin() ) )->validate( $this->request( array( 'production_url' => '' ) ) ) );
	}

	/**
	 * Run confirms the copy and switches the tools on; restore switches them off; both are in the
	 * history.
	 */
	public function test_run_and_restore() {
		$runner  = new Runner( $this->plugin() );
		$results = $runner->run( $this->request(), array(), 'cli' );
		$this->assertTrue( $results['discourage-search']['ok'] );
		$this->assertTrue( Environment::is_armed() );
		$this->assertTrue( $this->tool( 'discourage-search' )->is_enabled() );

		$results = $runner->restore( null, 'cli' );
		$this->assertSame( array( 'discourage-search' ), array_keys( $results ) );
		$this->assertFalse( $this->tool( 'discourage-search' )->is_enabled() );
		$this->assertTrue( Environment::is_confirmed(), 'The confirmation is kept' );

		$history = Ledger::history();
		$this->assertSame( array( 'restore', 'run' ), wp_list_pluck( $history, 'action' ) );
	}

	/**
	 * A dry run changes nothing.
	 */
	public function test_dry_run() {
		$report = ( new Runner( $this->plugin() ) )->dry_run( array( 'discourage-search', 'login-wall' ), array() );
		$this->assertSame( array( 'discourage-search', 'login-wall' ), array_keys( $report ) );
		$this->assertFalse( Environment::is_confirmed() );
		$this->assertFalse( $this->tool( 'login-wall' )->is_enabled() );
	}
}
