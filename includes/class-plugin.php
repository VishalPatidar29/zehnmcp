<?php
/**
 * Main plugin orchestrator.
 *
 * Singleton that initializes all components, registers hooks for the
 * Abilities API and MCP Adapter, and coordinates the plugin lifecycle.
 *
 * @package ZehnMCP
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin orchestrator singleton.
 *
 * @since 1.0.0
 */
class ZehnMCP_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * The Elementor data access layer.
	 *
	 * @var ZehnMCP_Elementor_Data|null
	 */
	private $elementor_data = null;

	/**
	 * The element factory.
	 *
	 * @var ZehnMCP_Element_Factory|null
	 */
	private $factory = null;

	/**
	 * The schema generator.
	 *
	 * @var ZehnMCP_Schema_Generator|null
	 */
	private $schema_generator = null;

	/**
	 * The ability registrar.
	 *
	 * @var ZehnMCP_Ability_Registrar
	 */
	private $registrar;

	/**
	 * The admin settings page handler.
	 *
	 * @var ZehnMCP_Admin|null
	 */
	private $admin = null;

	/**
	 * Registered ability names (populated after registration).
	 *
	 * @var string[]
	 */
	private $ability_names = array();

	/**
	 * Whether Elementor is active.
	 *
	 * @var bool
	 */
	private $elementor_active = false;

	/**
	 * Gets the singleton instance.
	 *
	 * @since 1.0.0
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->init();
		}

		return self::$instance;
	}

	/**
	 * Private constructor to enforce singleton.
	 *
	 * @since 1.0.0
	 */
	private function __construct() {}

	/**
	 * Initializes the plugin components and hooks.
	 *
	 * @since 1.0.0
	 */
	private function init(): void {
		$this->elementor_active = did_action( 'elementor/loaded' );

		// Instantiate core components.
		if ( $this->elementor_active ) {
			$this->elementor_data   = new ZehnMCP_Elementor_Data();
			$this->factory          = new ZehnMCP_Element_Factory();
			$this->schema_generator = new ZehnMCP_Schema_Generator();
			$validator              = new ZehnMCP_Settings_Validator( $this->schema_generator );
		} else {
			$validator = null;
		}

		$this->registrar = new ZehnMCP_Ability_Registrar(
			$this->elementor_data,
			$this->factory,
			$this->schema_generator,
			$validator,
			$this->elementor_active
		);

		// Admin settings page — also initialised on MCP requests so the
		// disabled-tool filter (filter_ability_names) applies to every tool call.
		if ( ( is_admin() || ZehnMCP_is_mcp_request() ) && class_exists( 'ZehnMCP_Admin' ) ) {
			$this->admin = new ZehnMCP_Admin();
			$this->admin->init();
		}

		// Register hooks.
		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
		add_action( 'mcp_adapter_init', array( $this, 'register_mcp_server' ), 20 );

		// Rate limiting — intercepts MCP requests before they reach the endpoint.
		add_filter( 'rest_pre_dispatch', array( $this, 'enforce_rate_limit' ), 5, 3 );
	}

	/**
	 * Registers the ability category.
	 *
	 * @since 1.0.0
	 */
	public function register_category(): void {
		wp_register_ability_category(
			'zehnmcp',
			array(
				'label'       => __( 'ZehnMCP', 'zehnmcp' ),
				'description' => __( 'AI-powered MCP tools for WordPress, Elementor and WooCommerce management via AI agents.', 'zehnmcp' ),
			)
		);
	}

	/**
	 * Registers all abilities with the WordPress Abilities API.
	 *
	 * @since 1.0.0
	 */
	public function register_abilities(): void {
		$this->ability_names = $this->registrar->register_all();
	}

	/**
	 * Registers the MCP server with the adapter.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP\MCP\Core\McpAdapter $adapter The MCP Adapter instance.
	 */
	public function register_mcp_server( $adapter ): void {
		$registered_ability_names = apply_filters( 'ZehnMCP_ability_names', $this->ability_names );

		if ( empty( $registered_ability_names ) ) {
			return;
		}

		$adapter->create_server(
			'zehnmcp-server',
			'mcp',
			'zehnmcp-server',
			'ZehnMCP Server',
			'AI-powered MCP server for WordPress — manage content, Elementor designs and WooCommerce via AI agents.',
			ZehnMCP_VERSION,
			array( \WP\MCP\Transport\HttpTransport::class ),
			null,
			null,
			$registered_ability_names,
			array(),
			array(),
			null
		);
	}

	/**
	 * Enforces rate limiting on MCP endpoint requests via rest_pre_dispatch.
	 *
	 * Fires before WordPress dispatches to any REST route. Returns a WP_Error
	 * with HTTP 429 when the current user exceeds their per-minute request quota.
	 * Non-MCP REST requests are passed through immediately.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed            $result  Current pre-dispatch result (null = proceed normally).
	 * @param \WP_REST_Server  $server  REST server instance.
	 * @param \WP_REST_Request $request Current request.
	 * @return mixed Original $result, or WP_Error when rate-limited.
	 */
	public function enforce_rate_limit( $result, $server, $request ) {
		// Only gate the ZehnMCP MCP endpoint — leave all other REST routes alone.
		if ( ! ZehnMCP_is_mcp_request() ) {
			return $result;
		}

		// Skip if rate limiting is not enabled in settings.
		if ( ! class_exists( 'ZehnMCP_Rate_Limiter' ) ) {
			return $result;
		}

		$limiter = new ZehnMCP_Rate_Limiter();

		if ( ! $limiter->is_enabled() ) {
			return $result;
		}

		if ( ! $limiter->check() ) {
			return new \WP_Error(
				'zehnmcp_rate_limit_exceeded',
				sprintf(
					/* translators: %d: configured requests-per-minute limit */
					__( 'Rate limit exceeded. You are allowed %d requests per minute. Please wait before retrying.', 'zehnmcp' ),
					$limiter->get_limit()
				),
				array( 'status' => 429 )
			);
		}

		return $result;
	}

	/**
	 * Whether Elementor is available.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function is_elementor_active(): bool {
		return $this->elementor_active;
	}
}
