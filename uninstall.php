<?php
/**
 * Uninstall handler for ZehnMCP.
 *
 * Cleans up all plugin data when the plugin is uninstalled
 * through the WordPress admin.
 *
 * @package ZehnMCP
 * @since 1.0.0
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Remove plugin options.
delete_option( 'ZehnMCP_disabled_tools' );
