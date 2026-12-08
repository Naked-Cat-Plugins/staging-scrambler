<?php
/**
 * Plugin Name: Staging Scrambler test: fake online gateway
 * Description: A payment gateway that takes no money, for the end-to-end tests on the temporary install only.
 *
 * @package NakedCatPlugins\Staging_Scrambler
 */

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
			return;
		}
		/**
		 * Fake online gateway.
		 */
		class NSS_Fake_Online_Gateway extends WC_Payment_Gateway {
			/**
			 * Constructor.
			 */
			public function __construct() {
				$this->id           = 'nss_fake_online';
				$this->method_title = 'Fake online gateway';
				$this->title        = 'Fake online gateway';
				$this->enabled      = 'yes';
				$this->has_fields   = false;
			}
		}
		add_filter(
			'woocommerce_payment_gateways',
			function ( $gateways ) {
				$gateways[] = 'NSS_Fake_Online_Gateway';
				return $gateways;
			}
		);
	},
	20
);
