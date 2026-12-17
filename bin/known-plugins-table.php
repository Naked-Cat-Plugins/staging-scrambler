<?php
/**
 * The table of known plugins in README.md, built from data/known-plugins.php.
 *
 *   php bin/known-plugins-table.php          print the table
 *   php bin/known-plugins-table.php --write  replace the table in README.md
 *
 * A test fails when the README table is not the one this builds.
 *
 * @package NakedCatPlugins\Staging_Scrambler
 */

const NSS_TABLE_START = '<!-- known-plugins:start -->';
const NSS_TABLE_END   = '<!-- known-plugins:end -->';

/**
 * The table, as Markdown.
 *
 * @param array $known The known plugins: folder => entry.
 * @return string
 */
function nss_known_plugins_table( $known ) {
	$cell = function ( $text ) {
		return str_replace( array( '|', "\n" ), array( '\\|', ' ' ), trim( (string) $text ) );
	};
	$rows = array(
		'| Plugin | Folder | Why | What is done |',
		'|---|---|---|---|',
	);
	foreach ( $known as $folder => $entry ) {
		$done = array();
		if ( isset( $entry['deactivate'] ) && false === $entry['deactivate'] ) {
			$done[] = 'Left active';
		} else {
			$done[] = ! empty( $entry['default'] ) ? 'Deactivated by default' : 'Deactivated when selected';
		}
		if ( ! empty( $entry['tables'] ) ) {
			$done[] = 'Scrambles its tables: ' . implode( ', ', array_map( function ( $table ) {
				return '`' . $table . '`';
			}, array_keys( (array) $entry['tables'] ) ) );
		}
		if ( ! empty( $entry['user_meta'] ) ) {
			$done[] = 'Deletes the user meta ' . implode( ', ', array_map( function ( $key ) {
				return '`' . $key . '`';
			}, (array) $entry['user_meta'] ) );
		}
		$rows[] = '| ' . $cell( $entry['name'] ) . ' | `' . $cell( $folder ) . '` | ' . $cell( $entry['reason'] ) . ' | ' . $cell( implode( '. ', $done ) ) . ' |';
	}
	return implode( "\n", $rows );
}

/**
 * The README with the table between its markers replaced.
 *
 * @param string $readme The README.
 * @param string $table  The table.
 * @return string|null Null when the markers are missing.
 */
function nss_readme_with_table( $readme, $table ) {
	$start = strpos( $readme, NSS_TABLE_START );
	$end   = strpos( $readme, NSS_TABLE_END );
	if ( false === $start || false === $end || $end < $start ) {
		return null;
	}
	return substr( $readme, 0, $start + strlen( NSS_TABLE_START ) ) . "\n" . $table . "\n" . substr( $readme, $end );
}

if ( 'cli' === PHP_SAPI && isset( $argv[0] ) && realpath( $argv[0] ) === __FILE__ ) {
	define( 'ABSPATH', __DIR__ . '/' );
	$known = require dirname( __DIR__ ) . '/data/known-plugins.php';
	$table = nss_known_plugins_table( $known );
	if ( ! in_array( '--write', $argv, true ) ) {
		echo $table . "\n";
		exit( 0 );
	}
	$path   = dirname( __DIR__ ) . '/README.md';
	$readme = nss_readme_with_table( (string) file_get_contents( $path ), $table );
	if ( null === $readme ) {
		fwrite( STDERR, "The markers are missing in README.md.\n" );
		exit( 1 );
	}
	file_put_contents( $path, $readme );
	echo "README.md updated.\n";
}
