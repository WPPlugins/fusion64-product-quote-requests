<?php
/**
 * WooCommerce > Settings > Quotes tab.
 *
 * @package Fusion64_Product_Quote_Requests
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings page.
 */
class F64RAQ_Settings extends WC_Settings_Page {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id    = 'f64raq';
		$this->label = __( 'Quotes', 'fusion64-product-quote-requests' );
		parent::__construct();
	}

	/**
	 * Field visibility choices.
	 *
	 * @return array
	 */
	private function visibility() {
		return array(
			'optional' => __( 'Optional', 'fusion64-product-quote-requests' ),
			'required' => __( 'Required', 'fusion64-product-quote-requests' ),
			'hidden'   => __( 'Hidden', 'fusion64-product-quote-requests' ),
		);
	}

	/**
	 * Render the page.
	 */
	public function output() {
		$s     = F64RAQ_Plugin::settings();
		$cats  = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
			)
		);
		$pages = get_pages();
		?>
		<h2><?php esc_html_e( 'Request a quote', 'fusion64-product-quote-requests' ); ?></h2>
		<p><?php esc_html_e( 'Shoppers add products to a quote list and send it with their details. Each request appears under WooCommerce > Orders with the status "Quote requested". Set your prices there and use "Send quote to customer" to email them a payment link.', 'fusion64-product-quote-requests' ); ?></p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Show the quote button on', 'fusion64-product-quote-requests' ); ?></th>
				<td>
					<fieldset>
						<label><input type="radio" name="f64raq[scope]" value="all" <?php checked( 'all', $s['scope'] ); ?> /> <?php esc_html_e( 'All products', 'fusion64-product-quote-requests' ); ?></label><br>
						<label><input type="radio" name="f64raq[scope]" value="categories" <?php checked( 'categories', $s['scope'] ); ?> /> <?php esc_html_e( 'Products in these categories:', 'fusion64-product-quote-requests' ); ?></label><br>
						<select name="f64raq[categories][]" multiple size="5" style="min-width:260px;margin:6px 0 6px 24px">
							<?php foreach ( is_array( $cats ) ? $cats : array() as $cat ) : ?>
								<option value="<?php echo absint( $cat->term_id ); ?>" <?php selected( in_array( (int) $cat->term_id, array_map( 'absint', (array) $s['categories'] ), true ) ); ?>><?php echo esc_html( $cat->name ); ?></option>
							<?php endforeach; ?>
						</select><br>
						<label><input type="radio" name="f64raq[scope]" value="selected" <?php checked( 'selected', $s['scope'] ); ?> /> <?php esc_html_e( 'Only products where I tick "Request a quote" (Product data > General)', 'fusion64-product-quote-requests' ); ?></label>
					</fieldset>
					<p class="description"><?php esc_html_e( 'Works with simple and variable products. The per-product checkbox always turns the button on.', 'fusion64-product-quote-requests' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Mode', 'fusion64-product-quote-requests' ); ?></th>
				<td>
					<fieldset>
						<label><input type="radio" name="f64raq[mode]" value="both" <?php checked( 'both', $s['mode'] ); ?> /> <?php esc_html_e( 'Quote button next to Add to cart (shoppers can buy or ask for a quote)', 'fusion64-product-quote-requests' ); ?></label><br>
						<label><input type="radio" name="f64raq[mode]" value="quote_only" <?php checked( 'quote_only', $s['mode'] ); ?> /> <?php esc_html_e( 'Quote only: hide the price and Add to cart button', 'fusion64-product-quote-requests' ); ?></label>
					</fieldset>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="f64raq_button_text"><?php esc_html_e( 'Button text', 'fusion64-product-quote-requests' ); ?></label></th>
				<td><input type="text" id="f64raq_button_text" name="f64raq[button_text]" value="<?php echo esc_attr( $s['button_text'] ); ?>" class="regular-text" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="f64raq_page"><?php esc_html_e( 'Quote list page', 'fusion64-product-quote-requests' ); ?></label></th>
				<td>
					<select id="f64raq_page" name="f64raq[page_id]">
						<option value="0"><?php esc_html_e( '— Select a page —', 'fusion64-product-quote-requests' ); ?></option>
						<?php foreach ( $pages as $page ) : ?>
							<option value="<?php echo absint( $page->ID ); ?>" <?php selected( absint( $s['page_id'] ), $page->ID ); ?>><?php echo esc_html( $page->post_title ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description"><?php esc_html_e( 'The page must contain the [f64raq_quote] shortcode. One was created when you activated the plugin.', 'fusion64-product-quote-requests' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Form fields', 'fusion64-product-quote-requests' ); ?></th>
				<td>
					<p class="description" style="margin-bottom:6px"><?php esc_html_e( 'Name and email are always required.', 'fusion64-product-quote-requests' ); ?></p>
					<?php
					$labels = array(
						'phone'   => __( 'Phone', 'fusion64-product-quote-requests' ),
						'company' => __( 'Company', 'fusion64-product-quote-requests' ),
						'message' => __( 'Message', 'fusion64-product-quote-requests' ),
					);
					foreach ( $labels as $key => $label ) :
						?>
						<label style="display:inline-block;min-width:80px"><?php echo esc_html( $label ); ?></label>
						<select name="f64raq[show_<?php echo esc_attr( $key ); ?>]">
							<?php foreach ( $this->visibility() as $value => $text ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $value, $s[ 'show_' . $key ] ); ?>><?php echo esc_html( $text ); ?></option>
							<?php endforeach; ?>
						</select><br>
					<?php endforeach; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Prices in the quote list', 'fusion64-product-quote-requests' ); ?></th>
				<td><label><input type="checkbox" name="f64raq[show_prices]" value="yes" <?php checked( 'yes', $s['show_prices'] ); ?> /> <?php esc_html_e( 'Show list prices in the quote list and confirmation email', 'fusion64-product-quote-requests' ); ?></label>
				<p class="description"><?php esc_html_e( 'Prices of quote-only products are always hidden.', 'fusion64-product-quote-requests' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="f64raq_admin_email"><?php esc_html_e( 'Send new requests to', 'fusion64-product-quote-requests' ); ?></label></th>
				<td><input type="email" id="f64raq_admin_email" name="f64raq[admin_email]" value="<?php echo esc_attr( $s['admin_email'] ); ?>" class="regular-text" /></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Customer email', 'fusion64-product-quote-requests' ); ?></th>
				<td><label><input type="checkbox" name="f64raq[customer_email]" value="yes" <?php checked( 'yes', $s['customer_email'] ); ?> /> <?php esc_html_e( 'Email the shopper a copy of their request', 'fusion64-product-quote-requests' ); ?></label></td>
			</tr>
			<tr>
				<th scope="row"><label for="f64raq_success"><?php esc_html_e( 'Thank-you message', 'fusion64-product-quote-requests' ); ?></label></th>
				<td><textarea id="f64raq_success" name="f64raq[success_message]" rows="2" class="large-text"><?php echo esc_textarea( $s['success_message'] ); ?></textarea></td>
			</tr>
		</table>
		<?php
		/**
		 * Fires after the settings table so extensions can add their own settings.
		 *
		 * @param array $s Current settings.
		 */
		do_action( 'f64raq_settings_after', $s );
		wp_nonce_field( 'f64raq_save', 'f64raq_nonce' );
	}

	/**
	 * Save settings.
	 */
	public function save() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		if ( ! isset( $_POST['f64raq_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['f64raq_nonce'] ) ), 'f64raq_save' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized field by field below.
		$in       = isset( $_POST['f64raq'] ) && is_array( $_POST['f64raq'] ) ? wp_unslash( $_POST['f64raq'] ) : array();
		$defaults = F64RAQ_Plugin::defaults();
		$vis      = array_keys( $this->visibility() );
		$pick     = function ( $key, $allowed ) use ( $in, $defaults ) {
			return isset( $in[ $key ] ) && in_array( $in[ $key ], $allowed, true ) ? $in[ $key ] : $defaults[ $key ];
		};
		$email    = isset( $in['admin_email'] ) ? sanitize_email( $in['admin_email'] ) : '';
		$button   = isset( $in['button_text'] ) ? sanitize_text_field( $in['button_text'] ) : '';
		$success  = isset( $in['success_message'] ) ? sanitize_textarea_field( $in['success_message'] ) : '';

		update_option(
			F64RAQ_OPTION,
			array(
				'scope'           => $pick( 'scope', array( 'all', 'categories', 'selected' ) ),
				'categories'      => isset( $in['categories'] ) && is_array( $in['categories'] ) ? array_values( array_filter( array_map( 'absint', $in['categories'] ) ) ) : array(),
				'mode'            => $pick( 'mode', array( 'both', 'quote_only' ) ),
				'button_text'     => '' === $button ? $defaults['button_text'] : $button,
				'page_id'         => isset( $in['page_id'] ) ? absint( $in['page_id'] ) : 0,
				'admin_email'     => is_email( $email ) ? $email : $defaults['admin_email'],
				'show_phone'      => $pick( 'show_phone', $vis ),
				'show_company'    => $pick( 'show_company', $vis ),
				'show_message'    => $pick( 'show_message', $vis ),
				'show_prices'     => empty( $in['show_prices'] ) ? 'no' : 'yes',
				'customer_email'  => empty( $in['customer_email'] ) ? 'no' : 'yes',
				'success_message' => '' === $success ? $defaults['success_message'] : $success,
			)
		);
		/**
		 * Fires after settings are saved (nonce and capability already checked).
		 */
		do_action( 'f64raq_save_settings' );
		WC_Admin_Settings::add_message( __( 'Your settings have been saved.', 'fusion64-product-quote-requests' ) );
	}
}
