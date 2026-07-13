<?php
/**
 * WordPress user management MCP abilities.
 *
 * @package ZehnMCP
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ZehnMCP_WP_User_Abilities {

	private $ability_names = array();

	public function get_ability_names(): array {
		return $this->ability_names;
	}

	public function register(): void {
		$this->register_list_users();
		$this->register_get_user();
		$this->register_create_user();
		$this->register_update_user();
		$this->register_delete_user();
	}

	public function check_read_permission(): bool {
		return current_user_can( 'list_users' );
	}

	public function check_edit_permission(): bool {
		return current_user_can( 'create_users' );
	}

	public function check_delete_permission(): bool {
		return current_user_can( 'delete_users' );
	}

	// -------------------------------------------------------------------------
	// list-users
	// -------------------------------------------------------------------------

	private function register_list_users(): void {
		$this->ability_names[] = 'zehnmcp/list-users';

		ZehnMCP_register_ability(
			'zehnmcp/list-users',
			array(
				'label'               => __( 'List Users', 'zehnmcp' ),
				'description'         => __( 'Lists WordPress users with optional filters for role and search.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_list_users' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'role'     => array( 'type' => 'string', 'description' => __( 'Filter by role: administrator, editor, author, contributor, subscriber.', 'zehnmcp' ) ),
						'search'   => array( 'type' => 'string', 'description' => __( 'Search by name or email.', 'zehnmcp' ) ),
						'per_page' => array( 'type' => 'integer', 'description' => __( 'Results per page. Default: 50.', 'zehnmcp' ) ),
						'page'     => array( 'type' => 'integer', 'description' => __( 'Page number. Default: 1.', 'zehnmcp' ) ),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'users' => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
						'total' => array( 'type' => 'integer' ),
					),
				),
				'meta' => array(
					'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_list_users( $input = null ) {
		$per_page = min( max( absint( $input['per_page'] ?? 50 ), 1 ), 200 );
		$page     = max( absint( $input['page'] ?? 1 ), 1 );

		$args = array(
			'number' => $per_page,
			'paged'  => $page,
		);

		if ( ! empty( $input['role'] ) ) {
			$args['role'] = sanitize_text_field( $input['role'] );
		}
		if ( ! empty( $input['search'] ) ) {
			$args['search']         = '*' . sanitize_text_field( $input['search'] ) . '*';
			$args['search_columns'] = array( 'user_login', 'user_nicename', 'user_email', 'display_name' );
		}

		$query = new \WP_User_Query( $args );
		$users = array();

		foreach ( $query->get_results() as $user ) {
			$users[] = array(
				'id'           => $user->ID,
				'login'        => $user->user_login,
				'email'        => $user->user_email,
				'display_name' => $user->display_name,
				'roles'        => $user->roles,
				'registered'   => $user->user_registered,
			);
		}

		return array(
			'users' => $users,
			'total' => (int) $query->get_total(),
		);
	}

	// -------------------------------------------------------------------------
	// get-user
	// -------------------------------------------------------------------------

	private function register_get_user(): void {
		$this->ability_names[] = 'zehnmcp/get-user';

		ZehnMCP_register_ability(
			'zehnmcp/get-user',
			array(
				'label'               => __( 'Get User', 'zehnmcp' ),
				'description'         => __( 'Returns detailed information for a single user.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_get_user' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'user_id' => array( 'type' => 'integer', 'description' => __( 'WordPress user ID.', 'zehnmcp' ) ),
					),
					'required' => array( 'user_id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'user' => array( 'type' => 'object' ),
					),
				),
				'meta' => array(
					'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_get_user( $input ) {
		$user_id = absint( $input['user_id'] ?? 0 );
		if ( ! $user_id ) {
			return new \WP_Error( 'missing_user_id', __( 'The user_id parameter is required.', 'zehnmcp' ) );
		}

		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return new \WP_Error( 'user_not_found', __( 'User not found.', 'zehnmcp' ) );
		}

		return array(
			'user' => array(
				'id'           => $user->ID,
				'login'        => $user->user_login,
				'email'        => $user->user_email,
				'display_name' => $user->display_name,
				'first_name'   => $user->first_name,
				'last_name'    => $user->last_name,
				'nickname'     => $user->nickname,
				'description'  => $user->description,
				'url'          => $user->user_url,
				'roles'        => $user->roles,
				'registered'   => $user->user_registered,
			),
		);
	}

	// -------------------------------------------------------------------------
	// create-user
	// -------------------------------------------------------------------------

	private function register_create_user(): void {
		$this->ability_names[] = 'zehnmcp/create-user';

		ZehnMCP_register_ability(
			'zehnmcp/create-user',
			array(
				'label'               => __( 'Create User', 'zehnmcp' ),
				'description'         => __( 'Creates a new WordPress user.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_create_user' ),
				'permission_callback' => array( $this, 'check_edit_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'username'     => array( 'type' => 'string', 'description' => __( 'Login username.', 'zehnmcp' ) ),
						'email'        => array( 'type' => 'string', 'description' => __( 'User email address.', 'zehnmcp' ) ),
						'password'     => array( 'type' => 'string', 'description' => __( 'User password. Auto-generated if omitted.', 'zehnmcp' ) ),
						'role'         => array( 'type' => 'string', 'description' => __( 'User role. Default: subscriber.', 'zehnmcp' ) ),
						'first_name'   => array( 'type' => 'string', 'description' => __( 'First name.', 'zehnmcp' ) ),
						'last_name'    => array( 'type' => 'string', 'description' => __( 'Last name.', 'zehnmcp' ) ),
						'display_name' => array( 'type' => 'string', 'description' => __( 'Display name.', 'zehnmcp' ) ),
					),
					'required' => array( 'username', 'email' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'user_id' => array( 'type' => 'integer' ),
					),
				),
				'meta' => array(
					'annotations' => array( 'readonly' => false, 'destructive' => false, 'idempotent' => false ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_create_user( $input ) {
		$username = sanitize_user( $input['username'] ?? '' );
		$email    = sanitize_email( $input['email'] ?? '' );

		if ( empty( $username ) ) {
			return new \WP_Error( 'missing_username', __( 'Username is required.', 'zehnmcp' ) );
		}
		if ( ! is_email( $email ) ) {
			return new \WP_Error( 'invalid_email', __( 'A valid email is required.', 'zehnmcp' ) );
		}

		$password = ! empty( $input['password'] ) ? $input['password'] : wp_generate_password( 24 );

		$user_id = wp_insert_user( array(
			'user_login'   => $username,
			'user_email'   => $email,
			'user_pass'    => $password,
			'role'         => sanitize_text_field( $input['role'] ?? 'subscriber' ),
			'first_name'   => sanitize_text_field( $input['first_name'] ?? '' ),
			'last_name'    => sanitize_text_field( $input['last_name'] ?? '' ),
			'display_name' => sanitize_text_field( $input['display_name'] ?? '' ),
		) );

		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}

		return array( 'user_id' => $user_id );
	}

	// -------------------------------------------------------------------------
	// update-user
	// -------------------------------------------------------------------------

	private function register_update_user(): void {
		$this->ability_names[] = 'zehnmcp/update-user';

		ZehnMCP_register_ability(
			'zehnmcp/update-user',
			array(
				'label'               => __( 'Update User', 'zehnmcp' ),
				'description'         => __( 'Updates an existing WordPress user profile.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_update_user' ),
				'permission_callback' => array( $this, 'check_edit_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'user_id'      => array( 'type' => 'integer', 'description' => __( 'User ID to update.', 'zehnmcp' ) ),
						'email'        => array( 'type' => 'string', 'description' => __( 'New email.', 'zehnmcp' ) ),
						'role'         => array( 'type' => 'string', 'description' => __( 'New role.', 'zehnmcp' ) ),
						'first_name'   => array( 'type' => 'string', 'description' => __( 'New first name.', 'zehnmcp' ) ),
						'last_name'    => array( 'type' => 'string', 'description' => __( 'New last name.', 'zehnmcp' ) ),
						'display_name' => array( 'type' => 'string', 'description' => __( 'New display name.', 'zehnmcp' ) ),
						'description'  => array( 'type' => 'string', 'description' => __( 'Bio / description.', 'zehnmcp' ) ),
						'url'          => array( 'type' => 'string', 'description' => __( 'User website URL.', 'zehnmcp' ) ),
					),
					'required' => array( 'user_id' ),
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

	public function execute_update_user( $input ) {
		$user_id = absint( $input['user_id'] ?? 0 );
		if ( ! $user_id ) {
			return new \WP_Error( 'missing_user_id', __( 'The user_id parameter is required.', 'zehnmcp' ) );
		}

		$userdata = array( 'ID' => $user_id );

		if ( isset( $input['email'] ) ) {
			$email = sanitize_email( $input['email'] );
			if ( ! is_email( $email ) ) {
				return new \WP_Error( 'invalid_email', __( 'Invalid email.', 'zehnmcp' ) );
			}
			$userdata['user_email'] = $email;
		}
		if ( isset( $input['role'] ) ) {
			$userdata['role'] = sanitize_text_field( $input['role'] );
		}
		if ( isset( $input['first_name'] ) ) {
			$userdata['first_name'] = sanitize_text_field( $input['first_name'] );
		}
		if ( isset( $input['last_name'] ) ) {
			$userdata['last_name'] = sanitize_text_field( $input['last_name'] );
		}
		if ( isset( $input['display_name'] ) ) {
			$userdata['display_name'] = sanitize_text_field( $input['display_name'] );
		}
		if ( isset( $input['description'] ) ) {
			$userdata['description'] = sanitize_textarea_field( $input['description'] );
		}
		if ( isset( $input['url'] ) ) {
			$userdata['user_url'] = esc_url_raw( $input['url'] );
		}

		$result = wp_update_user( $userdata );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array( 'success' => true );
	}

	// -------------------------------------------------------------------------
	// delete-user
	// -------------------------------------------------------------------------

	private function register_delete_user(): void {
		$this->ability_names[] = 'zehnmcp/delete-user';

		ZehnMCP_register_ability(
			'zehnmcp/delete-user',
			array(
				'label'               => __( 'Delete User', 'zehnmcp' ),
				'description'         => __( 'Deletes a WordPress user. Optionally reassigns their posts to another user. The current user and the last administrator cannot be deleted.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_delete_user' ),
				'permission_callback' => array( $this, 'check_delete_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'user_id'     => array(
							'type'        => 'integer',
							'description' => __( 'The user ID to delete.', 'zehnmcp' ),
						),
						'reassign_to' => array(
							'type'        => 'integer',
							'description' => __( 'User ID to reassign posts and links to. If omitted, content is deleted with the user.', 'zehnmcp' ),
						),
					),
					'required' => array( 'user_id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'success' => array( 'type' => 'boolean' ),
						'user_id' => array( 'type' => 'integer' ),
					),
				),
				'meta' => array(
					'annotations' => array( 'readonly' => false, 'destructive' => true, 'idempotent' => true ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_delete_user( $input ) {
		$user_id     = absint( $input['user_id'] ?? 0 );
		$reassign_to = isset( $input['reassign_to'] ) ? absint( $input['reassign_to'] ) : null;

		if ( ! $user_id ) {
			return new \WP_Error( 'missing_user_id', __( 'The user_id parameter is required.', 'zehnmcp' ) );
		}

		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return new \WP_Error( 'user_not_found', __( 'User not found.', 'zehnmcp' ) );
		}

		// Block deleting the currently authenticated user.
		if ( $user_id === get_current_user_id() ) {
			return new \WP_Error( 'cannot_delete_self', __( 'You cannot delete your own account via MCP.', 'zehnmcp' ) );
		}

		// Block deleting the last administrator.
		if ( in_array( 'administrator', (array) $user->roles, true ) ) {
			$admin_count = count(
				get_users( array( 'role' => 'administrator', 'fields' => 'ID', 'number' => 2 ) )
			);
			if ( $admin_count <= 1 ) {
				return new \WP_Error( 'last_admin', __( 'Cannot delete the last administrator account.', 'zehnmcp' ) );
			}
		}

		// Validate reassign target exists.
		if ( $reassign_to && ! get_userdata( $reassign_to ) ) {
			return new \WP_Error( 'reassign_user_not_found', __( 'The reassign_to user does not exist.', 'zehnmcp' ) );
		}

		if ( ! function_exists( 'wp_delete_user' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}

		$result = wp_delete_user( $user_id, $reassign_to );

		if ( ! $result ) {
			return new \WP_Error( 'delete_failed', __( 'Failed to delete user.', 'zehnmcp' ) );
		}

		return array(
			'success' => true,
			'user_id' => $user_id,
		);
	}
}
