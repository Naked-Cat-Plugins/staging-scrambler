<?php
/**
 * Uninstall: remove the plugin's options and the wp-config.php lines it added. Plugins it
 * deactivated stay deactivated.
 *
 * On a multisite network, every site of the network is cleaned up.
 */

// Exit if not uninstalling.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove what the plugin keeps on the current site.
 */
function nakedcat_staging_scrambler_uninstall_site() {
	global $wpdb;

	$ledger = get_option( 'nakedcat_staging_scrambler_ledger', array() );
	if ( ! empty( $ledger['environment-type']['file'] ) ) {
		$file = $ledger['environment-type']['file'];
		if ( file_exists( $file ) && wp_is_writable( $file ) ) {
			$contents     = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$new_contents = (string) preg_replace( '#// BEGIN Staging Scrambler.*?// END Staging Scrambler\R(\R)?#s', '', $contents );
			if ( $new_contents !== $contents ) {
				file_put_contents( $file, $new_contents, LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}
	}

	foreach ( array( 'settings', 'ledger', 'history', 'mail_log', 'outbound_log', 'job', 'run_key', 'job_lock', 'report' ) as $option ) {
		delete_option( 'nakedcat_staging_scrambler_' . $option );
	}

	// The hashes of original emails, kept only while a scrambling job runs.
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}nakedcat_staging_scrambler_originals" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange

	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( 'nakedcat_staging_scrambler_batch', array(), 'nakedcat-staging-scrambler' );
	}
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields'     => 'ids',
			'network_id' => get_current_network_id(),
			'number'     => 0,
		)
	) as $nakedcat_staging_scrambler_site_id ) {
		switch_to_blog( (int) $nakedcat_staging_scrambler_site_id );
		nakedcat_staging_scrambler_uninstall_site();
		restore_current_blog();
	}
} else {
	nakedcat_staging_scrambler_uninstall_site();
}
