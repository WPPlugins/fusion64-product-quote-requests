<?php
/**
 * Plugin Name:       Product Quote Requests for WooCommerce – Zeejay Studio
 * Plugin URI:        https://wordpress.org/plugins/fusion64-product-quote-requests/
 * Description:       Add a "Request a quote" button to WooCommerce products. Shoppers collect products in a quote list and send it; you set the prices and send back a payment link.
 * Version:           1.0.1
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Zeejay Studio
 * Author URI:        https://profiles.wordpress.org/zeejay90/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       fusion64-product-quote-requests
 * WC requires at least: 8.0
 * WC tested up to:   11.3
 *
 * @package Fusion64_Product_Quote_Requests
 */

defined( 'ABSPATH' ) || exit;

define( 'F64RAQ_VERSION', '1.0.1' );
define( 'F64RAQ_OPTION', 'f64raq_settings' );
define( 'F64RAQ_STATUS', 'quote-request' );

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

/**
 * Main plugin class.
 */
final class F64RAQ_Plugin {

	/**
	 * Boot hooks.
	 */
	public static function init() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		require_once __DIR__ . '/includes/class-f64raq-quotes.php';
		require_once __DIR__ . '/includes/class-f64raq-frontend.php';
		require_once __DIR__ . '/includes/class-f64raq-product.php';

		add_filter( 'woocommerce_get_settings_pages', array( __CLASS__, 'add_settings_page' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( __CLASS__, 'action_links' ) );

		F64RAQ_Quotes::init();
		F64RAQ_Frontend::init();
		F64RAQ_Product::init();
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'scope'            => 'all',
			'categories'       => array(),
			'mode'             => 'both',
			'button_text'      => __( 'Request a quote', 'fusion64-product-quote-requests' ),
			'page_id'          => 0,
			'admin_email'      => get_option( 'admin_email' ),
			'show_phone'       => 'optional',
			'show_company'     => 'optional',
			'show_message'     => 'optional',
			'show_prices'      => 'yes',
			'customer_email'   => 'yes',
			'success_message'  => __( 'Thank you! We have received your quote request and will reply by email soon.', 'fusion64-product-quote-requests' ),
		);
	}

	/**
	 * Read settings merged with defaults.
	 *
	 * @return array
	 */
	public static function settings() {
		$saved = get_option( F64RAQ_OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/**
	 * Add the settings tab under WooCommerce > Settings.
	 *
	 * @param array $pages Settings pages.
	 * @return array
	 */
	public static function add_settings_page( $pages ) {
		require_once __DIR__ . '/includes/class-f64raq-settings.php';
		$pages[] = new F64RAQ_Settings();
		return $pages;
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		$url = admin_url( 'admin.php?page=wc-settings&tab=f64raq' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'fusion64-product-quote-requests' ) . '</a>' );
		return $links;
	}

	/**
	 * Whether quotes are enabled for a product.
	 *
	 * @param WC_Product $product Product (variations use their parent).
	 * @return bool
	 */
	public static function enabled_for( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return false;
		}
		$parent_id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		$parent    = $product->get_parent_id() ? wc_get_product( $parent_id ) : $product;
		$enabled   = false;
		if ( $parent && in_array( $parent->get_type(), self::supported_types(), true ) ) {
			$s = self::settings();
			if ( 'all' === $s['scope'] ) {
				$enabled = true;
			} elseif ( 'categories' === $s['scope'] ) {
				$enabled = (bool) array_intersect( $parent->get_category_ids(), array_map( 'absint', (array) $s['categories'] ) );
			}
			if ( 'yes' === $parent->get_meta( '_f64raq_enabled' ) ) {
				$enabled = true;
			}
		}
		/**
		 * Filter whether the quote button is enabled for a product.
		 *
		 * @param bool       $enabled Enabled.
		 * @param WC_Product $product Product.
		 */
		return (bool) apply_filters( 'f64raq_enabled_for_product', $enabled, $product );
	}

	/**
	 * Whether a product is quote-only (price and Add to cart hidden).
	 *
	 * @param WC_Product $product Product.
	 * @return bool
	 */
	public static function quote_only( $product ) {
		$quote_only = 'quote_only' === self::settings()['mode'] && self::enabled_for( $product );
		/**
		 * Filter whether a product hides its price and Add to cart button.
		 *
		 * @param bool       $quote_only Quote only.
		 * @param WC_Product $product    Product.
		 */
		return (bool) apply_filters( 'f64raq_quote_only', $quote_only, $product );
	}

	/**
	 * Product types that can be quoted.
	 *
	 * @return string[]
	 */
	public static function supported_types() {
		return (array) apply_filters( 'f64raq_supported_types', array( 'simple', 'variable' ) );
	}

	/**
	 * URL of the quote list page.
	 *
	 * @return string
	 */
	public static function quote_page_url() {
		$id = absint( self::settings()['page_id'] );
		return $id && 'publish' === get_post_status( $id ) ? get_permalink( $id ) : home_url( '/' );
	}

	/**
	 * Create the quote page on activation.
	 */
	public static function activate() {
		$s = get_option( F64RAQ_OPTION, array() );
		$s = is_array( $s ) ? $s : array();
		if ( ! empty( $s['page_id'] ) && get_post( absint( $s['page_id'] ) ) ) {
			return;
		}
		$page_id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => __( 'Request a Quote', 'fusion64-product-quote-requests' ),
				'post_content' => '<!-- wp:shortcode -->[f64raq_quote]<!-- /wp:shortcode -->',
			)
		);
		if ( $page_id && ! is_wp_error( $page_id ) ) {
			$s['page_id'] = $page_id;
			update_option( F64RAQ_OPTION, $s );
		}
	}
}

register_activation_hook( __FILE__, array( 'F64RAQ_Plugin', 'activate' ) );
add_action( 'plugins_loaded', array( 'F64RAQ_Plugin', 'init' ) );
