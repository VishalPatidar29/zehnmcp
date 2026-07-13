<?php
/**
 * Prompts tab view for the ZehnMCP admin settings page.
 *
 * @package ZehnMCP
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wp_mcp_prompt_meta = array(
	'LOCAL_BUSINESS'          => array(
		'title'       => __( 'Local Business', 'zehnmcp' ),
		'industry'    => __( 'General', 'zehnmcp' ),
		'description' => __( 'Multi-purpose small business landing page with hero, services, testimonials, and contact section.', 'zehnmcp' ),
	),
	'DENTAL_CLINIC'           => array(
		'title'       => __( 'Dental Clinic', 'zehnmcp' ),
		'industry'    => __( 'Health & Wellness', 'zehnmcp' ),
		'description' => __( 'Professional dental practice with services grid, team profiles, insurance info, and appointment booking.', 'zehnmcp' ),
	),
	'WEB_DEVELOPER_PORTFOLIO' => array(
		'title'       => __( 'Web Developer Portfolio', 'zehnmcp' ),
		'industry'    => __( 'Professional Services', 'zehnmcp' ),
		'description' => __( 'Developer portfolio with project showcase, tech stack, GitHub stats, and contact form.', 'zehnmcp' ),
	),
	'HAIR_SALON'              => array(
		'title'       => __( 'Hair Salon', 'zehnmcp' ),
		'industry'    => __( 'Lifestyle', 'zehnmcp' ),
		'description' => __( 'Stylish salon page with services menu, stylist profiles, gallery, and online booking.', 'zehnmcp' ),
	),
	'CAR_WASH'                => array(
		'title'       => __( 'Car Wash', 'zehnmcp' ),
		'industry'    => __( 'Lifestyle', 'zehnmcp' ),
		'description' => __( 'Car wash site with wash packages, add-on services, membership plans, and booking form.', 'zehnmcp' ),
	),
);

$wp_mcp_prompts_dir = ZehnMCP_DIR . 'prompts/';
?>

<div class="zehnmcp-prompts">

	<div class="zehnmcp-prompts-intro">
		<h2><?php esc_html_e( 'Sample Prompts', 'zehnmcp' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'Ready-to-use landing page blueprints for AI agents. Copy any prompt and paste it into your AI client — it will automatically build a complete page using MCP tools.', 'zehnmcp' ); ?>
		</p>
	</div>

	<div class="zehnmcp-prompts-grid">
		<?php foreach ( $wp_mcp_prompt_meta as $wp_mcp_slug => $wp_mcp_meta ) :
			$wp_mcp_file_path = $wp_mcp_prompts_dir . $wp_mcp_slug . '.md';
			if ( ! file_exists( $wp_mcp_file_path ) ) {
				continue;
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$wp_mcp_content = file_get_contents( $wp_mcp_file_path );
			$wp_mcp_copy_id = 'zehnmcp-prompt-' . sanitize_title( $wp_mcp_slug );
		?>
			<div class="zehnmcp-prompt-card">
				<div class="zehnmcp-prompt-header">
					<h3 class="zehnmcp-prompt-title"><?php echo esc_html( $wp_mcp_meta['title'] ); ?></h3>
					<span class="zehnmcp-prompt-tag"><?php echo esc_html( $wp_mcp_meta['industry'] ); ?></span>
				</div>
				<p class="zehnmcp-prompt-desc"><?php echo esc_html( $wp_mcp_meta['description'] ); ?></p>
				<div class="zehnmcp-prompt-actions">
					<button type="button" class="button zehnmcp-copy-btn" data-target="<?php echo esc_attr( $wp_mcp_copy_id ); ?>">
						<svg viewBox="0 0 20 20" width="14" height="14" xmlns="http://www.w3.org/2000/svg"><path d="M8 3a1 1 0 011-1h2a1 1 0 110 2H9a1 1 0 01-1-1z"/><path d="M6 3a2 2 0 00-2 2v11a2 2 0 002 2h8a2 2 0 002-2V5a2 2 0 00-2-2 3 3 0 01-3 3H9a3 3 0 01-3-3z"/></svg>
						<?php esc_html_e( 'Copy Prompt', 'zehnmcp' ); ?>
					</button>
				</div>
				<textarea id="<?php echo esc_attr( $wp_mcp_copy_id ); ?>" class="zehnmcp-copy-source"><?php echo esc_textarea( $wp_mcp_content ); ?></textarea>
			</div>
		<?php endforeach; ?>
	</div>

</div>
