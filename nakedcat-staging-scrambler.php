<?php
/**
 * Plugin Name:          Staging Scrambler
 * Plugin URI:           https://github.com/Naked-Cat-Plugins/staging-scrambler
 * Description:          Makes a staging copy safe to work on, by people or AI assistants: customers' personal data is replaced with obviously fake values, and the copy can no longer email customers, take real payments or send data to other services.
 * Version:              0.1
 * Author:               Naked Cat Plugins (by Webdados)
 * Author URI:           https://nakedcatplugins.com
 * Text Domain:          nakedcat-staging-scrambler
 * Domain Path:          /languages
 * Requires at least:    6.9
 * Tested up to:         7.2
 * Requires PHP:         7.4
 * WC requires at least: 8.2
 * WC tested up to:      11.4
 * License:              GPLv3
 * License URI:          https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace NakedCatPlugins\Staging_Scrambler;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'NAKEDCAT_STAGING_SCRAMBLER_FILE', __FILE__ );
define( 'NAKEDCAT_STAGING_SCRAMBLER_DIR', __DIR__ );
define( 'NAKEDCAT_STAGING_SCRAMBLER_MIN_WC', '8.2' );

require_once __DIR__ . '/includes/autoload.php';

// Action Scheduler runs the scrambling in the background. WooCommerce bundles it too; the library
// itself loads only the newest copy present.
require_once __DIR__ . '/vendor/woocommerce/action-scheduler/action-scheduler.php';

// HPOS and checkout blocks compatibility.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action( 'plugins_loaded', array( Plugin::class, 'instance' ), 1 );
