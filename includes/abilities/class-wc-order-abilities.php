<?php
/**
 * WooCommerce order management MCP abilities.
 *
 * Registers tools for listing, retrieving, and updating WooCommerce orders
 * via MCP.
 *
 * @package ZehnMCP
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and implements the WooCommerce order abilities.
 *
 * @since 1.0.0
 */
class ZehnMCP_WC_Order_Abilities {

	/**
	 * Tracked ability names.
	 *
	 * @var string[]
	 */
	private $ability_names = array();

	/**
	 * Returns the ability names registered by this class.
	 *
	 * @since 1.0.0
	 *
	 * @return string[]
	 */
	public function get_ability_names(): array {
		return $this->ability_names;
	}

	/**
	 * Registers all WooCommerce order abilities.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		$this->register_list_orders();
		$this->register_get_order();
		$this->register_update_order();
	}

	/**
	 * Permission check for reading orders.
	 *
	 * @return bool
	 */
	public function check_read_permission(): bool {
		return current_user_can( 'manage_woocommerce' ) || current_user_can( 'edit_shop_orders' );
	}

	/**
	 * Permission check for editing a specific order.
	 *
	 * @param array|null $input The input data.
	 * @return bool
	 */
	public function check_edit_permission( $input = null ): bool {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'edit_shop_orders' ) ) {
			return false;
		}
		$order_id = absint( $input['order_id'] ?? 0 );
		if ( $order_id && ! current_user_can( 'edit_shop_order', $order_id ) ) {
			return false;
		}
		return true;
	}

	// -------------------------------------------------------------------------
	// list-orders
	// -------------------------------------------------------------------------

	public function register_list_orders(): void {
		$this->ability_names[] = 'zehnmcp/list-orders';

		ZehnMCP_register_ability(
			'zehnmcp/list-orders',
			array(
				'label'               => __( 'List Orders', 'zehnmcp' ),
				'description'         => __( 'Returns a list of WooCommerce orders. Supports filtering by status, customer, date range, and ordering.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_list_orders' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'status'      => array(
							'type'        => 'string',
							'enum'        => array( 'pending', 'processing', 'on-hold', 'completed', 'cancelled', 'refunded', 'failed', 'trash', 'any' ),
							'description' => __( 'Order status filter. Default: any.', 'zehnmcp' ),
						),
						'customer_id' => array(
							'type'        => 'integer',
							'description' => __( 'Filter by customer user ID.', 'zehnmcp' ),
						),
						'per_page'    => array(
							'type'        => 'integer',
							'description' => __( 'Results per page (1-100). Default: 20.', 'zehnmcp' ),
						),
						'page'        => array(
							'type'        => 'integer',
							'description' => __( 'Page number. Default: 1.', 'zehnmcp' ),
						),
						'date_after'  => array(
							'type'        => 'string',
							'description' => __( 'Return orders created after this date (ISO format, e.g. "2024-01-01").', 'zehnmcp' ),
						),
						'date_before' => array(
							'type'        => 'string',
							'description' => __( 'Return orders created before this date (ISO format, e.g. "2024-12-31").', 'zehnmcp' ),
						),
						'orderby'     => array(
							'type'        => 'string',
							'enum'        => array( 'date', 'ID', 'total' ),
							'description' => __( 'Order by field. Default: date.', 'zehnmcp' ),
						),
						'order'       => array(
							'type'        => 'string',
							'enum'        => array( 'ASC', 'DESC' ),
							'description' => __( 'Sort direction. Default: DESC.', 'zehnmcp' ),
						),
						'search'      => array(
							'type'        => 'string',
							'description' => __( 'Search by order number or customer info.', 'zehnmcp' ),
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'orders'      => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
						'total'       => array( 'type' => 'integer' ),
						'total_pages' => array( 'type' => 'integer' ),
					),
				),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_list_orders( $input ) {
		$status      = sanitize_text_field( $input['status'] ?? 'any' );
		$per_page    = min( max( absint( $input['per_page'] ?? 20 ), 1 ), 100 );
		$page        = max( absint( $input['page'] ?? 1 ), 1 );
		$orderby     = sanitize_key( $input['orderby'] ?? 'date' );
		$order       = strtoupper( sanitize_key( $input['order'] ?? 'DESC' ) );

		$args = array(
			'limit'    => $per_page,
			'page'     => $page,
			'orderby'  => $orderby,
			'order'    => in_array( $order, array( 'ASC', 'DESC' ), true ) ? $order : 'DESC',
			'return'   => 'objects',
			'paginate' => true,
		);

		if ( 'any' !== $status ) {
			$args['status'] = sanitize_text_field( $status );
		}

		if ( ! empty( $input['customer_id'] ) ) {
			$args['customer_id'] = absint( $input['customer_id'] );
		}

		if ( ! empty( $input['date_after'] ) ) {
			$args['date_created'] = '>' . sanitize_text_field( $input['date_after'] );
		}

		if ( ! empty( $input['date_before'] ) ) {
			// If both date_after and date_before are provided, use a range.
			if ( ! empty( $input['date_after'] ) ) {
				$args['date_created'] = sanitize_text_field( $input['date_after'] ) . '...' . sanitize_text_field( $input['date_before'] );
			} else {
				$args['date_created'] = '<' . sanitize_text_field( $input['date_before'] );
			}
		}

		if ( ! empty( $input['search'] ) ) {
			$args['s'] = sanitize_text_field( $input['search'] );
		}

		$result      = wc_get_orders( $args );
		$wc_orders   = $result->orders;
		$total       = (int) $result->total;
		$total_pages = (int) $result->max_num_pages;

		$orders = array();
		foreach ( $wc_orders as $order_obj ) {
			$date_created = $order_obj->get_date_created();
			$orders[] = array(
				'order_id'             => $order_obj->get_id(),
				'status'               => $order_obj->get_status(),
				'total'                => $order_obj->get_total(),
				'currency'             => $order_obj->get_currency(),
				'customer_id'          => $order_obj->get_customer_id(),
				'customer_name'        => trim( $order_obj->get_billing_first_name() . ' ' . $order_obj->get_billing_last_name() ),
				'customer_email'       => $order_obj->get_billing_email(),
				'date_created'         => $date_created ? $date_created->date( 'c' ) : '',
				'date_modified'        => $order_obj->get_date_modified() ? $order_obj->get_date_modified()->date( 'c' ) : '',
				'items_count'          => count( $order_obj->get_items() ),
				'payment_method_title' => $order_obj->get_payment_method_title(),
			);
		}

		return array(
			'orders'      => $orders,
			'total'       => $total,
			'total_pages' => $total_pages,
		);
	}

	// -------------------------------------------------------------------------
	// get-order
	// -------------------------------------------------------------------------

	public function register_get_order(): void {
		$this->ability_names[] = 'zehnmcp/get-order';

		ZehnMCP_register_ability(
			'zehnmcp/get-order',
			array(
				'label'               => __( 'Get Order', 'zehnmcp' ),
				'description'         => __( 'Returns full details of a single WooCommerce order including billing, shipping, line items, totals, payment info, and order notes.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_get_order' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'order_id' => array(
							'type'        => 'integer',
							'description' => __( 'The WooCommerce order ID.', 'zehnmcp' ),
						),
					),
					'required'   => array( 'order_id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'order' => array( 'type' => 'object' ),
					),
				),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_get_order( $input ) {
		$order_id = absint( $input['order_id'] ?? 0 );

		if ( ! $order_id ) {
			return new \WP_Error( 'missing_order_id', __( 'The order_id parameter is required.', 'zehnmcp' ) );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order || ! ( $order instanceof \WC_Order ) ) {
			return new \WP_Error( 'order_not_found', __( 'Order not found.', 'zehnmcp' ) );
		}

		// Line items.
		$line_items = array();
		foreach ( $order->get_items() as $item_id => $item ) {
			$product    = $item->get_product();
			$line_items[] = array(
				'item_id'    => $item_id,
				'product_id' => $item->get_product_id(),
				'name'       => $item->get_name(),
				'quantity'   => $item->get_quantity(),
				'total'      => $item->get_total(),
				'sku'        => $product ? $product->get_sku() : '',
			);
		}

		// Shipping lines.
		$shipping_lines = array();
		foreach ( $order->get_items( 'shipping' ) as $shipping_item ) {
			$shipping_lines[] = array(
				'method_title' => $shipping_item->get_method_title(),
				'method_id'    => $shipping_item->get_method_id(),
				'total'        => $shipping_item->get_total(),
			);
		}

		// Order notes (customer-visible notes from comments).
		$raw_notes    = wc_get_order_notes( array( 'order_id' => $order_id ) );
		$order_notes  = array();
		foreach ( $raw_notes as $note ) {
			$order_notes[] = array(
				'note_id'            => $note->id,
				'note'               => $note->content,
				'date_created'       => $note->date_created->date( 'c' ),
				'customer_note'      => (bool) $note->customer_note,
				'added_by'           => $note->added_by,
			);
		}

		// Date helpers.
		$date_created   = $order->get_date_created();
		$date_modified  = $order->get_date_modified();
		$date_completed = $order->get_date_completed();
		$date_paid      = $order->get_date_paid();

		// Raw meta data.
		$meta_data = array();
		foreach ( $order->get_meta_data() as $meta ) {
			$data = $meta->get_data();
			$meta_data[ $data['key'] ] = $data['value'];
		}

		return array(
			'order' => array(
				'order_id'             => $order->get_id(),
				'status'               => $order->get_status(),
				'total'                => $order->get_total(),
				'subtotal'             => $order->get_subtotal(),
				'shipping_total'       => $order->get_shipping_total(),
				'tax_total'            => $order->get_total_tax(),
				'discount_total'       => $order->get_discount_total(),
				'currency'             => $order->get_currency(),
				'customer_id'          => $order->get_customer_id(),
				'billing'              => array(
					'first_name' => $order->get_billing_first_name(),
					'last_name'  => $order->get_billing_last_name(),
					'company'    => $order->get_billing_company(),
					'address_1'  => $order->get_billing_address_1(),
					'address_2'  => $order->get_billing_address_2(),
					'city'       => $order->get_billing_city(),
					'state'      => $order->get_billing_state(),
					'postcode'   => $order->get_billing_postcode(),
					'country'    => $order->get_billing_country(),
					'email'      => $order->get_billing_email(),
					'phone'      => $order->get_billing_phone(),
				),
				'shipping'             => array(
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
				'line_items'           => $line_items,
				'shipping_lines'       => $shipping_lines,
				'payment_method'       => $order->get_payment_method(),
				'payment_method_title' => $order->get_payment_method_title(),
				'transaction_id'       => $order->get_transaction_id(),
				'date_created'         => $date_created ? $date_created->date( 'c' ) : '',
				'date_modified'        => $date_modified ? $date_modified->date( 'c' ) : '',
				'date_completed'       => $date_completed ? $date_completed->date( 'c' ) : '',
				'date_paid'            => $date_paid ? $date_paid->date( 'c' ) : '',
				'customer_note'        => $order->get_customer_note(),
				'order_notes'          => $order_notes,
				'meta_data'            => $meta_data,
			),
		);
	}

	// -------------------------------------------------------------------------
	// update-order
	// -------------------------------------------------------------------------

	public function register_update_order(): void {
		$this->ability_names[] = 'zehnmcp/update-order';

		ZehnMCP_register_ability(
			'zehnmcp/update-order',
			array(
				'label'               => __( 'Update Order', 'zehnmcp' ),
				'description'         => __( 'Updates a WooCommerce order status, customer note, or adds an internal or customer-facing order note.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_update_order' ),
				'permission_callback' => array( $this, 'check_edit_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'order_id'           => array(
							'type'        => 'integer',
							'description' => __( 'The WooCommerce order ID to update.', 'zehnmcp' ),
						),
						'status'             => array(
							'type'        => 'string',
							'enum'        => array( 'pending', 'processing', 'on-hold', 'completed', 'cancelled', 'refunded', 'failed' ),
							'description' => __( 'New order status.', 'zehnmcp' ),
						),
						'customer_note'      => array(
							'type'        => 'string',
							'description' => __( 'Update the customer-facing order note stored on the order.', 'zehnmcp' ),
						),
						'add_note'           => array(
							'type'        => 'string',
							'description' => __( 'Add an internal order note (not visible to customer).', 'zehnmcp' ),
						),
						'add_customer_note'  => array(
							'type'        => 'string',
							'description' => __( 'Add an order note visible to the customer.', 'zehnmcp' ),
						),
					),
					'required'   => array( 'order_id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'success'    => array( 'type' => 'boolean' ),
						'order_id'   => array( 'type' => 'integer' ),
						'new_status' => array( 'type' => 'string' ),
					),
				),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_update_order( $input ) {
		$order_id = absint( $input['order_id'] ?? 0 );

		if ( ! $order_id ) {
			return new \WP_Error( 'missing_order_id', __( 'The order_id parameter is required.', 'zehnmcp' ) );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order || ! ( $order instanceof \WC_Order ) ) {
			return new \WP_Error( 'order_not_found', __( 'Order not found.', 'zehnmcp' ) );
		}

		// Apply status change if provided.
		if ( isset( $input['status'] ) ) {
			$allowed_statuses = array( 'pending', 'processing', 'on-hold', 'completed', 'cancelled', 'refunded', 'failed' );
			$status = sanitize_key( $input['status'] );
			if ( ! in_array( $status, $allowed_statuses, true ) ) {
				return new \WP_Error( 'invalid_status', __( 'Invalid order status provided.', 'zehnmcp' ) );
			}
			$order->set_status( $status );
		}

		// Update customer note field if provided.
		if ( isset( $input['customer_note'] ) ) {
			$order->set_customer_note( sanitize_textarea_field( $input['customer_note'] ) );
		}

		// Save status and customer_note changes before adding notes.
		$order->save();

		// Add an internal note (not visible to customer).
		if ( ! empty( $input['add_note'] ) ) {
			$order->add_order_note( sanitize_textarea_field( $input['add_note'] ), false );
		}

		// Add a customer-visible note.
		if ( ! empty( $input['add_customer_note'] ) ) {
			$order->add_order_note( sanitize_textarea_field( $input['add_customer_note'] ), true );
		}

		return array(
			'success'    => true,
			'order_id'   => $order_id,
			'new_status' => $order->get_status(),
		);
	}
}
