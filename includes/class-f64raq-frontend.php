<?php
/**
 * Storefront: quote button, quote list and request form.
 *
 * @package Fusion64_Product_Quote_Requests
 */

defined( 'ABSPATH' ) || exit;

/**
 * Frontend.
 */
class F64RAQ_Frontend {

	/**
	 * Product ids whose quote form was already printed on this page.
	 *
	 * @var int[]
	 */
	private static $rendered = array();

	/**
	 * Boot hooks.
	 */
	public static function init() {
		add_action( 'wp_loaded', array( __CLASS__, 'handle_post' ), 5 );
		add_shortcode( 'f64raq_quote', array( __CLASS__, 'shortcode' ) );

		// Quote-only products: no price, not purchasable.
		add_filter( 'woocommerce_is_purchasable', array( __CLASS__, 'purchasable' ), 20, 2 );
		add_filter( 'woocommerce_variation_is_purchasable', array( __CLASS__, 'purchasable' ), 20, 2 );
		add_filter( 'woocommerce_get_price_html', array( __CLASS__, 'price_html' ), 20, 2 );
		add_filter( 'woocommerce_product_add_to_cart_text', array( __CLASS__, 'loop_text' ), 20, 2 );
		add_action( 'wp', array( __CLASS__, 'maybe_remove_variable_form' ) );

		// Button inside the Add to cart form ("both" mode), standalone form otherwise.
		add_action( 'woocommerce_after_add_to_cart_button', array( __CLASS__, 'inline_button' ) );
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'standalone_form_classic' ), 31 );
		add_filter( 'render_block', array( __CLASS__, 'standalone_form_block' ), 10, 2 );
	}

	/**
	 * Mark quote-only products as not purchasable.
	 *
	 * @param bool       $purchasable Purchasable.
	 * @param WC_Product $product     Product.
	 * @return bool
	 */
	public static function purchasable( $purchasable, $product ) {
		return $purchasable && ! F64RAQ_Plugin::quote_only( $product );
	}

	/**
	 * Hide prices of quote-only products.
	 *
	 * @param string     $html    Price HTML.
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function price_html( $html, $product ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $html;
		}
		return F64RAQ_Plugin::quote_only( $product ) ? '' : $html;
	}

	/**
	 * Loop button text for quote-only products (the link already points to the product page).
	 *
	 * @param string     $text    Text.
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function loop_text( $text, $product ) {
		return F64RAQ_Plugin::quote_only( $product ) ? F64RAQ_Plugin::settings()['button_text'] : $text;
	}

	/**
	 * Remove the variations form of quote-only variable products; ours replaces it.
	 */
	public static function maybe_remove_variable_form() {
		if ( ! is_product() ) {
			return;
		}
		$product = wc_get_product( get_queried_object_id() );
		if ( $product instanceof WC_Product && $product->is_type( 'variable' ) && F64RAQ_Plugin::quote_only( $product ) ) {
			remove_action( 'woocommerce_variable_add_to_cart', 'woocommerce_variable_add_to_cart', 30 );
		}
	}

	/**
	 * Hidden security fields for the add-to-quote forms.
	 */
	private static function nonce_field() {
		wp_nonce_field( 'f64raq_add', 'f64raq_nonce', false );
	}

	/**
	 * Quote button inside the WooCommerce Add to cart form. It submits the same form, so quantity and the chosen variation come along.
	 */
	public static function inline_button() {
		global $product;
		if ( ! $product instanceof WC_Product || ! F64RAQ_Plugin::enabled_for( $product ) || F64RAQ_Plugin::quote_only( $product ) ) {
			return;
		}
		self::$rendered[] = $product->get_id();
		self::nonce_field();
		printf(
			'<button type="submit" name="f64raq_add" value="%1$d" class="button f64raq-button" formnovalidate>%2$s</button>',
			absint( $product->get_id() ),
			esc_html( F64RAQ_Plugin::settings()['button_text'] )
		);
	}

	/**
	 * Standalone form: quantity, variation (if any) and the quote button.
	 *
	 * @param WC_Product $product Product.
	 * @return string HTML.
	 */
	public static function standalone_form( $product ) {
		if ( ! $product instanceof WC_Product || in_array( $product->get_id(), self::$rendered, true ) || ! F64RAQ_Plugin::enabled_for( $product ) ) {
			return '';
		}
		self::$rendered[] = $product->get_id();
		ob_start();
		?>
		<form class="f64raq-form cart" method="post" action="<?php echo esc_url( get_permalink( $product->get_id() ) ); ?>">
			<?php if ( $product->is_type( 'variable' ) ) : ?>
				<p class="f64raq-variation">
					<label for="f64raq_variation_<?php echo absint( $product->get_id() ); ?>"><?php esc_html_e( 'Option', 'fusion64-product-quote-requests' ); ?></label>
					<select name="f64raq_variation" id="f64raq_variation_<?php echo absint( $product->get_id() ); ?>" required>
						<option value=""><?php esc_html_e( 'Choose an option', 'fusion64-product-quote-requests' ); ?></option>
						<?php foreach ( $product->get_children() as $child_id ) : ?>
							<?php
							$variation = wc_get_product( $child_id );
							if ( ! $variation || ! $variation->variation_is_visible() ) {
								continue;
							}
							?>
							<option value="<?php echo absint( $child_id ); ?>"><?php echo esc_html( wc_get_formatted_variation( $variation, true, false ) ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
			<?php endif; ?>
			<div class="quantity">
				<label class="screen-reader-text" for="f64raq_qty_<?php echo absint( $product->get_id() ); ?>"><?php esc_html_e( 'Quantity', 'fusion64-product-quote-requests' ); ?></label>
				<input type="number" id="f64raq_qty_<?php echo absint( $product->get_id() ); ?>" class="input-text qty text" name="quantity" value="1" min="1" step="1" inputmode="numeric" />
			</div>
			<?php self::nonce_field(); ?>
			<button type="submit" name="f64raq_add" value="<?php echo absint( $product->get_id() ); ?>" class="button alt f64raq-button"><?php echo esc_html( F64RAQ_Plugin::settings()['button_text'] ); ?></button>
		</form>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Classic themes: print the standalone form after the (hidden or missing) Add to cart form.
	 */
	public static function standalone_form_classic() {
		global $product;
		if ( $product instanceof WC_Product && F64RAQ_Plugin::quote_only( $product ) ) {
			echo self::standalone_form( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in standalone_form().
		}
	}

	/**
	 * Block themes: append the form to the Add to cart block. In "both" mode it is only added when the block did not print our inline button.
	 *
	 * @param string $content Block HTML.
	 * @param array  $block   Block.
	 * @return string
	 */
	public static function standalone_form_block( $content, $block ) {
		$names = array( 'woocommerce/add-to-cart-form', 'woocommerce/add-to-cart-with-options' );
		if ( empty( $block['blockName'] ) || ! in_array( $block['blockName'], $names, true ) || is_admin() ) {
			return $content;
		}
		$product = wc_get_product( get_the_ID() );
		if ( ! $product ) {
			return $content;
		}
		return $content . self::standalone_form( $product );
	}

	/**
	 * Quote list from the session.
	 *
	 * @return array key => array( product_id, variation_id, qty )
	 */
	public static function get_list() {
		if ( ! WC()->session ) {
			return array();
		}
		$list = WC()->session->get( 'f64raq_list', array() );
		return is_array( $list ) ? $list : array();
	}

	/**
	 * Save the quote list.
	 *
	 * @param array $list List.
	 */
	private static function save_list( $list ) {
		if ( ! WC()->session ) {
			return;
		}
		if ( ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true );
		}
		WC()->session->set( 'f64raq_list', $list );
	}

	/**
	 * Handle add, update, remove and submit.
	 */
	public static function handle_post() {
		if ( is_admin() || ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}
		if ( isset( $_POST['f64raq_add'], $_POST['f64raq_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['f64raq_nonce'] ) ), 'f64raq_add' ) ) {
			self::add_from_request();
		}
		if ( isset( $_GET['f64raq_remove'], $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'f64raq_remove' ) ) {
			$list = self::get_list();
			unset( $list[ sanitize_text_field( wp_unslash( $_GET['f64raq_remove'] ) ) ] );
			self::save_list( $list );
			wp_safe_redirect( F64RAQ_Plugin::quote_page_url() );
			exit;
		}
		if ( isset( $_POST['f64raq_list_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['f64raq_list_nonce'] ) ), 'f64raq_list' ) ) {
			self::update_quantities();
			if ( isset( $_POST['f64raq_submit'] ) ) {
				self::submit();
			}
			wp_safe_redirect( F64RAQ_Plugin::quote_page_url() );
			exit;
		}
	}

	/**
	 * Add the posted product to the quote list. Nonce checked by the caller.
	 */
	private static function add_from_request() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in handle_post().
		$product_id   = isset( $_POST['f64raq_add'] ) ? absint( $_POST['f64raq_add'] ) : 0;
		$variation_id = 0;
		if ( ! empty( $_POST['f64raq_variation'] ) ) {
			$variation_id = absint( $_POST['f64raq_variation'] );
		} elseif ( ! empty( $_POST['variation_id'] ) ) {
			$variation_id = absint( $_POST['variation_id'] );
		}
		$qty = isset( $_POST['quantity'] ) && ! is_array( $_POST['quantity'] ) ? max( 1, absint( $_POST['quantity'] ) ) : 1;
		// phpcs:enable

		// Stop WooCommerce from also adding the product to the cart (variable product forms carry add-to-cart).
		unset( $_REQUEST['add-to-cart'], $_POST['add-to-cart'] );

		$product = wc_get_product( $product_id );
		if ( ! $product || ! F64RAQ_Plugin::enabled_for( $product ) ) {
			return;
		}
		if ( $product->is_type( 'variable' ) ) {
			$variation = wc_get_product( $variation_id );
			if ( ! $variation || $variation->get_parent_id() !== $product_id ) {
				wc_add_notice( __( 'Please choose a product option before adding it to your quote.', 'fusion64-product-quote-requests' ), 'error' );
				wp_safe_redirect( get_permalink( $product_id ) );
				exit;
			}
		} else {
			$variation_id = 0;
		}
		$list = self::get_list();
		$key  = $product_id . '-' . $variation_id;
		$list[ $key ] = array(
			'product_id'   => $product_id,
			'variation_id' => $variation_id,
			'qty'          => ( isset( $list[ $key ] ) ? (int) $list[ $key ]['qty'] : 0 ) + $qty,
		);
		self::save_list( $list );

		$name = $variation_id ? wc_get_product( $variation_id )->get_name() : $product->get_name();
		wc_add_notice(
			sprintf(
				'<a href="%1$s" class="button wc-forward">%2$s</a> %3$s',
				esc_url( F64RAQ_Plugin::quote_page_url() ),
				esc_html__( 'View quote', 'fusion64-product-quote-requests' ),
				/* translators: %s: product name */
				esc_html( sprintf( __( '"%s" has been added to your quote.', 'fusion64-product-quote-requests' ), $name ) )
			)
		);
		wp_safe_redirect( get_permalink( $product_id ) );
		exit;
	}

	/**
	 * Save quantity changes from the quote list. Nonce checked by the caller.
	 */
	private static function update_quantities() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified in handle_post(); values cast below.
		$posted = isset( $_POST['f64raq_qty'] ) && is_array( $_POST['f64raq_qty'] ) ? wp_unslash( $_POST['f64raq_qty'] ) : array();
		$list   = self::get_list();
		foreach ( $posted as $key => $qty ) {
			$key = sanitize_text_field( $key );
			if ( ! isset( $list[ $key ] ) ) {
				continue;
			}
			$qty = absint( $qty );
			if ( $qty < 1 ) {
				unset( $list[ $key ] );
			} else {
				$list[ $key ]['qty'] = $qty;
			}
		}
		self::save_list( $list );
	}

	/**
	 * Form fields shown to the shopper.
	 *
	 * @return array key => array( label, type, required )
	 */
	public static function fields() {
		$s      = F64RAQ_Plugin::settings();
		$fields = array(
			'name'  => array( 'label' => __( 'Your name', 'fusion64-product-quote-requests' ), 'type' => 'text', 'required' => true ),
			'email' => array( 'label' => __( 'Email', 'fusion64-product-quote-requests' ), 'type' => 'email', 'required' => true ),
		);
		$optional = array(
			'phone'   => array( __( 'Phone', 'fusion64-product-quote-requests' ), 'tel' ),
			'company' => array( __( 'Company', 'fusion64-product-quote-requests' ), 'text' ),
			'message' => array( __( 'Message (delivery date, custom sizes, anything else)', 'fusion64-product-quote-requests' ), 'textarea' ),
		);
		foreach ( $optional as $key => $def ) {
			$mode = $s[ 'show_' . $key ];
			if ( 'hidden' !== $mode ) {
				$fields[ $key ] = array( 'label' => $def[0], 'type' => $def[1], 'required' => 'required' === $mode );
			}
		}
		/**
		 * Filter the quote request form fields.
		 *
		 * Extensions that add fields should save them with the f64raq_before_quote_saved action.
		 *
		 * @param array $fields key => array( label, type, required ).
		 */
		return (array) apply_filters( 'f64raq_form_fields', $fields );
	}

	/**
	 * Visitor IP hash for the rate limit.
	 *
	 * @return string
	 */
	private static function visitor_key() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return 'f64raq_rl_' . md5( $ip . wp_salt() );
	}

	/**
	 * Validate and create the quote request. Nonce checked by the caller.
	 */
	private static function submit() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in handle_post().
		if ( ! empty( $_POST['f64raq_website'] ) ) {
			return; // Honeypot filled in: a bot.
		}
		$values = array( 'name' => '', 'email' => '', 'phone' => '', 'company' => '', 'message' => '' );
		$errors = array();
		foreach ( self::fields() as $key => $field ) {
			$raw = isset( $_POST[ 'f64raq_' . $key ] ) && ! is_array( $_POST[ 'f64raq_' . $key ] ) ? wp_unslash( $_POST[ 'f64raq_' . $key ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized on the next lines.
			if ( 'email' === $field['type'] ) {
				$value = sanitize_email( $raw );
			} elseif ( 'textarea' === $field['type'] ) {
				$value = sanitize_textarea_field( $raw );
			} else {
				$value = sanitize_text_field( $raw );
			}
			$values[ $key ] = $value;
			if ( ! empty( $field['required'] ) && '' === $value ) {
				/* translators: %s: field label */
				$errors[] = sprintf( __( '%s is required.', 'fusion64-product-quote-requests' ), $field['label'] );
			}
		}
		// phpcs:enable
		if ( '' !== $values['email'] && ! is_email( $values['email'] ) ) {
			$errors[] = __( 'Please enter a valid email address.', 'fusion64-product-quote-requests' );
		}
		$list = self::get_list();
		if ( ! $list ) {
			$errors[] = __( 'Your quote list is empty.', 'fusion64-product-quote-requests' );
		}
		$count = (int) get_transient( self::visitor_key() );
		if ( $count >= (int) apply_filters( 'f64raq_hourly_limit', 5 ) ) {
			$errors[] = __( 'You have sent several quote requests already. Please try again in an hour or contact us directly.', 'fusion64-product-quote-requests' );
		}
		/**
		 * Filter validation errors for a quote request.
		 *
		 * @param string[] $errors Error messages.
		 * @param array    $values Sanitized values.
		 */
		$errors = (array) apply_filters( 'f64raq_validate', $errors, $values );
		if ( $errors ) {
			foreach ( $errors as $error ) {
				wc_add_notice( $error, 'error' );
			}
			WC()->session->set( 'f64raq_form', $values );
			return;
		}

		$order = F64RAQ_Quotes::create( array_values( $list ), $values );
		if ( is_wp_error( $order ) ) {
			wc_add_notice( $order->get_error_message(), 'error' );
			return;
		}
		set_transient( self::visitor_key(), $count + 1, HOUR_IN_SECONDS );
		self::save_list( array() );
		WC()->session->set( 'f64raq_form', null );
		WC()->session->set( 'f64raq_sent', $order->get_order_number() );
	}

	/**
	 * [f64raq_quote] shortcode: quote list and request form.
	 *
	 * @return string
	 */
	public static function shortcode() {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return '';
		}
		ob_start();
		echo '<div class="woocommerce f64raq-quote">';
		if ( function_exists( 'wc_print_notices' ) ) {
			wc_print_notices();
		}
		$sent = WC()->session->get( 'f64raq_sent' );
		if ( $sent ) {
			WC()->session->set( 'f64raq_sent', null );
			echo '<p class="f64raq-success woocommerce-message">' . esc_html( F64RAQ_Plugin::settings()['success_message'] ) . '</p>';
			echo '</div>';
			return (string) ob_get_clean();
		}
		$list = self::get_list();
		if ( ! $list ) {
			echo '<p class="woocommerce-info">' . esc_html__( 'Your quote list is empty. Browse the shop and click "Request a quote" on the products you need.', 'fusion64-product-quote-requests' ) . '</p>';
			echo '<p><a class="button" href="' . esc_url( wc_get_page_permalink( 'shop' ) ) . '">' . esc_html__( 'Go to the shop', 'fusion64-product-quote-requests' ) . '</a></p></div>';
			return (string) ob_get_clean();
		}
		$show_prices = 'yes' === F64RAQ_Plugin::settings()['show_prices'];
		$saved       = WC()->session->get( 'f64raq_form' );
		$saved       = is_array( $saved ) ? $saved : array();
		$user        = wp_get_current_user();
		if ( $user->exists() ) {
			$saved += array(
				'name'  => trim( $user->first_name . ' ' . $user->last_name ),
				'email' => $user->user_email,
			);
		}
		?>
		<form method="post" action="<?php echo esc_url( F64RAQ_Plugin::quote_page_url() ); ?>" class="f64raq-list-form">
			<table class="shop_table shop_table_responsive f64raq-table">
				<thead><tr>
					<th class="product-name"><?php esc_html_e( 'Product', 'fusion64-product-quote-requests' ); ?></th>
					<?php if ( $show_prices ) : ?><th class="product-price"><?php esc_html_e( 'Price', 'fusion64-product-quote-requests' ); ?></th><?php endif; ?>
					<th class="product-quantity"><?php esc_html_e( 'Quantity', 'fusion64-product-quote-requests' ); ?></th>
					<th class="product-remove"><span class="screen-reader-text"><?php esc_html_e( 'Remove', 'fusion64-product-quote-requests' ); ?></span></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $list as $key => $item ) : ?>
					<?php
					$product = wc_get_product( $item['variation_id'] ? $item['variation_id'] : $item['product_id'] );
					if ( ! $product ) {
						continue;
					}
					$remove = wp_nonce_url( add_query_arg( 'f64raq_remove', rawurlencode( $key ), F64RAQ_Plugin::quote_page_url() ), 'f64raq_remove' );
					?>
					<tr>
						<td class="product-name" data-title="<?php esc_attr_e( 'Product', 'fusion64-product-quote-requests' ); ?>"><a href="<?php echo esc_url( $product->get_permalink() ); ?>"><?php echo esc_html( $product->get_name() ); ?></a></td>
						<?php if ( $show_prices ) : ?><td class="product-price" data-title="<?php esc_attr_e( 'Price', 'fusion64-product-quote-requests' ); ?>"><?php echo wp_kses_post( $product->get_price_html() ); ?></td><?php endif; ?>
						<td class="product-quantity" data-title="<?php esc_attr_e( 'Quantity', 'fusion64-product-quote-requests' ); ?>"><input type="number" class="input-text qty text" min="0" step="1" name="f64raq_qty[<?php echo esc_attr( $key ); ?>]" value="<?php echo absint( $item['qty'] ); ?>" aria-label="<?php esc_attr_e( 'Quantity', 'fusion64-product-quote-requests' ); ?>" /></td>
						<td class="product-remove"><a href="<?php echo esc_url( $remove ); ?>" class="remove" aria-label="<?php esc_attr_e( 'Remove this item', 'fusion64-product-quote-requests' ); ?>">&times;</a></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p><button type="submit" name="f64raq_update" value="1" class="button" formnovalidate><?php esc_html_e( 'Update quote', 'fusion64-product-quote-requests' ); ?></button></p>

			<h3><?php esc_html_e( 'Your details', 'fusion64-product-quote-requests' ); ?></h3>
			<?php foreach ( self::fields() as $key => $field ) : ?>
				<?php
				$id    = 'f64raq_' . $key;
				$value = isset( $saved[ $key ] ) ? $saved[ $key ] : '';
				$req   = ! empty( $field['required'] );
				?>
				<p class="form-row form-row-wide">
					<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $field['label'] ); ?><?php echo $req ? ' <abbr class="required" title="' . esc_attr__( 'required', 'fusion64-product-quote-requests' ) . '">*</abbr>' : ''; ?></label>
					<?php if ( 'textarea' === $field['type'] ) : ?>
						<textarea class="input-text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $id ); ?>" rows="4" <?php echo $req ? 'required' : ''; ?>><?php echo esc_textarea( $value ); ?></textarea>
					<?php else : ?>
						<input class="input-text" type="<?php echo esc_attr( $field['type'] ); ?>" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $id ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php echo $req ? 'required' : ''; ?> />
					<?php endif; ?>
				</p>
			<?php endforeach; ?>
			<p class="f64raq-hp" style="position:absolute;left:-9999px" aria-hidden="true"><label for="f64raq_website"><?php esc_html_e( 'Leave this field empty', 'fusion64-product-quote-requests' ); ?></label><input type="text" id="f64raq_website" name="f64raq_website" value="" tabindex="-1" autocomplete="off" /></p>
			<?php
			/**
			 * Fires before the submit button of the quote form.
			 */
			do_action( 'f64raq_form_before_submit' );
			wp_nonce_field( 'f64raq_list', 'f64raq_list_nonce' );
			?>
			<p><button type="submit" name="f64raq_submit" value="1" class="button alt"><?php esc_html_e( 'Send quote request', 'fusion64-product-quote-requests' ); ?></button></p>
		</form>
		<?php
		echo '</div>';
		return (string) ob_get_clean();
	}
}
