<?php
/**
 * Gutenberg block management abilities.
 *
 * Provides MCP tools to read and manipulate Gutenberg blocks inside
 * WordPress posts and pages using the native block parser/serializer.
 *
 * @package ZehnMCP
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers MCP abilities for Gutenberg block management.
 *
 * @since 1.0.0
 */
class ZehnMCP_Gutenberg_Abilities {

	/**
	 * Names of all abilities registered by this class.
	 *
	 * @var string[]
	 */
	private $ability_names = array();

	/**
	 * Returns the names of all registered abilities.
	 *
	 * @since 1.0.0
	 *
	 * @return string[]
	 */
	public function get_ability_names(): array {
		return $this->ability_names;
	}

	/**
	 * Registers all Gutenberg abilities.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		$this->register_get_post_blocks();
		$this->register_insert_block();
		$this->register_update_block();
		$this->register_delete_block();
		$this->register_reorder_blocks();
	}

	/**
	 * Permission check for read operations.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function check_read_permission(): bool {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Permission check for write operations.
	 *
	 * Verifies both general edit_posts capability and per-post edit_post capability.
	 *
	 * @since 1.0.0
	 *
	 * @param array|null $input Ability input containing post_id.
	 * @return bool
	 */
	public function check_edit_permission( $input = null ): bool {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return false;
		}

		if ( ! empty( $input['post_id'] ) ) {
			$post_id = absint( $input['post_id'] );
			if ( $post_id && ! current_user_can( 'edit_post', $post_id ) ) {
				return false;
			}
		}

		return true;
	}

	// =========================================================================
	// get-post-blocks
	// =========================================================================

	/**
	 * Registers the get-post-blocks ability.
	 *
	 * @since 1.0.0
	 */
	private function register_get_post_blocks(): void {
		$this->ability_names[] = 'zehnmcp/get-post-blocks';

		ZehnMCP_register_ability(
			'zehnmcp/get-post-blocks',
			array(
				'label'               => __( 'Get Post Blocks', 'zehnmcp' ),
				'description'         => __( 'Returns all Gutenberg blocks in a post or page — block name, index, attributes, and inner HTML. Use the returned indices with insert-block, update-block, delete-block, and reorder-blocks.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_get_post_blocks' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_id' => array(
							'type'        => 'integer',
							'description' => __( 'The ID of the post or page.', 'zehnmcp' ),
						),
					),
					'required'   => array( 'post_id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'blocks'     => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'index'              => array( 'type' => 'integer' ),
									'block_name'         => array( 'type' => 'string' ),
									'attrs'              => array( 'type' => 'object' ),
									'inner_html'         => array( 'type' => 'string' ),
									'inner_blocks_count' => array( 'type' => 'integer' ),
								),
							),
						),
						'total'      => array( 'type' => 'integer' ),
						'has_blocks' => array( 'type' => 'boolean' ),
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

	/**
	 * Executes the get-post-blocks ability.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute_get_post_blocks( $input ) {
		$post_id = absint( $input['post_id'] ?? 0 );
		if ( ! $post_id ) {
			return new \WP_Error( 'missing_post_id', __( 'The post_id parameter is required.', 'zehnmcp' ) );
		}

		$post = get_post( $post_id );
		if ( ! $post ) {
			return new \WP_Error( 'post_not_found', __( 'Post not found.', 'zehnmcp' ) );
		}

		$all_blocks = parse_blocks( $post->post_content );
		$blocks     = array();
		$i          = 0;

		foreach ( $all_blocks as $block ) {
			if ( is_null( $block['blockName'] ) ) {
				continue;
			}

			$attrs = $block['attrs'] ?? array();

			$blocks[] = array(
				'index'              => $i++,
				'block_name'         => $block['blockName'],
				'attrs'              => empty( $attrs ) ? new \stdClass() : $attrs,
				'inner_html'         => trim( $block['innerHTML'] ),
				'inner_blocks_count' => count( $block['innerBlocks'] ),
			);
		}

		return array(
			'blocks'     => $blocks,
			'total'      => count( $blocks ),
			'has_blocks' => has_blocks( $post ),
		);
	}

	// =========================================================================
	// insert-block
	// =========================================================================

	/**
	 * Registers the insert-block ability.
	 *
	 * @since 1.0.0
	 */
	private function register_insert_block(): void {
		$this->ability_names[] = 'zehnmcp/insert-block';

		ZehnMCP_register_ability(
			'zehnmcp/insert-block',
			array(
				'label'               => __( 'Insert Block', 'zehnmcp' ),
				'description'         => __( 'Inserts a new Gutenberg block into a post at a given position. Common block names: "core/html", "core/paragraph", "core/heading", "core/image", "core/list", "core/quote". Omit position to append.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_insert_block' ),
				'permission_callback' => array( $this, 'check_edit_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'    => array(
							'type'        => 'integer',
							'description' => __( 'The ID of the post or page to modify.', 'zehnmcp' ),
						),
						'block_name' => array(
							'type'        => 'string',
							'description' => __( 'The Gutenberg block type (e.g. "core/html", "core/paragraph", "core/heading").', 'zehnmcp' ),
						),
						'inner_html' => array(
							'type'        => 'string',
							'description' => __( 'The inner HTML content of the block.', 'zehnmcp' ),
						),
						'attrs'      => array(
							'type'        => 'object',
							'description' => __( 'Optional block attributes (e.g. {"level":2} for a heading block).', 'zehnmcp' ),
						),
						'position'   => array(
							'type'        => 'integer',
							'description' => __( 'Zero-based index among existing blocks at which to insert. Omit to append at the end.', 'zehnmcp' ),
						),
					),
					'required'   => array( 'post_id', 'block_name', 'inner_html' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'success'      => array( 'type' => 'boolean' ),
						'post_id'      => array( 'type' => 'integer' ),
						'inserted_at'  => array( 'type' => 'integer' ),
						'total_blocks' => array( 'type' => 'integer' ),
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

	/**
	 * Executes the insert-block ability.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute_insert_block( $input ) {
		$post_id    = absint( $input['post_id'] ?? 0 );
		$block_name = sanitize_text_field( $input['block_name'] ?? '' );
		$inner_html = $input['inner_html'] ?? '';
		$attrs      = $input['attrs'] ?? array();

		if ( ! $post_id ) {
			return new \WP_Error( 'missing_post_id', __( 'The post_id parameter is required.', 'zehnmcp' ) );
		}
		if ( ! $block_name ) {
			return new \WP_Error( 'missing_block_name', __( 'The block_name parameter is required.', 'zehnmcp' ) );
		}

		$post = get_post( $post_id );
		if ( ! $post ) {
			return new \WP_Error( 'post_not_found', __( 'Post not found.', 'zehnmcp' ) );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new \WP_Error( 'forbidden', __( 'You do not have permission to edit this post.', 'zehnmcp' ) );
		}

		if ( $attrs instanceof \stdClass ) {
			$attrs = (array) $attrs;
		}
		if ( ! is_array( $attrs ) ) {
			$attrs = array();
		}

		$new_block = array(
			'blockName'    => $block_name,
			'attrs'        => $attrs,
			'innerBlocks'  => array(),
			'innerHTML'    => $inner_html,
			'innerContent' => array( $inner_html ),
		);

		$all_blocks   = parse_blocks( $post->post_content );
		$real_indices = $this->get_real_block_indices( $all_blocks );

		if ( isset( $input['position'] ) ) {
			$position = (int) $input['position'];
			if ( isset( $real_indices[ $position ] ) ) {
				array_splice( $all_blocks, $real_indices[ $position ], 0, array( $new_block ) );
				$inserted_at = $position;
			} else {
				$all_blocks[] = $new_block;
				$inserted_at  = count( $real_indices );
			}
		} else {
			$all_blocks[] = $new_block;
			$inserted_at  = count( $real_indices );
		}

		$result = wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => serialize_blocks( $all_blocks ),
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'success'      => true,
			'post_id'      => $post_id,
			'inserted_at'  => $inserted_at,
			'total_blocks' => count( $this->get_real_block_indices( $all_blocks ) ),
		);
	}

	// =========================================================================
	// update-block
	// =========================================================================

	/**
	 * Registers the update-block ability.
	 *
	 * @since 1.0.0
	 */
	private function register_update_block(): void {
		$this->ability_names[] = 'zehnmcp/update-block';

		ZehnMCP_register_ability(
			'zehnmcp/update-block',
			array(
				'label'               => __( 'Update Block', 'zehnmcp' ),
				'description'         => __( 'Updates the HTML content or attributes of a Gutenberg block identified by its index. Use get-post-blocks to get indices. Attributes are merged (not replaced).', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_update_block' ),
				'permission_callback' => array( $this, 'check_edit_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'     => array(
							'type'        => 'integer',
							'description' => __( 'The ID of the post or page.', 'zehnmcp' ),
						),
						'block_index' => array(
							'type'        => 'integer',
							'description' => __( 'Zero-based index of the block to update (from get-post-blocks).', 'zehnmcp' ),
						),
						'inner_html'  => array(
							'type'        => 'string',
							'description' => __( 'New inner HTML content for the block.', 'zehnmcp' ),
						),
						'attrs'       => array(
							'type'        => 'object',
							'description' => __( 'Block attributes to merge into the existing attributes.', 'zehnmcp' ),
						),
					),
					'required'   => array( 'post_id', 'block_index' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'success'     => array( 'type' => 'boolean' ),
						'post_id'     => array( 'type' => 'integer' ),
						'block_index' => array( 'type' => 'integer' ),
						'block_name'  => array( 'type' => 'string' ),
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

	/**
	 * Executes the update-block ability.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute_update_block( $input ) {
		$post_id = absint( $input['post_id'] ?? 0 );
		if ( ! $post_id ) {
			return new \WP_Error( 'missing_post_id', __( 'The post_id parameter is required.', 'zehnmcp' ) );
		}
		if ( ! isset( $input['block_index'] ) ) {
			return new \WP_Error( 'missing_block_index', __( 'The block_index parameter is required.', 'zehnmcp' ) );
		}

		$block_index = (int) $input['block_index'];

		$post = get_post( $post_id );
		if ( ! $post ) {
			return new \WP_Error( 'post_not_found', __( 'Post not found.', 'zehnmcp' ) );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new \WP_Error( 'forbidden', __( 'You do not have permission to edit this post.', 'zehnmcp' ) );
		}

		$all_blocks   = parse_blocks( $post->post_content );
		$real_indices = $this->get_real_block_indices( $all_blocks );

		if ( ! isset( $real_indices[ $block_index ] ) ) {
			return new \WP_Error( 'block_not_found', __( 'No block found at the given index.', 'zehnmcp' ) );
		}

		$raw_index = $real_indices[ $block_index ];

		if ( isset( $input['attrs'] ) ) {
			$new_attrs = ( $input['attrs'] instanceof \stdClass ) ? (array) $input['attrs'] : (array) $input['attrs'];
			$existing  = is_array( $all_blocks[ $raw_index ]['attrs'] ) ? $all_blocks[ $raw_index ]['attrs'] : array();

			$all_blocks[ $raw_index ]['attrs'] = array_merge( $existing, $new_attrs );
		}

		if ( isset( $input['inner_html'] ) ) {
			$all_blocks[ $raw_index ]['innerHTML']    = $input['inner_html'];
			$all_blocks[ $raw_index ]['innerContent'] = array( $input['inner_html'] );
		}

		$result = wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => serialize_blocks( $all_blocks ),
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'success'     => true,
			'post_id'     => $post_id,
			'block_index' => $block_index,
			'block_name'  => $all_blocks[ $raw_index ]['blockName'],
		);
	}

	// =========================================================================
	// delete-block
	// =========================================================================

	/**
	 * Registers the delete-block ability.
	 *
	 * @since 1.0.0
	 */
	private function register_delete_block(): void {
		$this->ability_names[] = 'zehnmcp/delete-block';

		ZehnMCP_register_ability(
			'zehnmcp/delete-block',
			array(
				'label'               => __( 'Delete Block', 'zehnmcp' ),
				'description'         => __( 'Permanently removes a Gutenberg block from a post by its index. Use get-post-blocks to identify the target block first.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_delete_block' ),
				'permission_callback' => array( $this, 'check_edit_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'     => array(
							'type'        => 'integer',
							'description' => __( 'The ID of the post or page.', 'zehnmcp' ),
						),
						'block_index' => array(
							'type'        => 'integer',
							'description' => __( 'Zero-based index of the block to delete (from get-post-blocks).', 'zehnmcp' ),
						),
					),
					'required'   => array( 'post_id', 'block_index' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'success'            => array( 'type' => 'boolean' ),
						'post_id'            => array( 'type' => 'integer' ),
						'removed_block_name' => array( 'type' => 'string' ),
						'total_blocks'       => array( 'type' => 'integer' ),
					),
				),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => true,
						'idempotent'  => false,
					),
					'show_in_rest' => true,
				),
			)
		);
	}

	/**
	 * Executes the delete-block ability.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute_delete_block( $input ) {
		$post_id = absint( $input['post_id'] ?? 0 );
		if ( ! $post_id ) {
			return new \WP_Error( 'missing_post_id', __( 'The post_id parameter is required.', 'zehnmcp' ) );
		}
		if ( ! isset( $input['block_index'] ) ) {
			return new \WP_Error( 'missing_block_index', __( 'The block_index parameter is required.', 'zehnmcp' ) );
		}

		$block_index = (int) $input['block_index'];

		$post = get_post( $post_id );
		if ( ! $post ) {
			return new \WP_Error( 'post_not_found', __( 'Post not found.', 'zehnmcp' ) );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new \WP_Error( 'forbidden', __( 'You do not have permission to edit this post.', 'zehnmcp' ) );
		}

		$all_blocks   = parse_blocks( $post->post_content );
		$real_indices = $this->get_real_block_indices( $all_blocks );

		if ( ! isset( $real_indices[ $block_index ] ) ) {
			return new \WP_Error( 'block_not_found', __( 'No block found at the given index.', 'zehnmcp' ) );
		}

		$raw_index    = $real_indices[ $block_index ];
		$removed_name = $all_blocks[ $raw_index ]['blockName'];

		array_splice( $all_blocks, $raw_index, 1 );

		$result = wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => serialize_blocks( $all_blocks ),
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'success'            => true,
			'post_id'            => $post_id,
			'removed_block_name' => $removed_name,
			'total_blocks'       => count( $this->get_real_block_indices( $all_blocks ) ),
		);
	}

	// =========================================================================
	// reorder-blocks
	// =========================================================================

	/**
	 * Registers the reorder-blocks ability.
	 *
	 * @since 1.0.0
	 */
	private function register_reorder_blocks(): void {
		$this->ability_names[] = 'zehnmcp/reorder-blocks';

		ZehnMCP_register_ability(
			'zehnmcp/reorder-blocks',
			array(
				'label'               => __( 'Reorder Blocks', 'zehnmcp' ),
				'description'         => __( 'Moves a Gutenberg block from one position to another within a post. Use get-post-blocks to get current indices.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_reorder_blocks' ),
				'permission_callback' => array( $this, 'check_edit_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'    => array(
							'type'        => 'integer',
							'description' => __( 'The ID of the post or page.', 'zehnmcp' ),
						),
						'from_index' => array(
							'type'        => 'integer',
							'description' => __( 'Zero-based index of the block to move (from get-post-blocks).', 'zehnmcp' ),
						),
						'to_index'   => array(
							'type'        => 'integer',
							'description' => __( 'Zero-based index of the destination position.', 'zehnmcp' ),
						),
					),
					'required'   => array( 'post_id', 'from_index', 'to_index' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'success'      => array( 'type' => 'boolean' ),
						'post_id'      => array( 'type' => 'integer' ),
						'total_blocks' => array( 'type' => 'integer' ),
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

	/**
	 * Executes the reorder-blocks ability.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute_reorder_blocks( $input ) {
		$post_id = absint( $input['post_id'] ?? 0 );
		if ( ! $post_id ) {
			return new \WP_Error( 'missing_post_id', __( 'The post_id parameter is required.', 'zehnmcp' ) );
		}
		if ( ! isset( $input['from_index'] ) || ! isset( $input['to_index'] ) ) {
			return new \WP_Error( 'missing_indices', __( 'Both from_index and to_index are required.', 'zehnmcp' ) );
		}

		$from_index = (int) $input['from_index'];
		$to_index   = (int) $input['to_index'];

		$post = get_post( $post_id );
		if ( ! $post ) {
			return new \WP_Error( 'post_not_found', __( 'Post not found.', 'zehnmcp' ) );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new \WP_Error( 'forbidden', __( 'You do not have permission to edit this post.', 'zehnmcp' ) );
		}

		$all_blocks   = parse_blocks( $post->post_content );
		$real_indices = $this->get_real_block_indices( $all_blocks );

		if ( ! isset( $real_indices[ $from_index ] ) || ! isset( $real_indices[ $to_index ] ) ) {
			return new \WP_Error( 'block_not_found', __( 'One or both block indices are out of range.', 'zehnmcp' ) );
		}

		// Extract only real blocks, reorder them, then write back into their original raw slots.
		// This preserves all whitespace/null separator blocks between real blocks.
		$real_blocks = array_map( fn( $i ) => $all_blocks[ $i ], $real_indices );

		$moved_block = array_splice( $real_blocks, $from_index, 1 )[0];
		array_splice( $real_blocks, $to_index, 0, array( $moved_block ) );

		$r = 0;
		foreach ( $real_indices as $raw_i ) {
			$all_blocks[ $raw_i ] = $real_blocks[ $r++ ];
		}

		$result = wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => serialize_blocks( $all_blocks ),
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'success'      => true,
			'post_id'      => $post_id,
			'total_blocks' => count( $real_indices ),
		);
	}

	// =========================================================================
	// Helpers
	// =========================================================================

	/**
	 * Returns the raw array indices of all non-null (real) blocks.
	 *
	 * parse_blocks() produces null-blockName entries for whitespace/separators
	 * between blocks. This helper maps user-facing sequential indices to the
	 * actual positions in the full parsed array.
	 *
	 * @since 1.0.0
	 *
	 * @param array $blocks Full output of parse_blocks().
	 * @return int[] Map of user-index => raw-array-index.
	 */
	private function get_real_block_indices( array $blocks ): array {
		$indices = array();
		foreach ( $blocks as $i => $block ) {
			if ( ! is_null( $block['blockName'] ) ) {
				$indices[] = $i;
			}
		}
		return $indices;
	}
}
