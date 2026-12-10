<?php
/**
 * Multisite networks: only the scrambling is refused, and each site is confirmed and guarded on
 * its own. The tests that need a network are skipped on a single site.
 *
 * @package NakedCatPlugins\Staging_Scrambler
 */

use NakedCatPlugins\Staging_Scrambler\Environment;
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
}
