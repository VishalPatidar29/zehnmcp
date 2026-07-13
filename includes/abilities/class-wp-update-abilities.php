<?php
/**
 * WordPress update management abilities.
 *
 * Provides MCP tools to check for and apply WordPress core, plugin,
 * and theme updates.
 *
 * @package ZehnMCP
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers MCP abilities for WordPress update management.
 *
 * @since 1.0.0
 */
class ZehnMCP_WP_Update_Abilities {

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
	 * Registers all update management abilities.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		$this->register_list_available_updates();
		$this->register_apply_updates();
	}

	/**
	 * Permission check for reading available updates.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function check_read_permission(): bool {
		return current_user_can( 'update_plugins' ) || current_user_can( 'update_core' );
	}

	/**
	 * Permission check for applying updates.
	 *
	 * @since 1.0.0
	 *
	 * @param array|null $input Ability input containing optional type.
	 * @return bool
	 */
	public function check_update_permission( $input = null ): bool {
		$type = sanitize_key( $input['type'] ?? 'plugins' );

		if ( 'core' === $type ) {
			return current_user_can( 'update_core' );
		}

		if ( 'themes' === $type ) {
			return current_user_can( 'update_themes' );
		}

		return current_user_can( 'update_plugins' );
	}

	// =========================================================================
	// list-available-updates
	// =========================================================================

	/**
	 * Registers the list-available-updates ability.
	 *
	 * @since 1.0.0
	 */
	private function register_list_available_updates(): void {
		$this->ability_names[] = 'zehnmcp/list-available-updates';

		ZehnMCP_register_ability(
			'zehnmcp/list-available-updates',
			array(
				'label'               => __( 'List Available Updates', 'zehnmcp' ),
				'description'         => __( 'Returns all available WordPress core, plugin, and theme updates with current and new version numbers.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_list_available_updates' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => new \stdClass(),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'core'    => array(
							'type'       => 'object',
							'properties' => array(
								'current_version' => array( 'type' => 'string' ),
								'new_version'     => array( 'type' => 'string' ),
								'update_available' => array( 'type' => 'boolean' ),
							),
						),
						'plugins' => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'plugin'          => array( 'type' => 'string' ),
									'name'            => array( 'type' => 'string' ),
									'current_version' => array( 'type' => 'string' ),
									'new_version'     => array( 'type' => 'string' ),
								),
							),
						),
						'themes'  => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'theme'           => array( 'type' => 'string' ),
									'name'            => array( 'type' => 'string' ),
									'current_version' => array( 'type' => 'string' ),
									'new_version'     => array( 'type' => 'string' ),
								),
							),
						),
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

	/**
	 * Executes the list-available-updates ability.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute_list_available_updates( $input ) {
		// Only force a remote update check once per hour — wp_update_plugins/themes
		// make blocking HTTP calls to wordpress.org and would slow every MCP call.
		if ( ! get_transient( 'zehnmcp_update_check' ) ) {
			wp_update_plugins();
			wp_update_themes();
			set_transient( 'zehnmcp_update_check', 1, HOUR_IN_SECONDS );
		}

		$current_wp_version = get_bloginfo( 'version' );

		// Core update.
		$core_updates = get_site_transient( 'update_core' );
		$core_result  = array(
			'current_version'  => $current_wp_version,
			'new_version'      => $current_wp_version,
			'update_available' => false,
		);

		if ( $core_updates && ! empty( $core_updates->updates ) ) {
			foreach ( $core_updates->updates as $update ) {
				if ( isset( $update->response ) && 'upgrade' === $update->response ) {
					$core_result['new_version']      = $update->version;
					$core_result['update_available'] = true;
					break;
				}
			}
		}

		// Plugin updates.
		$plugin_updates     = get_site_transient( 'update_plugins' );
		$plugins_result     = array();
		$all_plugins        = get_plugins();

		if ( $plugin_updates && ! empty( $plugin_updates->response ) ) {
			foreach ( $plugin_updates->response as $plugin_file => $update_data ) {
				$plugin_data      = $all_plugins[ $plugin_file ] ?? array();
				$plugins_result[] = array(
					'plugin'          => $plugin_file,
					'name'            => $plugin_data['Name'] ?? $plugin_file,
					'current_version' => $plugin_data['Version'] ?? '',
					'new_version'     => $update_data->new_version ?? '',
				);
			}
		}

		// Theme updates.
		$theme_updates  = get_site_transient( 'update_themes' );
		$themes_result  = array();

		if ( $theme_updates && ! empty( $theme_updates->response ) ) {
			foreach ( $theme_updates->response as $theme_slug => $update_data ) {
				$theme            = wp_get_theme( $theme_slug );
				$themes_result[]  = array(
					'theme'           => $theme_slug,
					'name'            => $theme->get( 'Name' ) ?: $theme_slug,
					'current_version' => $theme->get( 'Version' ) ?: '',
					'new_version'     => $update_data['new_version'] ?? '',
				);
			}
		}

		$total = ( $core_result['update_available'] ? 1 : 0 ) + count( $plugins_result ) + count( $themes_result );

		return array(
			'core'    => $core_result,
			'plugins' => $plugins_result,
			'themes'  => $themes_result,
			'total'   => $total,
		);
	}

	// =========================================================================
	// apply-updates
	// =========================================================================

	/**
	 * Registers the apply-updates ability.
	 *
	 * @since 1.0.0
	 */
	private function register_apply_updates(): void {
		$this->ability_names[] = 'zehnmcp/apply-updates';

		ZehnMCP_register_ability(
			'zehnmcp/apply-updates',
			array(
				'label'               => __( 'Apply Updates', 'zehnmcp' ),
				'description'         => __( 'Applies WordPress updates for the specified type and items. For plugins: pass plugin file paths. For themes: pass theme slugs. For core: no items needed.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_apply_updates' ),
				'permission_callback' => array( $this, 'check_update_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'type'  => array(
							'type'        => 'string',
							'enum'        => array( 'plugins', 'themes', 'core' ),
							'description' => __( 'Type of update to apply: plugins, themes, or core.', 'zehnmcp' ),
						),
						'items' => array(
							'type'        => 'array',
							'description' => __( 'For plugins: array of plugin file paths (e.g. ["woocommerce/woocommerce.php"]). For themes: array of theme slugs. Not required for core.', 'zehnmcp' ),
							'items'       => array( 'type' => 'string' ),
						),
					),
					'required'   => array( 'type' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'type'    => array( 'type' => 'string' ),
						'updated' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
						'failed'  => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
						'success' => array( 'type' => 'boolean' ),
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
	 * Executes the apply-updates ability.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute_apply_updates( $input ) {
		$type  = sanitize_key( $input['type'] ?? '' );
		$items = $input['items'] ?? array();

		if ( ! in_array( $type, array( 'plugins', 'themes', 'core' ), true ) ) {
			return new \WP_Error( 'invalid_type', __( 'type must be one of: plugins, themes, core.', 'zehnmcp' ) );
		}

		// Cast stdClass to array if needed (JSON input).
		if ( $items instanceof \stdClass ) {
			$items = (array) $items;
		}

		$this->load_upgrader_files();

		if ( 'core' === $type ) {
			return $this->apply_core_update();
		}

		if ( empty( $items ) ) {
			return new \WP_Error( 'missing_items', __( 'items array is required for plugin and theme updates.', 'zehnmcp' ) );
		}

		$items = array_map( 'sanitize_text_field', (array) $items );

		if ( 'plugins' === $type ) {
			return $this->apply_plugin_updates( $items );
		}

		return $this->apply_theme_updates( $items );
	}

	/**
	 * Loads the WordPress upgrader class files.
	 *
	 * @since 1.0.0
	 */
	private function load_upgrader_files(): void {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! class_exists( 'WP_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/misc.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}
		if ( ! class_exists( 'WP_Ajax_Upgrader_Skin' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-ajax-upgrader-skin.php';
		}
	}

	/**
	 * Applies plugin updates for a list of plugin files.
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $plugin_files Plugin file paths.
	 * @return array
	 */
	private function apply_plugin_updates( array $plugin_files ): array {
		$updated     = array();
		$failed      = array();
		$all_plugins = get_plugins();

		foreach ( $plugin_files as $plugin_file ) {
			// Validate slug against installed plugins — prevents path traversal.
			if ( ! array_key_exists( $plugin_file, $all_plugins ) ) {
				$failed[] = $plugin_file . ' (not found)';
				continue;
			}

			$skin     = new \WP_Ajax_Upgrader_Skin();
			$upgrader = new \Plugin_Upgrader( $skin );
			$result   = $upgrader->upgrade( $plugin_file );

			if ( true === $result ) {
				$updated[] = $plugin_file;
			} else {
				$error_message = is_wp_error( $result ) ? $result->get_error_message() : $plugin_file;
				$failed[]      = $error_message;
			}
		}

		return array(
			'type'    => 'plugins',
			'updated' => $updated,
			'failed'  => $failed,
			'success' => empty( $failed ),
		);
	}

	/**
	 * Applies theme updates for a list of theme slugs.
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $theme_slugs Theme slugs.
	 * @return array
	 */
	private function apply_theme_updates( array $theme_slugs ): array {
		$updated       = array();
		$failed        = array();
		$all_themes    = wp_get_themes();

		foreach ( $theme_slugs as $theme_slug ) {
			// Validate slug against installed themes — prevents path traversal.
			if ( ! array_key_exists( $theme_slug, $all_themes ) ) {
				$failed[] = $theme_slug . ' (not found)';
				continue;
			}

			$skin     = new \WP_Ajax_Upgrader_Skin();
			$upgrader = new \Theme_Upgrader( $skin );
			$result   = $upgrader->upgrade( $theme_slug );

			if ( true === $result ) {
				$updated[] = $theme_slug;
			} else {
				$error_message = is_wp_error( $result ) ? $result->get_error_message() : $theme_slug;
				$failed[]      = $error_message;
			}
		}

		return array(
			'type'    => 'themes',
			'updated' => $updated,
			'failed'  => $failed,
			'success' => empty( $failed ),
		);
	}

	/**
	 * Applies a WordPress core update.
	 *
	 * @since 1.0.0
	 *
	 * @return array|\WP_Error
	 */
	private function apply_core_update() {
		$core_updates = get_site_transient( 'update_core' );

		if ( ! $core_updates || empty( $core_updates->updates ) ) {
			return new \WP_Error( 'no_core_update', __( 'No WordPress core update is currently available.', 'zehnmcp' ) );
		}

		$update = null;
		foreach ( $core_updates->updates as $candidate ) {
			if ( isset( $candidate->response ) && 'upgrade' === $candidate->response ) {
				$update = $candidate;
				break;
			}
		}

		if ( ! $update ) {
			return new \WP_Error( 'no_core_update', __( 'WordPress core is already up to date.', 'zehnmcp' ) );
		}

		if ( ! class_exists( 'Core_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/update.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}

		$skin     = new \WP_Ajax_Upgrader_Skin();
		$upgrader = new \Core_Upgrader( $skin );
		$result   = $upgrader->upgrade( $update );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'type'    => 'core',
			'updated' => array( $update->version ),
			'failed'  => array(),
			'success' => true,
		);
	}
}
