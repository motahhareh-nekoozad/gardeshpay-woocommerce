<?php
/**
 * Plugin Name: GardeshPay for WooCommerce
 * Plugin URI: https://github.com/motahhareh-nekoozad/gardeshpay-woocommerce
 * Description: Official GardeshPay / PayGate365 payment gateway for WooCommerce.
 * Version: 0.1.0
 * Author: GardeshPay / PayGate365
 * Author URI: https://pg365.ir
 * Text Domain: gardeshpay-woocommerce
 * Requires at least: 5.8
 * Requires PHP: 8.0
 * WC requires at least: 6.0
 * License: MIT
 */

if (!defined('ABSPATH')) {
    exit;
}

define('GARDESHPAY_WC_VERSION', '0.1.0');
define('GARDESHPAY_WC_PATH', plugin_dir_path(__FILE__));

add_action('plugins_loaded', static function () {
    if (!class_exists('WooCommerce')) {
        add_action('admin_notices', static function () {
            echo '<div class="notice notice-error"><p>GardeshPay for WooCommerce requires WooCommerce.</p></div>';
        });
        return;
    }

    require_once GARDESHPAY_WC_PATH . 'includes/class-gardeshpay-hmac.php';
    require_once GARDESHPAY_WC_PATH . 'includes/class-gardeshpay-client.php';
    require_once GARDESHPAY_WC_PATH . 'includes/class-wc-gateway-gardeshpay.php';

    add_filter('woocommerce_payment_gateways', static function ($gateways) {
        $gateways[] = 'WC_Gateway_GardeshPay';
        return $gateways;
    });
});
