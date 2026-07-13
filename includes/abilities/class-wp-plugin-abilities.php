<?php
/**
 * WordPress plugin management abilities.
 *
 * Provides MCP tools to activate and deactivate WordPress plugins.
 * The MCP Adapter and ZehnMCP itself are protected from deactivation.
 *
 * @package ZehnMCP
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers MCP abilities for WordPress plugin management.
 *
 * @since 1.0.0
 */
class ZehnMCP_WP_Plugin_Abilities {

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
	 * Registers all plugin management abilities.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		$this->register_activate_plugin();
		$this->register_deactivate_plugin();
	}

	/**
	 * Permission check for plugin management operations.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function check_plugin_permission(): bool {
		return current_user_can( 'activate_plugins' );
	}

	/**
	 * Returns the list of plugin files that must never be deactivated via MCP.
	 *
	 * Protects ZehnMCP and the MCP Adapter to prevent severing the connection.
	 *
	 * @since 1.0.0
	 *
	 * @return string[] Array of plugin basenames.
	 */
	private function get_protected_plugins(): array {
		$protected = array( ZehnMCP_BASENAME );

		// Protect any active plugin whose path contains 'mcp-adapter' or 'wp-mcp'.
		foreach ( get_option( 'active_plugins', array() ) as $plugin_file ) {
			$lower = strtolower( $plugin_file );
			if ( false !== strpos( $lower, 'mcp-adapter' ) || false !== strpos( $lower, 'wp-mcp' ) ) {
				$protected[] = $plugin_file;
			}
		}

		return array_unique( $protected );
	}

	// =========================================================================
	// activate-plugin
	// =========================================================================

	/**
	 * Registers the activate-plugin ability.
	 *
	 * @since 1.0.0
	 */
	private function register_activate_plugin(): void {
		$this->ability_names[] = 'zehnmcp/activate-plugin';

		ZehnMCP_register_ability(
			'zehnmcp/activate-plugin',
			array(
				'label'               => __( 'Activate Plugin', 'zehnmcp' ),
				'description'         => __( 'Activates an installed WordPress plugin by its plugin file path (e.g. "woocommerce/woocommerce.php"). Use list-active-plugins to find plugin file paths.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_activate_plugin' ),
				'permission_callback' => array( $this, 'check_plugin_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'plugin' => array(
							'type'        => 'string',
							'description' => __( 'Plugin file path relative to the plugins directory, e.g. "woocommerce/woocommerce.php".', 'zehnmcp' ),
						),
					),
					'required'   => array( 'plugin' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'success' => array( 'type' => 'boolean' ),
						'plugin'  => array( 'type' => 'string' ),
						'message' => array( 'type' => 'string' ),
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
	 * Executes the activate-plugin ability.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute_activate_plugin( $input ) {
		$plugin = sanitize_text_field( $input['plugin'] ?? '' );

		if ( empty( $plugin ) ) {
			return new \WP_Error( 'missing_plugin', __( 'The plugin parameter is required.', 'zehnmcp' ) );
		}

		if ( ! function_exists( 'activate_plugin' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		// Validate against installed plugins — prevents path traversal and ensures the slug is real.
		$all_plugins = get_plugins();
		if ( ! array_key_exists( $plugin, $all_plugins ) ) {
			return new \WP_Error( 'plugin_not_found', __( 'Plugin not found. Use list-active-plugins to find valid plugin paths.', 'zehnmcp' ) );
		}

		if ( is_plugin_active( $plugin ) ) {
			return array(
				'success' => true,
				'plugin'  => $plugin,
				'message' => __( 'Plugin is already active.', 'zehnmcp' ),
			);
		}

		$result = activate_plugin( $plugin );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'success' => true,
			'plugin'  => $plugin,
			'message' => __( 'Plugin activated successfully.', 'zehnmcp' ),
		);
	}

	// =========================================================================
	// deactivate-plugin
	// =========================================================================

	/**
	 * Registers the deactivate-plugin ability.
	 *
	 * @since 1.0.0
	 */
	private function register_deactivate_plugin(): void {
		$this->ability_names[] = 'zehnmcp/deactivate-plugin';

		ZehnMCP_register_ability(
			'zehnmcp/deactivate-plugin',
			array(
				'label'               => __( 'Deactivate Plugin', 'zehnmcp' ),
				'description'         => __( 'Deactivates an active WordPress plugin by its plugin file path. The MCP Adapter and ZehnMCP itself are protected and cannot be deactivated.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_deactivate_plugin' ),
				'permission_callback' => array( $this, 'check_plugin_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'plugin' => array(
							'type'        => 'string',
							'description' => __( 'Plugin file path relative to the plugins directory, e.g. "woocommerce/woocommerce.php".', 'zehnmcp' ),
						),
					),
					'required'   => array( 'plugin' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'success' => array( 'type' => 'boolean' ),
						'plugin'  => array( 'type' => 'string' ),
						'message' => array( 'type' => 'string' ),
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
	 * Executes the deactivate-plugin ability.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute_deactivate_plugin( $input ) {
		$plugin = sanitize_text_field( $input['plugin'] ?? '' );

		if ( empty( $plugin ) ) {
			return new \WP_Error( 'missing_plugin', __( 'The plugin parameter is required.', 'zehnmcp' ) );
		}

		if ( ! function_exists( 'deactivate_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		// Validate against installed plugins — prevents path traversal.
		$all_plugins = get_plugins();
		if ( ! array_key_exists( $plugin, $all_plugins ) ) {
			return new \WP_Error( 'plugin_not_found', __( 'Plugin not found. Use list-active-plugins to find valid plugin paths.', 'zehnmcp' ) );
		}

		// Block deactivation of protected plugins.
		if ( in_array( $plugin, $this->get_protected_plugins(), true ) ) {
			return new \WP_Error(
				'plugin_protected',
				__( 'This plugin is protected and cannot be deactivated via MCP to prevent losing the connection.', 'zehnmcp' )
			);
		}

		if ( ! is_plugin_active( $plugin ) ) {
			return array(
				'success' => true,
				'plugin'  => $plugin,
				'message' => __( 'Plugin is already inactive.', 'zehnmcp' ),
			);
		}

		deactivate_plugins( $plugin );

		return array(
			'success' => true,
			'plugin'  => $plugin,
			'message' => __( 'Plugin deactivated successfully.', 'zehnmcp' ),
		);
	}
}
