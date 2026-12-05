<?php
/**
 * Plugin Name:          CampaignSmith – Discount Campaigns for WooCommerce
 * Description:          Create buy-N-pay-M, spend-X-save-Y, cheapest-item, payment method and fixed discount campaigns in bulk for WooCommerce, show them on products and measure the sales they bring.
 * Version:              1.0.1
 * Requires at least:    6.8
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               softwarencoder
 * Author URI:           https://profiles.wordpress.org/softwarencoder/
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          campaignsmith-discount-campaigns-for-woocommerce
 * Domain Path:          /languages
 * WC requires at least: 10.0
 * WC tested up to:      11.3
 *
 * @package CampaignSmith
 */

defined( 'ABSPATH' ) || exit;

define( 'CAMPAIGNSMITH_VERSION', '1.0.1' );
define( 'CAMPAIGNSMITH_FILE', __FILE__ );
define( 'CAMPAIGNSMITH_PATH', plugin_dir_path( __FILE__ ) );
define( 'CAMPAIGNSMITH_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( $class_name ) {
		if ( 0 !== strpos( $class_name, 'CampaignSmith\\' ) ) {
			return;
		}
		$file = CAMPAIGNSMITH_PATH . 'includes/class-' . strtolower( substr( $class_name, strlen( 'CampaignSmith\\' ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

register_activation_hook( __FILE__, array( 'CampaignSmith\\Install', 'activate' ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', CAMPAIGNSMITH_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', CAMPAIGNSMITH_FILE, true );
		}
	}
);

add_action( 'plugins_loaded', array( 'CampaignSmith\\Plugin', 'boot' ), 20 );
