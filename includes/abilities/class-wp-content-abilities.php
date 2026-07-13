<?php
/**
 * WordPress content management MCP abilities.
 *
 * Registers tools for managing WordPress posts, pages, and custom post types
 * via MCP. These tools work independently of Elementor.
 *
 * @package ZehnMCP
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and implements the WordPress content abilities.
 *
 * @since 1.0.0
 */
class ZehnMCP_WP_Content_Abilities {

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
	 * Registers all WordPress content abilities.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		$this->register_list_posts();
		$this->register_get_post();
		$this->register_create_post();
		$this->register_update_post();
		$this->register_delete_post();
		$this->register_list_post_types();
		$this->register_search_content();
	}

	/**
	 * Permission check for reading.
	 *
	 * @return bool
	 */
	public function check_read_permission(): bool {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Permission check for editing.
	 *
	 * @param array|null $input The input data.
	 * @return bool
	 */
	public function check_edit_permission( $input = null ): bool {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return false;
		}
		$post_id = absint( $input['post_id'] ?? 0 );
		if ( $post_id && ! current_user_can( 'edit_post', $post_id ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Permission check for creating.
	 *
	 * @return bool
	 */
	public function check_create_permission(): bool {
		return current_user_can( 'publish_posts' ) || current_user_can( 'edit_posts' );
	}

	/**
	 * Permission check for deleting.
	 *
	 * @param array|null $input The input data.
	 * @return bool
	 */
	public function check_delete_permission( $input = null ): bool {
		if ( ! current_user_can( 'delete_posts' ) ) {
			return false;
		}
		$post_id = absint( $input['post_id'] ?? 0 );
		if ( $post_id && ! current_user_can( 'delete_post', $post_id ) ) {
			return false;
		}
		return true;
	}

	// -------------------------------------------------------------------------
	// list-posts
	// -------------------------------------------------------------------------

	private function register_list_posts(): void {
		$this->ability_names[] = 'zehnmcp/list-posts';

		ZehnMCP_register_ability(
			'zehnmcp/list-posts',
			array(
				'label'               => __( 'List Posts', 'zehnmcp' ),
				'description'         => __( 'Returns a list of WordPress posts, pages, or any post type. Supports filtering by status, type, author, date, and ordering.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_list_posts' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_type'  => array(
							'type'        => 'string',
							'description' => __( 'Post type: post, page, or any CPT slug. Default: post.', 'zehnmcp' ),
						),
						'status'     => array(
							'type'        => 'string',
							'enum'        => array( 'publish', 'draft', 'pending', 'private', 'trash', 'any' ),
							'description' => __( 'Post status filter. Default: any.', 'zehnmcp' ),
						),
						'per_page'   => array(
							'type'        => 'integer',
							'description' => __( 'Results per page (1-100). Default: 20.', 'zehnmcp' ),
						),
						'page'       => array(
							'type'        => 'integer',
							'description' => __( 'Page number. Default: 1.', 'zehnmcp' ),
						),
						'orderby'    => array(
							'type'        => 'string',
							'enum'        => array( 'date', 'title', 'modified', 'ID', 'menu_order' ),
							'description' => __( 'Order by field. Default: date.', 'zehnmcp' ),
						),
						'order'      => array(
							'type'        => 'string',
							'enum'        => array( 'ASC', 'DESC' ),
							'description' => __( 'Sort direction. Default: DESC.', 'zehnmcp' ),
						),
						'search'     => array(
							'type'        => 'string',
							'description' => __( 'Search keyword to filter results.', 'zehnmcp' ),
						),
						'author'     => array(
							'type'        => 'integer',
							'description' => __( 'Filter by author user ID.', 'zehnmcp' ),
						),
						'category'   => array(
							'type'        => 'string',
							'description' => __( 'Filter by category slug.', 'zehnmcp' ),
						),
						'tag'        => array(
							'type'        => 'string',
							'description' => __( 'Filter by tag slug.', 'zehnmcp' ),
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'posts'       => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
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

	public function execute_list_posts( $input ) {
		$post_type = sanitize_key( $input['post_type'] ?? 'post' );
		$status    = sanitize_key( $input['status'] ?? 'any' );
		$per_page  = min( max( absint( $input['per_page'] ?? 20 ), 1 ), 100 );
		$page      = max( absint( $input['page'] ?? 1 ), 1 );
		$orderby   = sanitize_key( $input['orderby'] ?? 'date' );
		$order     = strtoupper( sanitize_key( $input['order'] ?? 'DESC' ) );

		$args = array(
			'post_type'      => $post_type,
			'post_status'    => $status,
			'posts_per_page' => $per_page,
			'paged'          => $page,
			'orderby'        => $orderby,
			'order'          => in_array( $order, array( 'ASC', 'DESC' ), true ) ? $order : 'DESC',
		);

		if ( ! empty( $input['search'] ) ) {
			$args['s'] = sanitize_text_field( $input['search'] );
		}
		if ( ! empty( $input['author'] ) ) {
			$args['author'] = absint( $input['author'] );
		}
		if ( ! empty( $input['category'] ) ) {
			$args['category_name'] = sanitize_text_field( $input['category'] );
		}
		if ( ! empty( $input['tag'] ) ) {
			$args['tag'] = sanitize_text_field( $input['tag'] );
		}

		$query = new \WP_Query( $args );
		$posts = array();

		foreach ( $query->posts as $post ) {
			$posts[] = array(
				'post_id'   => $post->ID,
				'title'     => $post->post_title,
				'slug'      => $post->post_name,
				'status'    => $post->post_status,
				'type'      => $post->post_type,
				'author_id' => (int) $post->post_author,
				'date'      => $post->post_date,
				'modified'  => $post->post_modified,
				'excerpt'   => wp_trim_words( $post->post_excerpt ?: $post->post_content, 30 ),
				'url'       => get_permalink( $post->ID ),
			);
		}

		return array(
			'posts'       => $posts,
			'total'       => (int) $query->found_posts,
			'total_pages' => (int) $query->max_num_pages,
		);
	}

	// -------------------------------------------------------------------------
	// get-post
	// -------------------------------------------------------------------------

	private function register_get_post(): void {
		$this->ability_names[] = 'zehnmcp/get-post';

		ZehnMCP_register_ability(
			'zehnmcp/get-post',
			array(
				'label'               => __( 'Get Post', 'zehnmcp' ),
				'description'         => __( 'Returns full details of a single post/page including title, content, excerpt, meta, featured image, categories, tags, and SEO fields.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_get_post' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_id' => array(
							'type'        => 'integer',
							'description' => __( 'The WordPress post/page ID.', 'zehnmcp' ),
						),
					),
					'required'   => array( 'post_id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'post' => array( 'type' => 'object' ),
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

	public function execute_get_post( $input ) {
		$post_id = absint( $input['post_id'] ?? 0 );

		if ( ! $post_id ) {
			return new \WP_Error( 'missing_post_id', __( 'The post_id parameter is required.', 'zehnmcp' ) );
		}

		$post = get_post( $post_id );
		if ( ! $post ) {
			return new \WP_Error( 'post_not_found', __( 'Post not found.', 'zehnmcp' ) );
		}

		$categories = wp_get_post_categories( $post_id, array( 'fields' => 'all' ) );
		$tags       = wp_get_post_tags( $post_id, array( 'fields' => 'all' ) );
		$thumbnail  = get_the_post_thumbnail_url( $post_id, 'full' );

		return array(
			'post' => array(
				'post_id'        => $post->ID,
				'title'          => $post->post_title,
				'slug'           => $post->post_name,
				'content'        => $post->post_content,
				'excerpt'        => $post->post_excerpt,
				'status'         => $post->post_status,
				'type'           => $post->post_type,
				'author_id'      => (int) $post->post_author,
				'date'           => $post->post_date,
				'modified'       => $post->post_modified,
				'url'            => get_permalink( $post->ID ),
				'edit_url'       => get_edit_post_link( $post->ID, 'raw' ),
				'featured_image' => $thumbnail ?: '',
				'template'       => get_page_template_slug( $post->ID ),
				'menu_order'     => $post->menu_order,
				'parent_id'      => (int) $post->post_parent,
				'categories'     => array_map( function ( $cat ) {
					return array( 'id' => $cat->term_id, 'name' => $cat->name, 'slug' => $cat->slug );
				}, is_array( $categories ) ? $categories : array() ),
				'tags'           => array_map( function ( $tag ) {
					return array( 'id' => $tag->term_id, 'name' => $tag->name, 'slug' => $tag->slug );
				}, is_array( $tags ) ? $tags : array() ),
				'meta'           => get_post_meta( $post_id ),
			),
		);
	}

	// -------------------------------------------------------------------------
	// create-post
	// -------------------------------------------------------------------------

	private function register_create_post(): void {
		$this->ability_names[] = 'zehnmcp/create-post';

		ZehnMCP_register_ability(
			'zehnmcp/create-post',
			array(
				'label'               => __( 'Create Post', 'zehnmcp' ),
				'description'         => __( 'Creates a new WordPress post or page with title, content, excerpt, status, categories, tags, featured image, and custom meta fields.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_create_post' ),
				'permission_callback' => array( $this, 'check_create_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'title'          => array( 'type' => 'string', 'description' => __( 'Post title.', 'zehnmcp' ) ),
						'content'        => array( 'type' => 'string', 'description' => __( 'Post content (HTML).', 'zehnmcp' ) ),
						'excerpt'        => array( 'type' => 'string', 'description' => __( 'Post excerpt.', 'zehnmcp' ) ),
						'status'         => array( 'type' => 'string', 'enum' => array( 'draft', 'publish', 'pending', 'private' ), 'description' => __( 'Post status. Default: draft.', 'zehnmcp' ) ),
						'post_type'      => array( 'type' => 'string', 'description' => __( 'Post type. Default: post.', 'zehnmcp' ) ),
						'slug'           => array( 'type' => 'string', 'description' => __( 'URL slug.', 'zehnmcp' ) ),
						'categories'     => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ), 'description' => __( 'Category IDs.', 'zehnmcp' ) ),
						'tags'           => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'description' => __( 'Tag names or slugs.', 'zehnmcp' ) ),
						'featured_image' => array( 'type' => 'integer', 'description' => __( 'Featured image attachment ID.', 'zehnmcp' ) ),
						'parent_id'      => array( 'type' => 'integer', 'description' => __( 'Parent post ID (for pages).', 'zehnmcp' ) ),
						'template'       => array( 'type' => 'string', 'description' => __( 'Page template file.', 'zehnmcp' ) ),
						'menu_order'     => array( 'type' => 'integer', 'description' => __( 'Menu order.', 'zehnmcp' ) ),
						'meta'           => array( 'type' => 'object', 'description' => __( 'Custom meta fields (key-value pairs).', 'zehnmcp' ) ),
					),
					'required'   => array( 'title' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'     => array( 'type' => 'integer' ),
						'title'       => array( 'type' => 'string' ),
						'url'         => array( 'type' => 'string' ),
						'edit_url'    => array( 'type' => 'string' ),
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

	public function execute_create_post( $input ) {
		$title = sanitize_text_field( $input['title'] ?? '' );
		if ( empty( $title ) ) {
			return new \WP_Error( 'missing_title', __( 'The title parameter is required.', 'zehnmcp' ) );
		}

		$post_args = array(
			'post_title'   => $title,
			'post_content' => wp_kses_post( $input['content'] ?? '' ),
			'post_excerpt' => sanitize_textarea_field( $input['excerpt'] ?? '' ),
			'post_status'  => sanitize_key( $input['status'] ?? 'draft' ),
			'post_type'    => sanitize_key( $input['post_type'] ?? 'post' ),
		);

		if ( ! empty( $input['slug'] ) ) {
			$post_args['post_name'] = sanitize_title( $input['slug'] );
		}
		if ( ! empty( $input['parent_id'] ) ) {
			$post_args['post_parent'] = absint( $input['parent_id'] );
		}
		if ( isset( $input['menu_order'] ) ) {
			$post_args['menu_order'] = intval( $input['menu_order'] );
		}

		$post_id = wp_insert_post( $post_args, true );

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		// Categories.
		if ( ! empty( $input['categories'] ) && is_array( $input['categories'] ) ) {
			wp_set_post_categories( $post_id, array_map( 'absint', $input['categories'] ) );
		}

		// Tags.
		if ( ! empty( $input['tags'] ) && is_array( $input['tags'] ) ) {
			wp_set_post_tags( $post_id, array_map( 'sanitize_text_field', $input['tags'] ) );
		}

		// Featured image.
		if ( ! empty( $input['featured_image'] ) ) {
			set_post_thumbnail( $post_id, absint( $input['featured_image'] ) );
		}

		// Template.
		if ( ! empty( $input['template'] ) ) {
			update_post_meta( $post_id, '_wp_page_template', sanitize_text_field( $input['template'] ) );
		}

		// Custom meta.
		if ( ! empty( $input['meta'] ) && is_array( $input['meta'] ) ) {
			foreach ( $input['meta'] as $key => $value ) {
				update_post_meta( $post_id, sanitize_key( $key ), sanitize_text_field( $value ) );
			}
		}

		return array(
			'post_id'  => $post_id,
			'title'    => $title,
			'url'      => get_permalink( $post_id ),
			'edit_url' => get_edit_post_link( $post_id, 'raw' ),
		);
	}

	// -------------------------------------------------------------------------
	// update-post
	// -------------------------------------------------------------------------

	private function register_update_post(): void {
		$this->ability_names[] = 'zehnmcp/update-post';

		ZehnMCP_register_ability(
			'zehnmcp/update-post',
			array(
				'label'               => __( 'Update Post', 'zehnmcp' ),
				'description'         => __( 'Updates an existing WordPress post or page. Only provided fields are changed; other fields remain untouched.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_update_post' ),
				'permission_callback' => array( $this, 'check_edit_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'        => array( 'type' => 'integer', 'description' => __( 'The post ID to update.', 'zehnmcp' ) ),
						'title'          => array( 'type' => 'string', 'description' => __( 'New title.', 'zehnmcp' ) ),
						'content'        => array( 'type' => 'string', 'description' => __( 'New content (HTML).', 'zehnmcp' ) ),
						'excerpt'        => array( 'type' => 'string', 'description' => __( 'New excerpt.', 'zehnmcp' ) ),
						'status'         => array( 'type' => 'string', 'enum' => array( 'draft', 'publish', 'pending', 'private', 'trash' ), 'description' => __( 'New status.', 'zehnmcp' ) ),
						'slug'           => array( 'type' => 'string', 'description' => __( 'New URL slug.', 'zehnmcp' ) ),
						'categories'     => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ), 'description' => __( 'Category IDs (replaces existing).', 'zehnmcp' ) ),
						'tags'           => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'description' => __( 'Tag names (replaces existing).', 'zehnmcp' ) ),
						'featured_image' => array( 'type' => 'integer', 'description' => __( 'Featured image attachment ID. Use 0 to remove.', 'zehnmcp' ) ),
						'meta'           => array( 'type' => 'object', 'description' => __( 'Custom meta fields to update.', 'zehnmcp' ) ),
					),
					'required'   => array( 'post_id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'success' => array( 'type' => 'boolean' ),
						'post_id' => array( 'type' => 'integer' ),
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

	public function execute_update_post( $input ) {
		$post_id = absint( $input['post_id'] ?? 0 );
		if ( ! $post_id ) {
			return new \WP_Error( 'missing_post_id', __( 'The post_id parameter is required.', 'zehnmcp' ) );
		}

		$post = get_post( $post_id );
		if ( ! $post ) {
			return new \WP_Error( 'post_not_found', __( 'Post not found.', 'zehnmcp' ) );
		}

		$post_args = array( 'ID' => $post_id );

		if ( isset( $input['title'] ) ) {
			$post_args['post_title'] = sanitize_text_field( $input['title'] );
		}
		if ( isset( $input['content'] ) ) {
			$post_args['post_content'] = wp_kses_post( $input['content'] );
		}
		if ( isset( $input['excerpt'] ) ) {
			$post_args['post_excerpt'] = sanitize_textarea_field( $input['excerpt'] );
		}
		if ( isset( $input['status'] ) ) {
			$post_args['post_status'] = sanitize_key( $input['status'] );
		}
		if ( isset( $input['slug'] ) ) {
			$post_args['post_name'] = sanitize_title( $input['slug'] );
		}

		$result = wp_update_post( $post_args, true );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( isset( $input['categories'] ) && is_array( $input['categories'] ) ) {
			wp_set_post_categories( $post_id, array_map( 'absint', $input['categories'] ) );
		}
		if ( isset( $input['tags'] ) && is_array( $input['tags'] ) ) {
			wp_set_post_tags( $post_id, array_map( 'sanitize_text_field', $input['tags'] ) );
		}
		if ( isset( $input['featured_image'] ) ) {
			$img_id = absint( $input['featured_image'] );
			if ( $img_id ) {
				set_post_thumbnail( $post_id, $img_id );
			} else {
				delete_post_thumbnail( $post_id );
			}
		}
		if ( ! empty( $input['meta'] ) && is_array( $input['meta'] ) ) {
			foreach ( $input['meta'] as $key => $value ) {
				update_post_meta( $post_id, sanitize_key( $key ), sanitize_text_field( $value ) );
			}
		}

		return array( 'success' => true, 'post_id' => $post_id );
	}

	// -------------------------------------------------------------------------
	// delete-post
	// -------------------------------------------------------------------------

	private function register_delete_post(): void {
		$this->ability_names[] = 'zehnmcp/delete-post';

		ZehnMCP_register_ability(
			'zehnmcp/delete-post',
			array(
				'label'               => __( 'Delete Post', 'zehnmcp' ),
				'description'         => __( 'Moves a post to trash or permanently deletes it.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_delete_post' ),
				'permission_callback' => array( $this, 'check_delete_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'   => array( 'type' => 'integer', 'description' => __( 'The post ID to delete.', 'zehnmcp' ) ),
						'force'     => array( 'type' => 'boolean', 'description' => __( 'If true, permanently deletes instead of trashing. Default: false.', 'zehnmcp' ) ),
					),
					'required'   => array( 'post_id' ),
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

	public function execute_delete_post( $input ) {
		$post_id = absint( $input['post_id'] ?? 0 );
		$force   = ! empty( $input['force'] );

		if ( ! $post_id ) {
			return new \WP_Error( 'missing_post_id', __( 'The post_id parameter is required.', 'zehnmcp' ) );
		}

		$result = wp_delete_post( $post_id, $force );
		if ( ! $result ) {
			return new \WP_Error( 'delete_failed', __( 'Failed to delete post.', 'zehnmcp' ) );
		}

		return array(
			'success' => true,
			'action'  => $force ? 'deleted' : 'trashed',
		);
	}

	// -------------------------------------------------------------------------
	// list-post-types
	// -------------------------------------------------------------------------

	private function register_list_post_types(): void {
		$this->ability_names[] = 'zehnmcp/list-post-types';

		ZehnMCP_register_ability(
			'zehnmcp/list-post-types',
			array(
				'label'               => __( 'List Post Types', 'zehnmcp' ),
				'description'         => __( 'Returns all registered post types with their labels, supports, and capabilities.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_list_post_types' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => new \stdClass(),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'post_types' => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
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

	public function execute_list_post_types( $input = null ) {
		$types  = get_post_types( array( 'public' => true ), 'objects' );
		$result = array();

		foreach ( $types as $type ) {
			$result[] = array(
				'name'        => $type->name,
				'label'       => $type->label,
				'description' => $type->description,
				'hierarchical' => $type->hierarchical,
				'has_archive' => $type->has_archive,
				'supports'    => get_all_post_type_supports( $type->name ),
			);
		}

		return array( 'post_types' => $result );
	}

	// -------------------------------------------------------------------------
	// search-content
	// -------------------------------------------------------------------------

	private function register_search_content(): void {
		$this->ability_names[] = 'zehnmcp/search-content';

		ZehnMCP_register_ability(
			'zehnmcp/search-content',
			array(
				'label'               => __( 'Search Content', 'zehnmcp' ),
				'description'         => __( 'Full-text search across all WordPress content (posts, pages, CPTs). Returns matching results with excerpts highlighting the search term.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_search_content' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'query'     => array( 'type' => 'string', 'description' => __( 'Search query string.', 'zehnmcp' ) ),
						'post_type' => array( 'type' => 'string', 'description' => __( 'Limit to post type. Default: any public type.', 'zehnmcp' ) ),
						'per_page'  => array( 'type' => 'integer', 'description' => __( 'Results per page (1-50). Default: 10.', 'zehnmcp' ) ),
					),
					'required'   => array( 'query' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'results' => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
						'total'   => array( 'type' => 'integer' ),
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

	public function execute_search_content( $input ) {
		$query    = sanitize_text_field( $input['query'] ?? '' );
		$per_page = min( max( absint( $input['per_page'] ?? 10 ), 1 ), 50 );

		if ( empty( $query ) ) {
			return new \WP_Error( 'missing_query', __( 'The query parameter is required.', 'zehnmcp' ) );
		}

		$args = array(
			's'              => $query,
			'posts_per_page' => $per_page,
			'post_type'      => ! empty( $input['post_type'] ) ? sanitize_key( $input['post_type'] ) : 'any',
			'post_status'    => 'publish',
		);

		$wp_query = new \WP_Query( $args );
		$results  = array();

		foreach ( $wp_query->posts as $post ) {
			$results[] = array(
				'post_id' => $post->ID,
				'title'   => $post->post_title,
				'type'    => $post->post_type,
				'url'     => get_permalink( $post->ID ),
				'excerpt' => wp_trim_words( $post->post_content, 40 ),
				'date'    => $post->post_date,
			);
		}

		return array(
			'results' => $results,
			'total'   => (int) $wp_query->found_posts,
		);
	}
}
