<?php
/**
 * Connection info tab view for the ZehnMCP admin settings page.
 *
 * @package ZehnMCP
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** @var ZehnMCP_Admin $this */
$wp_mcp_endpoint      = rest_url( 'mcp/zehnmcp-server' );
$wp_mcp_enabled_count = $this->get_enabled_tool_count();
$wp_mcp_total_count   = $this->get_total_tool_count();
$wp_mcp_has_adapter   = class_exists( '\WP\MCP\Core\McpAdapter' );
?>

<div class="zehnmcp-connection">

	<!-- Server Status -->
	<div class="zehnmcp-section">
		<h2><?php esc_html_e( 'Server Status', 'zehnmcp' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Current status of your MCP server and connected components.', 'zehnmcp' ); ?></p>

		<div class="zehnmcp-status-grid">
			<div class="zehnmcp-status-card">
				<span class="zehnmcp-status-card-icon zehnmcp-status-card-icon--ok">
					<svg viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg"><path d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"/></svg>
				</span>
				<span class="zehnmcp-status-card-info">
					<span class="zehnmcp-status-card-label"><?php esc_html_e( 'ZehnMCP', 'zehnmcp' ); ?></span>
					<span class="zehnmcp-status-card-value"><?php esc_html_e( 'Active', 'zehnmcp' ); ?></span>
				</span>
			</div>

			<div class="zehnmcp-status-card">
				<span class="zehnmcp-status-card-icon <?php echo esc_attr( $wp_mcp_has_adapter ? 'zehnmcp-status-card-icon--ok' : 'zehnmcp-status-card-icon--warn' ); ?>">
					<?php if ( $wp_mcp_has_adapter ) : ?>
						<svg viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg"><path d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"/></svg>
					<?php else : ?>
						<svg viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg"><path d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z"/></svg>
					<?php endif; ?>
				</span>
				<span class="zehnmcp-status-card-info">
					<span class="zehnmcp-status-card-label"><?php esc_html_e( 'MCP Adapter', 'zehnmcp' ); ?></span>
					<span class="zehnmcp-status-card-value"><?php echo esc_html( $wp_mcp_has_adapter ? __( 'Active', 'zehnmcp' ) : __( 'Not Active', 'zehnmcp' ) ); ?></span>
				</span>
			</div>

			<div class="zehnmcp-status-card">
				<span class="zehnmcp-status-card-icon zehnmcp-status-card-icon--ok">
					<svg viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg"><path d="M5 3a2 2 0 00-2 2v2a2 2 0 002 2h2a2 2 0 002-2V5a2 2 0 00-2-2H5zM5 11a2 2 0 00-2 2v2a2 2 0 002 2h2a2 2 0 002-2v-2a2 2 0 00-2-2H5zM11 5a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V5zM11 13a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/></svg>
				</span>
				<span class="zehnmcp-status-card-info">
					<span class="zehnmcp-status-card-label"><?php esc_html_e( 'Tools Enabled', 'zehnmcp' ); ?></span>
					<span class="zehnmcp-status-card-value">
						<?php
						printf(
							esc_html__( '%1$d / %2$d', 'zehnmcp' ),
							(int) $wp_mcp_enabled_count,
							(int) $wp_mcp_total_count
						);
						?>
					</span>
				</span>
			</div>
		</div>

		<div class="zehnmcp-endpoint">
			<code><?php echo esc_html( $wp_mcp_endpoint ); ?></code>
			<button type="button" class="button zehnmcp-copy-btn" data-target="zehnmcp-endpoint-copy"><?php esc_html_e( 'Copy', 'zehnmcp' ); ?></button>
			<textarea id="zehnmcp-endpoint-copy" class="zehnmcp-copy-source"><?php echo esc_html( $wp_mcp_endpoint ); ?></textarea>
		</div>
	</div>

	<!-- HTTP Connection -->
	<div class="zehnmcp-section">
		<h2><?php esc_html_e( 'Connect Your AI Client', 'zehnmcp' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'Connect to this site from any AI client using HTTP. No proxy or Node.js needed — just an Application Password.', 'zehnmcp' ); ?>
		</p>

		<h3><?php esc_html_e( 'Step 1: Generate Your Credentials', 'zehnmcp' ); ?></h3>
		<p class="description">
			<?php
			printf(
				esc_html__( 'Enter your username and Application Password (create one at %s).', 'zehnmcp' ),
				'<a href="' . esc_url( admin_url( 'profile.php#application-passwords-section' ) ) . '">' . esc_html__( 'Users > Profile', 'zehnmcp' ) . '</a>'
			);
			?>
		</p>

		<div class="zehnmcp-cred-form">
			<div class="zehnmcp-cred-field">
				<label for="zehnmcp-b64-username"><?php esc_html_e( 'Username', 'zehnmcp' ); ?></label>
				<input type="text" id="zehnmcp-b64-username" value="<?php echo esc_attr( wp_get_current_user()->user_login ); ?>" />
			</div>
			<div class="zehnmcp-cred-field">
				<label for="zehnmcp-b64-app-password"><?php esc_html_e( 'Application Password', 'zehnmcp' ); ?></label>
				<input type="text" id="zehnmcp-b64-app-password" placeholder="xxxx xxxx xxxx xxxx xxxx xxxx" />
				<p class="description">
					<?php
					printf(
						esc_html__( 'Create one at %s', 'zehnmcp' ),
						'<a href="' . esc_url( admin_url( 'profile.php#application-passwords-section' ) ) . '">' . esc_html__( 'Application Passwords', 'zehnmcp' ) . '</a>'
					);
					?>
				</p>
			</div>
			<button type="button" class="button zehnmcp-generate-btn" id="zehnmcp-generate-b64"><?php esc_html_e( 'Generate Configs', 'zehnmcp' ); ?></button>

			<div id="zehnmcp-b64-result-row" style="display: none;">
				<div class="zehnmcp-auth-result">
					<code id="zehnmcp-b64-result"></code>
					<button type="button" class="button zehnmcp-copy-btn" data-target="zehnmcp-b64-result-copy"><?php esc_html_e( 'Copy', 'zehnmcp' ); ?></button>
					<textarea id="zehnmcp-b64-result-copy" class="zehnmcp-copy-source"></textarea>
				</div>
			</div>
		</div>

		<div id="zehnmcp-proxy-configs" style="display: none;">

			<h3><?php esc_html_e( 'Step 2: Node.js Proxy Configs (Recommended)', 'zehnmcp' ); ?></h3>
			<p class="description">
				<?php esc_html_e( 'These configs use the bundled Node.js proxy for session management and protocol compatibility. Requires Node.js 18+.', 'zehnmcp' ); ?>
			</p>

			<!-- Claude Code (Proxy) -->
			<div class="zehnmcp-config-card">
				<div class="zehnmcp-config-card-header">
					<span class="zehnmcp-config-card-title"><?php esc_html_e( 'Claude Code', 'zehnmcp' ); ?> <span style="font-weight: 400; color: var(--mcp-gray-400);">&mdash; .mcp.json</span></span>
					<button type="button" class="button zehnmcp-copy-btn" data-target="claude-code-proxy"><?php esc_html_e( 'Copy', 'zehnmcp' ); ?></button>
				</div>
				<pre><code id="zehnmcp-claude-code-proxy-code"></code></pre>
				<textarea id="claude-code-proxy" class="zehnmcp-copy-source"></textarea>
			</div>

			<!-- Claude Desktop (Proxy) -->
			<div class="zehnmcp-config-card">
				<div class="zehnmcp-config-card-header">
					<span class="zehnmcp-config-card-title"><?php esc_html_e( 'Claude Desktop', 'zehnmcp' ); ?> <span style="font-weight: 400; color: var(--mcp-gray-400);">&mdash; claude_desktop_config.json</span></span>
					<button type="button" class="button zehnmcp-copy-btn" data-target="claude-desktop-proxy"><?php esc_html_e( 'Copy', 'zehnmcp' ); ?></button>
				</div>
				<pre><code id="zehnmcp-claude-desktop-proxy-code"></code></pre>
				<textarea id="claude-desktop-proxy" class="zehnmcp-copy-source"></textarea>
			</div>

			<p class="description">
				<strong><?php esc_html_e( 'Note:', 'zehnmcp' ); ?></strong>
				<?php esc_html_e( 'Replace the proxy path with the absolute path to bin/mcp-proxy.mjs in your plugin directory.', 'zehnmcp' ); ?>
			</p>
		</div>

		<div id="zehnmcp-http-configs" style="display: none;">

			<h3><?php esc_html_e( 'Step 3: Direct HTTP Configs (Advanced)', 'zehnmcp' ); ?></h3>
			<p class="description">
				<?php esc_html_e( 'Direct HTTP connections require your AI client to handle session management. Use only if the proxy is not an option.', 'zehnmcp' ); ?>
			</p>

			<!-- Claude Code -->
			<div class="zehnmcp-config-card">
				<div class="zehnmcp-config-card-header">
					<span class="zehnmcp-config-card-title"><?php esc_html_e( 'Claude Code', 'zehnmcp' ); ?> <span style="font-weight: 400; color: var(--mcp-gray-400);">&mdash; .mcp.json</span></span>
					<button type="button" class="button zehnmcp-copy-btn" data-target="claude-code-http"><?php esc_html_e( 'Copy', 'zehnmcp' ); ?></button>
				</div>
				<pre><code id="zehnmcp-claude-code-http-code"></code></pre>
				<textarea id="claude-code-http" class="zehnmcp-copy-source"></textarea>
			</div>

			<!-- Claude Desktop -->
			<div class="zehnmcp-config-card">
				<div class="zehnmcp-config-card-header">
					<span class="zehnmcp-config-card-title"><?php esc_html_e( 'Claude Desktop', 'zehnmcp' ); ?> <span style="font-weight: 400; color: var(--mcp-gray-400);">&mdash; claude_desktop_config.json</span></span>
					<button type="button" class="button zehnmcp-copy-btn" data-target="claude-desktop-http"><?php esc_html_e( 'Copy', 'zehnmcp' ); ?></button>
				</div>
				<pre><code id="zehnmcp-claude-desktop-http-code"></code></pre>
				<textarea id="claude-desktop-http" class="zehnmcp-copy-source"></textarea>
			</div>

			<!-- Cursor -->
			<div class="zehnmcp-config-card">
				<div class="zehnmcp-config-card-header">
					<span class="zehnmcp-config-card-title"><?php esc_html_e( 'Cursor', 'zehnmcp' ); ?> <span style="font-weight: 400; color: var(--mcp-gray-400);">&mdash; .cursor/mcp.json</span></span>
					<button type="button" class="button zehnmcp-copy-btn" data-target="cursor-config"><?php esc_html_e( 'Copy', 'zehnmcp' ); ?></button>
				</div>
				<pre><code id="zehnmcp-cursor-code"></code></pre>
				<textarea id="cursor-config" class="zehnmcp-copy-source"></textarea>
			</div>

			<!-- Windsurf -->
			<div class="zehnmcp-config-card">
				<div class="zehnmcp-config-card-header">
					<span class="zehnmcp-config-card-title"><?php esc_html_e( 'Windsurf', 'zehnmcp' ); ?> <span style="font-weight: 400; color: var(--mcp-gray-400);">&mdash; mcp_config.json</span></span>
					<button type="button" class="button zehnmcp-copy-btn" data-target="windsurf-config"><?php esc_html_e( 'Copy', 'zehnmcp' ); ?></button>
				</div>
				<pre><code id="zehnmcp-windsurf-code"></code></pre>
				<textarea id="windsurf-config" class="zehnmcp-copy-source"></textarea>
			</div>

			<!-- npx mcp-remote -->
			<div class="zehnmcp-config-card">
				<div class="zehnmcp-config-card-header">
					<span class="zehnmcp-config-card-title"><?php esc_html_e( 'npx mcp-remote', 'zehnmcp' ); ?> <span style="font-weight: 400; color: var(--mcp-gray-400);">&mdash; <?php esc_html_e( 'any stdio client', 'zehnmcp' ); ?></span></span>
					<button type="button" class="button zehnmcp-copy-btn" data-target="mcp-remote-config"><?php esc_html_e( 'Copy', 'zehnmcp' ); ?></button>
				</div>
				<pre><code id="zehnmcp-mcp-remote-code"></code></pre>
				<textarea id="mcp-remote-config" class="zehnmcp-copy-source"></textarea>
			</div>

		</div>
	</div>

</div>
