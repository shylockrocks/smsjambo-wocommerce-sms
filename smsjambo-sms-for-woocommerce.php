<?php
/**
 * Plugin Name:          SmsJambo SMS for WooCommerce
 * Plugin URI:           https://smsjambo.com
 * Description:          Send order SMS to your customers in Uganda through SmsJambo: order received, completed, cancelled and more, plus new order alerts to your staff.
 * Version:              1.0.0
 * Author:               SmsJambo
 * Author URI:           https://smsjambo.com
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          smsjambo-sms-for-woocommerce
 * Domain Path:          /languages
 * Requires at least:    6.5
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.0
 * WC tested up to:      11.4
 *
 * @package SmsJambo_WC
 */

defined( 'ABSPATH' ) || exit;

define( 'SMSJAMBO_WC_VERSION', '1.0.0' );
define( 'SMSJAMBO_WC_FILE', __FILE__ );

// Works with WooCommerce's order tables (HPOS) and the block checkout.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'SmsJambo SMS for WooCommerce needs WooCommerce to be installed and active.', 'smsjambo-sms-for-woocommerce' ) . '</p></div>';
				}
			);
			return;
		}
		require_once __DIR__ . '/includes/class-smsjambo-client.php';
		require_once __DIR__ . '/includes/class-smsjambo-notifier.php';
		SmsJambo_WC_Notifier::init();

		if ( is_admin() ) {
			require_once __DIR__ . '/includes/class-smsjambo-admin.php';
			SmsJambo_WC_Admin::init();
			add_filter(
				'woocommerce_get_settings_pages',
				function ( $pages ) {
					$pages[] = require __DIR__ . '/includes/class-smsjambo-settings.php';
					return $pages;
				}
			);
		}
	}
);
