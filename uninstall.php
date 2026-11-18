<?php
/**
 * Remove plugin settings on uninstall. Quote orders are normal WooCommerce orders and are kept.
 *
 * @package Fusion64_Product_Quote_Requests
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'f64raq_settings' );
