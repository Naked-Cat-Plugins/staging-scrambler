<?php
/**
 * Block outside requests.
 *
 * Blocked requests never leave the machine. Allowed ones are only checked with is_allowed(), so
 * no test sends a real request.
 *
 * @package NakedCatPlugins\Staging_Scrambler
 */

use NakedCatPlugins\Staging_Scrambler\Tools\Block_Outbound;

/**
 * Block outside requests tests.
 */
class BlockOutboundTest extends Staging_Scrambler_TestCase {

	/**
	 * The tool.
	 *
	 * @return Block_Outbound
	 */
	protected function outbound() {
		$tool = $this->tool( 'block-outbound' );
		$this->assertInstanceOf( Block_Outbound::class, $tool );
		return $tool;
	}

	/**
	 * The tool is reversible and on by default.
	 */
	public function test_reversible_and_on_by_default() {
		$this->assertTrue( $this->outbound()->reversible() );
		$this->assertTrue( $this->outbound()->default_on() );
	}

	/**
	 * This copy's own hosts are allowed.
	 */
	public function test_own_host_allowed() {
		$tool = $this->outbound();
		$this->assertTrue( $tool->is_allowed( home_url( '/wp-cron.php?doing_wp_cron=1' ) ) );
		$this->assertTrue( $tool->is_allowed( admin_url( 'admin-ajax.php' ) ) );
		$this->assertTrue( $tool->is_allowed( site_url( '/wp-json/' ) ) );
	}

	/**
	 * The machine itself is allowed.
	 */
	public function test_local_hosts_allowed() {
		$tool = $this->outbound();
		$this->assertTrue( $tool->is_allowed( 'http://localhost:8888/' ) );
		$this->assertTrue( $tool->is_allowed( 'http://127.0.0.1/wp-admin/admin-ajax.php' ) );
		$this->assertTrue( $tool->is_allowed( 'http://[::1]:8080/' ) );
	}

	/**
	 * WordPress.org and w.org with their subdomains are allowed, look-alikes are not.
	 */
	public function test_wordpress_org_allowed() {
		$tool = $this->outbound();
		$this->assertTrue( $tool->is_allowed( 'https://api.wordpress.org/core/version-check/1.7/' ) );
		$this->assertTrue( $tool->is_allowed( 'https://downloads.wordpress.org/plugin/example.zip' ) );
		$this->assertTrue( $tool->is_allowed( 'https://wordpress.org/' ) );
		$this->assertTrue( $tool->is_allowed( 'https://ps.w.org/example/assets/icon.png' ) );
		$this->assertTrue( $tool->is_allowed( 'https://API.WordPress.org./' ) );
		$this->assertFalse( $tool->is_allowed( 'https://wordpress.org.example.com/' ) );
		$this->assertFalse( $tool->is_allowed( 'https://notwordpress.org/' ) );
		$this->assertFalse( $tool->is_allowed( 'https://example.com/?next=https://api.wordpress.org/' ) );
	}

	/**
	 * Other hosts are not allowed.
	 */
	public function test_other_hosts_not_allowed() {
		$tool = $this->outbound();
		$this->assertFalse( $tool->is_allowed( 'https://hooks.zapier.com/hooks/catch/123/abc/' ) );
		$this->assertFalse( $tool->is_allowed( 'not a url' ) );
		$this->assertFalse( $tool->is_allowed( '' ) );
	}

	/**
	 * A wildcard allows subdomains and not the host itself. A plain host allows only itself.
	 */
	public function test_extra_hosts_and_wildcard() {
		$tool = $this->outbound();
		$tool->apply(
			array(
				'allowed_hosts' => array( '*.example.test', 'api.example.org' ),
			)
		);
		$this->assertTrue( $tool->is_allowed( 'https://hooks.example.test/x' ) );
		$this->assertTrue( $tool->is_allowed( 'https://a.b.example.test/x' ) );
		$this->assertFalse( $tool->is_allowed( 'https://example.test/x' ) );
		$this->assertFalse( $tool->is_allowed( 'https://badexample.test/x' ) );
		$this->assertTrue( $tool->is_allowed( 'https://api.example.org/x' ) );
		$this->assertFalse( $tool->is_allowed( 'https://other.example.org/x' ) );
	}

	/**
	 * The hosts filter adds hosts, and a wildcard works there too.
	 */
	public function test_hosts_filter() {
		$this->add_test_filter(
			'nakedcat_staging_scrambler_allowed_hosts',
			function ( $hosts ) {
				$hosts[] = '*.filter.test';
				return $hosts;
			}
		);
		$this->assertTrue( $this->outbound()->is_allowed( 'https://x.filter.test/' ) );
		$this->assertFalse( $this->outbound()->is_allowed( 'https://filter.test/' ) );
	}

	/**
	 * The request filter has the last word.
	 */
	public function test_request_filter() {
		$seen = array();
		$this->add_test_filter(
			'nakedcat_staging_scrambler_allow_outbound_request',
			function ( $allowed, $url, $args ) use ( &$seen ) {
				$seen = array( $allowed, $url, $args );
				return false !== strpos( $url, 'hooks.zapier.com' );
			},
			10,
			3
		);
		$tool = $this->outbound();
		$this->assertTrue( $tool->is_allowed( 'https://hooks.zapier.com/x', array( 'method' => 'POST' ) ) );
		$this->assertSame( array( false, 'https://hooks.zapier.com/x', array( 'method' => 'POST' ) ), $seen );
		$this->assertFalse( $tool->is_allowed( home_url( '/' ) ) );
		$this->assertTrue( $seen[0], 'The default is the allowlist answer' );
	}

	/**
	 * The guard returns an error for a blocked request and lets the others through.
	 */
	public function test_guard_blocks_and_passes() {
		$tool = $this->outbound();
		$tool->guard();
		$result = apply_filters( 'pre_http_request', false, array( 'method' => 'POST' ), 'https://hooks.zapier.com/hooks/catch/123/abc/' );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'nakedcat_staging_scrambler_outbound_blocked', $result->get_error_code() );
		$this->assertFalse( apply_filters( 'pre_http_request', false, array( 'method' => 'GET' ), home_url( '/' ) ) );
		$this->assertFalse( apply_filters( 'pre_http_request', false, array(), 'https://api.wordpress.org/core/version-check/1.7/' ) );
	}

	/**
	 * An answer given before the guard stays.
	 */
	public function test_earlier_answer_stays() {
		$answer = array( 'response' => array( 'code' => 200 ) );
		$this->assertSame( $answer, $this->outbound()->block_request( $answer, array(), 'https://hooks.zapier.com/x' ) );
	}

	/**
	 * The log holds the time, the method and the host, nothing else.
	 */
	public function test_log_holds_method_and_host_only() {
		$tool = $this->outbound();
		$tool->guard();
		apply_filters(
			'pre_http_request',
			false,
			array(
				'method'  => 'post',
				'headers' => array( 'Authorization' => 'Bearer secret-key' ),
				'body'    => 'email=someone@example.com',
			),
			'https://Hooks.Zapier.com:8443/hooks/catch/123/abc/?token=secret-token'
		);
		$log = Block_Outbound::get_log();
		$this->assertCount( 1, $log );
		$this->assertSame( array( 'time', 'method', 'host' ), array_keys( $log[0] ) );
		$this->assertSame( 'POST', $log[0]['method'] );
		$this->assertSame( 'hooks.zapier.com', $log[0]['host'] );
		$stored = wp_json_encode( $log );
		foreach ( array( 'secret', 'catch', 'someone', 'Bearer', '8443' ) as $needle ) {
			$this->assertStringNotContainsString( $needle, $stored );
		}
	}

	/**
	 * The log keeps the last 100 requests, newest first.
	 */
	public function test_log_size() {
		$tool = $this->outbound();
		$tool->guard();
		for ( $i = 0; $i < Block_Outbound::LOG_SIZE + 5; $i++ ) {
			apply_filters( 'pre_http_request', false, array(), 'https://host-' . $i . '.example.invalid/' );
		}
		$log = Block_Outbound::get_log();
		$this->assertCount( Block_Outbound::LOG_SIZE, $log );
		$this->assertSame( 'host-' . ( Block_Outbound::LOG_SIZE + 4 ) . '.example.invalid', $log[0]['host'] );
	}

	/**
	 * Allowed requests are not logged.
	 */
	public function test_allowed_requests_not_logged() {
		$this->outbound()->guard();
		apply_filters( 'pre_http_request', false, array(), home_url( '/' ) );
		$this->assertSame( array(), Block_Outbound::get_log() );
	}

	/**
	 * The options of the form and of WP-CLI keep valid hosts only.
	 */
	public function test_options() {
		$tool = $this->outbound();
		$this->assertSame(
			array( 'allowed_hosts' => array( 'a.example.com', '*.example.org' ) ),
			$tool->options_from_form( array( 'allowed_hosts' => "A.Example.com\nhttps://*.example.org/path, bad_host!" ) )
		);
		$this->assertSame( array(), $tool->options_from_cli( array() ) );
		$this->assertSame( array( 'allowed_hosts' => array() ), $tool->options_from_cli( array( 'allow-hosts' => '' ) ) );
		$this->assertSame(
			array( 'allowed_hosts' => array( 'api.example.com', '*.example.org' ) ),
			$tool->options_from_cli( array( 'allow-hosts' => 'api.example.com,*.example.org' ) )
		);
		$this->assertInstanceOf( WP_Error::class, $tool->options_from_cli( array( 'allow-hosts' => 'api.example.com,bad_host!' ) ) );
	}

	/**
	 * The dry run names the hosts that stay allowed.
	 */
	public function test_dry_run_names_allowed_hosts() {
		$text = implode( "\n", $this->outbound()->dry_run( array( 'allowed_hosts' => array( 'api.example.com' ) ) ) );
		$this->assertStringContainsString( 'localhost', $text );
		$this->assertStringContainsString( '*.wordpress.org', $text );
		$this->assertStringContainsString( 'api.example.com', $text );
		$this->assertStringContainsString( Block_Outbound::own_hosts()[0], $text );
	}
}
