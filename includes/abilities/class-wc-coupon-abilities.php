<?php
/**
 * WooCommerce coupon management MCP abilities.
 *
 * Registers tools for managing WooCommerce coupons via MCP.
 *
 * @package ZehnMCP
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and implements the WooCommerce coupon abilities.
 *
 * @since 1.0.0
 */
class ZehnMCP_WC_Coupon_Abilities {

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
	 * Registers all WooCommerce coupon abilities.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		$this->register_list_coupons();
		$this->register_create_coupon();
		$this->register_update_coupon();
		$this->register_delete_coupon();
	}

	/**
	 * Permission check for all coupon operations.
	 *
	 * @return bool
	 */
	public function check_permission(): bool {
		return current_user_can( 'manage_woocommerce' );
	}

	// -------------------------------------------------------------------------
	// list-coupons
	// -------------------------------------------------------------------------

	private function register_list_coupons(): void {
		$this->ability_names[] = 'zehnmcp/list-coupons';

		ZehnMCP_register_ability(
			'zehnmcp/list-coupons',
			array(
				'label'               => __( 'List Coupons', 'zehnmcp' ),
				'description'         => __( 'Returns a paginated list of WooCommerce coupons. Supports filtering by code, discount type, and ordering.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_list_coupons' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'per_page'      => array(
							'type'        => 'integer',
							'description' => __( 'Results per page (1-100). Default: 20.', 'zehnmcp' ),
						),
						'page'          => array(
							'type'        => 'integer',
							'description' => __( 'Page number. Default: 1.', 'zehnmcp' ),
						),
						'search'        => array(
							'type'        => 'string',
							'description' => __( 'Search by coupon code.', 'zehnmcp' ),
						),
						'discount_type' => array(
							'type'        => 'string',
							'enum'        => array( 'percent', 'fixed_cart', 'fixed_product' ),
							'description' => __( 'Filter by discount type.', 'zehnmcp' ),
						),
						'orderby'       => array(
							'type'        => 'string',
							'enum'        => array( 'date', 'code', 'discount_type', 'amount' ),
							'description' => __( 'Order by field. Default: date.', 'zehnmcp' ),
						),
						'order'         => array(
							'type'        => 'string',
							'enum'        => array( 'ASC', 'DESC' ),
							'description' => __( 'Sort direction. Default: DESC.', 'zehnmcp' ),
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'coupons'     => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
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

	public function execute_list_coupons( $input ) {
		$per_page = min( max( absint( $input['per_page'] ?? 20 ), 1 ), 100 );
		$page     = max( absint( $input['page'] ?? 1 ), 1 );
		$orderby  = sanitize_key( $input['orderby'] ?? 'date' );
		$order    = strtoupper( sanitize_key( $input['order'] ?? 'DESC' ) );
		$order    = in_array( $order, array( 'ASC', 'DESC' ), true ) ? $order : 'DESC';

		// Map orderby to WP_Query compatible values.
		$orderby_map = array(
			'date'          => 'date',
			'code'          => 'title',
			'discount_type' => 'meta_value',
			'amount'        => 'meta_value_num',
		);
		$wp_orderby = $orderby_map[ $orderby ] ?? 'date';

		$args = array(
			'post_type'      => 'shop_coupon',
			'post_status'    => 'publish',
			'posts_per_page' => $per_page,
			'paged'          => $page,
			'orderby'        => $wp_orderby,
			'order'          => $order,
		);

		if ( in_array( $orderby, array( 'discount_type', 'amount' ), true ) ) {
			$args['meta_key'] = ( 'discount_type' === $orderby ) ? 'discount_type' : 'coupon_amount';
		}

		if ( ! empty( $input['search'] ) ) {
			$args['s'] = sanitize_text_field( $input['search'] );
		}

		if ( ! empty( $input['discount_type'] ) ) {
			$args['meta_query'] = array(
				array(
					'key'     => 'discount_type',
					'value'   => sanitize_key( $input['discount_type'] ),
					'compare' => '=',
				),
			);
		}

		$query   = new \WP_Query( $args );
		$coupons = array();

		foreach ( $query->posts as $post ) {
			$coupon    = new \WC_Coupon( $post->ID );
			$coupons[] = array(
				'coupon_id'     => $post->ID,
				'code'          => $coupon->get_code(),
				'discount_type' => $coupon->get_discount_type(),
				'amount'        => $coupon->get_amount(),
				'expiry_date'   => $coupon->get_date_expires() ? $coupon->get_date_expires()->date( 'Y-m-d' ) : '',
				'usage_count'   => $coupon->get_usage_count(),
				'usage_limit'   => $coupon->get_usage_limit(),
				'free_shipping' => $coupon->get_free_shipping(),
				'individual_use' => $coupon->get_individual_use(),
				'date_created'  => $post->post_date,
			);
		}

		return array(
			'coupons'     => $coupons,
			'total'       => (int) $query->found_posts,
			'total_pages' => (int) $query->max_num_pages,
		);
	}

	// -------------------------------------------------------------------------
	// create-coupon
	// -------------------------------------------------------------------------

	private function register_create_coupon(): void {
		$this->ability_names[] = 'zehnmcp/create-coupon';

		ZehnMCP_register_ability(
			'zehnmcp/create-coupon',
			array(
				'label'               => __( 'Create Coupon', 'zehnmcp' ),
				'description'         => __( 'Creates a new WooCommerce coupon with discount type, amount, restrictions, and usage limits.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_create_coupon' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'code'                        => array(
							'type'        => 'string',
							'description' => __( 'Coupon code. Will be uppercased and sanitized.', 'zehnmcp' ),
						),
						'discount_type'               => array(
							'type'        => 'string',
							'enum'        => array( 'percent', 'fixed_cart', 'fixed_product' ),
							'description' => __( 'Type of discount: percent, fixed_cart, or fixed_product.', 'zehnmcp' ),
						),
						'amount'                      => array(
							'type'        => 'string',
							'description' => __( 'Discount amount, e.g. "10" or "10.00".', 'zehnmcp' ),
						),
						'expiry_date'                 => array(
							'type'        => 'string',
							'description' => __( 'Expiry date in Y-m-d format. Optional.', 'zehnmcp' ),
						),
						'usage_limit'                 => array(
							'type'        => 'integer',
							'description' => __( 'Maximum total uses. Optional.', 'zehnmcp' ),
						),
						'usage_limit_per_user'        => array(
							'type'        => 'integer',
							'description' => __( 'Maximum uses per customer. Optional.', 'zehnmcp' ),
						),
						'minimum_amount'              => array(
							'type'        => 'string',
							'description' => __( 'Minimum order amount required to use coupon. Optional.', 'zehnmcp' ),
						),
						'maximum_amount'              => array(
							'type'        => 'string',
							'description' => __( 'Maximum order amount allowed to use coupon. Optional.', 'zehnmcp' ),
						),
						'individual_use'              => array(
							'type'        => 'boolean',
							'description' => __( 'If true, coupon cannot be used with other coupons. Default: false.', 'zehnmcp' ),
						),
						'exclude_sale_items'          => array(
							'type'        => 'boolean',
							'description' => __( 'If true, coupon will not apply to sale items. Default: false.', 'zehnmcp' ),
						),
						'free_shipping'               => array(
							'type'        => 'boolean',
							'description' => __( 'If true, grants free shipping. Default: false.', 'zehnmcp' ),
						),
						'product_ids'                 => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => __( 'Product IDs the coupon applies to. Optional.', 'zehnmcp' ),
						),
						'excluded_product_ids'        => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => __( 'Product IDs excluded from the coupon. Optional.', 'zehnmcp' ),
						),
						'product_categories'          => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => __( 'Product category term IDs the coupon applies to. Optional.', 'zehnmcp' ),
						),
						'excluded_product_categories' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => __( 'Product category term IDs excluded from the coupon. Optional.', 'zehnmcp' ),
						),
						'email_restrictions'          => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => __( 'List of allowed email addresses. Optional.', 'zehnmcp' ),
						),
						'description'                 => array(
							'type'        => 'string',
							'description' => __( 'Coupon description. Optional.', 'zehnmcp' ),
						),
					),
					'required'   => array( 'code', 'discount_type', 'amount' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'coupon_id'     => array( 'type' => 'integer' ),
						'code'          => array( 'type' => 'string' ),
						'discount_type' => array( 'type' => 'string' ),
						'amount'        => array( 'type' => 'string' ),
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

	public function execute_create_coupon( $input ) {
		$code = wc_sanitize_coupon_code( $input['code'] ?? '' );
		if ( empty( $code ) ) {
			return new \WP_Error( 'invalid_coupon_code', __( 'Invalid coupon code.', 'zehnmcp' ) );
		}

		$allowed_discount_types = array( 'percent', 'fixed_cart', 'fixed_product' );
		$discount_type = sanitize_key( $input['discount_type'] );
		if ( ! in_array( $discount_type, $allowed_discount_types, true ) ) {
			return new \WP_Error( 'invalid_discount_type', __( 'discount_type must be one of: percent, fixed_cart, fixed_product.', 'zehnmcp' ) );
		}

		$amount = $input['amount'] ?? '';
		if ( ! is_numeric( $amount ) || (float) $amount < 0 ) {
			return new \WP_Error( 'invalid_amount', __( 'Amount must be a valid non-negative number.', 'zehnmcp' ) );
		}

		// Check the code is not already in use.
		$existing_id = wc_get_coupon_id_by_code( $code );
		if ( $existing_id ) {
			return new \WP_Error( 'coupon_code_exists', __( 'A coupon with this code already exists.', 'zehnmcp' ) );
		}

		$coupon = new \WC_Coupon();
		$coupon->set_code( $code );
		$coupon->set_discount_type( $discount_type );
		$coupon->set_amount( $amount );

		if ( ! empty( $input['expiry_date'] ) ) {
			$expiry = sanitize_text_field( $input['expiry_date'] );
			$parsed = \DateTime::createFromFormat( 'Y-m-d', $expiry );
			if ( ! $parsed || $parsed->format( 'Y-m-d' ) !== $expiry ) {
				return new \WP_Error( 'invalid_expiry_date', __( 'Expiry date must be in Y-m-d format (e.g. 2025-12-31).', 'zehnmcp' ) );
			}
			$coupon->set_date_expires( strtotime( $expiry ) );
		}
		if ( isset( $input['usage_limit'] ) ) {
			$coupon->set_usage_limit( absint( $input['usage_limit'] ) );
		}
		if ( isset( $input['usage_limit_per_user'] ) ) {
			$coupon->set_usage_limit_per_user( absint( $input['usage_limit_per_user'] ) );
		}
		if ( ! empty( $input['minimum_amount'] ) ) {
			$coupon->set_minimum_amount( sanitize_text_field( $input['minimum_amount'] ) );
		}
		if ( ! empty( $input['maximum_amount'] ) ) {
			$coupon->set_maximum_amount( sanitize_text_field( $input['maximum_amount'] ) );
		}
		if ( isset( $input['individual_use'] ) ) {
			$coupon->set_individual_use( (bool) $input['individual_use'] );
		}
		if ( isset( $input['exclude_sale_items'] ) ) {
			$coupon->set_exclude_sale_items( (bool) $input['exclude_sale_items'] );
		}
		if ( isset( $input['free_shipping'] ) ) {
			$coupon->set_free_shipping( (bool) $input['free_shipping'] );
		}
		if ( ! empty( $input['product_ids'] ) && is_array( $input['product_ids'] ) ) {
			$coupon->set_product_ids( array_map( 'absint', $input['product_ids'] ) );
		}
		if ( ! empty( $input['excluded_product_ids'] ) && is_array( $input['excluded_product_ids'] ) ) {
			$coupon->set_excluded_product_ids( array_map( 'absint', $input['excluded_product_ids'] ) );
		}
		if ( ! empty( $input['product_categories'] ) && is_array( $input['product_categories'] ) ) {
			$coupon->set_product_categories( array_map( 'absint', $input['product_categories'] ) );
		}
		if ( ! empty( $input['excluded_product_categories'] ) && is_array( $input['excluded_product_categories'] ) ) {
			$coupon->set_excluded_product_categories( array_map( 'absint', $input['excluded_product_categories'] ) );
		}
		if ( ! empty( $input['email_restrictions'] ) && is_array( $input['email_restrictions'] ) ) {
			$coupon->set_email_restrictions( array_map( 'sanitize_email', $input['email_restrictions'] ) );
		}
		if ( ! empty( $input['description'] ) ) {
			$coupon->set_description( sanitize_textarea_field( $input['description'] ) );
		}

		$coupon_id = $coupon->save();

		if ( ! $coupon_id ) {
			return new \WP_Error( 'coupon_create_failed', __( 'Failed to create coupon.', 'zehnmcp' ) );
		}

		return array(
			'coupon_id'     => $coupon_id,
			'code'          => $coupon->get_code(),
			'discount_type' => $coupon->get_discount_type(),
			'amount'        => $coupon->get_amount(),
		);
	}

	// -------------------------------------------------------------------------
	// update-coupon
	// -------------------------------------------------------------------------

	private function register_update_coupon(): void {
		$this->ability_names[] = 'zehnmcp/update-coupon';

		ZehnMCP_register_ability(
			'zehnmcp/update-coupon',
			array(
				'label'               => __( 'Update Coupon', 'zehnmcp' ),
				'description'         => __( 'Updates an existing WooCommerce coupon. Only provided fields are changed; other fields remain untouched.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_update_coupon' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'coupon_id'                   => array(
							'type'        => 'integer',
							'description' => __( 'The coupon ID to update.', 'zehnmcp' ),
						),
						'code'                        => array(
							'type'        => 'string',
							'description' => __( 'New coupon code. Will be uppercased and sanitized.', 'zehnmcp' ),
						),
						'discount_type'               => array(
							'type'        => 'string',
							'enum'        => array( 'percent', 'fixed_cart', 'fixed_product' ),
							'description' => __( 'New discount type.', 'zehnmcp' ),
						),
						'amount'                      => array(
							'type'        => 'string',
							'description' => __( 'New discount amount.', 'zehnmcp' ),
						),
						'expiry_date'                 => array(
							'type'        => 'string',
							'description' => __( 'New expiry date in Y-m-d format.', 'zehnmcp' ),
						),
						'usage_limit'                 => array(
							'type'        => 'integer',
							'description' => __( 'New maximum total uses.', 'zehnmcp' ),
						),
						'usage_limit_per_user'        => array(
							'type'        => 'integer',
							'description' => __( 'New maximum uses per customer.', 'zehnmcp' ),
						),
						'minimum_amount'              => array(
							'type'        => 'string',
							'description' => __( 'New minimum order amount.', 'zehnmcp' ),
						),
						'maximum_amount'              => array(
							'type'        => 'string',
							'description' => __( 'New maximum order amount.', 'zehnmcp' ),
						),
						'individual_use'              => array(
							'type'        => 'boolean',
							'description' => __( 'Whether coupon can be used with other coupons.', 'zehnmcp' ),
						),
						'exclude_sale_items'          => array(
							'type'        => 'boolean',
							'description' => __( 'Whether to exclude sale items.', 'zehnmcp' ),
						),
						'free_shipping'               => array(
							'type'        => 'boolean',
							'description' => __( 'Whether to grant free shipping.', 'zehnmcp' ),
						),
						'product_ids'                 => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => __( 'New list of product IDs the coupon applies to.', 'zehnmcp' ),
						),
						'excluded_product_ids'        => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => __( 'New list of excluded product IDs.', 'zehnmcp' ),
						),
						'product_categories'          => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => __( 'New list of product category term IDs.', 'zehnmcp' ),
						),
						'excluded_product_categories' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => __( 'New list of excluded product category term IDs.', 'zehnmcp' ),
						),
						'email_restrictions'          => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => __( 'New list of allowed email addresses.', 'zehnmcp' ),
						),
						'description'                 => array(
							'type'        => 'string',
							'description' => __( 'New coupon description.', 'zehnmcp' ),
						),
					),
					'required'   => array( 'coupon_id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'success'   => array( 'type' => 'boolean' ),
						'coupon_id' => array( 'type' => 'integer' ),
					),
				),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => true,
					),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_update_coupon( $input ) {
		$coupon_id = absint( $input['coupon_id'] ?? 0 );
		if ( ! $coupon_id ) {
			return new \WP_Error( 'missing_coupon_id', __( 'The coupon_id parameter is required.', 'zehnmcp' ) );
		}

		$coupon = new \WC_Coupon( $coupon_id );
		if ( ! $coupon->get_id() ) {
			return new \WP_Error( 'coupon_not_found', __( 'Coupon not found.', 'zehnmcp' ) );
		}

		if ( isset( $input['code'] ) ) {
			$new_code = wc_sanitize_coupon_code( $input['code'] );
			if ( empty( $new_code ) ) {
				return new \WP_Error( 'invalid_coupon_code', __( 'Invalid coupon code.', 'zehnmcp' ) );
			}
			$existing_id = wc_get_coupon_id_by_code( $new_code );
			if ( $existing_id && $existing_id !== $coupon_id ) {
				return new \WP_Error( 'coupon_code_exists', __( 'A coupon with this code already exists.', 'zehnmcp' ) );
			}
			$coupon->set_code( $new_code );
		}
		if ( isset( $input['discount_type'] ) ) {
			$allowed_discount_types = array( 'percent', 'fixed_cart', 'fixed_product' );
			$discount_type = sanitize_key( $input['discount_type'] );
			if ( ! in_array( $discount_type, $allowed_discount_types, true ) ) {
				return new \WP_Error( 'invalid_discount_type', __( 'discount_type must be one of: percent, fixed_cart, fixed_product.', 'zehnmcp' ) );
			}
			$coupon->set_discount_type( $discount_type );
		}
		if ( isset( $input['amount'] ) ) {
			$amount = $input['amount'] ?? '';
			if ( ! is_numeric( $amount ) || (float) $amount < 0 ) {
				return new \WP_Error( 'invalid_amount', __( 'Amount must be a valid non-negative number.', 'zehnmcp' ) );
			}
			$coupon->set_amount( $amount );
		}
		if ( isset( $input['expiry_date'] ) ) {
			if ( ! empty( $input['expiry_date'] ) ) {
				$expiry = sanitize_text_field( $input['expiry_date'] );
				$parsed = \DateTime::createFromFormat( 'Y-m-d', $expiry );
				if ( ! $parsed || $parsed->format( 'Y-m-d' ) !== $expiry ) {
					return new \WP_Error( 'invalid_expiry_date', __( 'Expiry date must be in Y-m-d format (e.g. 2025-12-31).', 'zehnmcp' ) );
				}
				$coupon->set_date_expires( strtotime( $expiry ) );
			} else {
				$coupon->set_date_expires( 0 );
			}
		}
		if ( isset( $input['usage_limit'] ) ) {
			$coupon->set_usage_limit( absint( $input['usage_limit'] ) );
		}
		if ( isset( $input['usage_limit_per_user'] ) ) {
			$coupon->set_usage_limit_per_user( absint( $input['usage_limit_per_user'] ) );
		}
		if ( isset( $input['minimum_amount'] ) ) {
			$coupon->set_minimum_amount( sanitize_text_field( $input['minimum_amount'] ) );
		}
		if ( isset( $input['maximum_amount'] ) ) {
			$coupon->set_maximum_amount( sanitize_text_field( $input['maximum_amount'] ) );
		}
		if ( isset( $input['individual_use'] ) ) {
			$coupon->set_individual_use( (bool) $input['individual_use'] );
		}
		if ( isset( $input['exclude_sale_items'] ) ) {
			$coupon->set_exclude_sale_items( (bool) $input['exclude_sale_items'] );
		}
		if ( isset( $input['free_shipping'] ) ) {
			$coupon->set_free_shipping( (bool) $input['free_shipping'] );
		}
		if ( isset( $input['product_ids'] ) && is_array( $input['product_ids'] ) ) {
			$coupon->set_product_ids( array_map( 'absint', $input['product_ids'] ) );
		}
		if ( isset( $input['excluded_product_ids'] ) && is_array( $input['excluded_product_ids'] ) ) {
			$coupon->set_excluded_product_ids( array_map( 'absint', $input['excluded_product_ids'] ) );
		}
		if ( isset( $input['product_categories'] ) && is_array( $input['product_categories'] ) ) {
			$coupon->set_product_categories( array_map( 'absint', $input['product_categories'] ) );
		}
		if ( isset( $input['excluded_product_categories'] ) && is_array( $input['excluded_product_categories'] ) ) {
			$coupon->set_excluded_product_categories( array_map( 'absint', $input['excluded_product_categories'] ) );
		}
		if ( isset( $input['email_restrictions'] ) && is_array( $input['email_restrictions'] ) ) {
			$coupon->set_email_restrictions( array_map( 'sanitize_email', $input['email_restrictions'] ) );
		}
		if ( isset( $input['description'] ) ) {
			$coupon->set_description( sanitize_textarea_field( $input['description'] ) );
		}

		$saved_id = $coupon->save();

		if ( ! $saved_id ) {
			return new \WP_Error( 'coupon_update_failed', __( 'Failed to update coupon.', 'zehnmcp' ) );
		}

		return array(
			'success'   => true,
			'coupon_id' => $coupon_id,
		);
	}

	// -------------------------------------------------------------------------
	// delete-coupon
	// -------------------------------------------------------------------------

	private function register_delete_coupon(): void {
		$this->ability_names[] = 'zehnmcp/delete-coupon';

		ZehnMCP_register_ability(
			'zehnmcp/delete-coupon',
			array(
				'label'               => __( 'Delete Coupon', 'zehnmcp' ),
				'description'         => __( 'Moves a WooCommerce coupon to trash or permanently deletes it.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_delete_coupon' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'coupon_id' => array(
							'type'        => 'integer',
							'description' => __( 'The coupon ID to delete.', 'zehnmcp' ),
						),
						'force'     => array(
							'type'        => 'boolean',
							'description' => __( 'If true, permanently deletes instead of trashing. Default: false.', 'zehnmcp' ),
						),
					),
					'required' => array( 'coupon_id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'success'   => array( 'type' => 'boolean' ),
						'coupon_id' => array( 'type' => 'integer' ),
						'action'    => array( 'type' => 'string' ),
					),
				),
				'meta' => array(
					'annotations'  => array( 'readonly' => false, 'destructive' => true, 'idempotent' => true ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_delete_coupon( $input ) {
		$coupon_id = absint( $input['coupon_id'] ?? 0 );
		$force     = (bool) ( $input['force'] ?? false );

		if ( ! $coupon_id ) {
			return new \WP_Error( 'missing_coupon_id', __( 'The coupon_id parameter is required.', 'zehnmcp' ) );
		}

		$coupon = new \WC_Coupon( $coupon_id );
		if ( ! $coupon->get_id() ) {
			return new \WP_Error( 'coupon_not_found', __( 'Coupon not found.', 'zehnmcp' ) );
		}

		if ( $force ) {
			$result = wp_delete_post( $coupon_id, true );
			$action = 'deleted';
		} else {
			$result = wp_trash_post( $coupon_id );
			$action = 'trashed';
		}

		if ( ! $result ) {
			return new \WP_Error( 'delete_failed', __( 'Failed to delete coupon.', 'zehnmcp' ) );
		}

		return array(
			'success'   => true,
			'coupon_id' => $coupon_id,
			'action'    => $action,
		);
	}
}
