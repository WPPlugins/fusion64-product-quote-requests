<?php
/**
 * Per-product "Request a quote" option.
 *
 * @package Fusion64_Product_Quote_Requests
 */

defined( 'ABSPATH' ) || exit;

/**
 * Product edit screen.
 */
class F64RAQ_Product {

	/**
	 * Boot hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_product_options_general_product_data', array( __CLASS__, 'field' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save' ) );
	}

	/**
	 * Checkbox in Product data > General.
	 */
	public static function field() {
		woocommerce_wp_checkbox(
			array(
				'id'          => '_f64raq_enabled',
				'label'       => __( 'Request a quote', 'fusion64-product-quote-requests' ),
				'description' => __( 'Show the quote button on this product, whatever the store-wide setting is.', 'fusion64-product-quote-requests' ),
			)
		);
		wp_nonce_field( 'f64raq_product', 'f64raq_product_nonce' );
	}

	/**
	 * Save the checkbox.
	 *
	 * @param WC_Product $product Product.
	 */
	public static function save( $product ) {
		if ( ! isset( $_POST['f64raq_product_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['f64raq_product_nonce'] ) ), 'f64raq_product' ) ) {
			return;
		}
		$product->update_meta_data( '_f64raq_enabled', empty( $_POST['_f64raq_enabled'] ) ? 'no' : 'yes' );
	}
}
