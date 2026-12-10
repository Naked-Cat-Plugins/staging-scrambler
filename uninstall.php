<?php
/**
 * Uninstall: remove the plugin's options and the wp-config.php lines it added. Plugins it
 * deactivated stay deactivated.
 */

// Exit if not uninstalling.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$nakedcat_staging_scrambler_ledger = get_option( 'nakedcat_staging_scrambler_ledger', array() );
if ( ! empty( $nakedcat_staging_scrambler_ledger['environment-type']['file'] ) ) {
	$nakedcat_staging_scrambler_file = $nakedcat_staging_scrambler_ledger['environment-type']['file'];
	if ( file_exists( $nakedcat_staging_scrambler_file ) && wp_is_writable( $nakedcat_staging_scrambler_file ) ) {
		$nakedcat_staging_scrambler_contents = (string) file_get_contents( $nakedcat_staging_scrambler_file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$nakedcat_staging_scrambler_new      = (string) preg_replace( '#// BEGIN Staging Scrambler.*?// END Staging Scrambler\R(\R)?#s', '', $nakedcat_staging_scrambler_contents );
		if ( $nakedcat_staging_scrambler_new !== $nakedcat_staging_scrambler_contents ) {
			file_put_contents( $nakedcat_staging_scrambler_file, $nakedcat_staging_scrambler_new, LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
	}
}

foreach ( array( 'settings', 'ledger', 'history', 'mail_log', 'outbound_log', 'job', 'run_key', 'job_lock', 'report' ) as $nakedcat_staging_scrambler_option ) {
	delete_option( 'nakedcat_staging_scrambler_' . $nakedcat_staging_scrambler_option );
}

// The hashes of original emails, kept only while a scrambling job runs.
global $wpdb;
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}nakedcat_staging_scrambler_originals" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange

if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( 'nakedcat_staging_scrambler_batch', array(), 'nakedcat-staging-scrambler' );
}
