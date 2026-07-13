<?php
/**
 * WordPress navigation menu MCP abilities.
 *
 * @package ZehnMCP
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ZehnMCP_WP_Menu_Abilities {

	private $ability_names = array();

	public function get_ability_names(): array {
		return $this->ability_names;
	}

	public function register(): void {
		$this->register_list_menus();
		$this->register_get_menu();
		$this->register_create_menu();
		$this->register_add_menu_item();
		$this->register_delete_menu_item();
	}

	public function check_read_permission(): bool {
		return current_user_can( 'edit_theme_options' );
	}

	public function check_edit_permission(): bool {
		return current_user_can( 'edit_theme_options' );
	}

	// -------------------------------------------------------------------------
	// list-menus
	// -------------------------------------------------------------------------

	private function register_list_menus(): void {
		$this->ability_names[] = 'zehnmcp/list-menus';

		ZehnMCP_register_ability(
			'zehnmcp/list-menus',
			array(
				'label'               => __( 'List Menus', 'zehnmcp' ),
				'description'         => __( 'Returns all registered navigation menus with their locations and item counts.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_list_menus' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array( 'type' => 'object', 'properties' => new \stdClass() ),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'menus'     => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
						'locations' => array( 'type' => 'object' ),
					),
				),
				'meta' => array(
					'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_list_menus( $input = null ) {
		$nav_menus = wp_get_nav_menus();
		$menus     = array();

		foreach ( $nav_menus as $menu ) {
			$menus[] = array(
				'term_id'    => $menu->term_id,
				'name'       => $menu->name,
				'slug'       => $menu->slug,
				'item_count' => $menu->count,
			);
		}

		$locations     = get_registered_nav_menus();
		$assigned      = get_nav_menu_locations();
		$location_data = array();

		foreach ( $locations as $slug => $label ) {
			$location_data[ $slug ] = array(
				'label'   => $label,
				'menu_id' => $assigned[ $slug ] ?? 0,
			);
		}

		return array(
			'menus'     => $menus,
			'locations' => $location_data,
		);
	}

	// -------------------------------------------------------------------------
	// get-menu
	// -------------------------------------------------------------------------

	private function register_get_menu(): void {
		$this->ability_names[] = 'zehnmcp/get-menu';

		ZehnMCP_register_ability(
			'zehnmcp/get-menu',
			array(
				'label'               => __( 'Get Menu Items', 'zehnmcp' ),
				'description'         => __( 'Returns all items in a navigation menu including titles, URLs, parent relationships, and order.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_get_menu' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'menu_id' => array( 'type' => 'integer', 'description' => __( 'The navigation menu term ID.', 'zehnmcp' ) ),
					),
					'required' => array( 'menu_id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'menu'  => array( 'type' => 'object' ),
						'items' => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
					),
				),
				'meta' => array(
					'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_get_menu( $input ) {
		$menu_id = absint( $input['menu_id'] ?? 0 );
		if ( ! $menu_id ) {
			return new \WP_Error( 'missing_menu_id', __( 'The menu_id parameter is required.', 'zehnmcp' ) );
		}

		$menu = wp_get_nav_menu_object( $menu_id );
		if ( ! $menu ) {
			return new \WP_Error( 'menu_not_found', __( 'Menu not found.', 'zehnmcp' ) );
		}

		$items = wp_get_nav_menu_items( $menu_id );
		$result = array();

		if ( is_array( $items ) ) {
			foreach ( $items as $item ) {
				$result[] = array(
					'item_id'    => $item->ID,
					'title'      => $item->title,
					'url'        => $item->url,
					'type'       => $item->type,
					'object'     => $item->object,
					'object_id'  => (int) $item->object_id,
					'parent_id'  => (int) $item->menu_item_parent,
					'menu_order' => $item->menu_order,
					'target'     => $item->target,
					'classes'    => array_filter( $item->classes ),
				);
			}
		}

		return array(
			'menu'  => array(
				'term_id' => $menu->term_id,
				'name'    => $menu->name,
				'slug'    => $menu->slug,
			),
			'items' => $result,
		);
	}

	// -------------------------------------------------------------------------
	// create-menu
	// -------------------------------------------------------------------------

	private function register_create_menu(): void {
		$this->ability_names[] = 'zehnmcp/create-menu';

		ZehnMCP_register_ability(
			'zehnmcp/create-menu',
			array(
				'label'               => __( 'Create Menu', 'zehnmcp' ),
				'description'         => __( 'Creates a new navigation menu and optionally assigns it to a theme location.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_create_menu' ),
				'permission_callback' => array( $this, 'check_edit_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'name'     => array( 'type' => 'string', 'description' => __( 'Menu name.', 'zehnmcp' ) ),
						'location' => array( 'type' => 'string', 'description' => __( 'Theme location slug to assign this menu to.', 'zehnmcp' ) ),
					),
					'required' => array( 'name' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'menu_id' => array( 'type' => 'integer' ),
						'name'    => array( 'type' => 'string' ),
					),
				),
				'meta' => array(
					'annotations' => array( 'readonly' => false, 'destructive' => false, 'idempotent' => false ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_create_menu( $input ) {
		$name = sanitize_text_field( $input['name'] ?? '' );
		if ( empty( $name ) ) {
			return new \WP_Error( 'missing_name', __( 'The name parameter is required.', 'zehnmcp' ) );
		}

		$menu_id = wp_create_nav_menu( $name );
		if ( is_wp_error( $menu_id ) ) {
			return $menu_id;
		}

		// Assign to location if provided.
		if ( ! empty( $input['location'] ) ) {
			$locations = get_nav_menu_locations();
			$locations[ sanitize_key( $input['location'] ) ] = $menu_id;
			set_theme_mod( 'nav_menu_locations', $locations );
		}

		return array(
			'menu_id' => $menu_id,
			'name'    => $name,
		);
	}

	// -------------------------------------------------------------------------
	// add-menu-item
	// -------------------------------------------------------------------------

	private function register_add_menu_item(): void {
		$this->ability_names[] = 'zehnmcp/add-menu-item';

		ZehnMCP_register_ability(
			'zehnmcp/add-menu-item',
			array(
				'label'               => __( 'Add Menu Item', 'zehnmcp' ),
				'description'         => __( 'Adds a menu item to a navigation menu. Supports pages, posts, custom links, categories, and nested items.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_add_menu_item' ),
				'permission_callback' => array( $this, 'check_edit_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'menu_id'   => array( 'type' => 'integer', 'description' => __( 'The menu term ID.', 'zehnmcp' ) ),
						'title'     => array( 'type' => 'string', 'description' => __( 'Menu item display title.', 'zehnmcp' ) ),
						'url'       => array( 'type' => 'string', 'description' => __( 'URL for custom links.', 'zehnmcp' ) ),
						'type'      => array( 'type' => 'string', 'enum' => array( 'custom', 'post_type', 'taxonomy' ), 'description' => __( 'Item type. Default: custom.', 'zehnmcp' ) ),
						'object'    => array( 'type' => 'string', 'description' => __( 'Object type: page, post, category, post_tag, or custom.', 'zehnmcp' ) ),
						'object_id' => array( 'type' => 'integer', 'description' => __( 'Object ID for post_type/taxonomy items.', 'zehnmcp' ) ),
						'parent_id' => array( 'type' => 'integer', 'description' => __( 'Parent menu item ID for nesting. Default: 0.', 'zehnmcp' ) ),
						'position'  => array( 'type' => 'integer', 'description' => __( 'Menu order position.', 'zehnmcp' ) ),
						'target'    => array( 'type' => 'string', 'enum' => array( '', '_blank' ), 'description' => __( 'Link target.', 'zehnmcp' ) ),
						'classes'   => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'description' => __( 'CSS classes.', 'zehnmcp' ) ),
					),
					'required' => array( 'menu_id', 'title' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'item_id' => array( 'type' => 'integer' ),
					),
				),
				'meta' => array(
					'annotations' => array( 'readonly' => false, 'destructive' => false, 'idempotent' => false ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_add_menu_item( $input ) {
		$menu_id = absint( $input['menu_id'] ?? 0 );
		$title   = sanitize_text_field( $input['title'] ?? '' );

		if ( ! $menu_id || empty( $title ) ) {
			return new \WP_Error( 'missing_params', __( 'menu_id and title are required.', 'zehnmcp' ) );
		}

		$item_data = array(
			'menu-item-title'     => $title,
			'menu-item-status'    => 'publish',
			'menu-item-type'      => sanitize_key( $input['type'] ?? 'custom' ),
			'menu-item-object'    => sanitize_key( $input['object'] ?? 'custom' ),
			'menu-item-parent-id' => absint( $input['parent_id'] ?? 0 ),
		);

		if ( ! empty( $input['url'] ) ) {
			$item_data['menu-item-url'] = esc_url_raw( $input['url'] );
		}
		if ( ! empty( $input['object_id'] ) ) {
			$item_data['menu-item-object-id'] = absint( $input['object_id'] );
		}
		if ( isset( $input['position'] ) ) {
			$item_data['menu-item-position'] = intval( $input['position'] );
		}
		if ( ! empty( $input['target'] ) ) {
			$item_data['menu-item-target'] = sanitize_text_field( $input['target'] );
		}
		if ( ! empty( $input['classes'] ) && is_array( $input['classes'] ) ) {
			$item_data['menu-item-classes'] = implode( ' ', array_map( 'sanitize_html_class', $input['classes'] ) );
		}

		$item_id = wp_update_nav_menu_item( $menu_id, 0, $item_data );

		if ( is_wp_error( $item_id ) ) {
			return $item_id;
		}

		return array( 'item_id' => $item_id );
	}

	// -------------------------------------------------------------------------
	// delete-menu-item
	// -------------------------------------------------------------------------

	private function register_delete_menu_item(): void {
		$this->ability_names[] = 'zehnmcp/delete-menu-item';

		ZehnMCP_register_ability(
			'zehnmcp/delete-menu-item',
			array(
				'label'               => __( 'Delete Menu Item', 'zehnmcp' ),
				'description'         => __( 'Removes a menu item from a navigation menu.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_delete_menu_item' ),
				'permission_callback' => array( $this, 'check_edit_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'item_id' => array( 'type' => 'integer', 'description' => __( 'The menu item ID to delete.', 'zehnmcp' ) ),
					),
					'required' => array( 'item_id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array( 'success' => array( 'type' => 'boolean' ) ),
				),
				'meta' => array(
					'annotations' => array( 'readonly' => false, 'destructive' => true, 'idempotent' => true ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_delete_menu_item( $input ) {
		$item_id = absint( $input['item_id'] ?? 0 );
		if ( ! $item_id ) {
			return new \WP_Error( 'missing_item_id', __( 'The item_id is required.', 'zehnmcp' ) );
		}

		$result = wp_delete_post( $item_id, true );
		if ( ! $result ) {
			return new \WP_Error( 'delete_failed', __( 'Failed to delete menu item.', 'zehnmcp' ) );
		}

		return array( 'success' => true );
	}
}
