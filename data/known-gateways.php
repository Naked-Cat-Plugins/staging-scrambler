<?php
/**
 * Payment gateways that can be put in test mode, used by the payments tool.
 *
 * Gateways not listed here cannot be switched to test mode and are hidden by default. To add one,
 * open a pull request with a new entry:
 *
 * - key:     a short ID, used in WP-CLI (--gateways=<key or gateway ID>:test).
 * - label:   the gateway's name.
 * - ids:     the WooCommerce gateway IDs it covers; a trailing * matches any ending.
 * - options: option name => array( setting key => value forced while in test mode ). An empty
 *            setting key means the option itself holds the value.
 *
 * The values are forced when the option is read and kept when the option is saved, so nothing is
 * written to the database: restore, or a copy of this database pushed to production, finds the
 * settings as they were.
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'stripe' => array(
		'label'   => 'Stripe',
		'ids'     => array( 'stripe', 'stripe_*' ),
		'options' => array( 'woocommerce_stripe_settings' => array( 'testmode' => 'yes' ) ),
	),
	'paypal' => array(
		'label'   => 'PayPal Standard',
		'ids'     => array( 'paypal' ),
		'options' => array( 'woocommerce_paypal_settings' => array( 'testmode' => 'yes' ) ),
	),
	'ppcp'   => array(
		'label'   => 'PayPal Payments',
		'ids'     => array( 'ppcp-*' ),
		'options' => array(
			'woocommerce-ppcp-data-common' => array( 'sandbox_merchant' => true ),
			'woocommerce-ppcp-settings'    => array( 'sandbox_on' => true ),
		),
	),
	'mollie' => array(
		'label'   => 'Mollie',
		'ids'     => array( 'mollie_wc_gateway_*' ),
		'options' => array( 'mollie-payments-for-woocommerce_test_mode_enabled' => array( '' => 'yes' ) ),
	),
	'square' => array(
		'label'   => 'Square',
		'ids'     => array( 'square_credit_card', 'square_cash_app_pay', 'gift_cards_pay' ),
		'options' => array( 'wc_square_settings' => array( 'enable_sandbox' => 'yes' ) ),
	),
);
