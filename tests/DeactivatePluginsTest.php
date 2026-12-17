<?php
/**
 * Deactivate known plugins, on a made-up plugin created for the test: no real plugin of the
 * install is deactivated.
 *
 * @package NakedCatPlugins\Staging_Scrambler
 */

use NakedCatPlugins\Staging_Scrambler\Ledger;
use NakedCatPlugins\Staging_Scrambler\Tools\Deactivate_Plugins;
use NakedCatPlugins\Staging_Scrambler\Tools\Scramble_Users_Orders;

/**
 * Deactivate plugins tests.
 */
class DeactivatePluginsTest extends Staging_Scrambler_TestCase {

	/**
	 * Folder of the made-up plugin.
	 */
	const FOLDER = 'nakedcat-staging-scrambler-test-dummy';

	/**
	 * Its plugin file.
	 */
	const FILE = 'nakedcat-staging-scrambler-test-dummy/nakedcat-staging-scrambler-test-dummy.php';

	/**
	 * Create and activate the made-up plugin, and make it the only known plugin.
	 */
	protected function setUp(): void {
		parent::setUp();
		$dir = WP_PLUGIN_DIR . '/' . self::FOLDER;
		wp_mkdir_p( $dir );
		file_put_contents( WP_PLUGIN_DIR . '/' . self::FILE, "<?php\n/**\n * Plugin Name: Staging Scrambler test dummy\n */\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$this->on_teardown(
			function () use ( $dir ) {
				deactivate_plugins( self::FILE, true );
				wp_delete_file( WP_PLUGIN_DIR . '/' . self::FILE );
				rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			}
		);
		activate_plugin( self::FILE, '', false, true );
		$this->add_test_filter(
			'nakedcat_staging_scrambler_known_plugins',
			function () {
				return array(
					self::FOLDER => array(
						'name'     => 'Test dummy',
						'category' => 'sync',
						'reason'   => 'Test.',
						'default'  => true,
					),
				);
			}
		);
	}

	/**
	 * Active known plugins are found.
	 */
	public function test_found() {
		$found = Deactivate_Plugins::found();
		$this->assertSame( array( self::FILE ), array_keys( $found ) );
		$this->assertSame( self::FOLDER, $found[ self::FILE ]['folder'] );
	}

	/**
	 * A plugin that is on the list only for its data is never offered for deactivation.
	 */
	public function test_data_only_entry_is_not_deactivated() {
		$this->add_test_filter(
			'nakedcat_staging_scrambler_known_plugins',
			function ( $known ) {
				$known[ self::FOLDER ]['deactivate'] = false;
				$known[ self::FOLDER ]['user_meta']  = array( 'nss_dummy_index' );
				return $known;
			},
			20
		);
		$this->assertSame( array(), Deactivate_Plugins::found(), 'Not found, so not deactivated' );
		$this->assertArrayNotHasKey( self::FOLDER, Deactivate_Plugins::deactivatable() );
		$this->assertArrayHasKey( self::FOLDER, Deactivate_Plugins::known_plugins(), 'Still on the list' );
		$this->assertSame( array( 'nss_dummy_index' ), Scramble_Users_Orders::plugin_user_meta() );
	}

	/**
	 * WP-CLI selections.
	 */
	public function test_cli_options() {
		$tool = $this->tool( 'deactivate-plugins' );
		$this->assertSame( array( self::FILE ), $tool->options_from_cli( array() )['plugins'] );
		$this->assertSame( array( self::FILE ), $tool->options_from_cli( array( 'deactivate' => 'all' ) )['plugins'] );
		$this->assertSame( array(), $tool->options_from_cli( array( 'deactivate' => 'none' ) )['plugins'] );
		$this->assertSame( array( self::FILE ), $tool->options_from_cli( array( 'deactivate' => self::FOLDER ) )['plugins'] );
		$this->assertInstanceOf( WP_Error::class, $tool->options_from_cli( array( 'deactivate' => 'not-a-known-plugin' ) ) );
	}

	/**
	 * Form selections are limited to active known plugins.
	 */
	public function test_form_options() {
		$options = $this->tool( 'deactivate-plugins' )->options_from_form(
			array(
				'plugins' => array(
					self::FILE                => '1',
					'woocommerce/woocommerce.php' => '1',
				),
			)
		);
		$this->assertSame( array( self::FILE ), $options['plugins'] );
	}

	/**
	 * Deactivated, recorded, and activated again by restore.
	 */
	public function test_apply_and_restore() {
		$tool = $this->tool( 'deactivate-plugins' );
		$this->assertTrue( $tool->apply( array( 'plugins' => array( self::FILE ) ) )['ok'] );
		$this->assertFalse( is_plugin_active( self::FILE ) );
		$this->assertSame( array( self::FILE ), Ledger::get( 'deactivate-plugins' )['plugins'] );

		$this->assertTrue( $tool->restore()['ok'] );
		$this->assertTrue( is_plugin_active( self::FILE ) );
		$this->assertSame( array(), Ledger::get( 'deactivate-plugins' ) );
	}

	/**
	 * A plugin removed in the meantime is skipped by restore.
	 */
	public function test_restore_missing_plugin() {
		Ledger::set( 'deactivate-plugins', array( 'plugins' => array( 'gone/gone.php' ) ) );
		$result = $this->tool( 'deactivate-plugins' )->restore();
		$this->assertTrue( $result['ok'] );
		$this->assertStringContainsString( 'gone/gone.php', $result['messages'][0] );
	}

	/**
	 * On the main site of a network, a known plugin active for the whole network is deactivated and
	 * activated again for the whole network. Other sites only name it.
	 */
	public function test_network_active_plugin() {
		$this->require_multisite();
		deactivate_plugins( self::FILE, true, false );
		activate_plugin( self::FILE, '', true, true );
		$this->on_teardown(
			function () {
				deactivate_plugins( self::FILE, true, true );
			}
		);
		$found = Deactivate_Plugins::found();
		$this->assertTrue( $found[ self::FILE ]['network'] );

		$site_id = $this->make_site();
		$this->on_site(
			$site_id,
			function () {
				$this->assertArrayNotHasKey( self::FILE, Deactivate_Plugins::found(), 'Not deactivated from another site' );
				$this->assertStringContainsString( 'Test dummy', implode( ' ', $this->tool( 'deactivate-plugins' )->dry_run( array() ) ) );
			}
		);

		$tool = $this->tool( 'deactivate-plugins' );
		$this->assertTrue( $tool->apply( array( 'plugins' => array( self::FILE ) ) )['ok'] );
		$this->assertFalse( is_plugin_active_for_network( self::FILE ) );
		$this->assertSame( array( self::FILE ), Ledger::get( 'deactivate-plugins' )['network_plugins'] );
		$this->assertSame( array(), Ledger::get( 'deactivate-plugins' )['plugins'] );

		$this->assertTrue( $tool->restore()['ok'] );
		$this->assertTrue( is_plugin_active_for_network( self::FILE ) );
		$this->assertSame( array(), Ledger::get( 'deactivate-plugins' ) );
	}
}
