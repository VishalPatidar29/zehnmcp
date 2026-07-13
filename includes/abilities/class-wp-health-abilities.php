<?php
/**
 * WordPress site health abilities.
 *
 * Provides an MCP tool for a quick site health snapshot covering PHP,
 * database, WordPress, filesystem, cron, and debug settings.
 *
 * @package ZehnMCP
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers MCP abilities for WordPress site health.
 *
 * @since 1.0.0
 */
class ZehnMCP_WP_Health_Abilities {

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
	 * Registers all site health abilities.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		$this->register_get_site_health();
	}

	/**
	 * Permission check for site health operations.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function check_read_permission(): bool {
		return current_user_can( 'manage_options' );
	}

	// =========================================================================
	// get-site-health
	// =========================================================================

	/**
	 * Registers the get-site-health ability.
	 *
	 * @since 1.0.0
	 */
	private function register_get_site_health(): void {
		$this->ability_names[] = 'zehnmcp/get-site-health';

		ZehnMCP_register_ability(
			'zehnmcp/get-site-health',
			array(
				'label'               => __( 'Get Site Health', 'zehnmcp' ),
				'description'         => __( 'Returns a comprehensive site health snapshot: WordPress version, PHP config, database info, filesystem status, cron health, active plugin and theme counts, and debug settings.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_get_site_health' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => new \stdClass(),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'wordpress'  => array( 'type' => 'object' ),
						'php'        => array( 'type' => 'object' ),
						'database'   => array( 'type' => 'object' ),
						'server'     => array( 'type' => 'object' ),
						'filesystem' => array( 'type' => 'object' ),
						'cron'       => array( 'type' => 'object' ),
						'debug'      => array( 'type' => 'object' ),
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
	 * Executes the get-site-health ability.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute_get_site_health( $input ) {
		global $wpdb;

		$upload_dir      = wp_upload_dir();
		$active_plugins  = get_option( 'active_plugins', array() );
		$active_theme    = wp_get_theme();
		$db_size_bytes   = $this->get_database_size();

		return array(
			'wordpress'  => array(
				'version'        => get_bloginfo( 'version' ),
				'site_url'       => site_url(),
				'home_url'       => home_url(),
				'language'       => get_locale(),
				'multisite'      => is_multisite(),
				'active_plugins' => count( $active_plugins ),
				'active_theme'   => $active_theme->get( 'Name' ) . ' ' . $active_theme->get( 'Version' ),
				'permalink'      => get_option( 'permalink_structure' ) ?: 'plain',
			),
			'php'        => array(
				'version'            => PHP_VERSION,
				'memory_limit'       => ini_get( 'memory_limit' ),
				'max_execution_time' => ini_get( 'max_execution_time' ),
				'max_input_vars'     => ini_get( 'max_input_vars' ),
				'post_max_size'      => ini_get( 'post_max_size' ),
				'upload_max_size'    => ini_get( 'upload_max_filesize' ),
				'extensions'         => array(
					'curl'     => extension_loaded( 'curl' ),
					'gd'       => extension_loaded( 'gd' ),
					'imagick'  => extension_loaded( 'imagick' ),
					'mbstring' => extension_loaded( 'mbstring' ),
					'openssl'  => extension_loaded( 'openssl' ),
					'zip'      => extension_loaded( 'zip' ),
				),
			),
			'database'   => array(
				'version'    => $wpdb->db_version(),
				'prefix'     => $wpdb->prefix,
				'charset'    => $wpdb->charset,
				'size_bytes' => $db_size_bytes,
				'size_mb'    => $db_size_bytes > 0 ? round( $db_size_bytes / ( 1024 * 1024 ), 2 ) : 0,
			),
			'server'     => array(
				'software' => sanitize_text_field( $_SERVER['SERVER_SOFTWARE'] ?? 'unknown' ),
				'https'    => is_ssl(),
			),
			'filesystem' => array(
				'uploads_path'     => $upload_dir['basedir'],
				'uploads_writable' => wp_is_writable( $upload_dir['basedir'] ),
				'wp_root_writable' => wp_is_writable( ABSPATH ),
			),
			// get_cron_summary() fetches _get_cron_array() once — avoids duplicate DB read.
			'cron'       => $this->get_cron_summary(),
			'debug'      => array(
				'wp_debug'         => defined( 'WP_DEBUG' ) && WP_DEBUG,
				'wp_debug_log'     => defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG,
				'wp_debug_display' => defined( 'WP_DEBUG_DISPLAY' ) && WP_DEBUG_DISPLAY,
				'script_debug'     => defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG,
			),
		);
	}

	/**
	 * Returns the total size of all database tables in bytes.
	 *
	 * @since 1.0.0
	 *
	 * @return int Total size in bytes, or 0 on failure.
	 */
	private function get_database_size(): int {
		global $wpdb;

		$cached = get_transient( 'zehnmcp_db_size' );
		if ( false !== $cached ) {
			return (int) $cached;
		}

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT SUM( data_length + index_length ) AS size
				 FROM information_schema.TABLES
				 WHERE table_schema = %s',
				DB_NAME
			)
		);

		$size = isset( $rows[0]->size ) ? (int) $rows[0]->size : 0;
		set_transient( 'zehnmcp_db_size', $size, 5 * MINUTE_IN_SECONDS );

		return $size;
	}

	/**
	 * Builds the cron summary array, fetching _get_cron_array() only once.
	 *
	 * Previously get_next_cron_time() and count_overdue_cron_jobs() each called
	 * _get_cron_array() independently, causing two redundant reads of wp_options.
	 *
	 * @since 1.0.0
	 *
	 * @return array Cron summary with disabled, next_event, and overdue_jobs keys.
	 */
	private function get_cron_summary(): array {
		$crons    = _get_cron_array();
		$now      = time();
		$overdue  = 0;
		$next     = null;

		if ( ! empty( $crons ) ) {
			$timestamps = array_keys( $crons );
			sort( $timestamps );
			$next = wp_date( 'Y-m-d H:i:s', $timestamps[0] );

			foreach ( $timestamps as $timestamp ) {
				if ( $timestamp < $now ) {
					$overdue++;
				}
			}
		}

		return array(
			'disabled'     => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
			'next_event'   => $next,
			'overdue_jobs' => $overdue,
		);
	}
}
