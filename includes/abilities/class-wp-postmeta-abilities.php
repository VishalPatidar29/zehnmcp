<?php
/**
 * WordPress post meta abilities.
 *
 * Provides MCP tools for direct access to WordPress post meta (wp_postmeta)
 * without requiring ACF. All meta keys including private _ prefixed keys
 * are accessible to users with edit_post capability.
 *
 * @package ZehnMCP
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers MCP abilities for WordPress post meta management.
 *
 * @since 1.0.0
 */
class ZehnMCP_WP_PostMeta_Abilities {

	/**
	 * Tracked ability names.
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
	 * Registers all post meta abilities.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		$this->register_get_post_meta();
		$this->register_update_post_meta();
		$this->register_delete_post_meta();
	}

	/**
	 * Permission check for reading post meta.
	 *
	 * @since 1.0.0
	 *
	 * @param array|null $input Ability input containing post_id.
	 * @return bool
	 */
	public function check_read_permission( $input = null ): bool {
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
	 * Permission check for writing post meta.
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
		$post_id = absint( $input['post_id'] ?? 0 );
		if ( $post_id && ! current_user_can( 'edit_post', $post_id ) ) {
			return false;
		}
		return true;
	}

	// =========================================================================
	// get-post-meta
	// =========================================================================

	/**
	 * Registers the get-post-meta ability.
	 *
	 * @since 1.0.0
	 */
	private function register_get_post_meta(): void {
		$this->ability_names[] = 'zehnmcp/get-post-meta';

		ZehnMCP_register_ability(
			'zehnmcp/get-post-meta',
			array(
				'label'               => __( 'Get Post Meta', 'zehnmcp' ),
				'description'         => __( 'Returns post meta values from wp_postmeta. If meta_key is provided, returns that specific key. If omitted, returns all meta for the post as a flat key-value object.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_get_post_meta' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'  => array(
							'type'        => 'integer',
							'description' => __( 'The post ID to retrieve meta for.', 'zehnmcp' ),
						),
						'meta_key' => array(
							'type'        => 'string',
							'description' => __( 'The meta key to retrieve. Omit to return all meta for the post.', 'zehnmcp' ),
						),
					),
					'required'   => array( 'post_id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'  => array( 'type' => 'integer' ),
						'meta_key' => array( 'type' => 'string' ),
						'value'    => array(),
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
	 * Executes the get-post-meta ability.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute_get_post_meta( $input ) {
		$post_id  = absint( $input['post_id'] ?? 0 );
		$meta_key = sanitize_text_field( $input['meta_key'] ?? '' );

		if ( ! $post_id ) {
			return new \WP_Error( 'missing_post_id', __( 'The post_id parameter is required.', 'zehnmcp' ) );
		}

		if ( ! get_post( $post_id ) ) {
			return new \WP_Error( 'post_not_found', __( 'Post not found.', 'zehnmcp' ) );
		}

		if ( $meta_key ) {
			$value = get_post_meta( $post_id, $meta_key, true );

			return array(
				'post_id'  => $post_id,
				'meta_key' => $meta_key,
				'value'    => $value,
			);
		}

		// Return all meta as a flat key => single-value object.
		$all_meta = get_post_meta( $post_id );
		$result   = array();

		foreach ( $all_meta as $key => $values ) {
			// Unserialize single values for cleaner output.
			$result[ $key ] = maybe_unserialize( $values[0] ?? '' );
		}

		return array(
			'post_id'  => $post_id,
			'meta_key' => '',
			'value'    => $result ?: new \stdClass(),
		);
	}

	// =========================================================================
	// update-post-meta
	// =========================================================================

	/**
	 * Registers the update-post-meta ability.
	 *
	 * @since 1.0.0
	 */
	private function register_update_post_meta(): void {
		$this->ability_names[] = 'zehnmcp/update-post-meta';

		ZehnMCP_register_ability(
			'zehnmcp/update-post-meta',
			array(
				'label'               => __( 'Update Post Meta', 'zehnmcp' ),
				'description'         => __( 'Creates or updates a post meta value in wp_postmeta. If the key does not exist it is created. Supports all meta keys including _ prefixed private keys.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_update_post_meta' ),
				'permission_callback' => array( $this, 'check_edit_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'    => array(
							'type'        => 'integer',
							'description' => __( 'The post ID to update meta for.', 'zehnmcp' ),
						),
						'meta_key'   => array(
							'type'        => 'string',
							'description' => __( 'The meta key to create or update.', 'zehnmcp' ),
						),
						'meta_value' => array(
							'description' => __( 'The new meta value. Can be a string, number, boolean, array, or object.', 'zehnmcp' ),
						),
					),
					'required'   => array( 'post_id', 'meta_key', 'meta_value' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'success'  => array( 'type' => 'boolean' ),
						'post_id'  => array( 'type' => 'integer' ),
						'meta_key' => array( 'type' => 'string' ),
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
	 * Executes the update-post-meta ability.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute_update_post_meta( $input ) {
		$post_id  = absint( $input['post_id'] ?? 0 );
		$meta_key = sanitize_text_field( $input['meta_key'] ?? '' );

		if ( ! $post_id ) {
			return new \WP_Error( 'missing_post_id', __( 'The post_id parameter is required.', 'zehnmcp' ) );
		}

		if ( ! $meta_key ) {
			return new \WP_Error( 'missing_meta_key', __( 'The meta_key parameter is required.', 'zehnmcp' ) );
		}

		if ( ! isset( $input['meta_value'] ) ) {
			return new \WP_Error( 'missing_meta_value', __( 'The meta_value parameter is required.', 'zehnmcp' ) );
		}

		if ( ! get_post( $post_id ) ) {
			return new \WP_Error( 'post_not_found', __( 'Post not found.', 'zehnmcp' ) );
		}

		$meta_value = $input['meta_value'];

		// Cast stdClass to array for consistent storage.
		if ( $meta_value instanceof \stdClass ) {
			$meta_value = (array) $meta_value;
		}

		$result = update_post_meta( $post_id, $meta_key, $meta_value );

		return array(
			'success'  => false !== $result,
			'post_id'  => $post_id,
			'meta_key' => $meta_key,
		);
	}

	// =========================================================================
	// delete-post-meta
	// =========================================================================

	/**
	 * Registers the delete-post-meta ability.
	 *
	 * @since 1.0.0
	 */
	private function register_delete_post_meta(): void {
		$this->ability_names[] = 'zehnmcp/delete-post-meta';

		ZehnMCP_register_ability(
			'zehnmcp/delete-post-meta',
			array(
				'label'               => __( 'Delete Post Meta', 'zehnmcp' ),
				'description'         => __( 'Deletes a post meta entry from wp_postmeta. If meta_value is provided, only rows matching that value are deleted. Otherwise all rows for that key are removed.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_delete_post_meta' ),
				'permission_callback' => array( $this, 'check_edit_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'    => array(
							'type'        => 'integer',
							'description' => __( 'The post ID to delete meta from.', 'zehnmcp' ),
						),
						'meta_key'   => array(
							'type'        => 'string',
							'description' => __( 'The meta key to delete.', 'zehnmcp' ),
						),
						'meta_value' => array(
							'description' => __( 'Optional. If provided, only deletes meta rows matching this value.', 'zehnmcp' ),
						),
					),
					'required'   => array( 'post_id', 'meta_key' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'success'  => array( 'type' => 'boolean' ),
						'post_id'  => array( 'type' => 'integer' ),
						'meta_key' => array( 'type' => 'string' ),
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

	/**
	 * Executes the delete-post-meta ability.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute_delete_post_meta( $input ) {
		$post_id    = absint( $input['post_id'] ?? 0 );
		$meta_key   = sanitize_text_field( $input['meta_key'] ?? '' );
		// meta_value is optional (empty string = match any value).
		// Sanitize string values; cast stdClass objects to array for consistency.
		$meta_value = $input['meta_value'] ?? '';
		if ( $meta_value instanceof \stdClass ) {
			$meta_value = (array) $meta_value;
		} elseif ( is_string( $meta_value ) ) {
			$meta_value = sanitize_text_field( $meta_value );
		}

		if ( ! $post_id ) {
			return new \WP_Error( 'missing_post_id', __( 'The post_id parameter is required.', 'zehnmcp' ) );
		}

		if ( ! $meta_key ) {
			return new \WP_Error( 'missing_meta_key', __( 'The meta_key parameter is required.', 'zehnmcp' ) );
		}

		if ( ! get_post( $post_id ) ) {
			return new \WP_Error( 'post_not_found', __( 'Post not found.', 'zehnmcp' ) );
		}

		$result = delete_post_meta( $post_id, $meta_key, $meta_value );

		return array(
			'success'  => (bool) $result,
			'post_id'  => $post_id,
			'meta_key' => $meta_key,
		);
	}
}
