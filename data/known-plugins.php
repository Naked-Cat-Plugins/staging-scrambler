<?php
/**
 * Plugins that reach the outside world on their own, deactivated by the deactivate-plugins tool.
 *
 * Only plugins that are installed and active are shown. To add one, open a pull request with a new
 * entry, keyed by the plugin's folder in wp-content/plugins (or its file name, for a plugin that
 * is a single file):
 *
 * - name:     the plugin's name.
 * - category: email, newsletter, marketing, invoicing, sync, shipping, payments, backup or data.
 * - reason:   what it would do from a staging copy, one sentence.
 * - default:  whether it is selected by default.
 * - deactivate: optional, false for a plugin that stays active and is on the list only for the
 *             personal data it keeps (category "data"): it is not offered to Deactivate known
 *             plugins.
 * - tables:   optional, the plugin's own tables that hold personal data, scrambled by the
 *             scramble-users-orders tool whether the plugin is active or not. Keyed by the table
 *             name without the database prefix: "id" is its integer primary key, "user" the column
 *             with the WordPress user ID (optional, so staff rows are kept), and "columns" maps each
 *             column to a kind: email, first_name, last_name, full_name, company, street,
 *             address_2, phone or remove (emptied).
 * - user_meta: optional, the user meta keys of the plugin that hold personal data (a copy of the
 *             name, login or email). They are deleted from every scrambled account, whether the
 *             plugin is active or not.
 *
 * Email sent through wp_mail() is already stopped by the block-email tool: a plugin belongs here
 * when it sends through its own service, or does something else a copy must not do (issue
 * invoices, sync a catalog, create shipments, write backups where production keeps its own).
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	// Newsletters and marketing.
	'mailpoet'                            => array(
		'name'     => 'MailPoet',
		'category' => 'newsletter',
		'reason'   => 'Sends newsletters and automatic emails through its own sending service, not wp_mail().',
		'default'  => true,
		'tables'   => array(
			'mailpoet_subscribers' => array(
				'id'      => 'id',
				'user'    => 'wp_user_id',
				'columns' => array(
					'email'            => 'email',
					'first_name'       => 'first_name',
					'last_name'        => 'last_name',
					'subscribed_ip'    => 'remove',
					'confirmed_ip'     => 'remove',
					'unconfirmed_data' => 'remove',
				),
			),
		),
	),
	'mailpoet-premium'                    => array(
		'name'     => 'MailPoet Premium',
		'category' => 'newsletter',
		'reason'   => 'Add-on of MailPoet, which sends through its own sending service.',
		'default'  => true,
	),
	'mailchimp-for-woocommerce'           => array(
		'name'     => 'Mailchimp for WooCommerce',
		'category' => 'newsletter',
		'reason'   => 'Syncs customers, orders and carts to the real Mailchimp audience, which can trigger real campaigns.',
		'default'  => true,
	),
	'mailchimp-for-wp'                    => array(
		'name'     => 'MC4WP: Mailchimp for WordPress',
		'category' => 'newsletter',
		'reason'   => 'Test sign-ups are added to the real Mailchimp list.',
		'default'  => true,
	),
	'newsletter'                          => array(
		'name'     => 'Newsletter',
		'category' => 'newsletter',
		'reason'   => 'Sends queued newsletters from the copy.',
		'default'  => true,
	),
	'mailster'                            => array(
		'name'     => 'Mailster',
		'category' => 'newsletter',
		'reason'   => 'Sends queued campaigns from the copy, possibly through its own delivery service.',
		'default'  => true,
	),
	'fluent-crm'                          => array(
		'name'     => 'FluentCRM',
		'category' => 'newsletter',
		'reason'   => 'Runs automations and sends campaigns from the copy.',
		'default'  => true,
	),
	'klaviyo'                             => array(
		'name'     => 'Klaviyo',
		'category' => 'marketing',
		'reason'   => 'Sends events (started checkout, placed order) to the real Klaviyo account, which can trigger flows to real customers.',
		'default'  => true,
	),
	'omnisend-connect'                    => array(
		'name'     => 'Omnisend',
		'category' => 'marketing',
		'reason'   => 'Syncs contacts and orders to the real Omnisend account, which can trigger automations.',
		'default'  => true,
	),
	'mailin'                              => array(
		'name'     => 'Brevo',
		'category' => 'marketing',
		'reason'   => 'Syncs contacts to the real Brevo account and can send email and SMS through it.',
		'default'  => true,
	),
	'activecampaign-for-woocommerce'      => array(
		'name'     => 'ActiveCampaign for WooCommerce',
		'category' => 'marketing',
		'reason'   => 'Syncs customers and abandoned carts to the real ActiveCampaign account.',
		'default'  => true,
	),
	'leadin'                              => array(
		'name'     => 'HubSpot',
		'category' => 'marketing',
		'reason'   => 'Sends form submissions and contacts to the real HubSpot account.',
		'default'  => true,
	),
	'wp-fusion-lite'                      => array(
		'name'     => 'WP Fusion Lite',
		'category' => 'marketing',
		'reason'   => 'Syncs users and tags to the real CRM.',
		'default'  => true,
	),
	'wp-fusion'                           => array(
		'name'     => 'WP Fusion',
		'category' => 'marketing',
		'reason'   => 'Syncs users, orders and tags to the real CRM.',
		'default'  => true,
	),
	'automatewoo'                         => array(
		'name'     => 'AutomateWoo',
		'category' => 'marketing',
		'reason'   => 'Runs workflows that can send SMS and call webhooks or other services, not only email.',
		'default'  => true,
	),
	// Form add-ons.
	'gravityformswebhooks'                => array(
		'name'     => 'Gravity Forms Webhooks Add-On',
		'category' => 'sync',
		'reason'   => 'Sends each form entry to the webhook URLs set in its feeds, such as Zapier or a CRM.',
		'default'  => true,
	),
	'gravityformszapier'                  => array(
		'name'     => 'Gravity Forms Zapier Add-On',
		'category' => 'sync',
		'reason'   => 'Sends each form entry to the real Zapier hooks set in its feeds.',
		'default'  => true,
	),
	'gravityformsmailchimp'               => array(
		'name'     => 'Gravity Forms Mailchimp Add-On',
		'category' => 'newsletter',
		'reason'   => 'Subscribes the people who send a form to the real Mailchimp audience.',
		'default'  => true,
	),
	'gravityformsgoogleanalytics'         => array(
		'name'     => 'Gravity Forms Google Analytics Add-On',
		'category' => 'marketing',
		'reason'   => 'Sends form conversion events to the real Google Analytics property with the Measurement Protocol.',
		'default'  => true,
	),
	// Catalog and order sync.
	'facebook-for-woocommerce'            => array(
		'name'     => 'Meta for WooCommerce',
		'category' => 'sync',
		'reason'   => 'Syncs the product catalog and sends conversion events to the real Meta account.',
		'default'  => true,
	),
	'google-listings-and-ads'             => array(
		'name'     => 'Google for WooCommerce',
		'category' => 'sync',
		'reason'   => 'Syncs products to the real Google Merchant Center account.',
		'default'  => true,
	),
	'pinterest-for-woocommerce'           => array(
		'name'     => 'Pinterest for WooCommerce',
		'category' => 'sync',
		'reason'   => 'Syncs the product catalog to the real Pinterest account.',
		'default'  => true,
	),
	'tiktok-for-business'                 => array(
		'name'     => 'TikTok',
		'category' => 'sync',
		'reason'   => 'Syncs the product catalog and sends events to the real TikTok account.',
		'default'  => true,
	),
	'woocommerce-square'                  => array(
		'name'     => 'WooCommerce Square',
		'category' => 'sync',
		'reason'   => 'Syncs products and stock with the real Square account, in both directions.',
		'default'  => true,
	),
	'woocommerce-shipstation-integration' => array(
		'name'     => 'ShipStation for WooCommerce',
		'category' => 'shipping',
		'reason'   => 'Exposes test orders to the real ShipStation account, where they can be shipped.',
		'default'  => true,
	),
	'jetpack'                             => array(
		'name'     => 'Jetpack',
		'category' => 'sync',
		'reason'   => 'Syncs content to WordPress.com and can share posts to social networks. It detects copies by itself, so it is not selected by default.',
		'default'  => false,
	),
	// Invoicing.
	'woo-billing-with-invoicexpress'      => array(
		'name'     => 'Invoicing with InvoiceXpress for WooCommerce',
		'category' => 'invoicing',
		'reason'   => 'Issues real invoices in the InvoiceXpress account for test orders.',
		'default'  => true,
	),
	'woo-billing-with-invoicexpress-pro'  => array(
		'name'     => 'Invoicing with InvoiceXpress for WooCommerce PRO',
		'category' => 'invoicing',
		'reason'   => 'Issues real invoices in the InvoiceXpress account for test orders.',
		'default'  => true,
	),
	'moloni'                              => array(
		'name'     => 'Moloni',
		'category' => 'invoicing',
		'reason'   => 'Issues real documents in the Moloni account and can sync products and stock.',
		'default'  => true,
	),
	'VendusWoocommerce'                   => array(
		'name'     => 'Vendus',
		'category' => 'invoicing',
		'reason'   => 'Issues real invoices in the Vendus account for test orders.',
		'default'  => true,
	),
	'keyinvoice'                          => array(
		'name'     => 'KeyInvoice',
		'category' => 'invoicing',
		'reason'   => 'Issues real invoices in the KeyInvoice account for test orders.',
		'default'  => true,
	),
	// Plugins that stay active and keep customer data of their own.
	'shop-as-client-pro'                  => array(
		'name'       => 'Shop as Customer Pro',
		'category'   => 'data',
		'reason'     => 'Keeps a search index of each customer\'s name, login and email in user meta. The index is deleted, and the plugin builds it again from the scrambled values with wp shop-as-client-pro rebuild-users-index.',
		'default'    => false,
		'deactivate' => false,
		'user_meta'  => array( 'shop_as_client_index', 'shop_as_client_index_last_update' ),
	),
	// Shipping.
	'woo-dpd-portugal'                    => array(
		'name'     => 'DPD Portugal for WooCommerce',
		'category' => 'shipping',
		'reason'   => 'Creates real shipments and labels in the DPD account for test orders.',
		'default'  => true,
	),
	// Backups.
	'updraftplus'                         => array(
		'name'     => 'UpdraftPlus',
		'category' => 'backup',
		'reason'   => 'Scheduled backups of the copy are sent to the same remote storage as production, where they can replace real backups.',
		'default'  => true,
	),
);
