<?php
/**
 * Search engines, login wall and scheduled tasks.
 *
 * @package NakedCatPlugins\Staging_Scrambler
 */

use NakedCatPlugins\Staging_Scrambler\Settings;
use NakedCatPlugins\Staging_Scrambler\Tools\Hold_Scheduled_Tasks;
use NakedCatPlugins\Staging_Scrambler\Tools\Login_Wall;

/**
 * Guards tests.
 */
class GuardsTest extends Staging_Scrambler_TestCase {

	/**
	 * The site reads as not public, without the setting being saved.
	 */
	public function test_discourage_search() {
		$this->set_option( 'blog_public', '1' );
		$this->tool( 'discourage-search' )->guard();
		$this->assertSame( '0', get_option( 'blog_public' ) );
		global $wpdb;
		$this->assertSame( '1', $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'blog_public'" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Logged-in users pass the wall, guests do not, guests with the cookie do.
	 */
	public function test_login_wall_passes() {
		$wall = $this->tool( 'login-wall' );
		$wall->apply( array() );
		$this->assertFalse( $wall->passes(), 'Guest' );

		$this->as_user( $this->make_user( 'customer' ) );
		$this->assertTrue( $wall->passes(), 'Logged in' );
		wp_set_current_user( 0 );

		$cookie_value = hash_hmac( 'sha256', 'cookie', Settings::tool( 'login-wall' )['secret'] );
		$_COOKIE[ Login_Wall::cookie_name() ] = $cookie_value;
		$this->on_teardown(
			function () {
				unset( $_COOKIE[ Login_Wall::cookie_name() ] );
			}
		);
		$this->assertTrue( $wall->passes(), 'Guest with the bypass cookie' );

		$_COOKIE[ Login_Wall::cookie_name() ] = 'forged';
		$this->assertFalse( $wall->passes(), 'Guest with a forged cookie' );
	}

	/**
	 * The bypass link changes when rotated, and the secret is kept when the wall is switched off.
	 */
	public function test_login_wall_bypass_link() {
		$wall = $this->tool( 'login-wall' );
		$this->assertSame( '', $wall->bypass_link(), 'No link before the first run' );
		$wall->apply( array() );
		$first = $wall->bypass_link();
		$this->assertStringContainsString( Login_Wall::QUERY_ARG . '=', $first );
		$wall->apply( array( 'rotate' => false ) );
		$this->assertSame( $first, $wall->bypass_link(), 'Running again keeps the link' );
		$wall->apply( array( 'rotate' => true ) );
		$this->assertNotSame( $first, $wall->bypass_link(), 'Rotating changes it' );
		$second = $wall->bypass_link();
		$wall->restore();
		$this->assertFalse( $wall->is_enabled() );
		$wall->apply( array() );
		$this->assertSame( $second, $wall->bypass_link(), 'Switching off and on keeps the link' );
	}

	/**
	 * WP-Cron runs only the allowed hooks.
	 */
	public function test_cron_held() {
		$tool  = new Hold_Scheduled_Tasks();
		$past  = time() - 60;
		$crons = array(
			$past        => array(
				'wp_scheduled_delete'                   => array( 'x' => array() ),
				'woocommerce_scheduled_subscription_payment' => array( 'y' => array() ),
			),
			time() + 600 => array( 'wp_version_check' => array( 'z' => array() ) ),
		);
		$ready = $tool->ready_cron_jobs( $crons );
		$this->assertSame( array( $past => array( 'wp_scheduled_delete' => array( 'x' => array() ) ) ), $ready );
	}

	/**
	 * Action Scheduler runs no batch while this plugin has nothing queued.
	 */
	public function test_action_scheduler_held() {
		$tool = new Hold_Scheduled_Tasks();
		$this->assertSame( 0, $tool->concurrent_batches( 2 ) );
	}
}
