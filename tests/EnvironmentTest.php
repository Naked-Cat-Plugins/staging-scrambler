<?php
/**
 * Where the copy runs: confirmation, fingerprint, production address.
 *
 * @package NakedCatPlugins\Staging_Scrambler
 */

use NakedCatPlugins\Staging_Scrambler\Environment;
use NakedCatPlugins\Staging_Scrambler\Settings;

/**
 * Environment tests.
 */
class EnvironmentTest extends Staging_Scrambler_TestCase {

	/**
	 * Addresses are compared without scheme, trailing slash or case.
	 */
	public function test_normalize_url() {
		$this->assertSame( 'staging.example.com', Environment::normalize_url( 'https://Staging.Example.com/' ) );
		$this->assertSame( 'staging.example.com', Environment::normalize_url( 'staging.example.com' ) );
		$this->assertSame( 'example.com/shop', Environment::normalize_url( 'http://example.com/shop/' ) );
		$this->assertSame( 'localhost:8080', Environment::normalize_url( 'http://localhost:8080' ) );
		$this->assertSame( '', Environment::normalize_url( '' ) );
	}

	/**
	 * Nothing acts before the copy is confirmed; after, it acts until it moves.
	 */
	public function test_armed_only_where_confirmed() {
		$this->assertFalse( Environment::is_confirmed() );
		$this->assertFalse( Environment::is_armed() );
		$this->assertFalse( Environment::was_moved() );

		Environment::confirm( 'production.example.com' );
		$this->assertTrue( Environment::is_confirmed() );
		$this->assertTrue( Environment::is_armed() );
		$this->assertSame( 'production.example.com', Environment::production_address() );

		// The same database in another folder.
		$this->add_test_filter(
			'nakedcat_staging_scrambler_fingerprint_path',
			function () {
				return '/some/other/folder';
			}
		);
		$this->assertFalse( Environment::is_armed() );
		$this->assertTrue( Environment::was_moved() );
	}

	/**
	 * A search-replace on the database does not move the confirmation along: nothing is stored as
	 * a plain address.
	 */
	public function test_nothing_stored_in_plain_text() {
		Environment::confirm( 'production.example.com' );
		$stored = maybe_serialize( get_option( Settings::OPTION ) );
		$this->assertStringNotContainsString( Environment::current_address(), $stored );
		$this->assertStringNotContainsString( 'production.example.com', $stored );
	}

	/**
	 * Confirming without a production address keeps the saved one.
	 */
	public function test_confirm_keeps_production() {
		Environment::confirm( 'production.example.com' );
		Environment::confirm( '' );
		$this->assertSame( 'production.example.com', Environment::production_address() );
	}

	/**
	 * The tools refuse to run at the production address, with or without www.
	 */
	public function test_production_address_refused() {
		Environment::confirm( 'https://www.' . Environment::current_address() . '/' );
		$this->assertTrue( Environment::is_production_address() );
		$this->assertNotSame( '', Environment::refusal_reason() );
		$this->assertFalse( Environment::is_armed() );
	}

	/**
	 * The production address cannot be this copy's.
	 */
	public function test_validate_production_url() {
		$this->assertNotSame( '', Environment::validate_production_url( '' ) );
		$this->assertNotSame( '', Environment::validate_production_url( Environment::current_address() ) );
		$this->assertSame( '', Environment::validate_production_url( 'example.com' ) );
	}

	/**
	 * Requests are matched to the production host, www or not, but never to the copy's own host.
	 */
	public function test_production_host() {
		Environment::confirm( 'example.com' );
		$this->assertTrue( Environment::is_production_host( 'example.com' ) );
		$this->assertTrue( Environment::is_production_host( 'WWW.example.com' ) );
		$this->assertFalse( Environment::is_production_host( 'api.example.com' ) );
		$this->assertFalse( Environment::is_production_host( Environment::host( Environment::stored_home() ) ) );
	}

	/**
	 * A copy in a folder of the production domain shares its host: requests to it are not blocked.
	 */
	public function test_production_in_same_host() {
		Environment::confirm( Environment::host( Environment::stored_home() ) . '/live' );
		$this->assertFalse( Environment::is_production_host( Environment::host( Environment::stored_home() ) ) );
		$this->assertFalse( Environment::is_production_address() );
	}

	/**
	 * The typed address must be this copy's.
	 */
	public function test_matches_current_address() {
		$this->assertTrue( Environment::matches_current_address( 'https://' . Environment::current_address() . '/' ) );
		$this->assertFalse( Environment::matches_current_address( 'example.com' ) );
		$this->assertFalse( Environment::matches_current_address( '' ) );
	}

	/**
	 * Bare domains look like live addresses; subdomains and local names do not.
	 */
	public function test_looks_like_live_address() {
		$this->assertTrue( Environment::looks_like_live_address( 'example.com' ) );
		$this->assertTrue( Environment::looks_like_live_address( 'www.example.com' ) );
		$this->assertTrue( Environment::looks_like_live_address( 'example.com.pt' ) );
		$this->assertTrue( Environment::looks_like_live_address( 'example.co.uk' ) );
		$this->assertFalse( Environment::looks_like_live_address( 'staging.example.com' ) );
		$this->assertFalse( Environment::looks_like_live_address( 'example.local' ) );
		$this->assertFalse( Environment::looks_like_live_address( 'localhost:8080' ) );
		$this->assertFalse( Environment::looks_like_live_address( '127.0.0.1' ) );
	}

	/**
	 * Requests to the production website are blocked once armed.
	 */
	public function test_production_requests_blocked() {
		Environment::confirm( 'example.com' );
		$plugin = $this->plugin();
		$this->assertInstanceOf( WP_Error::class, $plugin->block_production_requests( false, array(), 'https://example.com/wp-json/' ) );
		$this->assertFalse( $plugin->block_production_requests( false, array(), 'https://api.wordpress.org/' ) );
		// An earlier answer is kept.
		$answer = array( 'body' => 'x' );
		$this->assertSame( $answer, $plugin->block_production_requests( $answer, array(), 'https://example.com/' ) );
	}
}
