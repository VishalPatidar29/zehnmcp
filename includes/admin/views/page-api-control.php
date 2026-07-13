<?php
/**
 * API Control tab view for the ZehnMCP admin settings page.
 *
 * Provides settings for rate limiting (requests per minute, enable/disable)
 * and API timeout configuration.
 *
 * @package ZehnMCP
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** @var ZehnMCP_Admin $this */
$wp_mcp_rate_enabled = $this->is_rate_limiting_enabled();
$wp_mcp_rate_limit   = $this->get_rate_limit();
$wp_mcp_timeout      = $this->get_api_timeout();
?>

<div class="zehnmcp-api-control">

	<form method="post" action="options.php" id="zehnmcp-api-control-form">
		<?php settings_fields( ZehnMCP_Admin::SETTINGS_GROUP ); ?>

		<!-- Rate Limiting -->
		<div class="zehnmcp-section">
			<h2><?php esc_html_e( 'Rate Limiting', 'zehnmcp' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'Limit how many MCP requests a single authenticated user can make per minute. Blocked requests return an HTTP 429 response.', 'zehnmcp' ); ?>
			</p>

			<table class="form-table zehnmcp-settings-table" role="presentation">
				<tbody>

					<tr>
						<th scope="row">
							<label for="zehnmcp-rate-limiting-enabled">
								<?php esc_html_e( 'Enable Rate Limiting', 'zehnmcp' ); ?>
							</label>
						</th>
						<td>
							<label class="zehnmcp-toggle-label">
								<input
									type="checkbox"
									id="zehnmcp-rate-limiting-enabled"
									name="<?php echo esc_attr( ZehnMCP_Admin::OPTION_RATE_LIMITING_ENABLED ); ?>"
									value="1"
									<?php checked( $wp_mcp_rate_enabled ); ?>
								/>
								<span class="zehnmcp-toggle" aria-hidden="true">
									<span class="zehnmcp-toggle-track"></span>
								</span>
								<span class="zehnmcp-toggle-text">
									<?php esc_html_e( 'When enabled, each user is limited to the configured number of requests per minute.', 'zehnmcp' ); ?>
								</span>
							</label>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="zehnmcp-rate-limit">
								<?php esc_html_e( 'Requests per Minute', 'zehnmcp' ); ?>
							</label>
						</th>
						<td>
							<input
								type="number"
								id="zehnmcp-rate-limit"
								name="<?php echo esc_attr( ZehnMCP_Admin::OPTION_RATE_LIMIT ); ?>"
								value="<?php echo esc_attr( $wp_mcp_rate_limit ); ?>"
								min="1"
								max="1000"
								class="small-text"
							/>
							<p class="description">
								<?php esc_html_e( 'Maximum API requests a single user can make per minute (1–1000). Default: 100.', 'zehnmcp' ); ?>
							</p>
						</td>
					</tr>

				</tbody>
			</table>
		</div>

		<!-- API Timeout -->
		<div class="zehnmcp-section zehnmcp-section--spaced">
			<h2><?php esc_html_e( 'API Timeout', 'zehnmcp' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'Maximum number of seconds to wait for outbound API calls (Openverse image search, media sideloading). Lower values make the plugin more responsive when external services are slow.', 'zehnmcp' ); ?>
			</p>

			<table class="form-table zehnmcp-settings-table" role="presentation">
				<tbody>

					<tr>
						<th scope="row">
							<label for="zehnmcp-api-timeout">
								<?php esc_html_e( 'Timeout (seconds)', 'zehnmcp' ); ?>
							</label>
						</th>
						<td>
							<input
								type="number"
								id="zehnmcp-api-timeout"
								name="<?php echo esc_attr( ZehnMCP_Admin::OPTION_API_TIMEOUT ); ?>"
								value="<?php echo esc_attr( $wp_mcp_timeout ); ?>"
								min="5"
								max="120"
								class="small-text"
							/>
							<span class="zehnmcp-field-unit"><?php esc_html_e( 'seconds', 'zehnmcp' ); ?></span>
							<p class="description">
								<?php esc_html_e( 'Applies to Openverse image searches and media sideload downloads (5–120 seconds). Default: 30.', 'zehnmcp' ); ?>
							</p>
						</td>
					</tr>

				</tbody>
			</table>
		</div>

		<!-- Current Status -->
		<div class="zehnmcp-section zehnmcp-section--spaced">
			<h2><?php esc_html_e( 'Current Status', 'zehnmcp' ); ?></h2>

			<div class="zehnmcp-status-grid">

				<div class="zehnmcp-status-card">
					<span class="zehnmcp-status-card-icon <?php echo esc_attr( $wp_mcp_rate_enabled ? 'zehnmcp-status-card-icon--ok' : 'zehnmcp-status-card-icon--warn' ); ?>">
						<?php if ( $wp_mcp_rate_enabled ) : ?>
							<svg viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg"><path d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"/></svg>
						<?php else : ?>
							<svg viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg"><path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/></svg>
						<?php endif; ?>
					</span>
					<span class="zehnmcp-status-card-info">
						<span class="zehnmcp-status-card-label"><?php esc_html_e( 'Rate Limiting', 'zehnmcp' ); ?></span>
						<span class="zehnmcp-status-card-value">
							<?php echo esc_html( $wp_mcp_rate_enabled ? __( 'Enabled', 'zehnmcp' ) : __( 'Disabled', 'zehnmcp' ) ); ?>
						</span>
					</span>
				</div>

				<div class="zehnmcp-status-card">
					<span class="zehnmcp-status-card-icon zehnmcp-status-card-icon--ok">
						<svg viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm1-12a1 1 0 10-2 0v4a1 1 0 00.293.707l2.828 2.829a1 1 0 101.415-1.415L11 9.586V6z" clip-rule="evenodd"/></svg>
					</span>
					<span class="zehnmcp-status-card-info">
						<span class="zehnmcp-status-card-label"><?php esc_html_e( 'Request Limit', 'zehnmcp' ); ?></span>
						<span class="zehnmcp-status-card-value">
							<?php
							printf(
								/* translators: %d: number of requests */
								esc_html__( '%d / min', 'zehnmcp' ),
								(int) $wp_mcp_rate_limit
							);
							?>
						</span>
					</span>
				</div>

				<div class="zehnmcp-status-card">
					<span class="zehnmcp-status-card-icon zehnmcp-status-card-icon--ok">
						<svg viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg"><path fill-rule="evenodd" d="M11.3 1.046A1 1 0 0112 2v5h4a1 1 0 01.82 1.573l-7 10A1 1 0 018 18v-5H4a1 1 0 01-.82-1.573l7-10a1 1 0 011.12-.38z" clip-rule="evenodd"/></svg>
					</span>
					<span class="zehnmcp-status-card-info">
						<span class="zehnmcp-status-card-label"><?php esc_html_e( 'API Timeout', 'zehnmcp' ); ?></span>
						<span class="zehnmcp-status-card-value">
							<?php
							printf(
								/* translators: %d: number of seconds */
								esc_html__( '%ds', 'zehnmcp' ),
								(int) $wp_mcp_timeout
							);
							?>
						</span>
					</span>
				</div>

			</div>
		</div>

		<?php submit_button( __( 'Save API Settings', 'zehnmcp' ) ); ?>

	</form>

</div>
