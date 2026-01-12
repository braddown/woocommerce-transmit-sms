<?php
/**
 * WooCommerce Transmit SMS Settings Loader
 *
 * @since 3.0.0
 */

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

// Check if WooCommerce is active (supports both regular and multisite installations)
function wbsms_is_woocommerce_active() {
    $active_plugins = apply_filters( 'active_plugins', get_option( 'active_plugins' ) );

    // Check for multisite
    if ( is_multisite() ) {
        $active_plugins = array_merge( $active_plugins, array_keys( get_site_option( 'active_sitewide_plugins', array() ) ) );
    }

    return in_array( 'woocommerce/woocommerce.php', $active_plugins ) ||
           in_array( 'woocommerce-master/woocommerce.php', $active_plugins );
}

if ( wbsms_is_woocommerce_active() ) {
    require_once WB_PLUGIN_DIR . '/classTransmitWoocommerce.php';
    $GLOBALS['WCB'] = new WC_BurstSMS();
}
