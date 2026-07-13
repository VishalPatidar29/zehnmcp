<?php
/**
 * Plugin Name:       ZehnMCP
 * Plugin URI:        https://zehntech.com/zehnemcp
 * Description:       AI-powered MCP server for WordPress — manage content, Elementor designs and WooCommerce via AI agents.
 * Version:           1.0.0
 * Requires at least: 6.9
 * Tested up to:      6.9
 * Requires PHP:      8.0
 * Author:            Zehntech
 * Author URI:        https://zehntech.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       zehnmcp
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plugin constants.
define( 'ZehnMCP_VERSION', '1.0.0' );
define( 'ZehnMCP_DIR', plugin_dir_path( __FILE__ ) );
define( 'ZehnMCP_URL', plugin_dir_url( __FILE__ ) );
define( 'ZehnMCP_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Recursively removes empty strings from enum arrays in a JSON Schema.
 *
 * Some MCP clients (e.g. Gemini/Antigravity) reject empty string values
 * inside enum arrays. This sanitizer strips them from any schema structure,
 * including nested properties, items, and allOf/oneOf/anyOf.
 *
 * Also ensures empty `properties` objects serialize as JSON `{}` not `[]`.
 *
 * @since 1.0.0
 *
 * @param array $schema A JSON Schema array.
 * @return array The sanitized schema.
 */
function ZehnMCP_sanitize_schema( array $schema ): array {
	// Strip empty strings from enum arrays.
	if ( isset( $schema['enum'] ) && is_array( $schema['enum'] ) ) {
		$schema['enum'] = array_values(
			array_filter(
				$schema['enum'],
				function ( $value ) {
					return '' !== $value;
				}
			)
		);
		if ( empty( $schema['enum'] ) ) {
			unset( $schema['enum'] );
		}
	}

	// Recurse into properties.
	if ( isset( $schema['properties'] ) && is_array( $schema['properties'] ) ) {
		if ( empty( $schema['properties'] ) ) {
			$schema['properties'] = new \stdClass();
		} else {
			foreach ( $schema['properties'] as $key => $prop ) {
				if ( is_array( $prop ) ) {
					$schema['properties'][ $key ] = ZehnMCP_sanitize_schema( $prop );
				}
			}
		}
	}

	// Recurse into items.
	if ( isset( $schema['items'] ) && is_array( $schema['items'] ) ) {
		$schema['items'] = ZehnMCP_sanitize_schema( $schema['items'] );
	}

	// Recurse into allOf, oneOf, anyOf.
	foreach ( array( 'allOf', 'oneOf', 'anyOf' ) as $keyword ) {
		if ( isset( $schema[ $keyword ] ) && is_array( $schema[ $keyword ] ) ) {
			foreach ( $schema[ $keyword ] as $i => $sub ) {
				if ( is_array( $sub ) ) {
					$schema[ $keyword ][ $i ] = ZehnMCP_sanitize_schema( $sub );
				}
			}
		}
	}

	return $schema;
}

/**
 * Wrapper around wp_register_ability that sanitizes schemas for cross-client compatibility.
 *
 * Schemas are cached in the WordPress object cache so the recursive sanitize
 * pass runs once per schema per cache lifetime rather than on every request.
 * With a persistent object cache (Redis, Memcached) this survives across
 * requests; otherwise it deduplicates within the current request.
 *
 * @since 1.0.0
 *
 * @param string $name The ability name.
 * @param array  $args The ability arguments.
 * @return mixed The result of wp_register_ability().
 */
function ZehnMCP_register_ability( string $name, array $args ) {
	$cache_group = 'zehnmcp_schemas';
	$cache_key   = str_replace( array( '/', '-' ), array( '_', '_' ), $name ) . '_' . ZehnMCP_VERSION;

	if ( isset( $args['input_schema'] ) && is_array( $args['input_schema'] ) ) {
		$cached = wp_cache_get( $cache_key . '_in', $cache_group );
		if ( false === $cached ) {
			$cached = ZehnMCP_sanitize_schema( $args['input_schema'] );
			wp_cache_set( $cache_key . '_in', $cached, $cache_group );
		}
		$args['input_schema'] = $cached;
	}

	if ( isset( $args['output_schema'] ) && is_array( $args['output_schema'] ) ) {
		$cached = wp_cache_get( $cache_key . '_out', $cache_group );
		if ( false === $cached ) {
			$cached = ZehnMCP_sanitize_schema( $args['output_schema'] );
			wp_cache_set( $cache_key . '_out', $cached, $cache_group );
		}
		$args['output_schema'] = $cached;
	}

	return wp_register_ability( $name, $args );
}

/**
 * Checks whether the current request targets the ZehnMCP server endpoint.
 *
 * Matches both pretty-permalink format (/wp-json/mcp/zehnmcp-server)
 * and plain-permalink format (?rest_route=%2Fmcp%2Fzehnmcp-server).
 * Much narrower than checking for /wp-json/ which would match every
 * Gutenberg, WooCommerce, and third-party REST call — loading all plugin
 * files on every REST request and spiking CPU.
 *
 * @since 1.0.0
 *
 * @return bool True if this request targets the ZehnMCP MCP endpoint.
 */
function ZehnMCP_is_mcp_request(): bool {
	static $result = null;
	if ( null !== $result ) {
		return $result;
	}
	if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
		$result = false;
		return $result;
	}
	$uri    = $_SERVER['REQUEST_URI'];
	$result = false !== strpos( $uri, '/mcp/zehnmcp-server' )
		|| false !== strpos( $uri, '%2Fmcp%2Fzehnmcp-server' );
	return $result;
}

/**
 * Checks that all required dependencies are available.
 *
 * @since 1.0.0
 *
 * @return bool True if all dependencies are met.
 */
function ZehnMCP_check_dependencies(): bool {
	$missing = array();

	// MCP Adapter must be active.
	if ( ! class_exists( '\WP\MCP\Core\McpAdapter' ) ) {
		$missing[] = 'WordPress MCP Adapter';
	}

	// WordPress Abilities API must be available.
	if ( ! function_exists( 'wp_register_ability' ) ) {
		$missing[] = 'WordPress Abilities API (requires WordPress 6.9+)';
	}

	if ( ! empty( $missing ) ) {
		add_action( 'admin_notices', function () use ( $missing ) {
			$list = implode( ', ', $missing );
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				sprintf(
					/* translators: %s: comma-separated list of missing dependencies */
					esc_html__( 'ZehnMCP requires the following to be installed and active: %s', 'zehnmcp' ),
					'<strong>' . esc_html( $list ) . '</strong>'
				)
			);
		} );

		return false;
	}

	return true;
}

/**
 * Initializes the plugin.
 *
 * Hooked to `plugins_loaded` at priority 20 to ensure dependencies
 * are loaded first.
 *
 * @since 1.0.0
 */
function ZehnMCP_init(): void {
	// Skip everything on normal frontend page loads — tools are only
	// needed on actual MCP endpoint requests and the admin panel.
	if ( ! is_admin() && ! ZehnMCP_is_mcp_request() ) {
		return;
	}

	if ( ! ZehnMCP_check_dependencies() ) {
		return;
	}

	// Load class files.
	require_once ZehnMCP_DIR . 'includes/class-rate-limiter.php';
	require_once ZehnMCP_DIR . 'includes/class-id-generator.php';
	require_once ZehnMCP_DIR . 'includes/class-elementor-data.php';
	require_once ZehnMCP_DIR . 'includes/class-element-factory.php';
	require_once ZehnMCP_DIR . 'includes/class-openverse-client.php';
	require_once ZehnMCP_DIR . 'includes/schemas/class-control-mapper.php';
	require_once ZehnMCP_DIR . 'includes/schemas/class-schema-generator.php';
	require_once ZehnMCP_DIR . 'includes/validators/class-element-validator.php';
	require_once ZehnMCP_DIR . 'includes/validators/class-settings-validator.php';

	// Elementor abilities.
	require_once ZehnMCP_DIR . 'includes/abilities/class-query-abilities.php';
	require_once ZehnMCP_DIR . 'includes/abilities/class-page-abilities.php';
	require_once ZehnMCP_DIR . 'includes/abilities/class-layout-abilities.php';
	require_once ZehnMCP_DIR . 'includes/abilities/class-widget-abilities.php';
	require_once ZehnMCP_DIR . 'includes/abilities/class-template-abilities.php';
	require_once ZehnMCP_DIR . 'includes/abilities/class-global-abilities.php';
	require_once ZehnMCP_DIR . 'includes/abilities/class-composite-abilities.php';
	require_once ZehnMCP_DIR . 'includes/abilities/class-stock-image-abilities.php';
	require_once ZehnMCP_DIR . 'includes/abilities/class-svg-icon-abilities.php';
	require_once ZehnMCP_DIR . 'includes/abilities/class-custom-code-abilities.php';

	// WordPress core abilities.
	require_once ZehnMCP_DIR . 'includes/abilities/class-wp-content-abilities.php';
	require_once ZehnMCP_DIR . 'includes/abilities/class-wp-media-abilities.php';
	require_once ZehnMCP_DIR . 'includes/abilities/class-wp-menu-abilities.php';
	require_once ZehnMCP_DIR . 'includes/abilities/class-wp-options-abilities.php';
	require_once ZehnMCP_DIR . 'includes/abilities/class-wp-taxonomy-abilities.php';
	require_once ZehnMCP_DIR . 'includes/abilities/class-wp-user-abilities.php';
	require_once ZehnMCP_DIR . 'includes/abilities/class-wp-seo-abilities.php';
	require_once ZehnMCP_DIR . 'includes/abilities/class-wp-plugin-abilities.php';
	require_once ZehnMCP_DIR . 'includes/abilities/class-wp-update-abilities.php';
	require_once ZehnMCP_DIR . 'includes/abilities/class-wp-health-abilities.php';
	require_once ZehnMCP_DIR . 'includes/abilities/class-wp-postmeta-abilities.php';

	// WooCommerce abilities.
	if ( class_exists( 'WooCommerce' ) ) {
		require_once ZehnMCP_DIR . 'includes/abilities/class-wc-product-abilities.php';
		require_once ZehnMCP_DIR . 'includes/abilities/class-wc-order-abilities.php';
		require_once ZehnMCP_DIR . 'includes/abilities/class-wc-customer-abilities.php';
		require_once ZehnMCP_DIR . 'includes/abilities/class-wc-coupon-abilities.php';
		require_once ZehnMCP_DIR . 'includes/abilities/class-wc-settings-abilities.php';
		require_once ZehnMCP_DIR . 'includes/abilities/class-wc-report-abilities.php';
	}

	// Theme management abilities.
	require_once ZehnMCP_DIR . 'includes/abilities/class-wp-theme-abilities.php';

	// Gutenberg block management abilities.
	require_once ZehnMCP_DIR . 'includes/abilities/class-gutenberg-abilities.php';

	// Contact Form 7 abilities.
	if ( class_exists( 'WPCF7' ) ) {
		require_once ZehnMCP_DIR . 'includes/abilities/class-cf7-abilities.php';
	}

	// ACF abilities.
	if ( class_exists( 'ACF' ) || function_exists( 'get_fields' ) ) {
		require_once ZehnMCP_DIR . 'includes/abilities/class-acf-abilities.php';
	}

	// Registrar.
	require_once ZehnMCP_DIR . 'includes/abilities/class-ability-registrar.php';
	require_once ZehnMCP_DIR . 'includes/class-plugin.php';

	// Admin — also load on MCP requests so disabled-tool filters apply.
	if ( is_admin() || ZehnMCP_is_mcp_request() ) {
		require_once ZehnMCP_DIR . 'includes/admin/class-admin.php';
	}

	// Boot the plugin.
	ZehnMCP_Plugin::instance();
}
add_action( 'plugins_loaded', 'ZehnMCP_init', 20 );
