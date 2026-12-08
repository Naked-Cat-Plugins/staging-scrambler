<?php
/**
 * The record of what the plugin changed outside its own settings, so restore undoes exactly that
 * and nothing else. Guards that only act while the plugin runs need no entry: they stop when the
 * tool is switched off.
 *
 * Also keeps the history of runs and the last report, shown by status.
 */

namespace NakedCatPlugins\Staging_Scrambler;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Change record.
 */
class Ledger {

	/**
	 * Option name for the changes, not autoloaded.
	 */
	const OPTION = 'nakedcat_staging_scrambler_ledger';

	/**
	 * Option name for the run history, not autoloaded.
	 */
	const HISTORY_OPTION = 'nakedcat_staging_scrambler_history';

	/**
	 * How many runs the history keeps.
	 */
	const HISTORY_SIZE = 20;

	/**
	 * Every recorded change, by tool.
	 *
	 * @return array
	 */
	public static function all() {
		$value = get_option( self::OPTION, array() );
		return is_array( $value ) ? $value : array();
	}

	/**
	 * The recorded changes of one tool.
	 *
	 * @param string $tool_id The tool ID.
	 * @return array
	 */
	public static function get( $tool_id ) {
		$all = self::all();
		return isset( $all[ $tool_id ] ) && is_array( $all[ $tool_id ] ) ? $all[ $tool_id ] : array();
	}

	/**
	 * Replace the recorded changes of one tool.
	 *
	 * @param string $tool_id The tool ID.
	 * @param array  $changes The changes; empty removes the entry.
	 */
	public static function set( $tool_id, $changes ) {
		$all = self::all();
		if ( empty( $changes ) ) {
			unset( $all[ $tool_id ] );
		} else {
			$all[ $tool_id ] = $changes;
		}
		update_option( self::OPTION, $all, false );
	}

	/**
	 * Add a run to the history.
	 *
	 * @param array $entry What was run: time, source (admin or cli), user, tools, results.
	 */
	public static function add_history( $entry ) {
		$history = self::history();
		array_unshift( $history, $entry );
		update_option( self::HISTORY_OPTION, array_slice( $history, 0, self::HISTORY_SIZE ), false );
	}

	/**
	 * The run history, newest first.
	 *
	 * @return array
	 */
	public static function history() {
		$value = get_option( self::HISTORY_OPTION, array() );
		return is_array( $value ) ? $value : array();
	}
}
