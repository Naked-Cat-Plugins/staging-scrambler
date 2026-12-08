<?php
/**
 * WP_ENVIRONMENT_TYPE in wp-config.php, always on a copy of the file in a temporary folder.
 *
 * @package NakedCatPlugins\Staging_Scrambler
 */

use NakedCatPlugins\Staging_Scrambler\Ledger;
use NakedCatPlugins\Staging_Scrambler\Tools\Environment_Type;

/**
 * Environment type tests.
 */
class EnvironmentTypeTest extends Staging_Scrambler_TestCase {

	/**
	 * A typical wp-config.php.
	 */
	const CONFIG = "<?php\ndefine( 'DB_NAME', 'local' );\n\$table_prefix = 'wp_';\n\n/* That's all, stop editing! Happy publishing. */\n\nif ( ! defined( 'ABSPATH' ) ) {\n\tdefine( 'ABSPATH', __DIR__ . '/' );\n}\nrequire_once ABSPATH . 'wp-settings.php';\n";

	/**
	 * Point the tool at a wp-config.php in a temporary folder.
	 *
	 * @param string $contents The file contents.
	 * @return string The file.
	 */
	protected function config_file( $contents ) {
		$file = $this->temp_dir() . '/wp-config.php';
		file_put_contents( $file, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$this->add_test_filter(
			'nakedcat_staging_scrambler_config_file',
			function () use ( $file ) {
				return $file;
			}
		);
		return $file;
	}

	/**
	 * The block goes above "That's all", and removing it gives back the original file.
	 */
	public function test_insert_and_remove() {
		$block    = Environment_Type::block( '/var/www/site/wp-config.php' );
		$inserted = Environment_Type::insert_block( self::CONFIG, $block );
		$this->assertLessThan( strpos( $inserted, "/* That's all" ), strpos( $inserted, Environment_Type::BEGIN ) );
		$this->assertSame( self::CONFIG, Environment_Type::remove_block( $inserted ) );
	}

	/**
	 * Without the "That's all" comment, the block goes above the line that loads wp-settings.php.
	 */
	public function test_insert_without_comment() {
		$config   = "<?php\nrequire_once ABSPATH . 'wp-settings.php';\n";
		$inserted = Environment_Type::insert_block( $config, Environment_Type::block( '/x/wp-config.php' ) );
		$this->assertStringStartsWith( "<?php\n" . Environment_Type::BEGIN, $inserted );
		$this->assertFalse( Environment_Type::insert_block( "<?php\n", 'x' ) );
	}

	/**
	 * A define already in the file is detected, ours is not counted.
	 */
	public function test_defines_environment() {
		$this->assertFalse( Environment_Type::defines_environment( self::CONFIG ) );
		$this->assertTrue( Environment_Type::defines_environment( "<?php\ndefine( 'WP_ENVIRONMENT_TYPE', 'local' );\n" ) );
		$this->assertFalse( Environment_Type::defines_environment( Environment_Type::insert_block( self::CONFIG, Environment_Type::block( '/x/wp-config.php' ) ) ) );
	}

	/**
	 * The block defines the type in its own folder only.
	 */
	public function test_block_only_in_its_folder() {
		$dir   = $this->temp_dir();
		$file  = $dir . '/check.php';
		$block = Environment_Type::block( $dir . '/wp-config.php' );
		file_put_contents( $file, "<?php\n" . $block . "echo defined( 'WP_ENVIRONMENT_TYPE' ) ? WP_ENVIRONMENT_TYPE : 'none';\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$this->assertSame( 'staging', shell_exec( 'php ' . escapeshellarg( $file ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_shell_exec

		$other = $this->temp_dir();
		copy( $file, $other . '/check.php' );
		$this->assertSame( 'none', shell_exec( 'php ' . escapeshellarg( $other . '/check.php' ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_shell_exec
	}

	/**
	 * Apply writes the block once and records it; restore removes exactly that.
	 */
	public function test_apply_and_restore() {
		$file   = $this->config_file( self::CONFIG );
		$tool   = $this->tool( 'environment-type' );
		$result = $tool->apply( array() );
		$this->assertTrue( $result['ok'] );
		$this->assertSame( 1, substr_count( (string) file_get_contents( $file ), Environment_Type::BEGIN ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertSame( $file, Ledger::get( 'environment-type' )['file'] );

		$tool->apply( array() );
		$this->assertSame( 1, substr_count( (string) file_get_contents( $file ), Environment_Type::BEGIN ), 'Not added twice' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		$this->assertTrue( $tool->restore()['ok'] );
		$this->assertSame( self::CONFIG, file_get_contents( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertSame( array(), Ledger::get( 'environment-type' ) );
		$this->assertFalse( $tool->is_enabled() );
	}

	/**
	 * A file that already defines the type is left alone.
	 */
	public function test_existing_define_left_alone() {
		$config = str_replace( "\$table_prefix", "define( 'WP_ENVIRONMENT_TYPE', 'local' );\n\$table_prefix", self::CONFIG );
		$file   = $this->config_file( $config );
		$this->assertTrue( $this->tool( 'environment-type' )->apply( array() )['ok'] );
		$this->assertSame( $config, file_get_contents( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	/**
	 * A file that cannot be written gives the lines to add by hand.
	 */
	public function test_not_writable() {
		$file = $this->config_file( self::CONFIG );
		chmod( $file, 0444 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
		$this->on_teardown(
			function () use ( $file ) {
				chmod( $file, 0644 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
			}
		);
		$result = $this->tool( 'environment-type' )->apply( array() );
		$this->assertFalse( $result['ok'] );
		$this->assertStringContainsString( "define( 'WP_ENVIRONMENT_TYPE', 'staging' );", $result['messages'][1] );
		$this->assertSame( self::CONFIG, file_get_contents( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}
}
