<?php
/**
 * AJAX handlers for loading and updating orders.
 *
 * @package WooQuickOrderEditor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WQOE_Ajax
 *
 * Registers and handles two AJAX actions:
 *  - wqoe_load_order   : Fetch order data for the modal.
 *  - wqoe_update_order : Save edited order data.
 */
class WQOE_Ajax {

	/**
	 * Standard billing fields — used to detect custom fields.
	 *
	 * @var array
	 */
	private static $standard_billing = array(
		'first_name', 'last_name', 'company',
		'address_1',  'address_2', 'city',
		'state',      'postcode',  'country',
		'phone',      'email',
	);

	/**
	 * Standard shipping fields — used to detect custom fields.
	 *
	 * @var array
	 */
	private static $standard_shipping = array(
		'first_name', 'last_name', 'company',
		'address_1',  'address_2', 'city',
		'state',      'postcode',  'country',
	);

	/**
	 * Constructor — register AJAX hooks.
	 */
	public function __construct() {
		add_action( 'wp_ajax_wqoe_load_order', array( $this, 'ajax_load_order' ) );
		add_action( 'wp_ajax_wqoe_update_order', array( $this, 'ajax_update_order' ) );
	}

	// =========================================================================
	// SHARED HELPERS
	// =========================================================================

	/**
	 * Verify nonce and capability. Exits with JSON error on failure.
	 */
	private function verify_request() {
		if ( ! check_ajax_referer( 'wqoe_order_editor', 'nonce', false ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Security check failed.', 'quick-order-editor-for-woo' ) ),
				403
			);
		}

		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to edit orders.', 'quick-order-editor-for-woo' ) ),
				403
			);
		}
	}

	/**
	 * Get and validate an order by ID from POST data. Exits with JSON error on failure.
	 *
	 * @return WC_Order
	 */
	private function get_order_from_request() {
		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified via verify_request().

		if ( ! $order_id ) {
			wp_send_json_error(
				array( 'message' => __( 'Invalid order ID.', 'quick-order-editor-for-woo' ) ),
				400
			);
		}

		$order = wc_get_order( $order_id );

		if ( ! $order || ! ( $order instanceof WC_Order ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Order not found.', 'quick-order-editor-for-woo' ) ),
				404
			);
		}

		return $order;
	}

	/**
	 * Return custom (non-standard) checkout field values from order meta.
	 *
	 * @param WC_Order $order The order object.
	 * @return array key => value pairs.
	 */
	private function get_custom_field_values( WC_Order $order ) {
		$values = array();

		if ( ! function_exists( 'WC' ) || ! WC()->checkout() ) {
			return $values;
		}

		$all_fields = WC()->checkout()->get_checkout_fields();

		foreach ( array( 'billing', 'shipping' ) as $type ) {
			$standard = 'billing' === $type ? self::$standard_billing : self::$standard_shipping;

			if ( empty( $all_fields[ $type ] ) ) {
				continue;
			}

			foreach ( $all_fields[ $type ] as $key => $field ) {
				$bare = str_replace( $type . '_', '', $key );
				if ( ! in_array( $bare, $standard, true ) ) {
					$values[ $key ] = $order->get_meta( $key );
				}
			}
		}

		return $values;
	}

	// =========================================================================
	// AJAX: LOAD ORDER
	// =========================================================================

	/**
	 * AJAX handler: wqoe_load_order
	 *
	 * Returns full order data as JSON for the Quick Edit modal.
	 */
	public function ajax_load_order() {
		$this->verify_request();

		$order = $this->get_order_from_request();

		$data = array(
			'id'     => $order->get_id(),
			'status' => $order->get_status(),

			// Individual billing fields.
			'billing' => array(
				'first_name' => $order->get_billing_first_name(),
				'last_name'  => $order->get_billing_last_name(),
				'company'    => $order->get_billing_company(),
				'address_1'  => $order->get_billing_address_1(),
				'address_2'  => $order->get_billing_address_2(),
				'city'       => $order->get_billing_city(),
				'state'      => $order->get_billing_state(),
				'postcode'   => $order->get_billing_postcode(),
				'country'    => $order->get_billing_country(),
				'phone'      => $order->get_billing_phone(),
				'email'      => $order->get_billing_email(),
			),

			// Individual shipping fields.
			'shipping' => array(
				'first_name' => $order->get_shipping_first_name(),
				'last_name'  => $order->get_shipping_last_name(),
				'company'    => $order->get_shipping_company(),
				'address_1'  => $order->get_shipping_address_1(),
				'address_2'  => $order->get_shipping_address_2(),
				'city'       => $order->get_shipping_city(),
				'state'      => $order->get_shipping_state(),
				'postcode'   => $order->get_shipping_postcode(),
				'country'    => $order->get_shipping_country(),
			),

			'note'          => $order->get_customer_note(),
			'custom_fields' => $this->get_custom_field_values( $order ),
		);

		wp_send_json_success( $data );
	}

	// =========================================================================
	// AJAX: UPDATE ORDER
	// =========================================================================

	/**
	 * AJAX handler: wqoe_update_order
	 *
	 * Validates, sanitizes, and saves all edited order fields.
	 */
	public function ajax_update_order() {
		$this->verify_request();

		$order = $this->get_order_from_request();

		// Nonce and capability are verified by verify_request() above.
		// phpcs:disable WordPress.Security.NonceVerification.Missing

		// Order status.
		$status = isset( $_POST['status'] ) ? sanitize_text_field( wp_unslash( $_POST['status'] ) ) : '';

		// Billing.
		$billing = array(
			'first_name' => isset( $_POST['billing_first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_first_name'] ) ) : '',
			'last_name'  => isset( $_POST['billing_last_name'] )  ? sanitize_text_field( wp_unslash( $_POST['billing_last_name'] ) )  : '',
			'company'    => isset( $_POST['billing_company'] )    ? sanitize_text_field( wp_unslash( $_POST['billing_company'] ) )    : '',
			'address_1'  => isset( $_POST['billing_address_1'] )  ? sanitize_text_field( wp_unslash( $_POST['billing_address_1'] ) )  : '',
			'address_2'  => isset( $_POST['billing_address_2'] )  ? sanitize_text_field( wp_unslash( $_POST['billing_address_2'] ) )  : '',
			'city'       => isset( $_POST['billing_city'] )       ? sanitize_text_field( wp_unslash( $_POST['billing_city'] ) )       : '',
			'state'      => isset( $_POST['billing_state'] )      ? sanitize_text_field( wp_unslash( $_POST['billing_state'] ) )      : '',
			'postcode'   => isset( $_POST['billing_postcode'] )   ? sanitize_text_field( wp_unslash( $_POST['billing_postcode'] ) )   : '',
			'country'    => isset( $_POST['billing_country'] )    ? sanitize_text_field( wp_unslash( $_POST['billing_country'] ) )    : '',
			'phone'      => isset( $_POST['billing_phone'] )      ? sanitize_text_field( wp_unslash( $_POST['billing_phone'] ) )      : '',
			'email'      => isset( $_POST['billing_email'] )      ? sanitize_email( wp_unslash( $_POST['billing_email'] ) )           : '',
		);

		// Shipping.
		$shipping = array(
			'first_name' => isset( $_POST['shipping_first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['shipping_first_name'] ) ) : '',
			'last_name'  => isset( $_POST['shipping_last_name'] )  ? sanitize_text_field( wp_unslash( $_POST['shipping_last_name'] ) )  : '',
			'company'    => isset( $_POST['shipping_company'] )    ? sanitize_text_field( wp_unslash( $_POST['shipping_company'] ) )    : '',
			'address_1'  => isset( $_POST['shipping_address_1'] )  ? sanitize_text_field( wp_unslash( $_POST['shipping_address_1'] ) )  : '',
			'address_2'  => isset( $_POST['shipping_address_2'] )  ? sanitize_text_field( wp_unslash( $_POST['shipping_address_2'] ) )  : '',
			'city'       => isset( $_POST['shipping_city'] )       ? sanitize_text_field( wp_unslash( $_POST['shipping_city'] ) )       : '',
			'state'      => isset( $_POST['shipping_state'] )      ? sanitize_text_field( wp_unslash( $_POST['shipping_state'] ) )      : '',
			'postcode'   => isset( $_POST['shipping_postcode'] )   ? sanitize_text_field( wp_unslash( $_POST['shipping_postcode'] ) )   : '',
			'country'    => isset( $_POST['shipping_country'] )    ? sanitize_text_field( wp_unslash( $_POST['shipping_country'] ) )    : '',
		);

		// Customer note.
		$note = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';

		// phpcs:enable WordPress.Security.NonceVerification.Missing

		// -----------------------------------------------------------------
		// Validate.
		// -----------------------------------------------------------------

		// Validate order status.
		if ( ! empty( $status ) ) {
			$valid_statuses   = array_keys( wc_get_order_statuses() );
			$status_with_prefix = 'wc-' . $status;
			if ( ! in_array( $status_with_prefix, $valid_statuses, true ) && ! in_array( $status, $valid_statuses, true ) ) {
				wp_send_json_error(
					array( 'message' => __( 'Invalid order status.', 'quick-order-editor-for-woo' ) ),
					422
				);
			}
		}

		// Validate billing email.
		if ( ! empty( $billing['email'] ) && ! is_email( $billing['email'] ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Invalid billing email address.', 'quick-order-editor-for-woo' ) ),
				422
			);
		}

		// -----------------------------------------------------------------
		// Apply changes via WooCommerce CRUD setters.
		// -----------------------------------------------------------------

		// Status.
		if ( ! empty( $status ) ) {
			$order->set_status( $status );
		}

		// Billing.
		$order->set_billing_first_name( $billing['first_name'] );
		$order->set_billing_last_name( $billing['last_name'] );
		$order->set_billing_company( $billing['company'] );
		$order->set_billing_address_1( $billing['address_1'] );
		$order->set_billing_address_2( $billing['address_2'] );
		$order->set_billing_city( $billing['city'] );
		$order->set_billing_state( $billing['state'] );
		$order->set_billing_postcode( $billing['postcode'] );
		$order->set_billing_country( $billing['country'] );
		$order->set_billing_phone( $billing['phone'] );

		if ( ! empty( $billing['email'] ) ) {
			$order->set_billing_email( $billing['email'] );
		}

		// Shipping.
		$order->set_shipping_first_name( $shipping['first_name'] );
		$order->set_shipping_last_name( $shipping['last_name'] );
		$order->set_shipping_company( $shipping['company'] );
		$order->set_shipping_address_1( $shipping['address_1'] );
		$order->set_shipping_address_2( $shipping['address_2'] );
		$order->set_shipping_city( $shipping['city'] );
		$order->set_shipping_state( $shipping['state'] );
		$order->set_shipping_postcode( $shipping['postcode'] );
		$order->set_shipping_country( $shipping['country'] );

		// Customer note.
		$order->set_customer_note( $note );

		// -----------------------------------------------------------------
		// Custom checkout fields — update order meta.
		// -----------------------------------------------------------------
		if ( function_exists( 'WC' ) && WC()->checkout() ) {
			$all_fields = WC()->checkout()->get_checkout_fields();

			foreach ( array( 'billing', 'shipping' ) as $type ) {
				$standard = 'billing' === $type ? self::$standard_billing : self::$standard_shipping;

				if ( empty( $all_fields[ $type ] ) ) {
					continue;
				}

				foreach ( $all_fields[ $type ] as $key => $field ) {
					$bare = str_replace( $type . '_', '', $key );
					if ( ! in_array( $bare, $standard, true ) && isset( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
						$order->update_meta_data( $key, sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
					}
				}
			}
		}

		// -----------------------------------------------------------------
		// Save the order.
		// -----------------------------------------------------------------
		try {
			$order->save();
		} catch ( Exception $e ) {
			wp_send_json_error(
				array( 'message' => __( 'Could not save the order. Please try again.', 'quick-order-editor-for-woo' ) ),
				500
			);
		}

		// -----------------------------------------------------------------
		// Return success response.
		// -----------------------------------------------------------------
		$all_statuses = wc_get_order_statuses();
		$status_key   = 'wc-' . $order->get_status();
		$status_label = isset( $all_statuses[ $status_key ] ) ? $all_statuses[ $status_key ] : $order->get_status();

		wp_send_json_success(
			array(
				'message'      => __( 'Order updated successfully.', 'quick-order-editor-for-woo' ),
				'order_id'     => $order->get_id(),
				'status'       => $order->get_status(),
				'status_label' => $status_label,
				'billing_name' => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
				'billing_phone' => $order->get_billing_phone(),
				'billing_email' => $order->get_billing_email(),
			)
		);
	}
}
