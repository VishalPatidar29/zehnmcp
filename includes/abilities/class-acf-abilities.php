<?php
/**
 * Advanced Custom Fields (ACF) abilities.
 *
 * Provides MCP tools to read and write ACF field groups, field values,
 * and options page data. Requires the ACF plugin to be active.
 *
 * @package ZehnMCP
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers MCP abilities for Advanced Custom Fields.
 *
 * @since 1.0.0
 */
class ZehnMCP_ACF_Abilities {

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
	 * Registers all ACF abilities.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		$this->register_list_acf_field_groups();
		$this->register_get_acf_field_group();
		$this->register_get_acf_fields();
		$this->register_get_acf_field();
		$this->register_update_acf_fields();
		$this->register_update_acf_field();
		$this->register_get_acf_options();
		$this->register_update_acf_options();
	}

	/**
	 * Permission check for read-only ACF operations.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function check_read_permission(): bool {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Permission check for write ACF operations on a specific post.
	 *
	 * @since 1.0.0
	 *
	 * @param array|null $input Ability input containing optional object_id.
	 * @return bool
	 */
	public function check_edit_permission( $input = null ): bool {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return false;
		}

		if ( ! empty( $input['object_id'] ) ) {
			$object_id = $input['object_id'];
			// Only apply per-post check for integer post IDs.
			if ( is_numeric( $object_id ) ) {
				$post_id = absint( $object_id );
				if ( $post_id && ! current_user_can( 'edit_post', $post_id ) ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Permission check for ACF options page operations.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function check_options_permission(): bool {
		return current_user_can( 'manage_options' );
	}

	// =========================================================================
	// list-acf-field-groups
	// =========================================================================

	/**
	 * Registers the list-acf-field-groups ability.
	 *
	 * @since 1.0.0
	 */
	private function register_list_acf_field_groups(): void {
		$this->ability_names[] = 'zehnmcp/list-acf-field-groups';

		ZehnMCP_register_ability(
			'zehnmcp/list-acf-field-groups',
			array(
				'label'               => __( 'List ACF Field Groups', 'zehnmcp' ),
				'description'         => __( 'Returns all ACF field groups with their keys, titles, and location rules.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_list_acf_field_groups' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'active' => array(
							'type'        => 'boolean',
							'description' => __( 'When true, return only active field groups. Omit to return all groups.', 'zehnmcp' ),
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'field_groups' => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'key'      => array( 'type' => 'string' ),
									'title'    => array( 'type' => 'string' ),
									'active'   => array( 'type' => 'boolean' ),
									'location' => array( 'type' => 'array' ),
								),
							),
						),
						'total'        => array( 'type' => 'integer' ),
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
	 * Executes the list-acf-field-groups ability.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute_list_acf_field_groups( $input ) {
		$args = array();

		if ( isset( $input['active'] ) ) {
			$args['active'] = (bool) $input['active'];
		}

		$groups       = acf_get_field_groups( $args );
		$field_groups = array();

		foreach ( $groups as $group ) {
			$field_groups[] = array(
				'key'      => $group['key'],
				'title'    => $group['title'],
				'active'   => (bool) $group['active'],
				'location' => $group['location'] ?? array(),
			);
		}

		return array(
			'field_groups' => $field_groups,
			'total'        => count( $field_groups ),
		);
	}

	// =========================================================================
	// get-acf-field-group
	// =========================================================================

	/**
	 * Registers the get-acf-field-group ability.
	 *
	 * @since 1.0.0
	 */
	private function register_get_acf_field_group(): void {
		$this->ability_names[] = 'zehnmcp/get-acf-field-group';

		ZehnMCP_register_ability(
			'zehnmcp/get-acf-field-group',
			array(
				'label'               => __( 'Get ACF Field Group', 'zehnmcp' ),
				'description'         => __( 'Returns all fields defined inside a specific ACF field group, including field name, type, label, and configuration.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_get_acf_field_group' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'group_key' => array(
							'type'        => 'string',
							'description' => __( 'The ACF field group key (e.g. "group_5e1b0..."). Use list-acf-field-groups to find keys.', 'zehnmcp' ),
						),
					),
					'required'   => array( 'group_key' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'group_key' => array( 'type' => 'string' ),
						'title'     => array( 'type' => 'string' ),
						'fields'    => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'key'           => array( 'type' => 'string' ),
									'name'          => array( 'type' => 'string' ),
									'label'         => array( 'type' => 'string' ),
									'type'          => array( 'type' => 'string' ),
									'required'      => array( 'type' => 'boolean' ),
									'default_value' => array(),
									'instructions'  => array( 'type' => 'string' ),
								),
							),
						),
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
	 * Executes the get-acf-field-group ability.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute_get_acf_field_group( $input ) {
		$group_key = sanitize_text_field( $input['group_key'] ?? '' );

		if ( ! $group_key ) {
			return new \WP_Error( 'missing_group_key', __( 'The group_key parameter is required.', 'zehnmcp' ) );
		}

		$group = acf_get_field_group( $group_key );

		if ( ! $group ) {
			return new \WP_Error( 'group_not_found', __( 'ACF field group not found.', 'zehnmcp' ) );
		}

		$raw_fields = acf_get_fields( $group_key );
		$fields     = array();

		if ( is_array( $raw_fields ) ) {
			foreach ( $raw_fields as $field ) {
				$fields[] = array(
					'key'           => $field['key'],
					'name'          => $field['name'],
					'label'         => $field['label'],
					'type'          => $field['type'],
					'required'      => (bool) ( $field['required'] ?? false ),
					'default_value' => $field['default_value'] ?? null,
					'instructions'  => $field['instructions'] ?? '',
				);
			}
		}

		return array(
			'group_key' => $group['key'],
			'title'     => $group['title'],
			'fields'    => $fields,
		);
	}

	// =========================================================================
	// get-acf-fields
	// =========================================================================

	/**
	 * Registers the get-acf-fields ability.
	 *
	 * @since 1.0.0
	 */
	private function register_get_acf_fields(): void {
		$this->ability_names[] = 'zehnmcp/get-acf-fields';

		ZehnMCP_register_ability(
			'zehnmcp/get-acf-fields',
			array(
				'label'               => __( 'Get ACF Fields', 'zehnmcp' ),
				'description'         => __( 'Returns all ACF custom field values for a post, page, term, user, or options page. Use object_id as: integer post ID, "term_123", "user_123", or "options".', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_get_acf_fields' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'object_id' => array(
							'type'        => 'string',
							'description' => __( 'The object to retrieve fields for. Use an integer post ID (as string), "term_123", "user_123", or "options".', 'zehnmcp' ),
						),
					),
					'required'   => array( 'object_id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'object_id' => array( 'type' => 'string' ),
						'fields'    => array( 'type' => 'object' ),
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
	 * Executes the get-acf-fields ability.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute_get_acf_fields( $input ) {
		$object_id = $this->resolve_object_id( $input['object_id'] ?? '' );

		if ( false === $object_id ) {
			return new \WP_Error( 'invalid_object_id', __( 'Invalid object_id. Use a post ID, "term_123", "user_123", or "options".', 'zehnmcp' ) );
		}

		$fields = get_fields( $object_id );

		// get_fields() returns false when no ACF fields are attached — treat as empty, not an error.
		return array(
			'object_id' => (string) $input['object_id'],
			'fields'    => is_array( $fields ) ? $fields : new \stdClass(),
		);
	}

	// =========================================================================
	// get-acf-field
	// =========================================================================

	/**
	 * Registers the get-acf-field ability.
	 *
	 * @since 1.0.0
	 */
	private function register_get_acf_field(): void {
		$this->ability_names[] = 'zehnmcp/get-acf-field';

		ZehnMCP_register_ability(
			'zehnmcp/get-acf-field',
			array(
				'label'               => __( 'Get ACF Field', 'zehnmcp' ),
				'description'         => __( 'Returns the value of a single ACF field on a post, term, user, or options page.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_get_acf_field' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'field_name' => array(
							'type'        => 'string',
							'description' => __( 'The ACF field name (slug) to retrieve.', 'zehnmcp' ),
						),
						'object_id'  => array(
							'type'        => 'string',
							'description' => __( 'The object to retrieve the field from. Use a post ID, "term_123", "user_123", or "options".', 'zehnmcp' ),
						),
					),
					'required'   => array( 'field_name', 'object_id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'field_name' => array( 'type' => 'string' ),
						'object_id'  => array( 'type' => 'string' ),
						'value'      => array(),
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
	 * Executes the get-acf-field ability.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute_get_acf_field( $input ) {
		$field_name = sanitize_key( $input['field_name'] ?? '' );
		$object_id  = $this->resolve_object_id( $input['object_id'] ?? '' );

		if ( ! $field_name ) {
			return new \WP_Error( 'missing_field_name', __( 'The field_name parameter is required.', 'zehnmcp' ) );
		}

		if ( false === $object_id ) {
			return new \WP_Error( 'invalid_object_id', __( 'Invalid object_id. Use a post ID, "term_123", "user_123", or "options".', 'zehnmcp' ) );
		}

		$value = get_field( $field_name, $object_id );

		return array(
			'field_name' => $field_name,
			'object_id'  => (string) $input['object_id'],
			'value'      => $value,
		);
	}

	// =========================================================================
	// update-acf-fields
	// =========================================================================

	/**
	 * Registers the update-acf-fields ability.
	 *
	 * @since 1.0.0
	 */
	private function register_update_acf_fields(): void {
		$this->ability_names[] = 'zehnmcp/update-acf-fields';

		ZehnMCP_register_ability(
			'zehnmcp/update-acf-fields',
			array(
				'label'               => __( 'Update ACF Fields', 'zehnmcp' ),
				'description'         => __( 'Updates multiple ACF field values at once on a post, page, term, or user. Pass an object mapping field names to their new values.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_update_acf_fields' ),
				'permission_callback' => array( $this, 'check_edit_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'object_id' => array(
							'type'        => 'string',
							'description' => __( 'The object to update fields on. Use a post ID, "term_123", or "user_123".', 'zehnmcp' ),
						),
						'fields'    => array(
							'type'        => 'object',
							'description' => __( 'An object mapping field names (keys) to their new values.', 'zehnmcp' ),
						),
					),
					'required'   => array( 'object_id', 'fields' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'success'  => array( 'type' => 'boolean' ),
						'updated'  => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
						'failed'   => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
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
	 * Executes the update-acf-fields ability.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute_update_acf_fields( $input ) {
		$object_id = $this->resolve_object_id( $input['object_id'] ?? '' );
		$fields    = $input['fields'] ?? array();

		if ( false === $object_id ) {
			return new \WP_Error( 'invalid_object_id', __( 'Invalid object_id. Use a post ID, "term_123", or "user_123".', 'zehnmcp' ) );
		}

		// JSON objects arrive as stdClass — cast to array for iteration.
		if ( $fields instanceof \stdClass ) {
			$fields = (array) $fields;
		}

		if ( empty( $fields ) || ! is_array( $fields ) ) {
			return new \WP_Error( 'missing_fields', __( 'The fields parameter must be a non-empty object.', 'zehnmcp' ) );
		}

		$updated = array();
		$failed  = array();

		foreach ( $fields as $field_name => $value ) {
			$name   = sanitize_key( $field_name );
			$result = update_field( $name, $value, $object_id );

			if ( false !== $result ) {
				$updated[] = $name;
			} else {
				$failed[] = $name;
			}
		}

		return array(
			'success' => empty( $failed ),
			'updated' => $updated,
			'failed'  => $failed,
		);
	}

	// =========================================================================
	// update-acf-field
	// =========================================================================

	/**
	 * Registers the update-acf-field ability.
	 *
	 * @since 1.0.0
	 */
	private function register_update_acf_field(): void {
		$this->ability_names[] = 'zehnmcp/update-acf-field';

		ZehnMCP_register_ability(
			'zehnmcp/update-acf-field',
			array(
				'label'               => __( 'Update ACF Field', 'zehnmcp' ),
				'description'         => __( 'Updates the value of a single ACF field on a post, page, term, or user.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_update_acf_field' ),
				'permission_callback' => array( $this, 'check_edit_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'field_name' => array(
							'type'        => 'string',
							'description' => __( 'The ACF field name (slug) to update.', 'zehnmcp' ),
						),
						'value'      => array(
							'description' => __( 'The new value to set for the field.', 'zehnmcp' ),
						),
						'object_id'  => array(
							'type'        => 'string',
							'description' => __( 'The object to update the field on. Use a post ID, "term_123", or "user_123".', 'zehnmcp' ),
						),
					),
					'required'   => array( 'field_name', 'value', 'object_id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'success'    => array( 'type' => 'boolean' ),
						'field_name' => array( 'type' => 'string' ),
						'object_id'  => array( 'type' => 'string' ),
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
	 * Executes the update-acf-field ability.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute_update_acf_field( $input ) {
		$field_name = sanitize_key( $input['field_name'] ?? '' );
		$object_id  = $this->resolve_object_id( $input['object_id'] ?? '' );

		if ( ! $field_name ) {
			return new \WP_Error( 'missing_field_name', __( 'The field_name parameter is required.', 'zehnmcp' ) );
		}

		if ( false === $object_id ) {
			return new \WP_Error( 'invalid_object_id', __( 'Invalid object_id. Use a post ID, "term_123", or "user_123".', 'zehnmcp' ) );
		}

		if ( ! isset( $input['value'] ) ) {
			return new \WP_Error( 'missing_value', __( 'The value parameter is required.', 'zehnmcp' ) );
		}

		$result = update_field( $field_name, $input['value'], $object_id );

		return array(
			'success'    => false !== $result,
			'field_name' => $field_name,
			'object_id'  => (string) $input['object_id'],
		);
	}

	// =========================================================================
	// get-acf-options
	// =========================================================================

	/**
	 * Registers the get-acf-options ability.
	 *
	 * @since 1.0.0
	 */
	private function register_get_acf_options(): void {
		$this->ability_names[] = 'zehnmcp/get-acf-options';

		ZehnMCP_register_ability(
			'zehnmcp/get-acf-options',
			array(
				'label'               => __( 'Get ACF Options', 'zehnmcp' ),
				'description'         => __( 'Returns all ACF field values stored on the Options page. Requires ACF Pro with an options page registered.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_get_acf_options' ),
				'permission_callback' => array( $this, 'check_options_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => new \stdClass(),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'fields' => array( 'type' => 'object' ),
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
	 * Executes the get-acf-options ability.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute_get_acf_options( $input ) {
		$fields = get_fields( 'options' );

		if ( false === $fields ) {
			return new \WP_Error( 'options_not_found', __( 'No ACF options page fields found. Ensure an options page is registered via acf_add_options_page().', 'zehnmcp' ) );
		}

		return array(
			'fields' => $fields ?: new \stdClass(),
		);
	}

	// =========================================================================
	// update-acf-options
	// =========================================================================

	/**
	 * Registers the update-acf-options ability.
	 *
	 * @since 1.0.0
	 */
	private function register_update_acf_options(): void {
		$this->ability_names[] = 'zehnmcp/update-acf-options';

		ZehnMCP_register_ability(
			'zehnmcp/update-acf-options',
			array(
				'label'               => __( 'Update ACF Options', 'zehnmcp' ),
				'description'         => __( 'Updates one or more ACF field values on the Options page. Pass an object mapping field names to their new values. Requires ACF Pro with an options page registered.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_update_acf_options' ),
				'permission_callback' => array( $this, 'check_options_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'fields' => array(
							'type'        => 'object',
							'description' => __( 'An object mapping field names (keys) to their new values.', 'zehnmcp' ),
						),
					),
					'required'   => array( 'fields' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'success' => array( 'type' => 'boolean' ),
						'updated' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
						'failed'  => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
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
	 * Executes the update-acf-options ability.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute_update_acf_options( $input ) {
		$fields = $input['fields'] ?? array();

		// JSON objects arrive as stdClass — cast to array for iteration.
		if ( $fields instanceof \stdClass ) {
			$fields = (array) $fields;
		}

		if ( empty( $fields ) || ! is_array( $fields ) ) {
			return new \WP_Error( 'missing_fields', __( 'The fields parameter must be a non-empty object.', 'zehnmcp' ) );
		}

		$updated = array();
		$failed  = array();

		foreach ( $fields as $field_name => $value ) {
			$name   = sanitize_key( $field_name );
			$result = update_field( $name, $value, 'options' );

			if ( false !== $result ) {
				$updated[] = $name;
			} else {
				$failed[] = $name;
			}
		}

		return array(
			'success' => empty( $failed ),
			'updated' => $updated,
			'failed'  => $failed,
		);
	}

	// =========================================================================
	// Helpers
	// =========================================================================

	/**
	 * Resolves an object_id string into the format ACF expects.
	 *
	 * ACF accepts: integer post IDs, "term_N", "user_N", "options".
	 * Returns false when the value is empty or clearly invalid.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $raw Raw object_id value from input.
	 * @return int|string|false Resolved ID or false on failure.
	 */
	private function resolve_object_id( $raw ) {
		if ( '' === $raw || null === $raw ) {
			return false;
		}

		$str = (string) $raw;

		// Recognised string prefixes.
		if ( 'options' === $str ) {
			return 'options';
		}

		if ( preg_match( '/^(term|user)_(\d+)$/', $str, $matches ) ) {
			return $matches[1] . '_' . $matches[2];
		}

		// Plain integer (post ID).
		if ( is_numeric( $str ) && (int) $str > 0 ) {
			return (int) $str;
		}

		return false;
	}
}
