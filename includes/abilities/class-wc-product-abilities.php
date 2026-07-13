<?php
/**
 * WooCommerce product management MCP abilities.
 *
 * Registers tools for managing WooCommerce products via MCP. These tools work
 * inside the WordPress PHP context and use the WooCommerce PHP API directly.
 *
 * @package ZehnMCP
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and implements the WooCommerce product abilities.
 *
 * @since 1.0.0
 */
class ZehnMCP_WC_Product_Abilities {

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
	 * Registers all WooCommerce product abilities.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		$this->register_list_products();
		$this->register_get_product();
		$this->register_create_product();
		$this->register_update_product();
		$this->register_delete_product();
	}

	/**
	 * Permission check for read-only operations.
	 *
	 * @return bool
	 */
	public function check_read_permission(): bool {
		return current_user_can( 'manage_woocommerce' );
	}

	/**
	 * Permission check for editing a product.
	 *
	 * @param array|null $input The input data.
	 * @return bool
	 */
	public function check_edit_permission( $input = null ): bool {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return false;
		}
		$product_id = absint( $input['product_id'] ?? 0 );
		if ( $product_id && ! current_user_can( 'edit_product', $product_id ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Permission check for deleting a product.
	 *
	 * @param array|null $input The input data.
	 * @return bool
	 */
	public function check_delete_permission( $input = null ): bool {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return false;
		}
		$product_id = absint( $input['product_id'] ?? 0 );
		if ( $product_id && ! current_user_can( 'delete_product', $product_id ) ) {
			return false;
		}
		return true;
	}

	// -------------------------------------------------------------------------
	// list-products
	// -------------------------------------------------------------------------

	private function register_list_products(): void {
		$this->ability_names[] = 'zehnmcp/list-products';

		ZehnMCP_register_ability(
			'zehnmcp/list-products',
			array(
				'label'               => __( 'List Products', 'zehnmcp' ),
				'description'         => __( 'Returns a paginated list of WooCommerce products. Supports filtering by status, type, category, search term, featured flag, sale flag, and ordering.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_list_products' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'status'   => array(
							'type'        => 'string',
							'enum'        => array( 'publish', 'draft', 'pending', 'private', 'trash', 'any' ),
							'description' => __( 'Product status filter. Default: any.', 'zehnmcp' ),
						),
						'type'     => array(
							'type'        => 'string',
							'enum'        => array( 'simple', 'variable', 'grouped', 'external' ),
							'description' => __( 'Product type filter. Optional.', 'zehnmcp' ),
						),
						'category' => array(
							'type'        => 'string',
							'description' => __( 'Filter by product category slug. Optional.', 'zehnmcp' ),
						),
						'search'   => array(
							'type'        => 'string',
							'description' => __( 'Search keyword to filter results. Optional.', 'zehnmcp' ),
						),
						'per_page' => array(
							'type'        => 'integer',
							'description' => __( 'Results per page (1-100). Default: 20.', 'zehnmcp' ),
						),
						'page'     => array(
							'type'        => 'integer',
							'description' => __( 'Page number. Default: 1.', 'zehnmcp' ),
						),
						'orderby'  => array(
							'type'        => 'string',
							'enum'        => array( 'date', 'title', 'price', 'popularity', 'rating', 'ID' ),
							'description' => __( 'Order by field. Default: date.', 'zehnmcp' ),
						),
						'order'    => array(
							'type'        => 'string',
							'enum'        => array( 'ASC', 'DESC' ),
							'description' => __( 'Sort direction. Default: DESC.', 'zehnmcp' ),
						),
						'featured' => array(
							'type'        => 'boolean',
							'description' => __( 'Filter to featured products only. Optional.', 'zehnmcp' ),
						),
						'on_sale'  => array(
							'type'        => 'boolean',
							'description' => __( 'Filter to on-sale products only. Optional.', 'zehnmcp' ),
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'products'    => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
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

	public function execute_list_products( $input ) {
		$status   = sanitize_key( $input['status'] ?? 'any' );
		$per_page = min( max( absint( $input['per_page'] ?? 20 ), 1 ), 100 );
		$page     = max( absint( $input['page'] ?? 1 ), 1 );
		$orderby  = sanitize_key( $input['orderby'] ?? 'date' );
		$order    = strtoupper( sanitize_key( $input['order'] ?? 'DESC' ) );

		$args = array(
			'status'         => $status,
			'limit'          => $per_page,
			'page'           => $page,
			'orderby'        => $orderby,
			'order'          => in_array( $order, array( 'ASC', 'DESC' ), true ) ? $order : 'DESC',
			'return'         => 'objects',
			'paginate'       => true,
		);

		if ( ! empty( $input['type'] ) ) {
			$args['type'] = sanitize_key( $input['type'] );
		}
		if ( ! empty( $input['category'] ) ) {
			$args['category'] = array( sanitize_text_field( $input['category'] ) );
		}
		if ( ! empty( $input['search'] ) ) {
			$args['s'] = sanitize_text_field( $input['search'] );
		}
		if ( isset( $input['featured'] ) ) {
			$args['featured'] = (bool) $input['featured'];
		}
		if ( isset( $input['on_sale'] ) && $input['on_sale'] ) {
			$args['include'] = wc_get_product_ids_on_sale();
		}

		$result   = wc_get_products( $args );
		$products = array();

		foreach ( $result->products as $product ) {
			$image_id  = $product->get_image_id();
			$image_url = $image_id ? wp_get_attachment_url( $image_id ) : '';

			$categories = array();
			foreach ( $product->get_category_ids() as $cat_id ) {
				$term = get_term( $cat_id, 'product_cat' );
				if ( $term && ! is_wp_error( $term ) ) {
					$categories[] = array( 'id' => $term->term_id, 'name' => $term->name );
				}
			}

			$products[] = array(
				'product_id'     => $product->get_id(),
				'name'           => $product->get_name(),
				'sku'            => $product->get_sku(),
				'type'           => $product->get_type(),
				'status'         => $product->get_status(),
				'price'          => $product->get_price(),
				'regular_price'  => $product->get_regular_price(),
				'sale_price'     => $product->get_sale_price(),
				'stock_status'   => $product->get_stock_status(),
				'stock_quantity' => $product->get_stock_quantity(),
				'categories'     => $categories,
				'image_url'      => $image_url ?: '',
				'date_created'   => $product->get_date_created() ? $product->get_date_created()->date( 'Y-m-d H:i:s' ) : '',
				'permalink'      => $product->get_permalink(),
			);
		}

		return array(
			'products'    => $products,
			'total'       => (int) $result->total,
			'total_pages' => (int) $result->max_num_pages,
		);
	}

	// -------------------------------------------------------------------------
	// get-product
	// -------------------------------------------------------------------------

	private function register_get_product(): void {
		$this->ability_names[] = 'zehnmcp/get-product';

		ZehnMCP_register_ability(
			'zehnmcp/get-product',
			array(
				'label'               => __( 'Get Product', 'zehnmcp' ),
				'description'         => __( 'Returns full details for a single WooCommerce product including attributes, gallery images, dimensions, tax class, reviews, and meta data. For variable products also returns all variations.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_get_product' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'product_id' => array(
							'type'        => 'integer',
							'description' => __( 'The WooCommerce product ID.', 'zehnmcp' ),
						),
					),
					'required'   => array( 'product_id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'product' => array( 'type' => 'object' ),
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

	public function execute_get_product( $input ) {
		$product_id = absint( $input['product_id'] ?? 0 );

		if ( ! $product_id ) {
			return new \WP_Error( 'missing_product_id', __( 'The product_id parameter is required.', 'zehnmcp' ) );
		}

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return new \WP_Error( 'product_not_found', __( 'Product not found.', 'zehnmcp' ) );
		}

		// Categories.
		$categories = array();
		foreach ( $product->get_category_ids() as $cat_id ) {
			$term = get_term( $cat_id, 'product_cat' );
			if ( $term && ! is_wp_error( $term ) ) {
				$categories[] = array( 'id' => $term->term_id, 'name' => $term->name, 'slug' => $term->slug );
			}
		}

		// Gallery images.
		$gallery_images = array();
		foreach ( $product->get_gallery_image_ids() as $img_id ) {
			$url = wp_get_attachment_url( $img_id );
			if ( $url ) {
				$gallery_images[] = array( 'id' => $img_id, 'url' => $url );
			}
		}

		// Attributes.
		$attributes = array();
		foreach ( $product->get_attributes() as $attribute ) {
			$attributes[] = array(
				'name'    => $attribute->get_name(),
				'options' => $attribute->get_options(),
				'visible' => $attribute->get_visible(),
			);
		}

		// Variations (if variable product).
		$variations = array();
		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $variation_id ) {
				$variation = wc_get_product( $variation_id );
				if ( $variation ) {
					$variations[] = array(
						'variation_id'  => $variation->get_id(),
						'sku'           => $variation->get_sku(),
						'price'         => $variation->get_price(),
						'regular_price' => $variation->get_regular_price(),
						'sale_price'    => $variation->get_sale_price(),
						'stock_status'  => $variation->get_stock_status(),
						'stock_quantity'=> $variation->get_stock_quantity(),
						'attributes'    => $variation->get_variation_attributes(),
					);
				}
			}
		}

		$image_id  = $product->get_image_id();
		$image_url = $image_id ? wp_get_attachment_url( $image_id ) : '';

		return array(
			'product' => array(
				'product_id'       => $product->get_id(),
				'name'             => $product->get_name(),
				'sku'              => $product->get_sku(),
				'type'             => $product->get_type(),
				'status'           => $product->get_status(),
				'description'      => $product->get_description(),
				'short_description'=> $product->get_short_description(),
				'price'            => $product->get_price(),
				'regular_price'    => $product->get_regular_price(),
				'sale_price'       => $product->get_sale_price(),
				'stock_status'     => $product->get_stock_status(),
				'stock_quantity'   => $product->get_stock_quantity(),
				'manage_stock'     => $product->get_manage_stock(),
				'weight'           => $product->get_weight(),
				'dimensions'       => array(
					'length' => $product->get_length(),
					'width'  => $product->get_width(),
					'height' => $product->get_height(),
				),
				'tax_class'        => $product->get_tax_class(),
				'reviews_allowed'  => $product->get_reviews_allowed(),
				'average_rating'   => $product->get_average_rating(),
				'featured'         => $product->get_featured(),
				'virtual'          => $product->get_virtual(),
				'downloadable'     => $product->get_downloadable(),
				'categories'       => $categories,
				'attributes'       => $attributes,
				'image_url'        => $image_url ?: '',
				'gallery_images'   => $gallery_images,
				'variations'       => $variations,
				'permalink'        => $product->get_permalink(),
				'edit_url'         => get_edit_post_link( $product->get_id(), 'raw' ),
				'date_created'     => $product->get_date_created() ? $product->get_date_created()->date( 'Y-m-d H:i:s' ) : '',
				'date_modified'    => $product->get_date_modified() ? $product->get_date_modified()->date( 'Y-m-d H:i:s' ) : '',
				'meta_data'        => array_filter(
					get_post_meta( $product->get_id() ),
					static function ( $key ) {
						$allowed_prefixes = array( '_wc_', '_product_', 'wordpress_website_mcp_' );
						foreach ( $allowed_prefixes as $prefix ) {
							if ( strncmp( $key, $prefix, strlen( $prefix ) ) === 0 ) {
								return true;
							}
						}
						return false;
					},
					ARRAY_FILTER_USE_KEY
				),
			),
		);
	}

	// -------------------------------------------------------------------------
	// create-product
	// -------------------------------------------------------------------------

	private function register_create_product(): void {
		$this->ability_names[] = 'zehnmcp/create-product';

		ZehnMCP_register_ability(
			'zehnmcp/create-product',
			array(
				'label'               => __( 'Create Product', 'zehnmcp' ),
				'description'         => __( 'Creates a new WooCommerce product with name, pricing, stock, description, categories, images, and other product fields.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_create_product' ),
				'permission_callback' => array( $this, 'check_edit_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'name'              => array( 'type' => 'string', 'description' => __( 'Product name (required).', 'zehnmcp' ) ),
						'type'              => array( 'type' => 'string', 'enum' => array( 'simple', 'variable', 'grouped', 'external' ), 'description' => __( 'Product type. Default: simple.', 'zehnmcp' ) ),
						'status'            => array( 'type' => 'string', 'enum' => array( 'draft', 'publish', 'private' ), 'description' => __( 'Product status. Default: draft.', 'zehnmcp' ) ),
						'regular_price'     => array( 'type' => 'string', 'description' => __( 'Regular price, e.g. "29.99".', 'zehnmcp' ) ),
						'sale_price'        => array( 'type' => 'string', 'description' => __( 'Sale price. Optional.', 'zehnmcp' ) ),
						'description'       => array( 'type' => 'string', 'description' => __( 'Full product description (HTML).', 'zehnmcp' ) ),
						'short_description' => array( 'type' => 'string', 'description' => __( 'Short product description.', 'zehnmcp' ) ),
						'sku'               => array( 'type' => 'string', 'description' => __( 'Stock-keeping unit. Optional.', 'zehnmcp' ) ),
						'stock_quantity'    => array( 'type' => 'integer', 'description' => __( 'Stock quantity. Optional.', 'zehnmcp' ) ),
						'manage_stock'      => array( 'type' => 'boolean', 'description' => __( 'Whether to manage stock. Default: false.', 'zehnmcp' ) ),
						'stock_status'      => array( 'type' => 'string', 'enum' => array( 'instock', 'outofstock', 'onbackorder' ), 'description' => __( 'Stock status. Default: instock.', 'zehnmcp' ) ),
						'weight'            => array( 'type' => 'string', 'description' => __( 'Product weight. Optional.', 'zehnmcp' ) ),
						'categories'        => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ), 'description' => __( 'Array of category term IDs.', 'zehnmcp' ) ),
						'image_id'          => array( 'type' => 'integer', 'description' => __( 'WP media attachment ID for the main image. Optional.', 'zehnmcp' ) ),
						'gallery_image_ids' => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ), 'description' => __( 'Array of WP media attachment IDs for gallery. Optional.', 'zehnmcp' ) ),
						'featured'          => array( 'type' => 'boolean', 'description' => __( 'Whether the product is featured. Default: false.', 'zehnmcp' ) ),
						'virtual'           => array( 'type' => 'boolean', 'description' => __( 'Whether the product is virtual. Default: false.', 'zehnmcp' ) ),
						'downloadable'      => array( 'type' => 'boolean', 'description' => __( 'Whether the product is downloadable. Default: false.', 'zehnmcp' ) ),
						'tax_class'         => array( 'type' => 'string', 'description' => __( 'Tax class slug. Optional.', 'zehnmcp' ) ),
					),
					'required'   => array( 'name' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'product_id' => array( 'type' => 'integer' ),
						'name'       => array( 'type' => 'string' ),
						'permalink'  => array( 'type' => 'string' ),
						'edit_url'   => array( 'type' => 'string' ),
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

	public function execute_create_product( $input ) {
		$name = sanitize_text_field( $input['name'] ?? '' );
		if ( empty( $name ) ) {
			return new \WP_Error( 'missing_name', __( 'The name parameter is required.', 'zehnmcp' ) );
		}

		$type = sanitize_key( $input['type'] ?? 'simple' );
		$allowed_types = array( 'simple', 'variable', 'grouped', 'external' );
		if ( ! in_array( $type, $allowed_types, true ) ) {
			$type = 'simple';
		}
		$classname = \WC_Product_Factory::get_product_classname( 0, $type );
		if ( ! $classname || ! class_exists( $classname ) ) {
			$classname = 'WC_Product_Simple';
		}
		$product = new $classname();

		$product->set_name( $name );
		$product->set_status( sanitize_key( $input['status'] ?? 'draft' ) );

		if ( isset( $input['regular_price'] ) ) {
			$product->set_regular_price( wc_format_decimal( sanitize_text_field( $input['regular_price'] ) ) );
		}
		if ( isset( $input['sale_price'] ) ) {
			$product->set_sale_price( wc_format_decimal( sanitize_text_field( $input['sale_price'] ) ) );
		}
		if ( isset( $input['description'] ) ) {
			$product->set_description( wp_kses_post( $input['description'] ) );
		}
		if ( isset( $input['short_description'] ) ) {
			$product->set_short_description( wp_kses_post( $input['short_description'] ) );
		}
		if ( isset( $input['sku'] ) ) {
			$product->set_sku( sanitize_text_field( $input['sku'] ) );
		}
		if ( isset( $input['manage_stock'] ) ) {
			$product->set_manage_stock( (bool) $input['manage_stock'] );
		}
		if ( isset( $input['stock_quantity'] ) ) {
			$product->set_stock_quantity( absint( $input['stock_quantity'] ) );
		}
		$product->set_stock_status( sanitize_key( $input['stock_status'] ?? 'instock' ) );
		if ( isset( $input['weight'] ) ) {
			$product->set_weight( sanitize_text_field( $input['weight'] ) );
		}
		if ( isset( $input['categories'] ) && is_array( $input['categories'] ) ) {
			$product->set_category_ids( array_map( 'absint', $input['categories'] ) );
		}
		if ( isset( $input['image_id'] ) ) {
			$product->set_image_id( absint( $input['image_id'] ) );
		}
		if ( isset( $input['gallery_image_ids'] ) && is_array( $input['gallery_image_ids'] ) ) {
			$product->set_gallery_image_ids( array_map( 'absint', $input['gallery_image_ids'] ) );
		}
		if ( isset( $input['featured'] ) ) {
			$product->set_featured( (bool) $input['featured'] );
		}
		if ( isset( $input['virtual'] ) ) {
			$product->set_virtual( (bool) $input['virtual'] );
		}
		if ( isset( $input['downloadable'] ) ) {
			$product->set_downloadable( (bool) $input['downloadable'] );
		}
		if ( isset( $input['tax_class'] ) ) {
			$product->set_tax_class( sanitize_text_field( $input['tax_class'] ) );
		}

		$product_id = $product->save();

		if ( ! $product_id ) {
			return new \WP_Error( 'create_failed', __( 'Failed to create product.', 'zehnmcp' ) );
		}

		return array(
			'product_id' => $product_id,
			'name'       => $product->get_name(),
			'permalink'  => $product->get_permalink(),
			'edit_url'   => get_edit_post_link( $product_id, 'raw' ),
		);
	}

	// -------------------------------------------------------------------------
	// update-product
	// -------------------------------------------------------------------------

	private function register_update_product(): void {
		$this->ability_names[] = 'zehnmcp/update-product';

		ZehnMCP_register_ability(
			'zehnmcp/update-product',
			array(
				'label'               => __( 'Update Product', 'zehnmcp' ),
				'description'         => __( 'Updates an existing WooCommerce product. Only provided fields are changed; other fields remain untouched. Changing the product type is not supported; create a new product of the desired type instead.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_update_product' ),
				'permission_callback' => array( $this, 'check_edit_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'product_id'        => array( 'type' => 'integer', 'description' => __( 'The product ID to update.', 'zehnmcp' ) ),
						'name'              => array( 'type' => 'string', 'description' => __( 'New product name.', 'zehnmcp' ) ),
						'status'            => array( 'type' => 'string', 'enum' => array( 'draft', 'publish', 'private' ), 'description' => __( 'Product status.', 'zehnmcp' ) ),
						'regular_price'     => array( 'type' => 'string', 'description' => __( 'Regular price, e.g. "29.99".', 'zehnmcp' ) ),
						'sale_price'        => array( 'type' => 'string', 'description' => __( 'Sale price.', 'zehnmcp' ) ),
						'description'       => array( 'type' => 'string', 'description' => __( 'Full product description (HTML).', 'zehnmcp' ) ),
						'short_description' => array( 'type' => 'string', 'description' => __( 'Short product description.', 'zehnmcp' ) ),
						'sku'               => array( 'type' => 'string', 'description' => __( 'Stock-keeping unit.', 'zehnmcp' ) ),
						'stock_quantity'    => array( 'type' => 'integer', 'description' => __( 'Stock quantity.', 'zehnmcp' ) ),
						'manage_stock'      => array( 'type' => 'boolean', 'description' => __( 'Whether to manage stock.', 'zehnmcp' ) ),
						'stock_status'      => array( 'type' => 'string', 'enum' => array( 'instock', 'outofstock', 'onbackorder' ), 'description' => __( 'Stock status.', 'zehnmcp' ) ),
						'weight'            => array( 'type' => 'string', 'description' => __( 'Product weight.', 'zehnmcp' ) ),
						'categories'        => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ), 'description' => __( 'Array of category term IDs (replaces existing).', 'zehnmcp' ) ),
						'image_id'          => array( 'type' => 'integer', 'description' => __( 'WP media attachment ID for main image.', 'zehnmcp' ) ),
						'gallery_image_ids' => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ), 'description' => __( 'Array of gallery attachment IDs (replaces existing).', 'zehnmcp' ) ),
						'featured'          => array( 'type' => 'boolean', 'description' => __( 'Whether the product is featured.', 'zehnmcp' ) ),
						'virtual'           => array( 'type' => 'boolean', 'description' => __( 'Whether the product is virtual.', 'zehnmcp' ) ),
						'downloadable'      => array( 'type' => 'boolean', 'description' => __( 'Whether the product is downloadable.', 'zehnmcp' ) ),
						'tax_class'         => array( 'type' => 'string', 'description' => __( 'Tax class slug.', 'zehnmcp' ) ),
					),
					'required'   => array( 'product_id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'success'    => array( 'type' => 'boolean' ),
						'product_id' => array( 'type' => 'integer' ),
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

	public function execute_update_product( $input ) {
		$product_id = absint( $input['product_id'] ?? 0 );
		if ( ! $product_id ) {
			return new \WP_Error( 'missing_product_id', __( 'The product_id parameter is required.', 'zehnmcp' ) );
		}

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return new \WP_Error( 'product_not_found', __( 'Product not found.', 'zehnmcp' ) );
		}

		if ( isset( $input['type'] ) ) {
			// Type changes require creating a new product object of the right class.
			// Log a warning; type changes on existing products are not supported via this tool.
			// Simply skip — do not error, just ignore type on updates.
		}

		if ( isset( $input['name'] ) ) {
			$product->set_name( sanitize_text_field( $input['name'] ) );
		}
		if ( isset( $input['status'] ) ) {
			$product->set_status( sanitize_key( $input['status'] ) );
		}
		if ( isset( $input['regular_price'] ) ) {
			$product->set_regular_price( wc_format_decimal( sanitize_text_field( $input['regular_price'] ) ) );
		}
		if ( isset( $input['sale_price'] ) ) {
			$product->set_sale_price( wc_format_decimal( sanitize_text_field( $input['sale_price'] ) ) );
		}
		if ( isset( $input['description'] ) ) {
			$product->set_description( wp_kses_post( $input['description'] ) );
		}
		if ( isset( $input['short_description'] ) ) {
			$product->set_short_description( wp_kses_post( $input['short_description'] ) );
		}
		if ( isset( $input['sku'] ) ) {
			$product->set_sku( sanitize_text_field( $input['sku'] ) );
		}
		if ( isset( $input['manage_stock'] ) ) {
			$product->set_manage_stock( (bool) $input['manage_stock'] );
		}
		if ( isset( $input['stock_quantity'] ) ) {
			$product->set_stock_quantity( absint( $input['stock_quantity'] ) );
		}
		if ( isset( $input['stock_status'] ) ) {
			$product->set_stock_status( sanitize_key( $input['stock_status'] ) );
		}
		if ( isset( $input['weight'] ) ) {
			$product->set_weight( sanitize_text_field( $input['weight'] ) );
		}
		if ( isset( $input['categories'] ) && is_array( $input['categories'] ) ) {
			$product->set_category_ids( array_map( 'absint', $input['categories'] ) );
		}
		if ( isset( $input['image_id'] ) ) {
			$product->set_image_id( absint( $input['image_id'] ) );
		}
		if ( isset( $input['gallery_image_ids'] ) && is_array( $input['gallery_image_ids'] ) ) {
			$product->set_gallery_image_ids( array_map( 'absint', $input['gallery_image_ids'] ) );
		}
		if ( isset( $input['featured'] ) ) {
			$product->set_featured( (bool) $input['featured'] );
		}
		if ( isset( $input['virtual'] ) ) {
			$product->set_virtual( (bool) $input['virtual'] );
		}
		if ( isset( $input['downloadable'] ) ) {
			$product->set_downloadable( (bool) $input['downloadable'] );
		}
		if ( isset( $input['tax_class'] ) ) {
			$product->set_tax_class( sanitize_text_field( $input['tax_class'] ) );
		}

		$saved_id = $product->save();

		if ( ! $saved_id ) {
			return new \WP_Error( 'update_failed', __( 'Failed to update product.', 'zehnmcp' ) );
		}

		return array( 'success' => true, 'product_id' => $product_id );
	}

	// -------------------------------------------------------------------------
	// delete-product
	// -------------------------------------------------------------------------

	private function register_delete_product(): void {
		$this->ability_names[] = 'zehnmcp/delete-product';

		ZehnMCP_register_ability(
			'zehnmcp/delete-product',
			array(
				'label'               => __( 'Delete Product', 'zehnmcp' ),
				'description'         => __( 'Moves a WooCommerce product to trash or permanently deletes it.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_delete_product' ),
				'permission_callback' => array( $this, 'check_delete_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'product_id' => array( 'type' => 'integer', 'description' => __( 'The product ID to delete.', 'zehnmcp' ) ),
						'force'      => array( 'type' => 'boolean', 'description' => __( 'If true, permanently deletes instead of trashing. Default: false.', 'zehnmcp' ) ),
					),
					'required'   => array( 'product_id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'success' => array( 'type' => 'boolean' ),
						'action'  => array( 'type' => 'string' ),
					),
				),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => true,
						'idempotent'  => true,
					),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_delete_product( $input ) {
		$product_id = absint( $input['product_id'] ?? 0 );
		$force      = ! empty( $input['force'] );

		if ( ! $product_id ) {
			return new \WP_Error( 'missing_product_id', __( 'The product_id parameter is required.', 'zehnmcp' ) );
		}

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return new \WP_Error( 'product_not_found', __( 'Product not found.', 'zehnmcp' ) );
		}

		$result = wp_delete_post( $product_id, $force );
		if ( ! $result ) {
			return new \WP_Error( 'delete_failed', __( 'Failed to delete product.', 'zehnmcp' ) );
		}

		return array(
			'success' => true,
			'action'  => $force ? 'deleted' : 'trashed',
		);
	}
}
