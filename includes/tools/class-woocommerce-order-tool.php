<?php
/**
 * Manage WooCommerce orders — list, search, get, create, update status, add notes.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * List, search, get, create, and update WooCommerce orders, change status,
 * and manage order notes. Compatible with HPOS (High Performance Order Storage).
 */
class WooCommerce_Order_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'manage_woocommerce';
		$this->risk       = self::RISK_HIGH;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'woocommerce_order';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Manage WooCommerce orders: list, search, get, create, update status, and add notes. Works with HPOS.', 'smarto-smart-mcp' );
	}

	/**
	 * Parameter schema.
	 *
	 * @return array<string, mixed>
	 */
	public function get_parameters(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'action'        => array(
					'type'        => 'string',
					'enum'        => array( 'list', 'search', 'get', 'create', 'update', 'resend_email', 'update_status', 'add_note', 'list_notes', 'delete_note', 'list_refunds', 'get_refund', 'create_refund', 'delete_refund' ),
					'description' => __( 'Operation to perform.', 'smarto-smart-mcp' ),
				),
				'id'            => array(
					'type'        => 'integer',
					'description' => __( 'Order ID (required for get, update_status, add_note).', 'smarto-smart-mcp' ),
				),
				'search'        => array(
					'type'        => 'string',
					'description' => __( 'Search term (order ID, billing name, email).', 'smarto-smart-mcp' ),
				),
				'status'        => array(
					'type'        => 'string',
					'enum'        => array( 'pending', 'processing', 'on-hold', 'completed', 'cancelled', 'refunded', 'failed', 'trash', 'any' ),
					'description' => __( 'Order status filter or new status for update_status.', 'smarto-smart-mcp' ),
				),
				'customer_id'   => array(
					'type'        => 'integer',
					'description' => __( 'Filter by customer ID.', 'smarto-smart-mcp' ),
				),
				'limit'         => array(
					'type'        => 'integer',
					'description' => __( 'Max results (default 20, max 100).', 'smarto-smart-mcp' ),
				),
				'page'          => array(
					'type'        => 'integer',
					'description' => __( 'Page number.', 'smarto-smart-mcp' ),
				),
				'date_after'    => array(
					'type'        => 'string',
					'description' => __( 'Date filter (ISO 8601, e.g. 2024-01-01T00:00:00).', 'smarto-smart-mcp' ),
				),
				'date_before'   => array(
					'type'        => 'string',
					'description' => __( 'Date filter end.', 'smarto-smart-mcp' ),
				),
				// Create fields.
				'customer_note' => array(
					'type'        => 'string',
					'description' => __( 'Customer note (create).', 'smarto-smart-mcp' ),
				),
				'billing'       => array(
					'type'        => 'object',
					'description' => __( 'Billing address (create). Fields: first_name, last_name, company, address_1, address_2, city, state, postcode, country, email, phone.', 'smarto-smart-mcp' ),
				),
				'shipping'      => array(
					'type'        => 'object',
					'description' => __( 'Shipping address (create). Same fields as billing.', 'smarto-smart-mcp' ),
				),
				'line_items'    => array(
					'type'        => 'array',
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'product_id' => array( 'type' => 'integer' ),
							'quantity'   => array( 'type' => 'integer' ),
						),
					),
					'description' => __( 'Products to add (create). Each: {product_id, quantity}.', 'smarto-smart-mcp' ),
				),
				'remove_item_ids' => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'integer' ),
					'description' => __( 'update: order item ids to remove (see get).', 'smarto-smart-mcp' ),
				),
				'fees'           => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'object' ),
					'description' => __( 'create/update: fees to add, each {"name": "Gift wrap", "amount": 5}. A negative amount is a discount.', 'smarto-smart-mcp' ),
				),
				'coupons'        => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'description' => __( 'create/update: coupon codes to apply.', 'smarto-smart-mcp' ),
				),
				'remove_coupons' => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'description' => __( 'update: coupon codes to remove.', 'smarto-smart-mcp' ),
				),
				'email'          => array(
					'type'        => 'string',
					'enum'        => array( 'customer_invoice', 'new_order', 'customer_processing_order', 'customer_completed_order', 'customer_on_hold_order' ),
					'description' => __( 'resend_email: which email. customer_invoice sends the order details with a payment link to the customer; new_order goes to the shop admin.', 'smarto-smart-mcp' ),
				),
				'payment_method' => array(
					'type'        => 'string',
					'description' => __( 'Payment method ID (create).', 'smarto-smart-mcp' ),
				),
				'payment_method_title' => array(
					'type'        => 'string',
					'description' => __( 'Payment method label (create).', 'smarto-smart-mcp' ),
				),
				// Note fields.
				'note'          => array(
					'type'        => 'string',
					'description' => __( 'Order note content (add_note).', 'smarto-smart-mcp' ),
				),
				'note_type'     => array(
					'type'        => 'string',
					'enum'        => array( 'customer', 'internal' ),
					'description' => __( 'Note type (add_note).', 'smarto-smart-mcp' ),
				),
				// Refund fields.
				'amount'        => array(
					'type'        => 'string',
					'description' => __( 'Refund amount (create_refund).', 'smarto-smart-mcp' ),
				),
				'reason'        => array(
					'type'        => 'string',
					'description' => __( 'Refund reason (create_refund).', 'smarto-smart-mcp' ),
				),
				'refund_payment' => array(
					'type'        => 'boolean',
					'description' => __( 'Whether to refund via gateway (create_refund).', 'smarto-smart-mcp' ),
				),
				'restock_items' => array(
					'type'        => 'boolean',
					'description' => __( 'Whether to restock items (create_refund).', 'smarto-smart-mcp' ),
				),
				'note_id'       => array(
					'type'        => 'integer',
					'description' => __( 'Note ID (delete_note).', 'smarto-smart-mcp' ),
				),
				'refund_id'     => array(
					'type'        => 'integer',
					'description' => __( 'Refund ID (get_refund, delete_refund).', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'action' ),
		);
	}

	/**
	 * Execute.
	 *
	 * @param array<string, mixed> $arguments Arguments.
	 * @param WP_User              $user      Invoking user.
	 * @return array<string, mixed>
	 */
	public function execute( array $arguments, WP_User $user ): array {
		$wc_error = WooCommerce_Helper::require_woocommerce();
		if ( null !== $wc_error ) {
			return $wc_error;
		}

		$action = $arguments['action'] ?? '';

		return match ( $action ) {
			'list'          => $this->list_orders( $arguments ),
			'search'        => $this->search_orders( $arguments ),
			'get'           => $this->get_order( $arguments ),
			'create'        => $this->create_order( $arguments ),
			'update'        => $this->update_order( $arguments ),
			'resend_email'  => $this->resend_email( $arguments ),
			'update_status' => $this->update_order_status( $arguments ),
			'add_note'      => $this->add_order_note( $arguments ),
			'list_notes'    => $this->list_order_notes( $arguments ),
			'delete_note'   => $this->delete_order_note( $arguments ),
			'list_refunds'  => $this->list_refunds( $arguments ),
			'get_refund'    => $this->get_refund( $arguments ),
			'create_refund' => $this->create_refund( $arguments ),
			'delete_refund' => $this->delete_refund( $arguments ),
			default         => $this->error( __( 'Invalid action.', 'smarto-smart-mcp' ) ),
		};
	}

	/**
	 * List orders.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function list_orders( array $args ): array {
		$query_args = $this->build_query( $args );
		$orders     = wc_get_orders( $query_args );

		// Count total.
		$count_args           = $query_args;
		$count_args['limit']  = -1;
		$count_args['return'] = 'ids';
		$total                = count( wc_get_orders( $count_args ) );

		$data = array();
		foreach ( $orders as $order ) {
			$data[] = WooCommerce_Helper::format_order( $order );
		}

		return $this->success( array(
			'orders'   => $data,
			'total'    => $total,
			'page'     => max( 1, (int) ( $args['page'] ?? 1 ) ),
		) );
	}

	/**
	 * Search orders.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function search_orders( array $args ): array {
		$query_args = $this->build_query( $args );
		$query_args['s'] = $args['search'] ?? '';

		$orders = wc_get_orders( $query_args );

		$data = array();
		foreach ( $orders as $order ) {
			$data[] = WooCommerce_Helper::format_order( $order );
		}

		return $this->success( array(
			'orders' => $data,
			'search' => $args['search'] ?? '',
			'count'  => count( $data ),
		) );
	}

	/**
	 * Get a single order.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function get_order( array $args ): array {
		$id    = (int) ( $args['id'] ?? 0 );
		$order = wc_get_order( $id );

		if ( ! $order ) {
			return $this->error( __( 'Order not found.', 'smarto-smart-mcp' ) );
		}

		return $this->success( array(
			'order' => WooCommerce_Helper::format_order( $order ),
		) );
	}

	/**
	 * Update an order: addresses, customer, note, payment method, items, fees and coupons.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function update_order( array $args ): array {
		$order = wc_get_order( (int) ( $args['id'] ?? 0 ) );
		if ( ! $order ) {
			return $this->error( __( 'Order not found.', 'smarto-smart-mcp' ) );
		}
		if ( isset( $args['customer_note'] ) ) {
			$order->set_customer_note( sanitize_textarea_field( (string) $args['customer_note'] ) );
		}
		foreach ( (array) ( $args['remove_item_ids'] ?? array() ) as $item_id ) {
			$item = $order->get_item( (int) $item_id );
			if ( ! $item ) {
				/* translators: %d: order item id. */
				return $this->error( sprintf( __( 'Order item %d is not on this order.', 'smarto-smart-mcp' ), (int) $item_id ) );
			}
			$order->remove_item( (int) $item_id );
		}
		foreach ( (array) ( $args['remove_coupons'] ?? array() ) as $code ) {
			$order->remove_coupon( wc_format_coupon_code( (string) $code ) );
		}
		$error = $this->apply_order_fields( $order, $args );
		if ( '' !== $error ) {
			return $this->error( $error );
		}
		$order->calculate_totals();
		$order->save();
		if ( ! empty( $args['status'] ) ) {
			$order->update_status( sanitize_key( (string) $args['status'] ) );
		}
		return $this->success(
			array(
				'order'   => WooCommerce_Helper::format_order( wc_get_order( $order->get_id() ) ),
				'updated' => true,
			)
		);
	}

	/**
	 * Fields shared by create and update.
	 *
	 * @param \WC_Order            $order Order.
	 * @param array<string, mixed> $args  Arguments.
	 * @return string Error message, or ''.
	 */
	private function apply_order_fields( \WC_Order $order, array $args ): string {
		// Customer.
		if ( isset( $args['customer_id'] ) ) {
			$order->set_customer_id( (int) $args['customer_id'] );
		}

		// Billing address.
		if ( isset( $args['billing'] ) && is_array( $args['billing'] ) ) {
			$billing = $args['billing'];
			if ( isset( $billing['first_name'] ) ) { $order->set_billing_first_name( sanitize_text_field( (string) $billing['first_name'] ) ); }
			if ( isset( $billing['last_name'] ) ) { $order->set_billing_last_name( sanitize_text_field( (string) $billing['last_name'] ) ); }
			if ( isset( $billing['company'] ) ) { $order->set_billing_company( sanitize_text_field( (string) $billing['company'] ) ); }
			if ( isset( $billing['address_1'] ) ) { $order->set_billing_address_1( sanitize_text_field( (string) $billing['address_1'] ) ); }
			if ( isset( $billing['address_2'] ) ) { $order->set_billing_address_2( sanitize_text_field( (string) $billing['address_2'] ) ); }
			if ( isset( $billing['city'] ) ) { $order->set_billing_city( sanitize_text_field( (string) $billing['city'] ) ); }
			if ( isset( $billing['state'] ) ) { $order->set_billing_state( sanitize_text_field( (string) $billing['state'] ) ); }
			if ( isset( $billing['postcode'] ) ) { $order->set_billing_postcode( sanitize_text_field( (string) $billing['postcode'] ) ); }
			if ( isset( $billing['country'] ) ) { $order->set_billing_country( sanitize_text_field( (string) $billing['country'] ) ); }
			if ( isset( $billing['email'] ) ) { $order->set_billing_email( sanitize_email( (string) $billing['email'] ) ); }
			if ( isset( $billing['phone'] ) ) { $order->set_billing_phone( sanitize_text_field( (string) $billing['phone'] ) ); }
		}

		// Shipping address.
		if ( isset( $args['shipping'] ) && is_array( $args['shipping'] ) ) {
			$shipping = $args['shipping'];
			if ( isset( $shipping['first_name'] ) ) { $order->set_shipping_first_name( sanitize_text_field( (string) $shipping['first_name'] ) ); }
			if ( isset( $shipping['last_name'] ) ) { $order->set_shipping_last_name( sanitize_text_field( (string) $shipping['last_name'] ) ); }
			if ( isset( $shipping['company'] ) ) { $order->set_shipping_company( sanitize_text_field( (string) $shipping['company'] ) ); }
			if ( isset( $shipping['address_1'] ) ) { $order->set_shipping_address_1( sanitize_text_field( (string) $shipping['address_1'] ) ); }
			if ( isset( $shipping['address_2'] ) ) { $order->set_shipping_address_2( sanitize_text_field( (string) $shipping['address_2'] ) ); }
			if ( isset( $shipping['city'] ) ) { $order->set_shipping_city( sanitize_text_field( (string) $shipping['city'] ) ); }
			if ( isset( $shipping['state'] ) ) { $order->set_shipping_state( sanitize_text_field( (string) $shipping['state'] ) ); }
			if ( isset( $shipping['postcode'] ) ) { $order->set_shipping_postcode( sanitize_text_field( (string) $shipping['postcode'] ) ); }
			if ( isset( $shipping['country'] ) ) { $order->set_shipping_country( sanitize_text_field( (string) $shipping['country'] ) ); }
		}

		// Payment method.
		if ( isset( $args['payment_method'] ) ) {
			$order->set_payment_method( sanitize_key( (string) $args['payment_method'] ) );
		}
		if ( isset( $args['payment_method_title'] ) ) {
			$order->set_payment_method_title( sanitize_text_field( (string) $args['payment_method_title'] ) );
		}

		// Line items.
		if ( isset( $args['line_items'] ) && is_array( $args['line_items'] ) ) {
			foreach ( $args['line_items'] as $item ) {
				$product_id = (int) ( $item['product_id'] ?? 0 );
				$quantity   = max( 1, (int) ( $item['quantity'] ?? 1 ) );
				$product    = wc_get_product( $product_id );

				if ( $product ) {
					$order->add_product( $product, $quantity );
				}
			}
		}


		foreach ( (array) ( $args['fees'] ?? array() ) as $fee_args ) {
			if ( ! is_array( $fee_args ) || '' === trim( (string) ( $fee_args['name'] ?? '' ) ) ) {
				return __( 'Every fee needs a name and an amount.', 'smarto-smart-mcp' );
			}
			$fee = new \WC_Order_Item_Fee();
			$fee->set_name( sanitize_text_field( (string) $fee_args['name'] ) );
			$fee->set_amount( (string) (float) ( $fee_args['amount'] ?? 0 ) );
			$fee->set_total( (string) (float) ( $fee_args['amount'] ?? 0 ) );
			$fee->set_tax_status( 'none' );
			$order->add_item( $fee );
		}
		foreach ( (array) ( $args['coupons'] ?? array() ) as $code ) {
			$result = $order->apply_coupon( wc_format_coupon_code( (string) $code ) );
			if ( is_wp_error( $result ) ) {
				return $result->get_error_message();
			}
		}
		return '';
	}

	/**
	 * Send an order email again.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function resend_email( array $args ): array {
		$order = wc_get_order( (int) ( $args['id'] ?? 0 ) );
		if ( ! $order ) {
			return $this->error( __( 'Order not found.', 'smarto-smart-mcp' ) );
		}
		$map  = array(
			'customer_invoice'          => 'WC_Email_Customer_Invoice',
			'new_order'                 => 'WC_Email_New_Order',
			'customer_processing_order' => 'WC_Email_Customer_Processing_Order',
			'customer_completed_order'  => 'WC_Email_Customer_Completed_Order',
			'customer_on_hold_order'    => 'WC_Email_Customer_On_Hold_Order',
		);
		$type = (string) ( $args['email'] ?? 'customer_invoice' );
		if ( ! isset( $map[ $type ] ) ) {
			return $this->error( __( 'Unknown email type.', 'smarto-smart-mcp' ) );
		}
		$emails = WC()->mailer()->get_emails();
		$email  = $emails[ $map[ $type ] ] ?? null;
		if ( ! $email ) {
			return $this->error( __( 'This email is not available on this store.', 'smarto-smart-mcp' ) );
		}
		if ( 'customer_invoice' !== $type && ! $email->is_enabled() ) {
			return $this->error( __( 'This email is turned off in WooCommerce > Settings > Emails.', 'smarto-smart-mcp' ) );
		}
		$email->trigger( $order->get_id(), $order );
		/* translators: %s: email type. */
		$order->add_order_note( sprintf( __( 'Order email "%s" sent again by Smart MCP.', 'smarto-smart-mcp' ), $type ) );
		return $this->success(
			array(
				'sent'      => $type,
				'order_id'  => $order->get_id(),
				'recipient' => 'new_order' === $type ? $email->get_recipient() : $order->get_billing_email(),
			)
		);
	}

	/**
	 * Create an order.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function create_order( array $args ): array {
		$order = new \WC_Order();
		$order->set_created_via( 'smarto-smart-mcp' );
		$order->set_status( $args['status'] ?? 'pending' );
		$order->set_customer_note( isset( $args['customer_note'] ) ? sanitize_textarea_field( (string) $args['customer_note'] ) : '' );
		$order->set_currency( get_woocommerce_currency() );

		$error = $this->apply_order_fields( $order, $args );
		if ( '' !== $error ) {
			return $this->error( $error );
		}

		$order->calculate_totals();
		$order_id = $order->save();

		if ( ! $order_id ) {
			return $this->error( __( 'Failed to create order.', 'smarto-smart-mcp' ) );
		}

		$saved = wc_get_order( $order_id );

		return $this->success( array(
			'order'    => WooCommerce_Helper::format_order( $saved ),
			'created'  => true,
		) );
	}

	/**
	 * Update order status.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function update_order_status( array $args ): array {
		$id    = (int) ( $args['id'] ?? 0 );
		$order = wc_get_order( $id );

		if ( ! $order ) {
			return $this->error( __( 'Order not found.', 'smarto-smart-mcp' ) );
		}

		$new_status = $args['status'] ?? '';

		if ( '' === $new_status || 'any' === $new_status ) {
			return $this->error( __( 'A valid status is required.', 'smarto-smart-mcp' ) );
		}

		$order->update_status( $new_status );
		$order->save();

		$saved = wc_get_order( $id );

		return $this->success( array(
			'order'       => WooCommerce_Helper::format_order( $saved ),
			'old_status'  => $order->get_status(),
			'new_status'  => $new_status,
		) );
	}

	/**
	 * Add a note to an order.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function add_order_note( array $args ): array {
		$id    = (int) ( $args['id'] ?? 0 );
		$order = wc_get_order( $id );

		if ( ! $order ) {
			return $this->error( __( 'Order not found.', 'smarto-smart-mcp' ) );
		}

		$note      = isset( $args['note'] ) ? sanitize_textarea_field( (string) $args['note'] ) : '';
		$is_customer = isset( $args['note_type'] ) && 'customer' === $args['note_type'];

		if ( '' === $note ) {
			return $this->error( __( 'Note content is required.', 'smarto-smart-mcp' ) );
		}

		$note_id = $order->add_order_note( $note, $is_customer, true );

		return $this->success( array(
			'note_id'      => $note_id,
			'order_id'     => $id,
			'is_customer'  => $is_customer,
			'note'         => $note,
		) );
	}

	/**
	 * List notes for an order.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function list_order_notes( array $args ): array {
		$id    = (int) ( $args['id'] ?? 0 );
		$order = wc_get_order( $id );

		if ( ! $order ) {
			return $this->error( __( 'Order not found.', 'smarto-smart-mcp' ) );
		}

		$notes = $order->get_customer_order_notes();
		$data  = array();

		foreach ( wc_get_order_notes( array( 'order_id' => $id ) ) as $note ) {
			$data[] = array(
				'id'            => $note->id,
				'content'       => $note->content,
				'author'        => $note->added_by,
				'date'          => $note->date_created->__toString(),
				'is_customer'   => (bool) $note->customer_note,
			);
		}

		return $this->success( array(
			'notes'    => $data,
			'order_id' => $id,
			'count'    => count( $data ),
		) );
	}

	/**
	 * Delete an order note.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function delete_order_note( array $args ): array {
		$note_id = (int) ( $args['note_id'] ?? 0 );

		if ( ! $note_id ) {
			return $this->error( __( 'note_id is required.', 'smarto-smart-mcp' ) );
		}

		$deleted = wp_delete_comment( $note_id, true );

		if ( ! $deleted ) {
			return $this->error( __( 'Failed to delete note.', 'smarto-smart-mcp' ) );
		}

		return $this->success( array(
			'deleted'  => true,
			'note_id'  => $note_id,
		) );
	}

	/**
	 * List refunds for an order.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function list_refunds( array $args ): array {
		$id    = (int) ( $args['id'] ?? 0 );
		$order = wc_get_order( $id );

		if ( ! $order ) {
			return $this->error( __( 'Order not found.', 'smarto-smart-mcp' ) );
		}

		$refunds = $order->get_refunds();
		$data    = array();

		foreach ( $refunds as $refund ) {
			$data[] = $this->format_refund( $refund );
		}

		return $this->success( array(
			'refunds'  => $data,
			'order_id' => $id,
			'count'    => count( $data ),
		) );
	}

	/**
	 * Get a single refund.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function get_refund( array $args ): array {
		$refund_id = (int) ( $args['refund_id'] ?? 0 );
		$refund    = wc_get_order( $refund_id );

		if ( ! $refund || 'shop_order_refund' !== $refund->get_type() ) {
			return $this->error( __( 'Refund not found.', 'smarto-smart-mcp' ) );
		}

		return $this->success( array(
			'refund' => $this->format_refund( $refund ),
		) );
	}

	/**
	 * Create a refund for an order.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function create_refund( array $args ): array {
		$id    = (int) ( $args['id'] ?? 0 );
		$order = wc_get_order( $id );

		if ( ! $order ) {
			return $this->error( __( 'Order not found.', 'smarto-smart-mcp' ) );
		}

		$amount   = (float) ( $args['amount'] ?? 0 );
		$reason   = isset( $args['reason'] ) ? sanitize_textarea_field( (string) $args['reason'] ) : '';
		$refund_payment = ! empty( $args['refund_payment'] );

		if ( $amount <= 0 ) {
			return $this->error( __( 'A valid refund amount greater than 0 is required.', 'smarto-smart-mcp' ) );
		}

		$refund = wc_create_refund( array(
			'amount'         => $amount,
			'reason'         => $reason,
			'order_id'       => $id,
			'refund_payment' => $refund_payment,
			'restock_items'  => ! empty( $args['restock_items'] ),
		) );

		if ( is_wp_error( $refund ) ) {
			return $this->error( $refund->get_error_message() );
		}

		return $this->success( array(
			'refund'   => $this->format_refund( $refund ),
			'created'  => true,
		) );
	}

	/**
	 * Delete a refund.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function delete_refund( array $args ): array {
		$refund_id = (int) ( $args['refund_id'] ?? 0 );
		$refund    = wc_get_order( $refund_id );

		if ( ! $refund || 'shop_order_refund' !== $refund->get_type() ) {
			return $this->error( __( 'Refund not found.', 'smarto-smart-mcp' ) );
		}

		$refund->delete( true );

		return $this->success( array(
			'deleted'   => true,
			'refund_id' => $refund_id,
		) );
	}

	/**
	 * Format a refund for response.
	 *
	 * @param \WC_Order_Refund $refund Refund object.
	 * @return array
	 */
	private function format_refund( $refund ): array {
		return array(
			'id'     => $refund->get_id(),
			'amount' => $refund->get_amount(),
			'reason' => $refund->get_reason(),
			'date'   => $refund->get_date_created() ? $refund->get_date_created()->__toString() : '',
		);
	}

	/**
	 * Build wc_get_orders args.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function build_query( array $args ): array {
		$query_args = array(
			'limit'  => min( (int) ( $args['limit'] ?? 20 ), 100 ),
			'paged'  => max( 1, (int) ( $args['page'] ?? 1 ) ),
			'return' => 'objects',
		);

		if ( isset( $args['status'] ) && 'any' !== $args['status'] ) {
			$query_args['status'] = array( $args['status'] );
		}
		if ( isset( $args['customer_id'] ) ) {
			$query_args['customer_id'] = (int) $args['customer_id'];
		}
		if ( isset( $args['date_after'] ) ) {
			$query_args['date_created'] = '>' . sanitize_text_field( (string) $args['date_after'] );
		}
		if ( isset( $args['date_before'] ) ) {
			$query_args['date_created'] = ( isset( $query_args['date_created'] ) ? $query_args['date_created'] : '' ) . '<' . sanitize_text_field( (string) $args['date_before'] );
		}
		if ( isset( $args['orderby'] ) ) {
			$query_args['orderby'] = $args['orderby'];
		}
		if ( isset( $args['order'] ) ) {
			$query_args['order'] = strtoupper( $args['order'] );
		}

		return $query_args;
	}
}