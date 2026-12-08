<?php
/**
 * Seed the temporary install with customers, orders, notes and reviews, for the end-to-end tests.
 * Run with: wp eval-file tests/fixtures/seed.php <customers> [<guests>]
 * Prints JSON: the original emails, and the IDs of the staff account and its order.
 *
 * Only for the throwaway install made by tests/bin/temp-install.sh.
 *
 * @package NakedCatPlugins\Staging_Scrambler
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.DB.DirectDatabaseQuery

if ( ! file_exists( ABSPATH . '.nss-temp-install' ) ) {
	WP_CLI::error( 'Not a temporary install.' );
}

$customers = isset( $args[0] ) ? (int) $args[0] : 20;
$guests    = isset( $args[1] ) ? (int) $args[1] : 5;
$firsts    = array( 'Joana', 'Pedro', 'Marta', 'Luis', 'Carla', 'Rui', 'Sofia', 'Tiago' );
$lasts     = array( 'Ferreira', 'Santos', 'Oliveira', 'Pereira', 'Rodrigues', 'Martins' );
$product   = wc_get_products( array( 'limit' => 1 ) );
if ( ! $product ) {
	$product = new WC_Product_Simple();
	$product->set_name( 'Test product' );
	$product->set_regular_price( '10' );
	$product->set_status( 'publish' );
	$product->save();
} else {
	$product = $product[0];
}
$emails = array();
$run    = wp_rand( 1000, 9999 );

$make_order = function ( $customer_id, $first, $last, $email ) use ( $product ) {
	$order = wc_create_order( array( 'customer_id' => $customer_id ) );
	$order->add_product( $product, 1 );
	foreach ( array( 'billing', 'shipping' ) as $type ) {
		$order->{"set_{$type}_first_name"}( $first );
		$order->{"set_{$type}_last_name"}( $last );
		$order->{"set_{$type}_address_1"}( 'Rua das Flores ' . wp_rand( 1, 99 ) );
		$order->{"set_{$type}_city"}( 'Porto' );
		$order->{"set_{$type}_postcode"}( '4000-123' );
		$order->{"set_{$type}_country"}( 'PT' );
	}
	$order->set_billing_email( $email );
	$order->set_billing_phone( '+351 91' . wp_rand( 1000000, 9999999 ) );
	$order->set_customer_note( 'Please ring twice. ' . $first );
	$order->set_customer_ip_address( '203.0.113.' . wp_rand( 1, 254 ) );
	$order->calculate_totals();
	$order->save();
	$order->add_order_note( 'Customer ' . $first . ' ' . $last . ' (' . $email . ') asked for an invoice.' );
	return $order;
};

for ( $i = 1; $i <= $customers; $i++ ) {
	$first = $firsts[ $i % count( $firsts ) ];
	$last  = $lasts[ $i % count( $lasts ) ];
	$email = strtolower( $first . '.' . $last . '.' . $run . '.' . $i ) . '@example.com';
	$id    = wc_create_new_customer( $email, strtolower( $first . $run . $i ), wp_generate_password(), array( 'first_name' => $first, 'last_name' => $last ) );
	if ( is_wp_error( $id ) ) {
		WP_CLI::error( $id->get_error_message() );
	}
	foreach ( array( 'billing_first_name' => $first, 'billing_last_name' => $last, 'billing_email' => $email, 'billing_phone' => '+351 912 000 ' . sprintf( '%03d', $i ), 'billing_city' => 'Porto' ) as $key => $value ) {
		update_user_meta( $id, $key, $value );
	}
	$emails[] = $email;
	$make_order( $id, $first, $last, $email );
	wp_insert_comment(
		array(
			'comment_post_ID'      => $product->get_id(),
			'comment_type'         => 'review',
			'user_id'              => $id,
			'comment_author'       => $first . ' ' . $last,
			'comment_author_email' => $email,
			'comment_author_IP'    => '203.0.113.50',
			'comment_content'      => 'Nice product.',
			'comment_approved'     => 1,
		)
	);
}
for ( $i = 1; $i <= $guests; $i++ ) {
	$email    = 'guest.' . $run . '.' . $i . '@example.com';
	$emails[] = $email;
	$make_order( 0, 'Guest', 'Buyer' . $i, $email );
}

// A staff account with an order: both must be kept.
$staff_email = 'manager.' . $run . '@example.com';
$staff_id    = wp_insert_user(
	array(
		'user_login' => 'manager' . $run,
		'user_email' => $staff_email,
		'user_pass'  => wp_generate_password(),
		'role'       => 'shop_manager',
	)
);
$staff_order = $make_order( $staff_id, 'Shop', 'Manager', $staff_email );

// A plugin table that keeps a copy of a customer email: the final report must find it.
global $wpdb;
$table = $wpdb->prefix . 'nss_fake_plugin_log';
$wpdb->query( "CREATE TABLE IF NOT EXISTS {$table} ( id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, message TEXT, PRIMARY KEY (id) )" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->insert( $table, array( 'message' => 'Synced ' . $emails[0] . ' to the newsletter.' ) );

echo wp_json_encode(
	array(
		'emails'      => $emails,
		'staff_id'    => $staff_id,
		'staff_email' => $staff_email,
		'staff_order' => $staff_order->get_id(),
	)
);
