<?php
/**
 * Yoast SEO MCP abilities.
 *
 * Registers tools for reading and updating Yoast SEO metadata
 * (title, meta description, focus keyword) on any post type.
 *
 * @package ZehnMCP
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ZehnMCP_WP_SEO_Abilities {

	private $ability_names = array();

	/**
	 * Yoast meta keys we manage.
	 */
	private const META_KEYS = array(
		'seo_title'  => '_yoast_wpseo_title',
		'meta_desc'  => '_yoast_wpseo_metadesc',
		'focus_kw'   => '_yoast_wpseo_focuskw',
	);

	public function get_ability_names(): array {
		return $this->ability_names;
	}

	public function register(): void {
		$this->register_get_seo();
		$this->register_update_seo();
		$this->register_bulk_get_seo();
	}

	public function check_read_permission(): bool {
		return current_user_can( 'edit_posts' );
	}

	public function check_edit_permission(): bool {
		return current_user_can( 'edit_posts' );
	}

	// -------------------------------------------------------------------------
	// get-seo — read SEO fields for a single post
	// -------------------------------------------------------------------------

	private function register_get_seo(): void {
		$this->ability_names[] = 'zehnmcp/get-seo';

		ZehnMCP_register_ability(
			'zehnmcp/get-seo',
			array(
				'label'               => __( 'Get SEO Data', 'zehnmcp' ),
				'description'         => __( 'Returns Yoast SEO title, meta description, and focus keyword for a post/page.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_get_seo' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_id' => array( 'type' => 'integer', 'description' => __( 'The post/page ID.', 'zehnmcp' ) ),
					),
					'required' => array( 'post_id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'    => array( 'type' => 'integer' ),
						'post_title' => array( 'type' => 'string' ),
						'post_type'  => array( 'type' => 'string' ),
						'seo_title'  => array( 'type' => 'string' ),
						'meta_desc'  => array( 'type' => 'string' ),
						'focus_kw'   => array( 'type' => 'string' ),
					),
				),
				'meta' => array(
					'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_get_seo( $input ) {
		$post_id = absint( $input['post_id'] ?? 0 );
		if ( ! $post_id ) {
			return new \WP_Error( 'missing_post_id', __( 'The post_id parameter is required.', 'zehnmcp' ) );
		}

		$post = get_post( $post_id );
		if ( ! $post ) {
			return new \WP_Error( 'post_not_found', __( 'Post not found.', 'zehnmcp' ) );
		}

		return array(
			'post_id'    => $post->ID,
			'post_title' => $post->post_title,
			'post_type'  => $post->post_type,
			'seo_title'  => (string) get_post_meta( $post_id, self::META_KEYS['seo_title'], true ),
			'meta_desc'  => (string) get_post_meta( $post_id, self::META_KEYS['meta_desc'], true ),
			'focus_kw'   => (string) get_post_meta( $post_id, self::META_KEYS['focus_kw'], true ),
		);
	}

	// -------------------------------------------------------------------------
	// update-seo — update SEO fields for a single post
	// -------------------------------------------------------------------------

	private function register_update_seo(): void {
		$this->ability_names[] = 'zehnmcp/update-seo';

		ZehnMCP_register_ability(
			'zehnmcp/update-seo',
			array(
				'label'               => __( 'Update SEO Data', 'zehnmcp' ),
				'description'         => __( 'Updates Yoast SEO title, meta description, and/or focus keyword for any post type. Only provided fields are updated.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_update_seo' ),
				'permission_callback' => array( $this, 'check_edit_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'   => array( 'type' => 'integer', 'description' => __( 'The post/page ID.', 'zehnmcp' ) ),
						'seo_title' => array( 'type' => 'string', 'description' => __( 'Yoast SEO title. Supports Yoast variables like %%title%% %%sep%% %%sitename%%.', 'zehnmcp' ) ),
						'meta_desc' => array( 'type' => 'string', 'description' => __( 'Meta description (recommended: 120-160 characters).', 'zehnmcp' ) ),
						'focus_kw'  => array( 'type' => 'string', 'description' => __( 'Focus keyphrase for SEO analysis.', 'zehnmcp' ) ),
					),
					'required' => array( 'post_id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'success'   => array( 'type' => 'boolean' ),
						'post_id'   => array( 'type' => 'integer' ),
						'updated'   => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
						'seo_title' => array( 'type' => 'string' ),
						'meta_desc' => array( 'type' => 'string' ),
						'focus_kw'  => array( 'type' => 'string' ),
					),
				),
				'meta' => array(
					'annotations' => array( 'readonly' => false, 'destructive' => false, 'idempotent' => true ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_update_seo( $input ) {
		$post_id = absint( $input['post_id'] ?? 0 );
		if ( ! $post_id ) {
			return new \WP_Error( 'missing_post_id', __( 'The post_id parameter is required.', 'zehnmcp' ) );
		}

		$post = get_post( $post_id );
		if ( ! $post ) {
			return new \WP_Error( 'post_not_found', __( 'Post not found.', 'zehnmcp' ) );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new \WP_Error( 'forbidden', __( 'You do not have permission to edit this post.', 'zehnmcp' ) );
		}

		$updated = array();

		if ( isset( $input['seo_title'] ) ) {
			update_post_meta( $post_id, self::META_KEYS['seo_title'], sanitize_text_field( $input['seo_title'] ) );
			$updated[] = 'seo_title';
		}

		if ( isset( $input['meta_desc'] ) ) {
			update_post_meta( $post_id, self::META_KEYS['meta_desc'], sanitize_textarea_field( $input['meta_desc'] ) );
			$updated[] = 'meta_desc';
		}

		if ( isset( $input['focus_kw'] ) ) {
			update_post_meta( $post_id, self::META_KEYS['focus_kw'], sanitize_text_field( $input['focus_kw'] ) );
			$updated[] = 'focus_kw';
		}

		if ( empty( $updated ) ) {
			return new \WP_Error( 'no_fields', __( 'At least one of seo_title, meta_desc, or focus_kw is required.', 'zehnmcp' ) );
		}

		return array(
			'success'   => true,
			'post_id'   => $post_id,
			'updated'   => $updated,
			'seo_title' => (string) get_post_meta( $post_id, self::META_KEYS['seo_title'], true ),
			'meta_desc' => (string) get_post_meta( $post_id, self::META_KEYS['meta_desc'], true ),
			'focus_kw'  => (string) get_post_meta( $post_id, self::META_KEYS['focus_kw'], true ),
		);
	}

	// -------------------------------------------------------------------------
	// bulk-get-seo — read SEO fields for multiple posts at once
	// -------------------------------------------------------------------------

	private function register_bulk_get_seo(): void {
		$this->ability_names[] = 'zehnmcp/bulk-get-seo';

		ZehnMCP_register_ability(
			'zehnmcp/bulk-get-seo',
			array(
				'label'               => __( 'Bulk Get SEO Data', 'zehnmcp' ),
				'description'         => __( 'Returns Yoast SEO data for multiple posts at once. Useful for auditing SEO across pages.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_bulk_get_seo' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_ids'  => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'description' => __( 'Array of post/page IDs (max 50).', 'zehnmcp' ),
						),
						'post_type' => array( 'type' => 'string', 'description' => __( 'Alternatively, fetch SEO data for all published posts of this type (e.g. "post", "page"). Max 50.', 'zehnmcp' ) ),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'posts' => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
					),
				),
				'meta' => array(
					'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_bulk_get_seo( $input ) {
		$post_ids = array();

		if ( ! empty( $input['post_ids'] ) && is_array( $input['post_ids'] ) ) {
			$post_ids = array_map( 'absint', array_slice( $input['post_ids'], 0, 50 ) );
		} elseif ( ! empty( $input['post_type'] ) ) {
			$query = new \WP_Query( array(
				'post_type'      => sanitize_key( $input['post_type'] ),
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			) );
			$post_ids = $query->posts;
		} else {
			return new \WP_Error( 'missing_params', __( 'Provide either post_ids or post_type.', 'zehnmcp' ) );
		}

		$results = array();
		foreach ( $post_ids as $pid ) {
			$post = get_post( $pid );
			if ( ! $post ) {
				continue;
			}

			$results[] = array(
				'post_id'    => $post->ID,
				'post_title' => $post->post_title,
				'post_type'  => $post->post_type,
				'status'     => $post->post_status,
				'seo_title'  => (string) get_post_meta( $pid, self::META_KEYS['seo_title'], true ),
				'meta_desc'  => (string) get_post_meta( $pid, self::META_KEYS['meta_desc'], true ),
				'focus_kw'   => (string) get_post_meta( $pid, self::META_KEYS['focus_kw'], true ),
			);
		}

		return array( 'posts' => $results );
	}
}
