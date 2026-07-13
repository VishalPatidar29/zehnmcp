<?php
/**
 * WordPress theme management abilities.
 *
 * Provides MCP tools to list installed themes, install or update a theme
 * from a zip file, and switch the active theme.
 *
 * @package ZehnMCP
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers MCP abilities for WordPress theme management.
 *
 * @since 1.0.0
 */
class ZehnMCP_WP_Theme_Abilities {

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
	 * Registers all theme management abilities.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		$this->register_list_themes();
		$this->register_install_theme();
		$this->register_switch_theme();
	}

	/**
	 * Permission check for read-only theme operations.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function check_read_permission(): bool {
		return current_user_can( 'switch_themes' );
	}

	/**
	 * Permission check for theme install / update operations.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function check_install_permission(): bool {
		return current_user_can( 'install_themes' );
	}

	/**
	 * Permission check for switching the active theme.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function check_switch_permission(): bool {
		return current_user_can( 'switch_themes' );
	}

	// =========================================================================
	// list-themes
	// =========================================================================

	/**
	 * Registers the list-themes ability.
	 *
	 * @since 1.0.0
	 */
	private function register_list_themes(): void {
		$this->ability_names[] = 'zehnmcp/list-themes';

		ZehnMCP_register_ability(
			'zehnmcp/list-themes',
			array(
				'label'               => __( 'List Themes', 'zehnmcp' ),
				'description'         => __( 'Returns all installed WordPress themes with their slug, name, version, author, and whether each is currently active.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_list_themes' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => new \stdClass(),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'themes'        => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'slug'        => array( 'type' => 'string' ),
									'name'        => array( 'type' => 'string' ),
									'version'     => array( 'type' => 'string' ),
									'author'      => array( 'type' => 'string' ),
									'description' => array( 'type' => 'string' ),
									'is_active'   => array( 'type' => 'boolean' ),
									'is_child'    => array( 'type' => 'boolean' ),
									'parent_slug' => array( 'type' => 'string' ),
								),
							),
						),
						'total'         => array( 'type' => 'integer' ),
						'active_theme'  => array( 'type' => 'string' ),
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
	 * Executes the list-themes ability.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input Ability input.
	 * @return array
	 */
	public function execute_list_themes( $input ) {
		$all_themes   = wp_get_themes();
		$active_slug  = get_stylesheet();
		$themes       = array();

		foreach ( $all_themes as $slug => $theme ) {
			$parent_slug = '';
			$is_child    = $theme->get( 'Template' ) && $theme->get( 'Template' ) !== $slug;

			if ( $is_child ) {
				$parent_slug = $theme->get( 'Template' );
			}

			$themes[] = array(
				'slug'        => $slug,
				'name'        => $theme->get( 'Name' ),
				'version'     => $theme->get( 'Version' ),
				'author'      => wp_strip_all_tags( $theme->get( 'Author' ) ),
				'description' => wp_trim_words( $theme->get( 'Description' ), 20 ),
				'is_active'   => $slug === $active_slug,
				'is_child'    => $is_child,
				'parent_slug' => $parent_slug,
			);
		}

		usort( $themes, fn( $a, $b ) => strcmp( $a['slug'], $b['slug'] ) );

		return array(
			'themes'       => $themes,
			'total'        => count( $themes ),
			'active_theme' => $active_slug,
		);
	}

	// =========================================================================
	// install-theme
	// =========================================================================

	/**
	 * Registers the install-theme ability.
	 *
	 * @since 1.0.0
	 */
	private function register_install_theme(): void {
		$this->ability_names[] = 'zehnmcp/install-theme';

		ZehnMCP_register_ability(
			'zehnmcp/install-theme',
			array(
				'label'               => __( 'Install / Update Theme', 'zehnmcp' ),
				'description'         => __( 'Installs a new theme or updates an existing one from a base64-encoded zip file. If a theme with the same slug is already installed it is overwritten (update). Optionally activates the theme after installation.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_install_theme' ),
				'permission_callback' => array( $this, 'check_install_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'zip_data' => array(
							'type'        => 'string',
							'description' => __( 'Base64-encoded content of the theme .zip file.', 'zehnmcp' ),
						),
						'filename' => array(
							'type'        => 'string',
							'description' => __( 'Original filename of the zip (e.g. "my-theme.zip"). Used for validation only.', 'zehnmcp' ),
						),
						'activate' => array(
							'type'        => 'boolean',
							'description' => __( 'Whether to activate the theme immediately after installation. Default false.', 'zehnmcp' ),
						),
					),
					'required'   => array( 'zip_data' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'success'    => array( 'type' => 'boolean' ),
						'action'     => array( 'type' => 'string' ),
						'theme_slug' => array( 'type' => 'string' ),
						'theme_name' => array( 'type' => 'string' ),
						'version'    => array( 'type' => 'string' ),
						'activated'  => array( 'type' => 'boolean' ),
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
	 * Executes the install-theme ability.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute_install_theme( $input ) {
		$zip_data = $input['zip_data'] ?? '';
		$filename = sanitize_file_name( $input['filename'] ?? 'theme.zip' );
		$activate = (bool) ( $input['activate'] ?? false );

		if ( empty( $zip_data ) ) {
			return new \WP_Error( 'missing_zip_data', __( 'The zip_data parameter is required.', 'zehnmcp' ) );
		}

		// Strip optional data URI prefix.
		if ( str_contains( $zip_data, ',' ) ) {
			$zip_data = substr( $zip_data, strpos( $zip_data, ',' ) + 1 );
		}

		$decoded = base64_decode( $zip_data, true );
		if ( false === $decoded || empty( $decoded ) ) {
			return new \WP_Error( 'invalid_base64', __( 'Could not decode zip_data. Ensure it is valid base64.', 'zehnmcp' ) );
		}

		// Verify the zip magic bytes (PK\x03\x04).
		if ( substr( $decoded, 0, 4 ) !== "PK\x03\x04" ) {
			return new \WP_Error( 'invalid_zip', __( 'The decoded data is not a valid zip file.', 'zehnmcp' ) );
		}

		// Write to a temp file.
		$tmp_path = wp_tempnam( $filename );
		if ( ! $tmp_path ) {
			return new \WP_Error( 'tempfile_failed', __( 'Could not create a temporary file.', 'zehnmcp' ) );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if ( false === file_put_contents( $tmp_path, $decoded ) ) {
			@unlink( $tmp_path );
			return new \WP_Error( 'write_failed', __( 'Could not write zip data to temporary file.', 'zehnmcp' ) );
		}

		// Load WordPress upgrader classes.
		$this->load_upgrader_includes();

		// Peek inside the zip to find the theme folder name so we can remove an
		// existing copy before install (Theme_Upgrader::install() aborts when
		// abort_if_destination_exists=true and the dir is non-empty).
		// Read the ZIP local-file-header directly (no ZipArchive extension needed):
		// bytes 26-27 = filename length (uint16 LE), filename starts at byte 30.
		$potential_slug = '';
		$fh = @fopen( $tmp_path, 'rb' );
		if ( $fh ) {
			fseek( $fh, 26 );
			$len_raw = fread( $fh, 2 );
			if ( strlen( $len_raw ) === 2 ) {
				$fname_len = unpack( 'v', $len_raw )[1];
				fseek( $fh, 30 );
				$first_entry = fread( $fh, $fname_len );
				if ( ! empty( $first_entry ) ) {
					// Normalize to forward slashes — Windows-created zips use backslashes.
					$parts          = explode( '/', str_replace( '\\', '/', $first_entry ) );
					$potential_slug = trim( $parts[0] );
				}
			}
			fclose( $fh );
		}

		// Record which themes exist before install to detect new vs update.
		// Must happen before any deletion so updates are reported correctly.
		$themes_before = array_keys( wp_get_themes() );

		if ( ! empty( $potential_slug ) ) {
			$existing_dir = trailingslashit( get_theme_root() ) . $potential_slug;
			if ( is_dir( $existing_dir ) ) {
				$this->delete_dir_recursive( $existing_dir );
			}
		}

		$skin     = new \WP_Ajax_Upgrader_Skin();
		$upgrader = new \Theme_Upgrader( $skin );
		$result   = $upgrader->install( $tmp_path );

		@unlink( $tmp_path );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( false === $result || null === $result ) {
			$skin_errors = $skin->get_upgrade_messages();
			$message     = ! empty( $skin_errors ) ? implode( ' ', $skin_errors ) : __( 'Theme installation failed. The zip may be invalid or missing a style.css.', 'zehnmcp' );
			return new \WP_Error( 'install_failed', $message );
		}

		// Determine the installed theme slug from the upgrader result.
		$theme_slug = $upgrader->result['destination_name'] ?? '';

		if ( empty( $theme_slug ) ) {
			return new \WP_Error( 'slug_unknown', __( 'Theme installed but could not determine theme slug.', 'zehnmcp' ) );
		}

		// Clear the theme cache so wp_get_theme() returns fresh data.
		wp_clean_themes_cache();

		$theme      = wp_get_theme( $theme_slug );
		$action     = in_array( $theme_slug, $themes_before, true ) ? 'updated' : 'installed';
		$activated  = false;

		if ( $activate ) {
			switch_theme( $theme_slug );
			$activated = true;
		}

		return array(
			'success'    => true,
			'action'     => $action,
			'theme_slug' => $theme_slug,
			'theme_name' => $theme->get( 'Name' ),
			'version'    => $theme->get( 'Version' ),
			'activated'  => $activated,
		);
	}

	// =========================================================================
	// switch-theme
	// =========================================================================

	/**
	 * Registers the switch-theme ability.
	 *
	 * @since 1.0.0
	 */
	private function register_switch_theme(): void {
		$this->ability_names[] = 'zehnmcp/switch-theme';

		ZehnMCP_register_ability(
			'zehnmcp/switch-theme',
			array(
				'label'               => __( 'Switch Theme', 'zehnmcp' ),
				'description'         => __( 'Activates an installed WordPress theme by its slug. Use list-themes to find available slugs.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_switch_theme' ),
				'permission_callback' => array( $this, 'check_switch_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'theme_slug' => array(
							'type'        => 'string',
							'description' => __( 'The slug of the theme to activate (e.g. "twentytwentyfour"). Use list-themes to find slugs.', 'zehnmcp' ),
						),
					),
					'required'   => array( 'theme_slug' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'success'        => array( 'type' => 'boolean' ),
						'theme_slug'     => array( 'type' => 'string' ),
						'theme_name'     => array( 'type' => 'string' ),
						'previous_theme' => array( 'type' => 'string' ),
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
	 * Executes the switch-theme ability.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute_switch_theme( $input ) {
		$theme_slug = sanitize_text_field( $input['theme_slug'] ?? '' );

		if ( empty( $theme_slug ) ) {
			return new \WP_Error( 'missing_theme_slug', __( 'The theme_slug parameter is required.', 'zehnmcp' ) );
		}

		$all_themes = wp_get_themes();

		if ( ! array_key_exists( $theme_slug, $all_themes ) ) {
			return new \WP_Error( 'theme_not_found', __( 'Theme not found. Use list-themes to see installed themes.', 'zehnmcp' ) );
		}

		$previous_theme = get_stylesheet();

		if ( $theme_slug === $previous_theme ) {
			return array(
				'success'        => true,
				'theme_slug'     => $theme_slug,
				'theme_name'     => $all_themes[ $theme_slug ]->get( 'Name' ),
				'previous_theme' => $previous_theme,
				'message'        => __( 'Theme is already active.', 'zehnmcp' ),
			);
		}

		switch_theme( $theme_slug );

		return array(
			'success'        => true,
			'theme_slug'     => $theme_slug,
			'theme_name'     => $all_themes[ $theme_slug ]->get( 'Name' ),
			'previous_theme' => $previous_theme,
		);
	}

	// =========================================================================
	// Helpers
	// =========================================================================

	/**
	 * Recursively deletes a directory and all its contents using native PHP.
	 *
	 * @since 1.0.0
	 *
	 * @param string $dir Absolute path to the directory to delete.
	 */
	private function delete_dir_recursive( string $dir ): void {
		$items = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $dir, \RecursiveDirectoryIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $items as $item ) {
			if ( $item->isDir() ) {
				@rmdir( $item->getPathname() );
			} else {
				@unlink( $item->getPathname() );
			}
		}
		@rmdir( $dir );
	}

	/**
	 * Loads WordPress admin includes required by Theme_Upgrader.
	 *
	 * @since 1.0.0
	 */
	private function load_upgrader_includes(): void {
		if ( ! function_exists( 'request_filesystem_credentials' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! class_exists( 'WP_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}
		if ( ! class_exists( 'Theme_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-theme-upgrader.php';
		}
		if ( ! class_exists( 'WP_Ajax_Upgrader_Skin' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-ajax-upgrader-skin.php';
		}
		// Needed by Theme_Upgrader for theme data validation.
		if ( ! function_exists( 'get_theme_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/theme.php';
		}

		// Initialise WP_Filesystem with the direct method (no FTP needed on most hosts).
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		WP_Filesystem();
	}
}
