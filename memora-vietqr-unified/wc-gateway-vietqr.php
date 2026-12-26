<?php
/**
 * Plugin Name: Memora VietQR Unified
 * Description: Cổng VietQR WooCommerce theo chi nhánh, callback VietQR API và nhật ký giao dịch. Một cổng thanh toán theo chi nhánh, kết nối trực tiếp VietQR API.
 * Version: 2.3.0
 * Requires Plugins: woocommerce
 * Text Domain: vietqr
 * License: GPL-3.0-or-later
 */
if (!defined('ABSPATH')) exit;
if (!defined('WC_GATEWAY_VIETQR_VERSION')) define('WC_GATEWAY_VIETQR_VERSION','2.3.0');
if (!defined('WC_GATEWAY_VIETQR_URL')) define('WC_GATEWAY_VIETQR_URL',untrailingslashit(plugins_url('', __FILE__)));
if (!defined('WC_GATEWAY_VIETQR_PATH')) define('WC_GATEWAY_VIETQR_PATH',untrailingslashit(plugin_dir_path(__FILE__)));
require_once __DIR__.'/includes/class-memora-vietqr-auto.php';
register_activation_hook(__FILE__,array('Memora_VietQR_Auto','activate'));
add_action('before_woocommerce_init',function(){
 if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables',__FILE__,true);
});
add_action('plugins_loaded',function(){
 if (!class_exists('WooCommerce')) return;
 // Never redeclare another plugin's PHP class. Deactivate legacy VietQR plugins before enabling this replacement.
 if (class_exists('WC_Gateway_VietQR',false)) {
   add_action('admin_notices',function(){echo '<div class="notice notice-error"><p>Memora VietQR: trùng cổng thanh toán. Hãy tắt plugin VietQR cũ.</p></div>';});
   return;
 }
 require_once __DIR__.'/classes/class-wc-gateway-vietqr.php';
 Memora_VietQR_Auto::init();
},20);
add_filter('woocommerce_payment_gateways',function($gateways){ if(class_exists('WC_Gateway_VietQR',false)) $gateways[]='WC_Gateway_VietQR'; return $gateways; },30);
add_action('woocommerce_blocks_loaded', function(){
 if (!class_exists('Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType')) return;
 require_once __DIR__.'/classes/class-wc-gateway-vietqr-blocks-support.php';
 add_action('woocommerce_blocks_payment_method_type_registration',function($registry){$registry->register(new WC_VietQR_Blocks_Support());});
});
add_filter('plugin_action_links_'.plugin_basename(__FILE__),function($links){array_unshift($links,'<a href="'.esc_url(admin_url('admin.php?page=wc-settings&tab=checkout&section=vietqr')).'">Cấu hình VietQR</a>'); return $links;});
