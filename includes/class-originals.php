<?php
/**
 * Hashes of the original emails that were replaced, kept in a table of their own while a job runs
 * so the final report can find any that survived elsewhere. Only hashes, made with the run key: no
 * email can be read back from them. The table is dropped when the job ends.
 */

namespace NakedCatPlugins\Staging_Scrambler;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Originals.
 */
class Originals {

	/**
	 * The table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'nakedcat_staging_scrambler_originals';
	}

	/**
	 * Create the table.
	 */
	public static function create() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- our own temporary table.
		$wpdb->query( "CREATE TABLE IF NOT EXISTS {$table} ( hash CHAR(32) NOT NULL, PRIMARY KEY (hash) ) " . $wpdb->get_charset_collate() );
	}

	/**
	 * Drop the table.
	 */
	public static function drop() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- our own temporary table.
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
	}

	/**
	 * Add hashes.
	 *
	 * @param string[] $hashes Hashes.
	 */
	public static function add( $hashes ) {
		global $wpdb;
		$hashes = array_values( array_unique( array_filter( $hashes ) ) );
		if ( ! $hashes ) {
			return;
		}
		$table = self::table();
		foreach ( array_chunk( $hashes, 500 ) as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '(%s)' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders built above.
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$table} (hash) VALUES {$placeholders}", $chunk ) );
		}
	}

	/**
	 * Which of these hashes are originals.
	 *
	 * @param string[] $hashes Hashes.
	 * @return string[]
	 */
	public static function matching( $hashes ) {
		global $wpdb;
		$hashes = array_values( array_unique( $hashes ) );
		$found  = array();
		$table  = self::table();
		foreach ( array_chunk( $hashes, 500 ) as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders built above.
			$found = array_merge( $found, $wpdb->get_col( $wpdb->prepare( "SELECT hash FROM {$table} WHERE hash IN ({$placeholders})", $chunk ) ) );
		}
		return $found;
	}

	/**
	 * How many hashes are kept.
	 *
	 * @return int
	 */
	public static function count() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	}
}
