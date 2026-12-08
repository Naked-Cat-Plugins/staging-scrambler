<?php
/**
 * The plugin's settings, kept in one autoloaded option: they are read on every request to decide
 * whether the guards act.
 */

namespace NakedCatPlugins\Staging_Scrambler;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings storage.
 */
class Settings {

	/**
	 * Option name.
	 */
	const OPTION = 'nakedcat_staging_scrambler_settings';

	/**
	 * All settings.
	 *
	 * @return array
	 */
	public static function all() {
		$value = get_option( self::OPTION, array() );
		return is_array( $value ) ? $value : array();
	}

	/**
	 * One setting.
	 *
	 * @param string $key           The key.
	 * @param mixed  $default_value Returned when the key is not set.
	 * @return mixed
	 */
	public static function get( $key, $default_value = array() ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default_value;
	}

	/**
	 * Save one setting.
	 *
	 * @param string $key   The key.
	 * @param mixed  $value The value.
	 */
	public static function set( $key, $value ) {
		$all         = self::all();
		$all[ $key ] = $value;
		update_option( self::OPTION, $all, true );
	}

	/**
	 * The settings of one tool.
	 *
	 * @param string $tool_id The tool ID.
	 * @return array
	 */
	public static function tool( $tool_id ) {
		$tools = self::get( 'tools' );
		return isset( $tools[ $tool_id ] ) && is_array( $tools[ $tool_id ] ) ? $tools[ $tool_id ] : array();
	}

	/**
	 * Save the settings of one tool.
	 *
	 * @param string $tool_id  The tool ID.
	 * @param array  $settings The settings.
	 */
	public static function set_tool( $tool_id, $settings ) {
		$tools             = self::get( 'tools' );
		$tools[ $tool_id ] = $settings;
		self::set( 'tools', $tools );
	}
}
