<?php
/**
 * Quote requests are stored as WooCommerce orders with the "Quote requested" status.
 *
 * @package Fusion64_Product_Quote_Requests
 */

defined( 'ABSPATH' ) || exit;

/**
 * Quote orders, emails and admin actions.
 */
class F64RAQ_Quotes {

	/**
	 * Boot hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_status' ) );
		add_filter( 'wc_order_statuses', array( __CLASS__, 'add_status' ) );
		add_filter( 'wc_order_is_editable', array( __CLASS__, 'editable' ), 10, 2 );
		add_filter( 'woocommerce_valid_order_statuses_for_payment', array( __CLASS__, 'not_payable' ), 10, 2 );
		add_filter( 'woocommerce_analytics_excluded_statuses', array( __CLASS__, 'exclude_from_analytics' ) );
		add_filter( 'woocommerce_order_actions', array( __CLASS__, 'order_actions' ), 10, 2 );
		add_action( 'woocommerce_order_action_f64raq_send_quote', array( __CLASS__, 'send_quote' ) );
		add_action( 'woocommerce_admin_order_data_after_order_details', array( __CLASS__, 'admin_hint' ) );
	}

	/**
	 * Register the order status.
	 */
	public static function register_status() {
		register_post_status(
			'wc-' . F64RAQ_STATUS,
			array(
				'label'                     => _x( 'Quote requested', 'Order status', 'fusion64-product-quote-requests' ),
				'public'                    => false,
				'exclude_from_search'       => false,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s: number of orders */
				'label_count'               => _n_noop( 'Quote requested <span class="count">(%s)</span>', 'Quotes requested <span class="count">(%s)</span>', 'fusion64-product-quote-requests' ),
			)
		);
	}

	/**
	 * Add the status to the WooCommerce list.
	 *
	 * @param array $statuses Statuses.
	 * @return array
	 */
	public static function add_status( $statuses ) {
		$statuses[ 'wc-' . F64RAQ_STATUS ] = _x( 'Quote requested', 'Order status', 'fusion64-product-quote-requests' );
		return $statuses;
	}

	/**
	 * Let the shop edit prices and items on quote orders.
	 *
	 * @param bool     $editable Editable.
	 * @param WC_Order $order    Order.
	 * @return bool
	 */
	public static function editable( $editable, $order ) {
		return $order->has_status( F64RAQ_STATUS ) ? true : $editable;
	}

	/**
	 * Quotes cannot be paid until the shop sends them.
	 *
	 * @param string[] $statuses Statuses.
	 * @return string[]
	 */
	public static function not_payable( $statuses ) {
		return array_diff( (array) $statuses, array( F64RAQ_STATUS ) );
	}

	/**
	 * Keep quote requests out of revenue reports.
	 *
	 * @param string[] $statuses Statuses.
	 * @return string[]
	 */
	public static function exclude_from_analytics( $statuses ) {
		$statuses[] = F64RAQ_STATUS;
		return array_unique( $statuses );
	}

	/**
	 * Create a quote order.
	 *
	 * @param array $items  Items: list of array( product_id, variation_id, qty ).
	 * @param array $fields Sanitized customer fields.
	 * @return WC_Order|WP_Error
	 */
	public static function create( $items, $fields ) {
		$order = wc_create_order(
			array(
				'customer_id' => get_current_user_id(),
				'created_via' => 'f64raq',
			)
		);
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		foreach ( $items as $item ) {
			$product = wc_get_product( $item['variation_id'] ? $item['variation_id'] : $item['product_id'] );
			if ( $product ) {
				$order->add_product( $product, max( 1, (int) $item['qty'] ) );
			}
		}
		if ( ! $order->get_items() ) {
			$order->delete( true );
			return new WP_Error( 'f64raq_empty', __( 'Your quote list is empty.', 'fusion64-product-quote-requests' ) );
		}
		$name = explode( ' ', trim( $fields['name'] ), 2 );
		$order->set_billing_first_name( $name[0] );
		$order->set_billing_last_name( isset( $name[1] ) ? $name[1] : '' );
		$order->set_billing_email( $fields['email'] );
		$order->set_billing_phone( $fields['phone'] );
		$order->set_billing_company( $fields['company'] );
		$order->set_customer_note( $fields['message'] );
		$order->update_meta_data( '_f64raq_quote', 'yes' );
		/**
		 * Fires before a new quote order is saved, so extensions can store extra form data.
		 *
		 * @param WC_Order $order  Order.
		 * @param array    $fields Sanitized form fields.
		 */
		do_action( 'f64raq_before_quote_saved', $order, $fields );
		$order->calculate_totals();
		$order->set_status( F64RAQ_STATUS, __( 'Quote requested by the customer.', 'fusion64-product-quote-requests' ) );
		$order->save();

		self::email_admin( $order );
		if ( 'yes' === F64RAQ_Plugin::settings()['customer_email'] ) {
			self::email_customer( $order );
		}
		/**
		 * Fires after a quote request is created and the emails are sent.
		 *
		 * @param WC_Order $order  Order.
		 * @param array    $fields Sanitized form fields.
		 */
		do_action( 'f64raq_quote_created', $order, $fields );
		return $order;
	}

	/**
	 * Items table for emails.
	 *
	 * @param WC_Order $order       Order.
	 * @param bool     $show_prices Show prices.
	 * @return string HTML.
	 */
	private static function items_html( $order, $show_prices ) {
		$rows = '';
		foreach ( $order->get_items() as $item ) {
			$rows .= '<tr><td style="padding:6px 8px;border:1px solid #e5e5e5">' . esc_html( $item->get_name() ) . '</td><td style="padding:6px 8px;border:1px solid #e5e5e5;text-align:center">' . esc_html( $item->get_quantity() ) . '</td>';
			if ( $show_prices ) {
				$rows .= '<td style="padding:6px 8px;border:1px solid #e5e5e5;text-align:right">' . wp_kses_post( wc_price( $item->get_total(), array( 'currency' => $order->get_currency() ) ) ) . '</td>';
			}
			$rows .= '</tr>';
		}
		$head = '<tr><th style="padding:6px 8px;border:1px solid #e5e5e5;text-align:left">' . esc_html__( 'Product', 'fusion64-product-quote-requests' ) . '</th><th style="padding:6px 8px;border:1px solid #e5e5e5">' . esc_html__( 'Quantity', 'fusion64-product-quote-requests' ) . '</th>';
		if ( $show_prices ) {
			$head .= '<th style="padding:6px 8px;border:1px solid #e5e5e5;text-align:right">' . esc_html__( 'List price', 'fusion64-product-quote-requests' ) . '</th>';
		}
		return '<table cellspacing="0" style="width:100%;border-collapse:collapse;margin:12px 0">' . $head . '</tr>' . $rows . '</table>';
	}

	/**
	 * Send an HTML email wrapped in the WooCommerce template.
	 *
	 * @param string $to       Recipient.
	 * @param string $subject  Subject.
	 * @param string $heading  Heading.
	 * @param string $body     HTML body.
	 * @param string $reply_to Optional reply-to address.
	 */
	private static function send( $to, $subject, $heading, $body, $reply_to = '' ) {
		$mailer  = WC()->mailer();
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		if ( $reply_to && is_email( $reply_to ) ) {
			$headers[] = 'Reply-To: ' . $reply_to;
		}
		$mailer->send( $to, $subject, $mailer->wrap_message( $heading, $body ), $headers );
	}

	/**
	 * Notify the shop.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function email_admin( $order ) {
		$to = F64RAQ_Plugin::settings()['admin_email'];
		if ( ! is_email( $to ) ) {
			$to = get_option( 'admin_email' );
		}
		$details = array(
			__( 'Name', 'fusion64-product-quote-requests' )    => $order->get_formatted_billing_full_name(),
			__( 'Email', 'fusion64-product-quote-requests' )   => $order->get_billing_email(),
			__( 'Phone', 'fusion64-product-quote-requests' )   => $order->get_billing_phone(),
			__( 'Company', 'fusion64-product-quote-requests' ) => $order->get_billing_company(),
		);
		$body = '';
		foreach ( array_filter( $details ) as $label => $value ) {
			$body .= '<p style="margin:0 0 4px"><strong>' . esc_html( $label ) . ':</strong> ' . esc_html( $value ) . '</p>';
		}
		if ( $order->get_customer_note() ) {
			$body .= '<p style="margin:12px 0 0"><strong>' . esc_html__( 'Message', 'fusion64-product-quote-requests' ) . ':</strong><br>' . nl2br( esc_html( $order->get_customer_note() ) ) . '</p>';
		}
		$body .= self::items_html( $order, true );
		$body .= '<p><a href="' . esc_url( $order->get_edit_order_url() ) . '">' . esc_html__( 'Open the quote, set your prices and send it to the customer', 'fusion64-product-quote-requests' ) . '</a></p>';
		/* translators: 1: quote number, 2: customer name */
		$subject = sprintf( __( 'New quote request #%1$s from %2$s', 'fusion64-product-quote-requests' ), $order->get_order_number(), $order->get_formatted_billing_full_name() );
		self::send( $to, $subject, __( 'New quote request', 'fusion64-product-quote-requests' ), $body, $order->get_billing_email() );
	}

	/**
	 * Confirm to the customer.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function email_customer( $order ) {
		$show_prices = 'yes' === F64RAQ_Plugin::settings()['show_prices'];
		/* translators: %s: customer first name */
		$body  = '<p>' . esc_html( sprintf( __( 'Hi %s,', 'fusion64-product-quote-requests' ), $order->get_billing_first_name() ) ) . '</p>';
		$body .= '<p>' . esc_html__( 'Thanks for your quote request. We will review it and send you a quote by email. Here is what you asked for:', 'fusion64-product-quote-requests' ) . '</p>';
		$body .= self::items_html( $order, $show_prices );
		/* translators: %s: site name */
		$subject = sprintf( __( 'We received your quote request — %s', 'fusion64-product-quote-requests' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		self::send( $order->get_billing_email(), $subject, __( 'Quote request received', 'fusion64-product-quote-requests' ), $body );
	}

	/**
	 * Add "Send quote to customer" to the order actions.
	 *
	 * @param array    $actions Actions.
	 * @param WC_Order $order   Order (WooCommerce 8.x passes it; older versions do not).
	 * @return array
	 */
	public static function order_actions( $actions, $order = null ) {
		if ( ! $order instanceof WC_Order ) {
			global $theorder;
			$order = $theorder;
		}
		if ( $order instanceof WC_Order && $order->has_status( F64RAQ_STATUS ) ) {
			$actions = array( 'f64raq_send_quote' => __( 'Send quote to customer (with payment link)', 'fusion64-product-quote-requests' ) ) + $actions;
		}
		return $actions;
	}

	/**
	 * Move the quote to Pending payment and email the customer the WooCommerce invoice with its payment link.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function send_quote( $order ) {
		$order->calculate_totals();
		$order->set_status( 'pending', __( 'Quote sent to the customer.', 'fusion64-product-quote-requests' ) );
		$order->save();
		$emails = WC()->mailer()->get_emails();
		if ( isset( $emails['WC_Email_Customer_Invoice'] ) ) {
			$emails['WC_Email_Customer_Invoice']->trigger( $order->get_id(), $order );
		}
		/**
		 * Fires after a quote is sent to the customer.
		 *
		 * @param WC_Order $order Order.
		 */
		do_action( 'f64raq_quote_sent', $order );
	}

	/**
	 * Explain the next step on quote orders.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function admin_hint( $order ) {
		if ( ! $order->has_status( F64RAQ_STATUS ) ) {
			return;
		}
		echo '<p class="form-field form-field-wide" style="background:#f0f6fc;border-left:4px solid #2271b1;padding:8px 12px;margin:12px 0 0">';
		esc_html_e( 'Quote request: edit the item prices below (and add shipping if needed), click Recalculate, then choose "Send quote to customer" in Order actions. The customer gets an email with a link to pay.', 'fusion64-product-quote-requests' );
		echo '</p>';
	}
}
