<?php
/**
 * Registers all MCP abilities with the WordPress Abilities API.
 *
 * Coordinates both WordPress core abilities (always registered) and
 * Elementor abilities (conditionally registered when Elementor is active).
 *
 * @package ZehnMCP
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Central registrar that coordinates registration of all ability groups.
 *
 * @since 1.0.0
 */
class ZehnMCP_Ability_Registrar {

	/**
	 * The Elementor data access layer (null when Elementor is inactive).
	 *
	 * @var ZehnMCP_Elementor_Data|null
	 */
	private $data;

	/**
	 * The element factory (null when Elementor is inactive).
	 *
	 * @var ZehnMCP_Element_Factory|null
	 */
	private $factory;

	/**
	 * The schema generator (null when Elementor is inactive).
	 *
	 * @var ZehnMCP_Schema_Generator|null
	 */
	private $schema_generator;

	/**
	 * The settings validator (null when Elementor is inactive).
	 *
	 * @var ZehnMCP_Settings_Validator|null
	 */
	private $validator;

	/**
	 * Whether Elementor is active.
	 *
	 * @var bool
	 */
	private $elementor_active;

	/**
	 * All registered ability names.
	 *
	 * @var string[]
	 */
	private $ability_names = array();

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param ZehnMCP_Elementor_Data|null      $data             The data access layer.
	 * @param ZehnMCP_Element_Factory|null     $factory          The element factory.
	 * @param ZehnMCP_Schema_Generator|null    $schema_generator The schema generator.
	 * @param ZehnMCP_Settings_Validator|null  $validator        The settings validator.
	 * @param bool                                     $elementor_active Whether Elementor is active.
	 */
	public function __construct(
		$data,
		$factory,
		$schema_generator,
		$validator,
		bool $elementor_active = false
	) {
		$this->data             = $data;
		$this->factory          = $factory;
		$this->schema_generator = $schema_generator;
		$this->validator        = $validator;
		$this->elementor_active = $elementor_active;
	}

	/**
	 * Registers all abilities across all groups.
	 *
	 * Must be called during the `wp_abilities_api_init` action.
	 *
	 * @since 1.0.0
	 *
	 * @return string[] Array of registered ability names.
	 */
	public function register_all(): array {

		// =====================================================================
		// WordPress Core Abilities (always registered)
		// =====================================================================

		// Content CRUD (posts, pages, CPTs).
		$content = new ZehnMCP_WP_Content_Abilities();
		$content->register();
		$this->ability_names = array_merge( $this->ability_names, $content->get_ability_names() );

		// Media library management.
		$media = new ZehnMCP_WP_Media_Abilities();
		$media->register();
		$this->ability_names = array_merge( $this->ability_names, $media->get_ability_names() );

		// Navigation menu management.
		$menus = new ZehnMCP_WP_Menu_Abilities();
		$menus->register();
		$this->ability_names = array_merge( $this->ability_names, $menus->get_ability_names() );

		// Site options and settings.
		$options = new ZehnMCP_WP_Options_Abilities();
		$options->register();
		$this->ability_names = array_merge( $this->ability_names, $options->get_ability_names() );

		// Taxonomy and term management.
		$taxonomy = new ZehnMCP_WP_Taxonomy_Abilities();
		$taxonomy->register();
		$this->ability_names = array_merge( $this->ability_names, $taxonomy->get_ability_names() );

		// User management.
		$users = new ZehnMCP_WP_User_Abilities();
		$users->register();
		$this->ability_names = array_merge( $this->ability_names, $users->get_ability_names() );

		// Yoast SEO management.
		$seo = new ZehnMCP_WP_SEO_Abilities();
		$seo->register();
		$this->ability_names = array_merge( $this->ability_names, $seo->get_ability_names() );

		// Plugin management.
		$plugins = new ZehnMCP_WP_Plugin_Abilities();
		$plugins->register();
		$this->ability_names = array_merge( $this->ability_names, $plugins->get_ability_names() );

		// Update management.
		$updates = new ZehnMCP_WP_Update_Abilities();
		$updates->register();
		$this->ability_names = array_merge( $this->ability_names, $updates->get_ability_names() );

		// Site health.
		$health = new ZehnMCP_WP_Health_Abilities();
		$health->register();
		$this->ability_names = array_merge( $this->ability_names, $health->get_ability_names() );

		// Post meta management.
		$postmeta = new ZehnMCP_WP_PostMeta_Abilities();
		$postmeta->register();
		$this->ability_names = array_merge( $this->ability_names, $postmeta->get_ability_names() );

		// =====================================================================
		// WooCommerce Abilities (only when WooCommerce is active)
		// =====================================================================

		if ( class_exists( 'WooCommerce' ) ) {
			// Product management.
			$wc_products = new ZehnMCP_WC_Product_Abilities();
			$wc_products->register();
			$this->ability_names = array_merge( $this->ability_names, $wc_products->get_ability_names() );

			// Order management.
			$wc_orders = new ZehnMCP_WC_Order_Abilities();
			$wc_orders->register();
			$this->ability_names = array_merge( $this->ability_names, $wc_orders->get_ability_names() );

			// Customer management.
			$wc_customers = new ZehnMCP_WC_Customer_Abilities();
			$wc_customers->register();
			$this->ability_names = array_merge( $this->ability_names, $wc_customers->get_ability_names() );

			// Coupon management.
			$wc_coupons = new ZehnMCP_WC_Coupon_Abilities();
			$wc_coupons->register();
			$this->ability_names = array_merge( $this->ability_names, $wc_coupons->get_ability_names() );

			// Sales reports.
			$wc_reports = new ZehnMCP_WC_Report_Abilities();
			$wc_reports->register();
			$this->ability_names = array_merge( $this->ability_names, $wc_reports->get_ability_names() );

			// WooCommerce settings.
			$wc_settings = new ZehnMCP_WC_Settings_Abilities();
			$wc_settings->register();
			$this->ability_names = array_merge( $this->ability_names, $wc_settings->get_ability_names() );
		}

		// =====================================================================
		// Contact Form 7 Abilities (only when CF7 is active)
		// =====================================================================

		if ( class_exists( 'WPCF7' ) ) {
			$cf7 = new ZehnMCP_CF7_Abilities();
			$cf7->register();
			$this->ability_names = array_merge( $this->ability_names, $cf7->get_ability_names() );
		}

		// =====================================================================
		// ACF Abilities (only when Advanced Custom Fields is active)
		// =====================================================================

		if ( class_exists( 'ACF' ) || function_exists( 'get_fields' ) ) {
			$acf = new ZehnMCP_ACF_Abilities();
			$acf->register();
			$this->ability_names = array_merge( $this->ability_names, $acf->get_ability_names() );
		}

		// =====================================================================
		// Theme Management Abilities
		// =====================================================================

		$themes = new ZehnMCP_WP_Theme_Abilities();
		$themes->register();
		$this->ability_names = array_merge( $this->ability_names, $themes->get_ability_names() );

		// =====================================================================
		// Gutenberg Block Management Abilities
		// =====================================================================

		$gutenberg = new ZehnMCP_Gutenberg_Abilities();
		$gutenberg->register();
		$this->ability_names = array_merge( $this->ability_names, $gutenberg->get_ability_names() );

		// =====================================================================
		// Elementor Abilities (only when Elementor is active)
		// =====================================================================

		if ( $this->elementor_active && $this->data && $this->factory && $this->schema_generator ) {
			// Query/discovery abilities (read-only).
			$query = new ZehnMCP_Query_Abilities( $this->data, $this->schema_generator );
			$query->register();
			$this->ability_names = array_merge( $this->ability_names, $query->get_ability_names() );

			// Page CRUD abilities.
			$pages = new ZehnMCP_Page_Abilities( $this->data, $this->factory );
			$pages->register();
			$this->ability_names = array_merge( $this->ability_names, $pages->get_ability_names() );

			// Layout/container abilities.
			$layout = new ZehnMCP_Layout_Abilities( $this->data, $this->factory );
			$layout->register();
			$this->ability_names = array_merge( $this->ability_names, $layout->get_ability_names() );

			// Widget abilities — universal + convenience.
			$widgets = new ZehnMCP_Widget_Abilities( $this->data, $this->factory, $this->schema_generator, $this->validator );
			$widgets->register();
			$this->ability_names = array_merge( $this->ability_names, $widgets->get_ability_names() );

			// Template abilities.
			$templates = new ZehnMCP_Template_Abilities( $this->data, $this->factory );
			$templates->register();
			$this->ability_names = array_merge( $this->ability_names, $templates->get_ability_names() );

			// Global settings abilities.
			$globals = new ZehnMCP_Global_Abilities( $this->data );
			$globals->register();
			$this->ability_names = array_merge( $this->ability_names, $globals->get_ability_names() );

			// Composite abilities.
			$composite = new ZehnMCP_Composite_Abilities( $this->data, $this->factory );
			$composite->register();
			$this->ability_names = array_merge( $this->ability_names, $composite->get_ability_names() );

			// Stock image abilities.
			$stock_images = new ZehnMCP_Stock_Image_Abilities( $this->data, $this->factory );
			$stock_images->register();
			$this->ability_names = array_merge( $this->ability_names, $stock_images->get_ability_names() );

			// SVG icon abilities.
			$svg_icons = new ZehnMCP_Svg_Icon_Abilities( $this->data, $this->factory );
			$svg_icons->register();
			$this->ability_names = array_merge( $this->ability_names, $svg_icons->get_ability_names() );

			// Custom code abilities (CSS, JS, code snippets).
			$custom_code = new ZehnMCP_Custom_Code_Abilities( $this->data, $this->factory );
			$custom_code->register();
			$this->ability_names = array_merge( $this->ability_names, $custom_code->get_ability_names() );
		}

		/**
		 * Filters the registered ability names.
		 *
		 * Allows other plugins to add or modify ability names.
		 *
		 * @since 1.0.0
		 *
		 * @param string[] $ability_names The registered ability names.
		 */
		$this->ability_names = apply_filters( 'ZehnMCP_ability_names', $this->ability_names );

		return $this->ability_names;
	}

	/**
	 * Gets the list of registered ability names.
	 *
	 * @since 1.0.0
	 *
	 * @return string[] Array of ability names.
	 */
	public function get_ability_names(): array {
		return $this->ability_names;
	}
}
