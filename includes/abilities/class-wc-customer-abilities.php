<?php
/**
 * WooCommerce customer MCP abilities.
 *
 * Registers tools for reading WooCommerce customer data via MCP.
 * Requires WooCommerce to be active and the current user to have both
 * manage_woocommerce and list_users capabilities.
 *
 * @package ZehnMCP
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and implements the WooCommerce customer abilities.
 *
 * @since 1.0.0
 */
class ZehnMCP_WC_Customer_Abilities {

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
	 * Registers all WooCommerce customer abilities.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		$this->register_list_customers();
		$this->register_get_customer();
	}

	/**
	 * Permission check for WooCommerce customer operations.
	 *
	 * @return bool
	 */
	public function check_permission(): bool {
		return current_user_can( 'manage_woocommerce' ) && current_user_can( 'list_users' );
	}

	// -------------------------------------------------------------------------
	// list-customers
	// -------------------------------------------------------------------------

	private function register_list_customers(): void {
		$this->ability_names[] = 'zehnmcp/list-customers';

		ZehnMCP_register_ability(
			'zehnmcp/list-customers',
			array(
				'label'               => __( 'List Customers', 'zehnmcp' ),
				'description'         => __( 'Returns a paginated list of WooCommerce customers. Supports searching by name or email, ordering, and filtering by WordPress role.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_list_customers' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'per_page' => array(
							'type'        => 'integer',
							'description' => __( 'Results per page (1-100). Default: 20.', 'zehnmcp' ),
						),
						'page'     => array(
							'type'        => 'integer',
							'description' => __( 'Page number. Default: 1.', 'zehnmcp' ),
						),
						'search'   => array(
							'type'        => 'string',
							'description' => __( 'Search by name or email address.', 'zehnmcp' ),
						),
						'orderby'  => array(
							'type'        => 'string',
							'enum'        => array( 'registered', 'name', 'email', 'orders', 'spend' ),
							'description' => __( 'Order by field. Default: registered.', 'zehnmcp' ),
						),
						'order'    => array(
							'type'        => 'string',
							'enum'        => array( 'ASC', 'DESC' ),
							'description' => __( 'Sort direction. Default: DESC.', 'zehnmcp' ),
						),
						'role'     => array(
							'type'        => 'string',
							'description' => __( 'WordPress role to filter by. Default: customer.', 'zehnmcp' ),
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'customers'   => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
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

	public function execute_list_customers( $input ) {
		$per_page = min( max( absint( $input['per_page'] ?? 20 ), 1 ), 100 );
		$page     = max( absint( $input['page'] ?? 1 ), 1 );
		$orderby  = sanitize_key( $input['orderby'] ?? 'registered' );
		$order    = strtoupper( sanitize_key( $input['order'] ?? 'DESC' ) );
		$order    = in_array( $order, array( 'ASC', 'DESC' ), true ) ? $order : 'DESC';
		$role     = sanitize_key( $input['role'] ?? 'customer' );

		// Map the orderby aliases to WP_User_Query-compatible values.
		// Note: 'orders' and 'spend' are advertised in the schema but WP_User_Query does
		// not support WooCommerce-specific ordering natively. They fall back to 'registered'
		// to avoid errors; callers should not rely on order accuracy for these two values.
		// Any unknown orderby value also falls back to 'registered' via the null-coalesce default.
		$orderby_map = array(
			'registered' => 'registered',
			'name'       => 'display_name',
			'email'      => 'user_email',
			'orders'     => 'registered', // WP_User_Query does not support WC order-count ordering.
			'spend'      => 'registered', // WP_User_Query does not support WC total-spend ordering.
		);
		$wp_orderby = $orderby_map[ $orderby ] ?? 'registered';

		$args = array(
			'role'    => $role,
			'number'  => $per_page,
			'paged'   => $page,
			'orderby' => $wp_orderby,
			'order'   => $order,
		);

		if ( ! empty( $input['search'] ) ) {
			$args['search']         = '*' . sanitize_text_field( (string) ( $input['search'] ?? '' ) ) . '*';
			$args['search_columns'] = array( 'user_login', 'user_email', 'display_name', 'user_nicename' );
		}

		$user_query = new \WP_User_Query( $args );
		$users      = $user_query->get_results();
		$total      = (int) $user_query->get_total();
		$total_pages = $per_page > 0 ? (int) ceil( $total / $per_page ) : 1;

		// Only load WC_Customer data (order count / spend) when the page is small
		// enough that the extra queries are acceptable.
		$load_wc_data = $per_page <= 20;

		$customers = array();
		foreach ( $users as $user ) {
			$orders_count = 0;
			$total_spent  = '0.00';

			if ( $load_wc_data && class_exists( 'WC_Customer' ) ) {
				try {
					$customer     = new \WC_Customer( $user->ID );
					$orders_count = (int) $customer->get_order_count();
					$total_spent  = (string) $customer->get_total_spent();
				} catch ( \Exception $e ) {
					// Silently fall back to defaults if WC_Customer cannot be loaded.
				}
			}

			$customers[] = array(
				'customer_id'     => $user->ID,
				'username'        => $user->user_login,
				'email'           => $user->user_email,
				'first_name'      => $user->first_name,
				'last_name'       => $user->last_name,
				'date_registered' => $user->user_registered,
				'orders_count'    => $orders_count,
				'total_spent'     => $total_spent,
				'avatar_url'      => get_avatar_url( $user->ID ),
			);
		}

		return array(
			'customers'   => $customers,
			'total'       => $total,
			'total_pages' => $total_pages,
		);
	}

	// -------------------------------------------------------------------------
	// get-customer
	// -------------------------------------------------------------------------

	private function register_get_customer(): void {
		$this->ability_names[] = 'zehnmcp/get-customer';

		ZehnMCP_register_ability(
			'zehnmcp/get-customer',
			array(
				'label'               => __( 'Get Customer', 'zehnmcp' ),
				'description'         => __( 'Returns full WooCommerce customer details for a single user, including billing/shipping addresses, order statistics, and last order information.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_get_customer' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'customer_id' => array(
							'type'        => 'integer',
							'description' => __( 'The WordPress user ID of the customer.', 'zehnmcp' ),
						),
					),
					'required'   => array( 'customer_id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'customer' => array( 'type' => 'object' ),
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

	public function execute_get_customer( $input ) {
		$customer_id = absint( $input['customer_id'] ?? 0 );

		if ( ! $customer_id ) {
			return new \WP_Error( 'missing_customer_id', __( 'The customer_id parameter is required.', 'zehnmcp' ) );
		}

		$user = get_userdata( $customer_id );
		if ( ! $user ) {
			return new \WP_Error( 'customer_not_found', __( 'Customer not found.', 'zehnmcp' ) );
		}

		if ( ! class_exists( 'WC_Customer' ) ) {
			return new \WP_Error( 'woocommerce_not_active', __( 'WooCommerce is not active.', 'zehnmcp' ) );
		}

		try {
			$customer = new \WC_Customer( $customer_id );
		} catch ( \Exception $e ) {
			return new \WP_Error( 'customer_load_failed', __( 'Failed to load WooCommerce customer data.', 'zehnmcp' ) );
		}

		// Last order details.
		$last_order_id   = '';
		$last_order_date = '';
		$last_order      = $customer->get_last_order();
		if ( $last_order ) {
			$last_order_id   = $last_order->get_id();
			$last_order_date = $last_order->get_date_created() ? $last_order->get_date_created()->date( 'Y-m-d H:i:s' ) : '';
		}

		// User roles.
		$role = ! empty( $user->roles ) ? implode( ', ', $user->roles ) : '';

		return array(
			'customer' => array(
				'customer_id'     => $user->ID,
				'username'        => $user->user_login,
				'email'           => $user->user_email,
				'first_name'      => $user->first_name,
				'last_name'       => $user->last_name,
				'date_registered' => $user->user_registered,
				'role'            => $role,
				'billing'         => array(
					'first_name' => $customer->get_billing_first_name(),
					'last_name'  => $customer->get_billing_last_name(),
					'company'    => $customer->get_billing_company(),
					'address_1'  => $customer->get_billing_address_1(),
					'address_2'  => $customer->get_billing_address_2(),
					'city'       => $customer->get_billing_city(),
					'state'      => $customer->get_billing_state(),
					'postcode'   => $customer->get_billing_postcode(),
					'country'    => $customer->get_billing_country(),
					'phone'      => $customer->get_billing_phone(),
					'email'      => $customer->get_billing_email(),
				),
				'shipping'        => array(
					'first_name' => $customer->get_shipping_first_name(),
					'last_name'  => $customer->get_shipping_last_name(),
					'company'    => $customer->get_shipping_company(),
					'address_1'  => $customer->get_shipping_address_1(),
					'address_2'  => $customer->get_shipping_address_2(),
					'city'       => $customer->get_shipping_city(),
					'state'      => $customer->get_shipping_state(),
					'postcode'   => $customer->get_shipping_postcode(),
					'country'    => $customer->get_shipping_country(),
				),
				'orders_count'    => (int) $customer->get_order_count(),
				'total_spent'     => (string) $customer->get_total_spent(),
				'last_order_id'   => $last_order_id,
				'last_order_date' => $last_order_date,
				'avatar_url'      => get_avatar_url( $user->ID ),
			),
		);
	}
}
