<?php
/**
 * WordPress options/settings MCP abilities.
 *
 * @package ZehnMCP
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ZehnMCP_WP_Options_Abilities {

	private $ability_names = array();

	public function get_ability_names(): array {
		return $this->ability_names;
	}

	public function register(): void {
		$this->register_get_site_info();
		$this->register_get_option();
		$this->register_update_option();
		$this->register_list_active_plugins();
		$this->register_get_theme_info();
	}

	public function check_read_permission(): bool {
		return current_user_can( 'manage_options' );
	}

	public function check_write_permission(): bool {
		return current_user_can( 'manage_options' );
	}

	// -------------------------------------------------------------------------
	// get-site-info
	// -------------------------------------------------------------------------

	private function register_get_site_info(): void {
		$this->ability_names[] = 'zehnmcp/get-site-info';

		ZehnMCP_register_ability(
			'zehnmcp/get-site-info',
			array(
				'label'               => __( 'Get Site Info', 'zehnmcp' ),
				'description'         => __( 'Returns comprehensive WordPress site information: name, URL, description, WordPress version, active theme, language, timezone, permalinks, and more.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_get_site_info' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array( 'type' => 'object', 'properties' => new \stdClass() ),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array( 'site' => array( 'type' => 'object' ) ),
				),
				'meta' => array(
					'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_get_site_info( $input = null ) {
		$theme = wp_get_theme();

		return array(
			'site' => array(
				'name'              => get_bloginfo( 'name' ),
				'description'       => get_bloginfo( 'description' ),
				'url'               => home_url(),
				'admin_url'         => admin_url(),
				'wp_version'        => get_bloginfo( 'version' ),
				'php_version'       => phpversion(),
				'language'          => get_bloginfo( 'language' ),
				'timezone'          => wp_timezone_string(),
				'date_format'       => get_option( 'date_format' ),
				'time_format'       => get_option( 'time_format' ),
				'permalink_structure' => get_option( 'permalink_structure' ),
				'active_theme'      => array(
					'name'       => $theme->get( 'Name' ),
					'version'    => $theme->get( 'Version' ),
					'template'   => $theme->get_template(),
					'stylesheet' => $theme->get_stylesheet(),
				),
				'is_multisite'      => is_multisite(),
				'posts_per_page'    => get_option( 'posts_per_page' ),
				'page_on_front'     => (int) get_option( 'page_on_front' ),
				'page_for_posts'    => (int) get_option( 'page_for_posts' ),
				'show_on_front'     => get_option( 'show_on_front' ),
				'users_can_register' => get_option( 'users_can_register' ),
			),
		);
	}

	// -------------------------------------------------------------------------
	// get-option
	// -------------------------------------------------------------------------

	private function register_get_option(): void {
		$this->ability_names[] = 'zehnmcp/get-option';

		ZehnMCP_register_ability(
			'zehnmcp/get-option',
			array(
				'label'               => __( 'Get Option', 'zehnmcp' ),
				'description'         => __( 'Retrieves a WordPress option value by name. Common options: blogname, blogdescription, siteurl, home, admin_email, permalink_structure, posts_per_page, date_format, time_format.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_get_option' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'name' => array( 'type' => 'string', 'description' => __( 'Option name.', 'zehnmcp' ) ),
					),
					'required' => array( 'name' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'name'  => array( 'type' => 'string' ),
						'value' => array(),
					),
				),
				'meta' => array(
					'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_get_option( $input ) {
		$name = sanitize_key( $input['name'] ?? '' );
		if ( empty( $name ) ) {
			return new \WP_Error( 'missing_name', __( 'The name parameter is required.', 'zehnmcp' ) );
		}

		$value = get_option( $name );

		return array(
			'name'  => $name,
			'value' => $value,
		);
	}

	// -------------------------------------------------------------------------
	// update-option
	// -------------------------------------------------------------------------

	private function register_update_option(): void {
		$this->ability_names[] = 'zehnmcp/update-option';

		// Allowlist of safe options that can be updated.
		ZehnMCP_register_ability(
			'zehnmcp/update-option',
			array(
				'label'               => __( 'Update Option', 'zehnmcp' ),
				'description'         => __( 'Updates a WordPress option. Only allowed options can be modified: blogname, blogdescription, admin_email, date_format, time_format, posts_per_page, permalink_structure, page_on_front, page_for_posts, show_on_front, timezone_string, start_of_week.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_update_option' ),
				'permission_callback' => array( $this, 'check_write_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'name'  => array( 'type' => 'string', 'description' => __( 'Option name.', 'zehnmcp' ) ),
						'value' => array( 'description' => __( 'New option value.', 'zehnmcp' ) ),
					),
					'required' => array( 'name', 'value' ),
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

	public function execute_update_option( $input ) {
		$name  = sanitize_key( $input['name'] ?? '' );
		$value = $input['value'] ?? null;

		if ( empty( $name ) || null === $value ) {
			return new \WP_Error( 'missing_params', __( 'name and value are required.', 'zehnmcp' ) );
		}

		// Security: Allowlist of safe options.
		$allowed_options = array(
			'blogname', 'blogdescription', 'admin_email',
			'date_format', 'time_format', 'posts_per_page',
			'permalink_structure', 'page_on_front', 'page_for_posts',
			'show_on_front', 'timezone_string', 'start_of_week',
			'blog_public', 'default_category', 'default_post_format',
		);

		if ( ! in_array( $name, $allowed_options, true ) ) {
			return new \WP_Error(
				'option_not_allowed',
				sprintf( __( 'Option "%s" is not in the allowed list.', 'zehnmcp' ), $name )
			);
		}

		if ( is_string( $value ) ) {
			$value = sanitize_text_field( $value );
		}

		$result = update_option( $name, $value );

		return array( 'success' => true );
	}

	// -------------------------------------------------------------------------
	// list-active-plugins
	// -------------------------------------------------------------------------

	private function register_list_active_plugins(): void {
		$this->ability_names[] = 'zehnmcp/list-active-plugins';

		ZehnMCP_register_ability(
			'zehnmcp/list-active-plugins',
			array(
				'label'               => __( 'List Active Plugins', 'zehnmcp' ),
				'description'         => __( 'Returns a list of all active WordPress plugins with their names, versions, and descriptions.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_list_active_plugins' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array( 'type' => 'object', 'properties' => new \stdClass() ),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'plugins' => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
					),
				),
				'meta' => array(
					'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_list_active_plugins( $input = null ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$all_plugins    = get_plugins();
		$active_plugins = get_option( 'active_plugins', array() );
		$result         = array();

		foreach ( $active_plugins as $plugin_file ) {
			if ( isset( $all_plugins[ $plugin_file ] ) ) {
				$plugin = $all_plugins[ $plugin_file ];
				$result[] = array(
					'file'        => $plugin_file,
					'name'        => $plugin['Name'] ?? '',
					'version'     => $plugin['Version'] ?? '',
					'description' => $plugin['Description'] ?? '',
					'author'      => $plugin['Author'] ?? '',
					'plugin_uri'  => $plugin['PluginURI'] ?? '',
				);
			}
		}

		return array( 'plugins' => $result );
	}

	// -------------------------------------------------------------------------
	// get-theme-info
	// -------------------------------------------------------------------------

	private function register_get_theme_info(): void {
		$this->ability_names[] = 'zehnmcp/get-theme-info';

		ZehnMCP_register_ability(
			'zehnmcp/get-theme-info',
			array(
				'label'               => __( 'Get Theme Info', 'zehnmcp' ),
				'description'         => __( 'Returns detailed information about the active theme including template files, page templates, menus, widget areas, and sidebar info.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_get_theme_info' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array( 'type' => 'object', 'properties' => new \stdClass() ),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array( 'theme' => array( 'type' => 'object' ) ),
				),
				'meta' => array(
					'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_get_theme_info( $input = null ) {
		$theme = wp_get_theme();
		global $wp_registered_sidebars;

		$page_templates = wp_get_theme()->get_page_templates();
		$nav_menus      = get_registered_nav_menus();
		$sidebars       = array();

		if ( is_array( $wp_registered_sidebars ) ) {
			foreach ( $wp_registered_sidebars as $id => $sidebar ) {
				$sidebars[] = array(
					'id'          => $id,
					'name'        => $sidebar['name'],
					'description' => $sidebar['description'] ?? '',
				);
			}
		}

		return array(
			'theme' => array(
				'name'           => $theme->get( 'Name' ),
				'version'        => $theme->get( 'Version' ),
				'author'         => $theme->get( 'Author' ),
				'description'    => $theme->get( 'Description' ),
				'template'       => $theme->get_template(),
				'stylesheet'     => $theme->get_stylesheet(),
				'is_child_theme' => $theme->parent() ? true : false,
				'parent_theme'   => $theme->parent() ? $theme->parent()->get( 'Name' ) : '',
				'page_templates' => $page_templates,
				'nav_menus'      => $nav_menus,
				'sidebars'       => $sidebars,
				'theme_supports' => array(
					'title_tag'       => current_theme_supports( 'title-tag' ),
					'post_thumbnails' => current_theme_supports( 'post-thumbnails' ),
					'custom_logo'     => current_theme_supports( 'custom-logo' ),
					'custom_header'   => current_theme_supports( 'custom-header' ),
					'widgets'         => current_theme_supports( 'widgets' ),
					'menus'           => current_theme_supports( 'menus' ),
					'editor_styles'   => current_theme_supports( 'editor-styles' ),
					'block_templates' => current_theme_supports( 'block-templates' ),
				),
			),
		);
	}
}
