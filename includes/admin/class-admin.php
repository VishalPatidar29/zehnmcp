<?php
/**
 * Admin settings page for ZehnMCP.
 *
 * Provides a UI to toggle individual MCP tools on/off and view
 * connection information for various MCP clients.
 *
 * @package ZehnMCP
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin page orchestrator.
 *
 * @since 1.0.0
 */
class ZehnMCP_Admin {

	/**
	 * The page hook suffix returned by add_options_page().
	 *
	 * @var string
	 */
	private $hook_suffix = '';

	/**
	 * Option name for storing disabled tools.
	 *
	 * @var string
	 */
	const OPTION_DISABLED_TOOLS = 'ZehnMCP_disabled_tools';

	/**
	 * Option name: rate limiting enabled toggle.
	 *
	 * @var string
	 */
	const OPTION_RATE_LIMITING_ENABLED = 'ZehnMCP_rate_limiting_enabled';

	/**
	 * Option name: requests per minute limit.
	 *
	 * @var string
	 */
	const OPTION_RATE_LIMIT = 'ZehnMCP_rate_limit';

	/**
	 * Option name: outbound API timeout in seconds.
	 *
	 * @var string
	 */
	const OPTION_API_TIMEOUT = 'ZehnMCP_api_timeout';

	/**
	 * Settings group name.
	 *
	 * @var string
	 */
	const SETTINGS_GROUP = 'ZehnMCP_settings';

	/**
	 * Page slug.
	 *
	 * @var string
	 */
	const PAGE_SLUG = 'zehnmcp';

	/**
	 * Initialize hooks.
	 *
	 * @since 1.0.0
	 */
	public function init(): void {
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'ZehnMCP_ability_names', array( $this, 'filter_ability_names' ) );
	}

	/**
	 * Add the settings page under the Settings menu.
	 *
	 * @since 1.0.0
	 */
	public function add_settings_page(): void {
		$this->hook_suffix = add_options_page(
			__( 'ZehnMCP', 'zehnmcp' ),
			__( 'ZehnMCP', 'zehnmcp' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Register the settings with the WordPress Settings API.
	 *
	 * @since 1.0.0
	 */
	public function register_settings(): void {
		register_setting(
			self::SETTINGS_GROUP,
			self::OPTION_DISABLED_TOOLS,
			array(
				'type'              => 'array',
				'default'           => array(),
				'sanitize_callback' => array( $this, 'sanitize_disabled_tools' ),
			)
		);

		register_setting(
			self::SETTINGS_GROUP,
			self::OPTION_RATE_LIMITING_ENABLED,
			array(
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => array( $this, 'sanitize_boolean' ),
			)
		);

		register_setting(
			self::SETTINGS_GROUP,
			self::OPTION_RATE_LIMIT,
			array(
				'type'              => 'integer',
				'default'           => 100,
				'sanitize_callback' => array( $this, 'sanitize_rate_limit' ),
			)
		);

		register_setting(
			self::SETTINGS_GROUP,
			self::OPTION_API_TIMEOUT,
			array(
				'type'              => 'integer',
				'default'           => 30,
				'sanitize_callback' => array( $this, 'sanitize_api_timeout' ),
			)
		);
	}

	/**
	 * Sanitize the disabled tools option value.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $input The raw form input.
	 * @return string[] Sanitized array of disabled tool slugs.
	 */
	public function sanitize_disabled_tools( $input ): array {
		$enabled_tools = array();

		if ( is_array( $input ) ) {
			$enabled_tools = array_map( 'sanitize_text_field', $input );
		}

		$all_tools = $this->get_all_tool_slugs();
		$disabled  = array_values( array_diff( $all_tools, $enabled_tools ) );

		return $disabled;
	}

	/**
	 * Sanitizes a boolean checkbox value.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $input Raw form input (present = checked = true).
	 * @return bool
	 */
	public function sanitize_boolean( $input ): bool {
		return ! empty( $input );
	}

	/**
	 * Sanitizes the requests-per-minute rate limit value.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $input Raw form input.
	 * @return int Clamped integer between 1 and 1000.
	 */
	public function sanitize_rate_limit( $input ): int {
		return min( max( absint( $input ), 1 ), 1000 );
	}

	/**
	 * Sanitizes the API timeout value.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $input Raw form input.
	 * @return int Clamped integer between 5 and 120.
	 */
	public function sanitize_api_timeout( $input ): int {
		return min( max( absint( $input ), 5 ), 120 );
	}

	/**
	 * Returns whether rate limiting is currently enabled.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function is_rate_limiting_enabled(): bool {
		return (bool) get_option( self::OPTION_RATE_LIMITING_ENABLED, false );
	}

	/**
	 * Returns the configured requests-per-minute rate limit.
	 *
	 * @since 1.0.0
	 *
	 * @return int
	 */
	public function get_rate_limit(): int {
		return max( 1, (int) get_option( self::OPTION_RATE_LIMIT, 100 ) );
	}

	/**
	 * Returns the configured API timeout in seconds.
	 *
	 * @since 1.0.0
	 *
	 * @return int
	 */
	public function get_api_timeout(): int {
		return max( 5, (int) get_option( self::OPTION_API_TIMEOUT, 30 ) );
	}

	/**
	 * Enqueue admin CSS/JS on our settings page only.
	 *
	 * @since 1.0.0
	 *
	 * @param string $hook The current admin page hook.
	 */
	public function enqueue_assets( string $hook ): void {
		if ( $hook !== $this->hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'zehnmcp-admin',
			ZehnMCP_URL . 'assets/css/admin.css',
			array(),
			ZehnMCP_VERSION
		);

		wp_enqueue_script(
			'zehnmcp-admin',
			ZehnMCP_URL . 'assets/js/admin.js',
			array(),
			ZehnMCP_VERSION,
			true
		);

		wp_localize_script(
			'zehnmcp-admin',
			'zehnmcpAdmin',
			array(
				'copied'      => __( 'Copied!', 'zehnmcp' ),
				'mcpEndpoint' => rest_url( 'mcp/zehnmcp-server' ),
				'siteUrl'     => site_url(),
				'proxyPath'   => ZehnMCP_DIR . 'bin' . DIRECTORY_SEPARATOR . 'mcp-proxy.mjs',
			)
		);
	}

	/**
	 * Filter ability names to remove disabled tools.
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $names The registered ability names.
	 * @return string[] Filtered ability names.
	 */
	public function filter_ability_names( array $names ): array {
		$disabled = get_option( self::OPTION_DISABLED_TOOLS, array() );

		if ( empty( $disabled ) ) {
			return $names;
		}

		return array_values( array_diff( $names, $disabled ) );
	}

	/**
	 * Render the settings page.
	 *
	 * @since 1.0.0
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$active_tab    = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'tools'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$enabled_count = $this->get_enabled_tool_count();
		$total_count   = $this->get_total_tool_count();

		// Count Pro tools.
		$pro_count = 0;
		foreach ( $this->get_all_tools() as $category ) {
			foreach ( $category['tools'] as $tool ) {
				if ( in_array( 'pro', $tool['badges'], true ) ) {
					$pro_count++;
				}
			}
		}

		// Count sample prompts.
		$prompts_dir  = ZehnMCP_DIR . 'prompts/';
		$prompt_files = is_dir( $prompts_dir ) ? glob( $prompts_dir . '*.md' ) : array();
		$prompt_count = count( $prompt_files );

		?>
		<div class="wrap zehnmcp-admin">
			<h1><?php esc_html_e( 'ZehnMCP', 'zehnmcp' ); ?></h1>

			<!-- Header -->
			<div class="zehnmcp-header">
				<span class="zehnmcp-header-icon">
					<svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
				</span>
				<div class="zehnmcp-header-info">
					<h2 class="zehnmcp-header-title">
						<?php esc_html_e( 'ZehnMCP', 'zehnmcp' ); ?>
						<span class="zehnmcp-header-version">v<?php echo esc_html( ZehnMCP_VERSION ); ?></span>
					</h2>
					<p class="zehnmcp-header-subtitle"><?php esc_html_e( 'AI-powered MCP server for WordPress, Elementor and WooCommerce. Built by Zehntech.', 'zehnmcp' ); ?></p>
				</div>
				<div class="zehnmcp-header-actions">
					<a href="https://zehntech.com" class="zehnmcp-header-btn zehnmcp-header-btn--secondary" target="_blank" rel="noopener noreferrer">
						<svg viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg"><path d="M10 12a2 2 0 100-4 2 2 0 000 4z"/><path fill-rule="evenodd" d="M.458 10C1.732 5.943 5.522 3 10 3s8.268 2.943 9.542 7c-1.274 4.057-5.064 7-9.542 7S1.732 14.057.458 10zM14 10a4 4 0 11-8 0 4 4 0 018 0z" clip-rule="evenodd"/></svg>
						<?php esc_html_e( 'Zehntech', 'zehnmcp' ); ?>
					</a>
				</div>
			</div>

			<!-- Stats Bar -->
			<div class="zehnmcp-stats">
				<div class="zehnmcp-stat">
					<span class="zehnmcp-stat-icon zehnmcp-stat-icon--tools">
						<svg viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg"><path d="M5 3a2 2 0 00-2 2v2a2 2 0 002 2h2a2 2 0 002-2V5a2 2 0 00-2-2H5zM5 11a2 2 0 00-2 2v2a2 2 0 002 2h2a2 2 0 002-2v-2a2 2 0 00-2-2H5zM11 5a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V5zM11 13a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/></svg>
					</span>
					<span class="zehnmcp-stat-content">
						<span class="zehnmcp-stat-value"><?php echo esc_html( $total_count ); ?></span>
						<span class="zehnmcp-stat-label"><?php esc_html_e( 'Total Tools', 'zehnmcp' ); ?></span>
					</span>
				</div>
				<div class="zehnmcp-stat">
					<span class="zehnmcp-stat-icon zehnmcp-stat-icon--active">
						<svg viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg"><path d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"/></svg>
					</span>
					<span class="zehnmcp-stat-content">
						<span class="zehnmcp-stat-value"><?php echo esc_html( $enabled_count ); ?></span>
						<span class="zehnmcp-stat-label"><?php esc_html_e( 'Active', 'zehnmcp' ); ?></span>
					</span>
				</div>
				<div class="zehnmcp-stat">
					<span class="zehnmcp-stat-icon zehnmcp-stat-icon--pro">
						<svg viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/></svg>
					</span>
					<span class="zehnmcp-stat-content">
						<span class="zehnmcp-stat-value"><?php echo esc_html( $pro_count ); ?></span>
						<span class="zehnmcp-stat-label"><?php esc_html_e( 'Pro Tools', 'zehnmcp' ); ?></span>
					</span>
				</div>
				<div class="zehnmcp-stat">
					<span class="zehnmcp-stat-icon zehnmcp-stat-icon--prompts">
						<svg viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg"><path fill-rule="evenodd" d="M4 4a2 2 0 012-2h4.586A2 2 0 0112 2.586L15.414 6A2 2 0 0116 7.414V16a2 2 0 01-2 2H6a2 2 0 01-2-2V4z" clip-rule="evenodd"/></svg>
					</span>
					<span class="zehnmcp-stat-content">
						<span class="zehnmcp-stat-value"><?php echo esc_html( $prompt_count ); ?></span>
						<span class="zehnmcp-stat-label"><?php esc_html_e( 'Prompts', 'zehnmcp' ); ?></span>
					</span>
				</div>
			</div>

			<!-- Tabs -->
			<nav class="nav-tab-wrapper">
				<a href="<?php echo esc_url( admin_url( 'options-general.php?page=' . self::PAGE_SLUG . '&tab=tools' ) ); ?>"
				   class="nav-tab <?php echo esc_attr( 'tools' === $active_tab ? 'nav-tab-active' : '' ); ?>">
					<?php esc_html_e( 'Tools', 'zehnmcp' ); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'options-general.php?page=' . self::PAGE_SLUG . '&tab=connection' ) ); ?>"
				   class="nav-tab <?php echo esc_attr( 'connection' === $active_tab ? 'nav-tab-active' : '' ); ?>">
					<?php esc_html_e( 'Connection', 'zehnmcp' ); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'options-general.php?page=' . self::PAGE_SLUG . '&tab=prompts' ) ); ?>"
				   class="nav-tab <?php echo esc_attr( 'prompts' === $active_tab ? 'nav-tab-active' : '' ); ?>">
					<?php esc_html_e( 'Prompts', 'zehnmcp' ); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'options-general.php?page=' . self::PAGE_SLUG . '&tab=api-control' ) ); ?>"
				   class="nav-tab <?php echo esc_attr( 'api-control' === $active_tab ? 'nav-tab-active' : '' ); ?>">
					<?php esc_html_e( 'API Control', 'zehnmcp' ); ?>
				</a>
			</nav>

			<!-- Content -->
			<div class="tab-content">
				<?php
				if ( 'connection' === $active_tab ) {
					include ZehnMCP_DIR . 'includes/admin/views/page-connection.php';
				} elseif ( 'prompts' === $active_tab ) {
					include ZehnMCP_DIR . 'includes/admin/views/page-prompts.php';
				} elseif ( 'api-control' === $active_tab ) {
					include ZehnMCP_DIR . 'includes/admin/views/page-api-control.php';
				} else {
					include ZehnMCP_DIR . 'includes/admin/views/page-tools.php';
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Get all tools grouped by category for the UI.
	 *
	 * @since 1.0.0
	 *
	 * @return array Grouped tools.
	 */
	public function get_all_tools(): array {
		$tools = array(
			// WordPress Core tools (always available).
			'wp_content'     => array(
				'label' => __( 'Content Management', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/list-posts'       => array(
						'label'       => __( 'List Posts', 'zehnmcp' ),
						'description' => __( 'Lists posts, pages, or custom post types with filtering.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/get-post'         => array(
						'label'       => __( 'Get Post', 'zehnmcp' ),
						'description' => __( 'Returns detailed information for a single post.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/create-post'      => array(
						'label'       => __( 'Create Post', 'zehnmcp' ),
						'description' => __( 'Creates a new post, page, or custom post type entry.', 'zehnmcp' ),
						'badges'      => array(),
					),
					'zehnmcp/update-post'      => array(
						'label'       => __( 'Update Post', 'zehnmcp' ),
						'description' => __( 'Updates an existing post or page.', 'zehnmcp' ),
						'badges'      => array(),
					),
					'zehnmcp/delete-post'      => array(
						'label'       => __( 'Delete Post', 'zehnmcp' ),
						'description' => __( 'Moves a post to trash or permanently deletes it.', 'zehnmcp' ),
						'badges'      => array( 'destructive' ),
					),
					'zehnmcp/list-post-types'  => array(
						'label'       => __( 'List Post Types', 'zehnmcp' ),
						'description' => __( 'Returns all registered public post types.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/search-content'   => array(
						'label'       => __( 'Search Content', 'zehnmcp' ),
						'description' => __( 'Full-text search across posts, pages, and CPTs.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
				),
			),
			'wp_media'       => array(
				'label' => __( 'Media Library', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/list-media'   => array(
						'label'       => __( 'List Media', 'zehnmcp' ),
						'description' => __( 'Lists media library items with optional type filter.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/upload-media'       => array(
						'label'       => __( 'Upload Media', 'zehnmcp' ),
						'description' => __( 'Sideloads a media file from a URL into the media library.', 'zehnmcp' ),
						'badges'      => array(),
					),
					'zehnmcp/upload-file-data'  => array(
						'label'       => __( 'Upload File Data', 'zehnmcp' ),
						'description' => __( 'Uploads a file from the local computer to the media library using base64-encoded content. No URL needed.', 'zehnmcp' ),
						'badges'      => array(),
					),
					'zehnmcp/import-local-file' => array(
						'label'       => __( 'Import Local File', 'zehnmcp' ),
						'description' => __( 'Imports a file already on the server filesystem into the media library (no URL needed).', 'zehnmcp' ),
						'badges'      => array(),
					),
					'zehnmcp/get-media'     => array(
						'label'       => __( 'Get Media', 'zehnmcp' ),
						'description' => __( 'Returns full details of a media attachment.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/delete-media'  => array(
						'label'       => __( 'Delete Media', 'zehnmcp' ),
						'description' => __( 'Permanently deletes a media attachment.', 'zehnmcp' ),
						'badges'      => array( 'destructive' ),
					),
				),
			),
			'wp_menus'       => array(
				'label' => __( 'Navigation Menus', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/list-menus'       => array(
						'label'       => __( 'List Menus', 'zehnmcp' ),
						'description' => __( 'Lists all navigation menus and their locations.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/get-menu'         => array(
						'label'       => __( 'Get Menu', 'zehnmcp' ),
						'description' => __( 'Returns menu items for a specific menu.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/create-menu'      => array(
						'label'       => __( 'Create Menu', 'zehnmcp' ),
						'description' => __( 'Creates a new navigation menu.', 'zehnmcp' ),
						'badges'      => array(),
					),
					'zehnmcp/add-menu-item'    => array(
						'label'       => __( 'Add Menu Item', 'zehnmcp' ),
						'description' => __( 'Adds an item to a navigation menu.', 'zehnmcp' ),
						'badges'      => array(),
					),
					'zehnmcp/delete-menu-item' => array(
						'label'       => __( 'Delete Menu Item', 'zehnmcp' ),
						'description' => __( 'Removes an item from a navigation menu.', 'zehnmcp' ),
						'badges'      => array( 'destructive' ),
					),
				),
			),
			'wp_options'     => array(
				'label' => __( 'Site Settings', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/get-site-info'       => array(
						'label'       => __( 'Get Site Info', 'zehnmcp' ),
						'description' => __( 'Returns WordPress version, site URL, title, and environment info.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/get-option'          => array(
						'label'       => __( 'Get Option', 'zehnmcp' ),
						'description' => __( 'Retrieves a WordPress option value.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/update-option'       => array(
						'label'       => __( 'Update Option', 'zehnmcp' ),
						'description' => __( 'Updates a WordPress option (allowlisted keys only).', 'zehnmcp' ),
						'badges'      => array(),
					),
					'zehnmcp/list-active-plugins' => array(
						'label'       => __( 'List Active Plugins', 'zehnmcp' ),
						'description' => __( 'Returns all active plugins and their versions.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/get-theme-info'      => array(
						'label'       => __( 'Get Theme Info', 'zehnmcp' ),
						'description' => __( 'Returns active theme details.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
				),
			),
			'wp_taxonomy'    => array(
				'label' => __( 'Taxonomies & Terms', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/list-taxonomies' => array(
						'label'       => __( 'List Taxonomies', 'zehnmcp' ),
						'description' => __( 'Returns all registered public taxonomies.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/list-terms'      => array(
						'label'       => __( 'List Terms', 'zehnmcp' ),
						'description' => __( 'Returns terms for a taxonomy with search and parent filter.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/create-term'     => array(
						'label'       => __( 'Create Term', 'zehnmcp' ),
						'description' => __( 'Creates a new taxonomy term.', 'zehnmcp' ),
						'badges'      => array(),
					),
					'zehnmcp/update-term'     => array(
						'label'       => __( 'Update Term', 'zehnmcp' ),
						'description' => __( 'Updates an existing taxonomy term.', 'zehnmcp' ),
						'badges'      => array(),
					),
					'zehnmcp/delete-term'     => array(
						'label'       => __( 'Delete Term', 'zehnmcp' ),
						'description' => __( 'Deletes a taxonomy term.', 'zehnmcp' ),
						'badges'      => array( 'destructive' ),
					),
				),
			),
			'wp_users'       => array(
				'label' => __( 'User Management', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/list-users'  => array(
						'label'       => __( 'List Users', 'zehnmcp' ),
						'description' => __( 'Lists WordPress users with role and search filters.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/get-user'    => array(
						'label'       => __( 'Get User', 'zehnmcp' ),
						'description' => __( 'Returns detailed user profile information.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/create-user' => array(
						'label'       => __( 'Create User', 'zehnmcp' ),
						'description' => __( 'Creates a new WordPress user.', 'zehnmcp' ),
						'badges'      => array(),
					),
					'zehnmcp/update-user' => array(
						'label'       => __( 'Update User', 'zehnmcp' ),
						'description' => __( 'Updates an existing user profile.', 'zehnmcp' ),
						'badges'      => array(),
					),
					'zehnmcp/delete-user' => array(
						'label'       => __( 'Delete User', 'zehnmcp' ),
						'description' => __( 'Deletes a WordPress user. Optionally reassigns their posts to another user.', 'zehnmcp' ),
						'badges'      => array( 'destructive' ),
					),
				),
			),
			'wp_seo'         => array(
				'label' => __( 'Yoast SEO', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/get-seo'      => array(
						'label'       => __( 'Get SEO Data', 'zehnmcp' ),
						'description' => __( 'Returns Yoast SEO title, meta description, and focus keyword for a post.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/update-seo'   => array(
						'label'       => __( 'Update SEO Data', 'zehnmcp' ),
						'description' => __( 'Updates SEO title, meta description, and/or focus keyword for any post type.', 'zehnmcp' ),
						'badges'      => array(),
					),
					'zehnmcp/bulk-get-seo' => array(
						'label'       => __( 'Bulk Get SEO Data', 'zehnmcp' ),
						'description' => __( 'Returns Yoast SEO data for multiple posts at once for auditing.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
				),
			),
			'wp_plugins'     => array(
				'label' => __( 'Plugin Manager', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/activate-plugin'   => array(
						'label'       => __( 'Activate Plugin', 'zehnmcp' ),
						'description' => __( 'Activates an installed WordPress plugin by its plugin file path.', 'zehnmcp' ),
						'badges'      => array(),
					),
					'zehnmcp/deactivate-plugin' => array(
						'label'       => __( 'Deactivate Plugin', 'zehnmcp' ),
						'description' => __( 'Deactivates an active WordPress plugin. MCP Adapter and ZehnMCP are protected.', 'zehnmcp' ),
						'badges'      => array(),
					),
				),
			),
			'wp_updates'     => array(
				'label' => __( 'Updates', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/list-available-updates' => array(
						'label'       => __( 'List Available Updates', 'zehnmcp' ),
						'description' => __( 'Returns all available WordPress core, plugin, and theme updates.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/apply-updates'          => array(
						'label'       => __( 'Apply Updates', 'zehnmcp' ),
						'description' => __( 'Applies updates for specified plugins, themes, or WordPress core.', 'zehnmcp' ),
						'badges'      => array(),
					),
				),
			),
			'wp_health'      => array(
				'label' => __( 'Site Health', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/get-site-health' => array(
						'label'       => __( 'Get Site Health', 'zehnmcp' ),
						'description' => __( 'Returns a full site health snapshot: PHP config, DB size, cron status, debug settings, and more.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
				),
			),
			'wp_postmeta'    => array(
				'label' => __( 'Post Meta', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/get-post-meta'    => array(
						'label'       => __( 'Get Post Meta', 'zehnmcp' ),
						'description' => __( 'Returns post meta values from wp_postmeta. Returns all meta if no key is specified.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/update-post-meta' => array(
						'label'       => __( 'Update Post Meta', 'zehnmcp' ),
						'description' => __( 'Creates or updates a post meta value in wp_postmeta.', 'zehnmcp' ),
						'badges'      => array(),
					),
					'zehnmcp/delete-post-meta' => array(
						'label'       => __( 'Delete Post Meta', 'zehnmcp' ),
						'description' => __( 'Deletes a post meta entry from wp_postmeta.', 'zehnmcp' ),
						'badges'      => array( 'destructive' ),
					),
				),
			),
		);

		// Contact Form 7 tools (only if CF7 is active).
		if ( class_exists( 'WPCF7' ) ) {
			$tools = array_merge( $tools, $this->get_cf7_tools() );
		}

		// ACF tools (only if Advanced Custom Fields is active).
		if ( class_exists( 'ACF' ) || function_exists( 'get_fields' ) ) {
			$tools = array_merge( $tools, $this->get_acf_tools() );
		}

		// Theme management tools (always available).
		$tools = array_merge( $tools, $this->get_theme_tools() );

		// Gutenberg block management tools (always available).
		$tools = array_merge( $tools, $this->get_gutenberg_tools() );

		// Elementor tools (only if Elementor is active).
		$plugin = ZehnMCP_Plugin::instance();
		if ( $plugin->is_elementor_active() ) {
			$tools = array_merge( $tools, $this->get_elementor_tools() );
		}

		// WooCommerce tools (only if WooCommerce is active).
		if ( class_exists( 'WooCommerce' ) ) {
			$tools = array_merge( $tools, $this->get_woocommerce_tools() );
		}

		return $tools;
	}

	/**
	 * Get theme management tools for the admin UI.
	 *
	 * @since 1.0.0
	 *
	 * @return array Theme tool categories.
	 */
	private function get_theme_tools(): array {
		return array(
			'themes' => array(
				'label' => __( 'Theme Management', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/list-themes'    => array(
						'label'       => __( 'List Themes', 'zehnmcp' ),
						'description' => __( 'Returns all installed themes with slug, name, version, author, and active status.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/install-theme'  => array(
						'label'       => __( 'Install / Update Theme', 'zehnmcp' ),
						'description' => __( 'Installs a new theme or updates an existing one from a base64-encoded zip file. Optionally activates it after install.', 'zehnmcp' ),
						'badges'      => array(),
					),
					'zehnmcp/switch-theme'   => array(
						'label'       => __( 'Switch Theme', 'zehnmcp' ),
						'description' => __( 'Activates an installed theme by its slug.', 'zehnmcp' ),
						'badges'      => array(),
					),
				),
			),
		);
	}

	/**
	 * Get Gutenberg block management tools for the admin UI.
	 *
	 * @since 1.0.0
	 *
	 * @return array Gutenberg tool categories.
	 */
	private function get_gutenberg_tools(): array {
		return array(
			'gutenberg' => array(
				'label' => __( 'Gutenberg Block Editor', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/get-post-blocks'  => array(
						'label'       => __( 'Get Post Blocks', 'zehnmcp' ),
						'description' => __( 'Returns all Gutenberg blocks in a post or page with their type, index, attributes, and HTML content.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/insert-block'     => array(
						'label'       => __( 'Insert Block', 'zehnmcp' ),
						'description' => __( 'Inserts a new Gutenberg block (e.g. core/html, core/paragraph, core/heading) into a post at a specific position.', 'zehnmcp' ),
						'badges'      => array(),
					),
					'zehnmcp/update-block'     => array(
						'label'       => __( 'Update Block', 'zehnmcp' ),
						'description' => __( 'Updates the HTML content or attributes of an existing Gutenberg block by its index.', 'zehnmcp' ),
						'badges'      => array(),
					),
					'zehnmcp/delete-block'     => array(
						'label'       => __( 'Delete Block', 'zehnmcp' ),
						'description' => __( 'Removes a Gutenberg block from a post by its index.', 'zehnmcp' ),
						'badges'      => array( 'destructive' ),
					),
					'zehnmcp/reorder-blocks'   => array(
						'label'       => __( 'Reorder Blocks', 'zehnmcp' ),
						'description' => __( 'Moves a Gutenberg block from one position to another within a post.', 'zehnmcp' ),
						'badges'      => array(),
					),
				),
			),
		);
	}

	/**
	 * Get Contact Form 7 tools for the admin UI.
	 *
	 * @since 1.0.0
	 *
	 * @return array CF7 tool categories.
	 */
	private function get_cf7_tools(): array {
		return array(
			'cf7' => array(
				'label' => __( 'Contact Form 7', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/list-cf7-forms' => array(
						'label'       => __( 'List CF7 Forms', 'zehnmcp' ),
						'description' => __( 'Returns all Contact Form 7 forms with their ID, title, shortcode, and locale.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/get-cf7-form'   => array(
						'label'       => __( 'Get CF7 Form', 'zehnmcp' ),
						'description' => __( 'Returns full details of a single CF7 form: field tags, form body markup, and mail settings.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
				),
			),
		);
	}

	/**
	 * Get Advanced Custom Fields tools for the admin UI.
	 *
	 * @since 1.0.0
	 *
	 * @return array ACF tool categories.
	 */
	private function get_acf_tools(): array {
		return array(
			'acf' => array(
				'label' => __( 'Advanced Custom Fields', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/list-acf-field-groups' => array(
						'label'       => __( 'List ACF Field Groups', 'zehnmcp' ),
						'description' => __( 'Returns all ACF field groups with their keys, titles, and location rules.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/get-acf-field-group'   => array(
						'label'       => __( 'Get ACF Field Group', 'zehnmcp' ),
						'description' => __( 'Returns all fields defined inside a specific ACF field group.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/get-acf-fields'        => array(
						'label'       => __( 'Get ACF Fields', 'zehnmcp' ),
						'description' => __( 'Returns all ACF field values for a post, page, term, user, or options page.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/get-acf-field'         => array(
						'label'       => __( 'Get ACF Field', 'zehnmcp' ),
						'description' => __( 'Returns the value of a single ACF field on any object.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/update-acf-fields'     => array(
						'label'       => __( 'Update ACF Fields', 'zehnmcp' ),
						'description' => __( 'Bulk updates multiple ACF field values on a post, page, term, or user.', 'zehnmcp' ),
						'badges'      => array(),
					),
					'zehnmcp/update-acf-field'      => array(
						'label'       => __( 'Update ACF Field', 'zehnmcp' ),
						'description' => __( 'Updates the value of a single ACF field on any object.', 'zehnmcp' ),
						'badges'      => array(),
					),
					'zehnmcp/get-acf-options'       => array(
						'label'       => __( 'Get ACF Options', 'zehnmcp' ),
						'description' => __( 'Returns all ACF Options Page field values. Requires ACF Pro with an options page registered.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/update-acf-options'    => array(
						'label'       => __( 'Update ACF Options', 'zehnmcp' ),
						'description' => __( 'Updates ACF Options Page field values. Requires ACF Pro with an options page registered.', 'zehnmcp' ),
						'badges'      => array(),
					),
				),
			),
		);
	}

	/**
	 * Get Elementor-specific tools for the admin UI.
	 *
	 * @since 1.0.0
	 *
	 * @return array Elementor tool categories.
	 */
	private function get_elementor_tools(): array {
		return array(
			'query'            => array(
				'label' => __( 'Elementor: Query & Discovery', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/list-widgets'         => array(
						'label'       => __( 'List Widgets', 'zehnmcp' ),
						'description' => __( 'Lists all available Elementor widget types.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/get-widget-schema'    => array(
						'label'       => __( 'Get Widget Schema', 'zehnmcp' ),
						'description' => __( 'Returns the JSON schema for a specific widget type.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/get-page-structure'   => array(
						'label'       => __( 'Get Page Structure', 'zehnmcp' ),
						'description' => __( 'Returns the full Elementor element tree for a page.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/get-element-settings' => array(
						'label'       => __( 'Get Element Settings', 'zehnmcp' ),
						'description' => __( 'Returns settings of a specific element by ID.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/list-pages'           => array(
						'label'       => __( 'List Pages', 'zehnmcp' ),
						'description' => __( 'Lists all pages/posts using Elementor.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/list-templates'       => array(
						'label'       => __( 'List Templates', 'zehnmcp' ),
						'description' => __( 'Lists all saved Elementor templates.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/get-global-settings'  => array(
						'label'       => __( 'Get Global Settings', 'zehnmcp' ),
						'description' => __( 'Returns global colors, typography, and theme settings.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
				),
			),
			'page'             => array(
				'label' => __( 'Elementor: Page Management', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/create-page'          => array(
						'label'       => __( 'Create Page', 'zehnmcp' ),
						'description' => __( 'Creates a new page with Elementor enabled.', 'zehnmcp' ),
						'badges'      => array(),
					),
					'zehnmcp/update-page-settings' => array(
						'label'       => __( 'Update Page Settings', 'zehnmcp' ),
						'description' => __( 'Updates Elementor page-level settings.', 'zehnmcp' ),
						'badges'      => array(),
					),
					'zehnmcp/delete-page-content'  => array(
						'label'       => __( 'Delete Page Content', 'zehnmcp' ),
						'description' => __( 'Removes all Elementor content from a page.', 'zehnmcp' ),
						'badges'      => array( 'destructive' ),
					),
					'zehnmcp/import-template'      => array(
						'label'       => __( 'Import Template', 'zehnmcp' ),
						'description' => __( 'Imports an Elementor template JSON into a page.', 'zehnmcp' ),
						'badges'      => array(),
					),
					'zehnmcp/export-page'          => array(
						'label'       => __( 'Export Page', 'zehnmcp' ),
						'description' => __( 'Exports a page\'s Elementor data as JSON.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
				),
			),
			'layout'           => array(
				'label' => __( 'Elementor: Layout & Structure', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/add-container'        => array( 'label' => __( 'Add Container', 'zehnmcp' ), 'description' => __( 'Adds a flexbox container.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/move-element'         => array( 'label' => __( 'Move Element', 'zehnmcp' ), 'description' => __( 'Moves an element to a new parent/position.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/remove-element'       => array( 'label' => __( 'Remove Element', 'zehnmcp' ), 'description' => __( 'Removes an element and children.', 'zehnmcp' ), 'badges' => array( 'destructive' ) ),
					'zehnmcp/duplicate-element'    => array( 'label' => __( 'Duplicate Element', 'zehnmcp' ), 'description' => __( 'Deep copies an element.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/update-container'     => array( 'label' => __( 'Update Container', 'zehnmcp' ), 'description' => __( 'Updates container settings.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/get-container-schema' => array( 'label' => __( 'Get Container Schema', 'zehnmcp' ), 'description' => __( 'Returns container settings schema.', 'zehnmcp' ), 'badges' => array( 'read-only' ) ),
					'zehnmcp/find-element'         => array( 'label' => __( 'Find Element', 'zehnmcp' ), 'description' => __( 'Finds elements by type/settings/class.', 'zehnmcp' ), 'badges' => array( 'read-only' ) ),
					'zehnmcp/update-element'       => array( 'label' => __( 'Update Element', 'zehnmcp' ), 'description' => __( 'Updates any element settings by ID.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/batch-update'         => array( 'label' => __( 'Batch Update', 'zehnmcp' ), 'description' => __( 'Multiple element updates in one call.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/reorder-elements'     => array( 'label' => __( 'Reorder Elements', 'zehnmcp' ), 'description' => __( 'Reorders children in a container.', 'zehnmcp' ), 'badges' => array() ),
				),
			),
			'widget_universal' => array(
				'label' => __( 'Elementor: Widget Tools', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/add-widget'    => array( 'label' => __( 'Add Widget', 'zehnmcp' ), 'description' => __( 'Adds any widget to a container.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/update-widget' => array( 'label' => __( 'Update Widget', 'zehnmcp' ), 'description' => __( 'Updates widget settings.', 'zehnmcp' ), 'badges' => array() ),
				),
			),
			'widget_core'      => array(
				'label' => __( 'Elementor: Widget Shortcuts', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/add-heading'         => array( 'label' => __( 'Add Heading', 'zehnmcp' ), 'description' => __( 'Adds a heading widget.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/add-text-editor'     => array( 'label' => __( 'Add Text Editor', 'zehnmcp' ), 'description' => __( 'Adds a text editor widget.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/add-image'           => array( 'label' => __( 'Add Image', 'zehnmcp' ), 'description' => __( 'Adds an image widget.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/add-button'          => array( 'label' => __( 'Add Button', 'zehnmcp' ), 'description' => __( 'Adds a button widget.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/add-video'           => array( 'label' => __( 'Add Video', 'zehnmcp' ), 'description' => __( 'Adds a video embed.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/add-icon'            => array( 'label' => __( 'Add Icon', 'zehnmcp' ), 'description' => __( 'Adds an icon widget.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/add-spacer'          => array( 'label' => __( 'Add Spacer', 'zehnmcp' ), 'description' => __( 'Adds vertical spacing.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/add-divider'         => array( 'label' => __( 'Add Divider', 'zehnmcp' ), 'description' => __( 'Adds a horizontal divider.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/add-icon-box'        => array( 'label' => __( 'Add Icon Box', 'zehnmcp' ), 'description' => __( 'Icon + title + description.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/add-accordion'       => array( 'label' => __( 'Add Accordion', 'zehnmcp' ), 'description' => __( 'Collapsible accordion.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/add-alert'           => array( 'label' => __( 'Add Alert', 'zehnmcp' ), 'description' => __( 'Alert/notice widget.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/add-counter'         => array( 'label' => __( 'Add Counter', 'zehnmcp' ), 'description' => __( 'Animated counter.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/add-google-maps'     => array( 'label' => __( 'Add Google Maps', 'zehnmcp' ), 'description' => __( 'Embedded Google Maps.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/add-icon-list'       => array( 'label' => __( 'Add Icon List', 'zehnmcp' ), 'description' => __( 'Icon list for features.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/add-image-box'       => array( 'label' => __( 'Add Image Box', 'zehnmcp' ), 'description' => __( 'Image + title + description.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/add-image-carousel'  => array( 'label' => __( 'Add Image Carousel', 'zehnmcp' ), 'description' => __( 'Rotating image carousel.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/add-progress'        => array( 'label' => __( 'Add Progress Bar', 'zehnmcp' ), 'description' => __( 'Animated progress bar.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/add-social-icons'    => array( 'label' => __( 'Add Social Icons', 'zehnmcp' ), 'description' => __( 'Social media icons.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/add-star-rating'     => array( 'label' => __( 'Add Star Rating', 'zehnmcp' ), 'description' => __( 'Star rating display.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/add-tabs'            => array( 'label' => __( 'Add Tabs', 'zehnmcp' ), 'description' => __( 'Tabbed content.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/add-testimonial'     => array( 'label' => __( 'Add Testimonial', 'zehnmcp' ), 'description' => __( 'Testimonial with quote.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/add-toggle'          => array( 'label' => __( 'Add Toggle', 'zehnmcp' ), 'description' => __( 'Expandable toggle content.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/add-html'            => array( 'label' => __( 'Add HTML', 'zehnmcp' ), 'description' => __( 'Custom HTML code.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/add-menu-anchor'     => array( 'label' => __( 'Add Menu Anchor', 'zehnmcp' ), 'description' => __( 'Anchor for navigation.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/add-shortcode'       => array( 'label' => __( 'Add Shortcode', 'zehnmcp' ), 'description' => __( 'Embed WP shortcodes.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/add-rating'          => array( 'label' => __( 'Add Rating', 'zehnmcp' ), 'description' => __( 'Customizable rating widget.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/add-text-path'       => array( 'label' => __( 'Add Text Path', 'zehnmcp' ), 'description' => __( 'Curved/circular text.', 'zehnmcp' ), 'badges' => array() ),
				),
			),
			'widget_pro'       => array(
				'label' => __( 'Elementor: Pro Widget Shortcuts', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/add-form'                 => array( 'label' => __( 'Add Form', 'zehnmcp' ), 'description' => __( 'Form widget with fields.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
					'zehnmcp/add-posts-grid'           => array( 'label' => __( 'Add Posts Grid', 'zehnmcp' ), 'description' => __( 'Posts grid/listing.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
					'zehnmcp/add-countdown'            => array( 'label' => __( 'Add Countdown', 'zehnmcp' ), 'description' => __( 'Countdown timer.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
					'zehnmcp/add-price-table'          => array( 'label' => __( 'Add Price Table', 'zehnmcp' ), 'description' => __( 'Pricing table.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
					'zehnmcp/add-flip-box'             => array( 'label' => __( 'Add Flip Box', 'zehnmcp' ), 'description' => __( 'Flip box with sides.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
					'zehnmcp/add-animated-headline'    => array( 'label' => __( 'Add Animated Headline', 'zehnmcp' ), 'description' => __( 'Animated headline.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
					'zehnmcp/add-call-to-action'       => array( 'label' => __( 'Add Call to Action', 'zehnmcp' ), 'description' => __( 'CTA widget.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
					'zehnmcp/add-slides'               => array( 'label' => __( 'Add Slides', 'zehnmcp' ), 'description' => __( 'Full-width slider.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
					'zehnmcp/add-testimonial-carousel' => array( 'label' => __( 'Add Testimonial Carousel', 'zehnmcp' ), 'description' => __( 'Testimonial slider.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
					'zehnmcp/add-price-list'           => array( 'label' => __( 'Add Price List', 'zehnmcp' ), 'description' => __( 'Price list for menus.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
					'zehnmcp/add-gallery'              => array( 'label' => __( 'Add Gallery', 'zehnmcp' ), 'description' => __( 'Advanced gallery.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
					'zehnmcp/add-share-buttons'        => array( 'label' => __( 'Add Share Buttons', 'zehnmcp' ), 'description' => __( 'Social share buttons.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
					'zehnmcp/add-table-of-contents'    => array( 'label' => __( 'Add Table of Contents', 'zehnmcp' ), 'description' => __( 'Auto TOC.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
					'zehnmcp/add-blockquote'           => array( 'label' => __( 'Add Blockquote', 'zehnmcp' ), 'description' => __( 'Styled blockquote.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
					'zehnmcp/add-lottie'               => array( 'label' => __( 'Add Lottie', 'zehnmcp' ), 'description' => __( 'Lottie animation.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
					'zehnmcp/add-hotspot'              => array( 'label' => __( 'Add Hotspot', 'zehnmcp' ), 'description' => __( 'Image hotspot.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
					'zehnmcp/add-nav-menu'             => array( 'label' => __( 'Add Nav Menu', 'zehnmcp' ), 'description' => __( 'Navigation menu widget.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
					'zehnmcp/add-loop-grid'            => array( 'label' => __( 'Add Loop Grid', 'zehnmcp' ), 'description' => __( 'Dynamic post grid.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
					'zehnmcp/add-loop-carousel'        => array( 'label' => __( 'Add Loop Carousel', 'zehnmcp' ), 'description' => __( 'Dynamic post carousel.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
					'zehnmcp/add-media-carousel'       => array( 'label' => __( 'Add Media Carousel', 'zehnmcp' ), 'description' => __( 'Media carousel.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
					'zehnmcp/add-nested-tabs'          => array( 'label' => __( 'Add Nested Tabs', 'zehnmcp' ), 'description' => __( 'Nested tabs widget.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
					'zehnmcp/add-nested-accordion'     => array( 'label' => __( 'Add Nested Accordion', 'zehnmcp' ), 'description' => __( 'Nested accordion.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
					'zehnmcp/add-code-highlight'       => array( 'label' => __( 'Add Code Highlight', 'zehnmcp' ), 'description' => __( 'Syntax highlight code.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
					'zehnmcp/add-reviews'              => array( 'label' => __( 'Add Reviews', 'zehnmcp' ), 'description' => __( 'Reviews carousel.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
					'zehnmcp/add-off-canvas'           => array( 'label' => __( 'Add Off-Canvas', 'zehnmcp' ), 'description' => __( 'Off-canvas panel.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
					'zehnmcp/add-progress-tracker'     => array( 'label' => __( 'Add Progress Tracker', 'zehnmcp' ), 'description' => __( 'Scroll progress.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
					'zehnmcp/add-search'               => array( 'label' => __( 'Add Search', 'zehnmcp' ), 'description' => __( 'Search with live results.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
				),
			),
			'template'         => array(
				'label' => __( 'Elementor: Templates', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/save-as-template'       => array( 'label' => __( 'Save as Template', 'zehnmcp' ), 'description' => __( 'Save page as reusable template.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/apply-template'         => array( 'label' => __( 'Apply Template', 'zehnmcp' ), 'description' => __( 'Apply template to a page.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/create-theme-template'  => array( 'label' => __( 'Create Theme Template', 'zehnmcp' ), 'description' => __( 'Theme builder template.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
					'zehnmcp/set-template-conditions' => array( 'label' => __( 'Set Template Conditions', 'zehnmcp' ), 'description' => __( 'Display conditions.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
					'zehnmcp/list-dynamic-tags'      => array( 'label' => __( 'List Dynamic Tags', 'zehnmcp' ), 'description' => __( 'Available dynamic tags.', 'zehnmcp' ), 'badges' => array( 'pro', 'read-only' ) ),
					'zehnmcp/set-dynamic-tag'        => array( 'label' => __( 'Set Dynamic Tag', 'zehnmcp' ), 'description' => __( 'Set dynamic tag on setting.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
					'zehnmcp/create-popup'           => array( 'label' => __( 'Create Popup', 'zehnmcp' ), 'description' => __( 'Create popup template.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
					'zehnmcp/set-popup-settings'     => array( 'label' => __( 'Set Popup Settings', 'zehnmcp' ), 'description' => __( 'Popup triggers/timing.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
				),
			),
			'global'           => array(
				'label' => __( 'Elementor: Global Settings', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/update-global-colors'     => array( 'label' => __( 'Update Global Colors', 'zehnmcp' ), 'description' => __( 'Site-wide color palette.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/update-global-typography' => array( 'label' => __( 'Update Global Typography', 'zehnmcp' ), 'description' => __( 'Site-wide typography.', 'zehnmcp' ), 'badges' => array() ),
				),
			),
			'composite'        => array(
				'label' => __( 'Elementor: Composite', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/build-page' => array( 'label' => __( 'Build Page', 'zehnmcp' ), 'description' => __( 'Complete page from structure.', 'zehnmcp' ), 'badges' => array() ),
				),
			),
			'stock_images'     => array(
				'label' => __( 'Stock Images', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/search-images'   => array( 'label' => __( 'Search Images', 'zehnmcp' ), 'description' => __( 'Search Openverse for CC images.', 'zehnmcp' ), 'badges' => array( 'read-only' ) ),
					'zehnmcp/sideload-image'  => array( 'label' => __( 'Sideload Image', 'zehnmcp' ), 'description' => __( 'Download image to media library.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/add-stock-image' => array( 'label' => __( 'Add Stock Image', 'zehnmcp' ), 'description' => __( 'Search, download, add in one call.', 'zehnmcp' ), 'badges' => array() ),
				),
			),
			'svg_icons'        => array(
				'label' => __( 'SVG Icons', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/upload-svg-icon' => array( 'label' => __( 'Upload SVG Icon', 'zehnmcp' ), 'description' => __( 'Upload SVG for icon widgets.', 'zehnmcp' ), 'badges' => array() ),
				),
			),
			'custom_code'      => array(
				'label' => __( 'Custom Code', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/add-custom-css'     => array( 'label' => __( 'Add Custom CSS', 'zehnmcp' ), 'description' => __( 'Custom CSS to element/page.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
					'zehnmcp/add-custom-js'      => array( 'label' => __( 'Add Custom JS', 'zehnmcp' ), 'description' => __( 'JavaScript snippet via HTML widget.', 'zehnmcp' ), 'badges' => array() ),
					'zehnmcp/add-code-snippet'   => array( 'label' => __( 'Add Code Snippet', 'zehnmcp' ), 'description' => __( 'Site-wide code snippet.', 'zehnmcp' ), 'badges' => array( 'pro' ) ),
					'zehnmcp/list-code-snippets' => array( 'label' => __( 'List Code Snippets', 'zehnmcp' ), 'description' => __( 'List existing snippets.', 'zehnmcp' ), 'badges' => array( 'pro', 'read-only' ) ),
				),
			),
		);
	}

	/**
	 * Get WooCommerce-specific tools for the admin UI.
	 *
	 * @since 1.0.0
	 *
	 * @return array WooCommerce tool categories.
	 */
	private function get_woocommerce_tools(): array {
		$tools = array(
			'wc_products'  => array(
				'label' => __( 'WooCommerce: Product Management', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/list-products'   => array(
						'label'       => __( 'List Products', 'zehnmcp' ),
						'description' => __( 'Lists WooCommerce products with filtering by status, type, category, and search.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/get-product'     => array(
						'label'       => __( 'Get Product', 'zehnmcp' ),
						'description' => __( 'Returns full details of a single WooCommerce product including variations.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/create-product'  => array(
						'label'       => __( 'Create Product', 'zehnmcp' ),
						'description' => __( 'Creates a new WooCommerce product with pricing, stock, and categories.', 'zehnmcp' ),
						'badges'      => array(),
					),
					'zehnmcp/update-product'  => array(
						'label'       => __( 'Update Product', 'zehnmcp' ),
						'description' => __( 'Updates an existing WooCommerce product. Only provided fields are changed.', 'zehnmcp' ),
						'badges'      => array(),
					),
					'zehnmcp/delete-product'  => array(
						'label'       => __( 'Delete Product', 'zehnmcp' ),
						'description' => __( 'Moves a product to trash or permanently deletes it.', 'zehnmcp' ),
						'badges'      => array( 'destructive' ),
					),
				),
			),
			'wc_orders'    => array(
				'label' => __( 'WooCommerce: Order Management', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/list-orders'  => array(
						'label'       => __( 'List Orders', 'zehnmcp' ),
						'description' => __( 'Lists WooCommerce orders with filtering by status, customer, and date range.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/get-order'    => array(
						'label'       => __( 'Get Order', 'zehnmcp' ),
						'description' => __( 'Returns full order details including line items, billing, shipping, and notes.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/update-order' => array(
						'label'       => __( 'Update Order', 'zehnmcp' ),
						'description' => __( 'Updates order status and adds order notes.', 'zehnmcp' ),
						'badges'      => array(),
					),
				),
			),
			'wc_customers' => array(
				'label' => __( 'WooCommerce: Customer Management', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/list-customers' => array(
						'label'       => __( 'List Customers', 'zehnmcp' ),
						'description' => __( 'Lists WooCommerce customers with search and ordering.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/get-customer'   => array(
						'label'       => __( 'Get Customer', 'zehnmcp' ),
						'description' => __( 'Returns full customer profile including billing, shipping, and order history.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
				),
			),
			'wc_coupons'   => array(
				'label' => __( 'WooCommerce: Coupon Management', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/list-coupons'   => array(
						'label'       => __( 'List Coupons', 'zehnmcp' ),
						'description' => __( 'Lists WooCommerce coupons with filtering by type.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/create-coupon'  => array(
						'label'       => __( 'Create Coupon', 'zehnmcp' ),
						'description' => __( 'Creates a new WooCommerce coupon with discount type, amount, and restrictions.', 'zehnmcp' ),
						'badges'      => array(),
					),
					'zehnmcp/update-coupon'  => array(
						'label'       => __( 'Update Coupon', 'zehnmcp' ),
						'description' => __( 'Updates an existing WooCommerce coupon. Only provided fields are changed.', 'zehnmcp' ),
						'badges'      => array(),
					),
					'zehnmcp/delete-coupon'  => array(
						'label'       => __( 'Delete Coupon', 'zehnmcp' ),
						'description' => __( 'Moves a WooCommerce coupon to trash or permanently deletes it.', 'zehnmcp' ),
						'badges'      => array( 'destructive' ),
					),
				),
			),
			'wc_settings'  => array(
				'label' => __( 'WooCommerce: Settings', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/get-wc-settings'    => array(
						'label'       => __( 'Get WooCommerce Settings', 'zehnmcp' ),
						'description' => __( 'Returns WooCommerce settings grouped by: general, currency, tax, shipping, payment gateways.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
					'zehnmcp/update-wc-settings' => array(
						'label'       => __( 'Update WooCommerce Settings', 'zehnmcp' ),
						'description' => __( 'Updates WooCommerce settings for a given group (general, currency, tax, shipping).', 'zehnmcp' ),
						'badges'      => array(),
					),
				),
			),
			'wc_reports'   => array(
				'label' => __( 'WooCommerce: Sales Reports', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/get-sales-summary' => array(
						'label'       => __( 'Get Sales Summary', 'zehnmcp' ),
						'description' => __( 'Returns revenue, order count, average order value, items sold, refunds, and top 5 products for today/week/month/year or a custom date range.', 'zehnmcp' ),
						'badges'      => array( 'read-only' ),
					),
				),
			),
		);

		// Elementor WooCommerce widget tools (only if Elementor is also active).
		$plugin = ZehnMCP_Plugin::instance();
		if ( $plugin->is_elementor_active() ) {
			$tools['wc_elementor_widgets'] = array(
				'label' => __( 'WooCommerce: Elementor Widgets', 'zehnmcp' ),
				'tools' => array(
					'zehnmcp/add-wc-products'   => array(
						'label'       => __( 'Add WC Products Widget', 'zehnmcp' ),
						'description' => __( 'Adds a WooCommerce products grid widget to an Elementor page (Pro + WooCommerce).', 'zehnmcp' ),
						'badges'      => array( 'pro' ),
					),
					'zehnmcp/add-wc-add-to-cart' => array(
						'label'       => __( 'Add WC Add to Cart Widget', 'zehnmcp' ),
						'description' => __( 'Adds a WooCommerce add-to-cart button widget to an Elementor page (Pro + WooCommerce).', 'zehnmcp' ),
						'badges'      => array( 'pro' ),
					),
					'zehnmcp/add-wc-cart'        => array(
						'label'       => __( 'Add WC Cart Widget', 'zehnmcp' ),
						'description' => __( 'Adds the WooCommerce cart page widget to an Elementor page (Pro + WooCommerce).', 'zehnmcp' ),
						'badges'      => array( 'pro' ),
					),
					'zehnmcp/add-wc-checkout'    => array(
						'label'       => __( 'Add WC Checkout Widget', 'zehnmcp' ),
						'description' => __( 'Adds the WooCommerce checkout page widget to an Elementor page (Pro + WooCommerce).', 'zehnmcp' ),
						'badges'      => array( 'pro' ),
					),
					'zehnmcp/add-wc-menu-cart'   => array(
						'label'       => __( 'Add WC Menu Cart Widget', 'zehnmcp' ),
						'description' => __( 'Adds a WooCommerce mini cart icon widget to an Elementor page (Pro + WooCommerce).', 'zehnmcp' ),
						'badges'      => array( 'pro' ),
					),
				),
			);
		}

		return $tools;
	}

	/**
	 * Get a flat list of all tool slugs.
	 *
	 * @since 1.0.0
	 *
	 * @return string[] All tool slugs.
	 */
	public function get_all_tool_slugs(): array {
		$slugs = array();

		foreach ( $this->get_all_tools() as $category ) {
			foreach ( $category['tools'] as $slug => $tool ) {
				$slugs[] = $slug;
			}
		}

		return $slugs;
	}

	/**
	 * Count enabled tools.
	 *
	 * @since 1.0.0
	 *
	 * @return int
	 */
	public function get_enabled_tool_count(): int {
		$all      = $this->get_all_tool_slugs();
		$disabled = get_option( self::OPTION_DISABLED_TOOLS, array() );

		return count( array_diff( $all, $disabled ) );
	}

	/**
	 * Count total tools.
	 *
	 * @since 1.0.0
	 *
	 * @return int
	 */
	public function get_total_tool_count(): int {
		return count( $this->get_all_tool_slugs() );
	}
}
