<?php
/**
 * Remove everything seed.php made and everything a run left: every account but the
 * administrators, every order, every comment, and the fake plugin table.
 * Run with: wp eval-file tests/fixtures/wipe.php
 *
 * Only for the throwaway install made by tests/bin/temp-install.sh.
 *
 * @package NakedCatPlugins\Staging_Scrambler
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery

if ( ! file_exists( ABSPATH . '.nss-temp-install' ) ) {
	WP_CLI::error( 'Not a temporary install.' );
}

require_once ABSPATH . 'wp-admin/includes/user.php';
global $wpdb;
foreach ( get_users( array( 'role__not_in' => array( 'administrator' ), 'fields' => 'ID' ) ) as $id ) {
	wp_delete_user( (int) $id );
}
foreach ( wc_get_orders( array( 'limit' => -1, 'type' => array( 'shop_order', 'shop_order_refund' ), 'return' => 'ids' ) ) as $id ) {
	$order = wc_get_order( $id );
	if ( $order ) {
		$order->delete( true );
	}
}
foreach ( get_comments( array( 'fields' => 'ids', 'type' => 'all', 'status' => 'all' ) ) as $id ) {
	wp_delete_comment( (int) $id, true );
}
$wpdb->query( "DELETE FROM {$wpdb->comments} WHERE comment_type = 'order_note'" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}nss_fake_plugin_log" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
foreach ( array( 'woocommerce_sessions', 'wc_customer_lookup' ) as $table ) {
	$wpdb->query( "DELETE FROM {$wpdb->prefix}{$table}" );
}
echo 'wiped';
