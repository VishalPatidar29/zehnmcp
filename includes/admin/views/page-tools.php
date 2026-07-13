<?php
/**
 * Tools tab view for the ZehnMCP admin settings page.
 *
 * @package ZehnMCP
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** @var ZehnMCP_Admin $this */
$wp_mcp_all_tools     = $this->get_all_tools();
$wp_mcp_disabled      = get_option( ZehnMCP_Admin::OPTION_DISABLED_TOOLS, array() );
$wp_mcp_enabled_count = $this->get_enabled_tool_count();
$wp_mcp_total_count   = $this->get_total_tool_count();
?>

<form method="post" action="options.php" id="zehnmcp-tools-form">
	<?php settings_fields( ZehnMCP_Admin::SETTINGS_GROUP ); ?>

	<p class="zehnmcp-tools-summary">
		<?php
		printf(
			/* translators: %1$s: opening strong tag, %2$d: enabled count, %3$d: total count, %4$s: closing strong tag */
			esc_html__( '%1$s%2$d of %3$d%4$s tools enabled.', 'zehnmcp' ),
			'<strong>',
			(int) $wp_mcp_enabled_count,
			(int) $wp_mcp_total_count,
			'</strong>'
		);
		?>
	</p>

	<div class="zehnmcp-bulk-actions">
		<button type="button" class="button zehnmcp-enable-all"><?php esc_html_e( 'Enable All', 'zehnmcp' ); ?></button>
		<button type="button" class="button zehnmcp-disable-all"><?php esc_html_e( 'Disable All', 'zehnmcp' ); ?></button>
	</div>

	<?php foreach ( $wp_mcp_all_tools as $wp_mcp_category_id => $wp_mcp_category ) : ?>
		<div class="zehnmcp-category" data-category="<?php echo esc_attr( $wp_mcp_category_id ); ?>">
			<h2 class="zehnmcp-category-header">
				<?php echo esc_html( $wp_mcp_category['label'] ); ?>
				<span class="zehnmcp-category-count">
					<?php
					$wp_mcp_cat_total   = count( $wp_mcp_category['tools'] );
					$wp_mcp_cat_enabled = 0;
					foreach ( $wp_mcp_category['tools'] as $wp_mcp_slug => $wp_mcp_tool ) {
						if ( ! in_array( $wp_mcp_slug, $wp_mcp_disabled, true ) ) {
							$wp_mcp_cat_enabled++;
						}
					}
					printf(
						/* translators: %1$d: enabled, %2$d: total */
						esc_html__( '%1$d / %2$d', 'zehnmcp' ),
						(int) $wp_mcp_cat_enabled,
						(int) $wp_mcp_cat_total
					);
					?>
				</span>
				<span class="zehnmcp-category-actions">
					<button type="button" class="button-link zehnmcp-cat-enable-all"><?php esc_html_e( 'All', 'zehnmcp' ); ?></button>
					<span class="zehnmcp-separator">&middot;</span>
					<button type="button" class="button-link zehnmcp-cat-disable-all"><?php esc_html_e( 'None', 'zehnmcp' ); ?></button>
				</span>
			</h2>

			<div class="zehnmcp-tools-grid">
				<?php foreach ( $wp_mcp_category['tools'] as $wp_mcp_slug => $wp_mcp_tool ) : ?>
					<?php $wp_mcp_is_enabled = ! in_array( $wp_mcp_slug, $wp_mcp_disabled, true ); ?>
					<label class="zehnmcp-tool-card <?php echo esc_attr( $wp_mcp_is_enabled ? 'is-enabled' : 'is-disabled' ); ?>">
						<input
							type="checkbox"
							name="<?php echo esc_attr( ZehnMCP_Admin::OPTION_DISABLED_TOOLS ); ?>[]"
							value="<?php echo esc_attr( $wp_mcp_slug ); ?>"
							<?php checked( $wp_mcp_is_enabled ); ?>
						/>
						<span class="zehnmcp-toggle" aria-hidden="true">
							<span class="zehnmcp-toggle-track"></span>
						</span>
						<span class="zehnmcp-tool-info">
							<span class="zehnmcp-tool-name">
								<?php echo esc_html( $wp_mcp_tool['label'] ); ?>
								<?php foreach ( $wp_mcp_tool['badges'] as $wp_mcp_badge ) : ?>
									<span class="zehnmcp-badge zehnmcp-badge--<?php echo esc_attr( $wp_mcp_badge ); ?>">
										<?php echo esc_html( $wp_mcp_badge ); ?>
									</span>
								<?php endforeach; ?>
							</span>
							<span class="zehnmcp-tool-desc"><?php echo esc_html( $wp_mcp_tool['description'] ); ?></span>
							<code class="zehnmcp-tool-slug"><?php echo esc_html( $wp_mcp_slug ); ?></code>
						</span>
					</label>
				<?php endforeach; ?>
			</div>
		</div>
	<?php endforeach; ?>

	<?php submit_button( __( 'Save Changes', 'zehnmcp' ) ); ?>
</form>
