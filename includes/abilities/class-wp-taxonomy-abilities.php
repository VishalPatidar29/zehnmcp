<?php
/**
 * WordPress taxonomy MCP abilities.
 *
 * @package ZehnMCP
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ZehnMCP_WP_Taxonomy_Abilities {

	private $ability_names = array();

	public function get_ability_names(): array {
		return $this->ability_names;
	}

	public function register(): void {
		$this->register_list_taxonomies();
		$this->register_list_terms();
		$this->register_create_term();
		$this->register_update_term();
		$this->register_delete_term();
	}

	public function check_read_permission(): bool {
		return current_user_can( 'edit_posts' );
	}

	public function check_edit_permission(): bool {
		return current_user_can( 'manage_categories' );
	}

	// -------------------------------------------------------------------------
	// list-taxonomies
	// -------------------------------------------------------------------------

	private function register_list_taxonomies(): void {
		$this->ability_names[] = 'zehnmcp/list-taxonomies';

		ZehnMCP_register_ability(
			'zehnmcp/list-taxonomies',
			array(
				'label'               => __( 'List Taxonomies', 'zehnmcp' ),
				'description'         => __( 'Returns all registered taxonomies (categories, tags, custom taxonomies).', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_list_taxonomies' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array( 'type' => 'object', 'properties' => new \stdClass() ),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'taxonomies' => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
					),
				),
				'meta' => array(
					'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_list_taxonomies( $input = null ) {
		$taxonomies = get_taxonomies( array( 'public' => true ), 'objects' );
		$result     = array();

		foreach ( $taxonomies as $tax ) {
			$result[] = array(
				'name'         => $tax->name,
				'label'        => $tax->label,
				'hierarchical' => $tax->hierarchical,
				'post_types'   => $tax->object_type,
				'count'        => wp_count_terms( array( 'taxonomy' => $tax->name ) ),
			);
		}

		return array( 'taxonomies' => $result );
	}

	// -------------------------------------------------------------------------
	// list-terms
	// -------------------------------------------------------------------------

	private function register_list_terms(): void {
		$this->ability_names[] = 'zehnmcp/list-terms';

		ZehnMCP_register_ability(
			'zehnmcp/list-terms',
			array(
				'label'               => __( 'List Terms', 'zehnmcp' ),
				'description'         => __( 'Returns terms for a taxonomy (categories, tags, etc). Supports search, parent filtering, and pagination.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_list_terms' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'taxonomy'  => array( 'type' => 'string', 'description' => __( 'Taxonomy name: category, post_tag, or custom.', 'zehnmcp' ) ),
						'search'    => array( 'type' => 'string', 'description' => __( 'Search term names.', 'zehnmcp' ) ),
						'parent'    => array( 'type' => 'integer', 'description' => __( 'Filter by parent term ID.', 'zehnmcp' ) ),
						'per_page'  => array( 'type' => 'integer', 'description' => __( 'Results per page. Default: 50.', 'zehnmcp' ) ),
						'hide_empty' => array( 'type' => 'boolean', 'description' => __( 'Hide empty terms. Default: false.', 'zehnmcp' ) ),
					),
					'required' => array( 'taxonomy' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'terms' => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
					),
				),
				'meta' => array(
					'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_list_terms( $input ) {
		$taxonomy = sanitize_key( $input['taxonomy'] ?? '' );
		if ( empty( $taxonomy ) || ! taxonomy_exists( $taxonomy ) ) {
			return new \WP_Error( 'invalid_taxonomy', __( 'Invalid or missing taxonomy.', 'zehnmcp' ) );
		}

		$args = array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => ! empty( $input['hide_empty'] ),
			'number'     => min( max( absint( $input['per_page'] ?? 50 ), 1 ), 200 ),
		);

		if ( ! empty( $input['search'] ) ) {
			$args['search'] = sanitize_text_field( $input['search'] );
		}
		if ( isset( $input['parent'] ) ) {
			$args['parent'] = absint( $input['parent'] );
		}

		$terms  = get_terms( $args );
		$result = array();

		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				$result[] = array(
					'term_id'     => $term->term_id,
					'name'        => $term->name,
					'slug'        => $term->slug,
					'description' => $term->description,
					'parent'      => $term->parent,
					'count'       => $term->count,
				);
			}
		}

		return array( 'terms' => $result );
	}

	// -------------------------------------------------------------------------
	// create-term
	// -------------------------------------------------------------------------

	private function register_create_term(): void {
		$this->ability_names[] = 'zehnmcp/create-term';

		ZehnMCP_register_ability(
			'zehnmcp/create-term',
			array(
				'label'               => __( 'Create Term', 'zehnmcp' ),
				'description'         => __( 'Creates a new term (category, tag, or custom taxonomy term).', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_create_term' ),
				'permission_callback' => array( $this, 'check_edit_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'taxonomy'    => array( 'type' => 'string', 'description' => __( 'Taxonomy name.', 'zehnmcp' ) ),
						'name'        => array( 'type' => 'string', 'description' => __( 'Term name.', 'zehnmcp' ) ),
						'slug'        => array( 'type' => 'string', 'description' => __( 'Term slug.', 'zehnmcp' ) ),
						'description' => array( 'type' => 'string', 'description' => __( 'Term description.', 'zehnmcp' ) ),
						'parent'      => array( 'type' => 'integer', 'description' => __( 'Parent term ID (for hierarchical taxonomies).', 'zehnmcp' ) ),
					),
					'required' => array( 'taxonomy', 'name' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'term_id' => array( 'type' => 'integer' ),
						'name'    => array( 'type' => 'string' ),
						'slug'    => array( 'type' => 'string' ),
					),
				),
				'meta' => array(
					'annotations' => array( 'readonly' => false, 'destructive' => false, 'idempotent' => false ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_create_term( $input ) {
		$taxonomy = sanitize_key( $input['taxonomy'] ?? '' );
		$name     = sanitize_text_field( $input['name'] ?? '' );

		if ( empty( $taxonomy ) || ! taxonomy_exists( $taxonomy ) ) {
			return new \WP_Error( 'invalid_taxonomy', __( 'Invalid or missing taxonomy.', 'zehnmcp' ) );
		}
		if ( empty( $name ) ) {
			return new \WP_Error( 'missing_name', __( 'The name parameter is required.', 'zehnmcp' ) );
		}

		$args = array();
		if ( ! empty( $input['slug'] ) ) {
			$args['slug'] = sanitize_title( $input['slug'] );
		}
		if ( ! empty( $input['description'] ) ) {
			$args['description'] = sanitize_textarea_field( $input['description'] );
		}
		if ( isset( $input['parent'] ) ) {
			$args['parent'] = absint( $input['parent'] );
		}

		$result = wp_insert_term( $name, $taxonomy, $args );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$term = get_term( $result['term_id'], $taxonomy );

		return array(
			'term_id' => $result['term_id'],
			'name'    => $term->name,
			'slug'    => $term->slug,
		);
	}

	// -------------------------------------------------------------------------
	// update-term
	// -------------------------------------------------------------------------

	private function register_update_term(): void {
		$this->ability_names[] = 'zehnmcp/update-term';

		ZehnMCP_register_ability(
			'zehnmcp/update-term',
			array(
				'label'               => __( 'Update Term', 'zehnmcp' ),
				'description'         => __( 'Updates an existing taxonomy term.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_update_term' ),
				'permission_callback' => array( $this, 'check_edit_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'term_id'     => array( 'type' => 'integer', 'description' => __( 'The term ID.', 'zehnmcp' ) ),
						'taxonomy'    => array( 'type' => 'string', 'description' => __( 'Taxonomy name.', 'zehnmcp' ) ),
						'name'        => array( 'type' => 'string', 'description' => __( 'New name.', 'zehnmcp' ) ),
						'slug'        => array( 'type' => 'string', 'description' => __( 'New slug.', 'zehnmcp' ) ),
						'description' => array( 'type' => 'string', 'description' => __( 'New description.', 'zehnmcp' ) ),
					),
					'required' => array( 'term_id', 'taxonomy' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array( 'success' => array( 'type' => 'boolean' ) ),
				),
				'meta' => array(
					'annotations' => array( 'readonly' => false, 'destructive' => false, 'idempotent' => true ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_update_term( $input ) {
		$term_id  = absint( $input['term_id'] ?? 0 );
		$taxonomy = sanitize_key( $input['taxonomy'] ?? '' );

		if ( ! $term_id || empty( $taxonomy ) ) {
			return new \WP_Error( 'missing_params', __( 'term_id and taxonomy are required.', 'zehnmcp' ) );
		}

		$args = array();
		if ( isset( $input['name'] ) ) {
			$args['name'] = sanitize_text_field( $input['name'] );
		}
		if ( isset( $input['slug'] ) ) {
			$args['slug'] = sanitize_title( $input['slug'] );
		}
		if ( isset( $input['description'] ) ) {
			$args['description'] = sanitize_textarea_field( $input['description'] );
		}

		$result = wp_update_term( $term_id, $taxonomy, $args );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array( 'success' => true );
	}

	// -------------------------------------------------------------------------
	// delete-term
	// -------------------------------------------------------------------------

	private function register_delete_term(): void {
		$this->ability_names[] = 'zehnmcp/delete-term';

		ZehnMCP_register_ability(
			'zehnmcp/delete-term',
			array(
				'label'               => __( 'Delete Term', 'zehnmcp' ),
				'description'         => __( 'Deletes a taxonomy term.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_delete_term' ),
				'permission_callback' => array( $this, 'check_edit_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'term_id'  => array( 'type' => 'integer', 'description' => __( 'The term ID to delete.', 'zehnmcp' ) ),
						'taxonomy' => array( 'type' => 'string', 'description' => __( 'Taxonomy name.', 'zehnmcp' ) ),
					),
					'required' => array( 'term_id', 'taxonomy' ),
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

	public function execute_delete_term( $input ) {
		$term_id  = absint( $input['term_id'] ?? 0 );
		$taxonomy = sanitize_key( $input['taxonomy'] ?? '' );

		if ( ! $term_id || empty( $taxonomy ) ) {
			return new \WP_Error( 'missing_params', __( 'term_id and taxonomy are required.', 'zehnmcp' ) );
		}

		$result = wp_delete_term( $term_id, $taxonomy );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( false === $result ) {
			return new \WP_Error( 'delete_failed', __( 'Failed to delete term.', 'zehnmcp' ) );
		}

		return array( 'success' => true );
	}
}
