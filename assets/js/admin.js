/**
 * ZehnMCP — Admin Settings Scripts
 *
 * @package ZehnMCP
 * @since   1.0.0
 */

(function () {
	'use strict';

	/**
	 * Tools tab — Enable/Disable all toggles.
	 */
	function initToolsForm() {
		var form = document.getElementById( 'zehnmcp-tools-form' );
		if ( ! form ) {
			return;
		}

		var enableAll = form.querySelector( '.zehnmcp-enable-all' );
		var disableAll = form.querySelector( '.zehnmcp-disable-all' );

		if ( enableAll ) {
			enableAll.addEventListener( 'click', function () {
				form.querySelectorAll( 'input[type="checkbox"]' ).forEach( function ( cb ) {
					cb.checked = true;
				} );
				updateCards( form );
			} );
		}

		if ( disableAll ) {
			disableAll.addEventListener( 'click', function () {
				form.querySelectorAll( 'input[type="checkbox"]' ).forEach( function ( cb ) {
					cb.checked = false;
				} );
				updateCards( form );
			} );
		}

		form.querySelectorAll( '.zehnmcp-category' ).forEach( function ( cat ) {
			var catEnableAll = cat.querySelector( '.zehnmcp-cat-enable-all' );
			var catDisableAll = cat.querySelector( '.zehnmcp-cat-disable-all' );

			if ( catEnableAll ) {
				catEnableAll.addEventListener( 'click', function () {
					cat.querySelectorAll( 'input[type="checkbox"]' ).forEach( function ( cb ) {
						cb.checked = true;
					} );
					updateCards( form );
				} );
			}

			if ( catDisableAll ) {
				catDisableAll.addEventListener( 'click', function () {
					cat.querySelectorAll( 'input[type="checkbox"]' ).forEach( function ( cb ) {
						cb.checked = false;
					} );
					updateCards( form );
				} );
			}
		} );

		form.addEventListener( 'change', function ( e ) {
			if ( e.target.type === 'checkbox' ) {
				updateCards( form );
			}
		} );
	}

	function updateCards( form ) {
		form.querySelectorAll( '.zehnmcp-tool-card' ).forEach( function ( card ) {
			var cb = card.querySelector( 'input[type="checkbox"]' );
			card.classList.toggle( 'is-enabled', cb.checked );
			card.classList.toggle( 'is-disabled', ! cb.checked );
		} );
	}

	function setConfigBlock( codeId, copyId, json ) {
		var codeEl = document.getElementById( codeId );
		var copyEl = document.getElementById( copyId );
		if ( codeEl ) {
			codeEl.textContent = json;
		}
		if ( copyEl ) {
			copyEl.value = json;
		}
	}

	/**
	 * Connection tab — Generate credentials and populate config blocks.
	 */
	function initBase64Generator() {
		var generateBtn = document.getElementById( 'zehnmcp-generate-b64' );
		if ( ! generateBtn ) {
			return;
		}

		generateBtn.addEventListener( 'click', function () {
			var username = document.getElementById( 'zehnmcp-b64-username' );
			var appPassword = document.getElementById( 'zehnmcp-b64-app-password' );

			if ( ! username || ! appPassword || ! username.value.trim() || ! appPassword.value.trim() ) {
				alert( 'Please enter both username and application password.' );
				return;
			}

			var credentials = username.value.trim() + ':' + appPassword.value.trim();
			var base64 = btoa( credentials );
			var headerValue = 'Basic ' + base64;

			var resultRow = document.getElementById( 'zehnmcp-b64-result-row' );
			var resultCode = document.getElementById( 'zehnmcp-b64-result' );
			var resultCopy = document.getElementById( 'zehnmcp-b64-result-copy' );

			if ( resultRow && resultCode && resultCopy ) {
				resultRow.style.display = '';
				resultCode.textContent = headerValue;
				resultCopy.value = headerValue;
			}

			if ( typeof zehnmcpAdmin === 'undefined' || ! zehnmcpAdmin.mcpEndpoint ) {
				return;
			}

			var endpoint = zehnmcpAdmin.mcpEndpoint;
			var siteUrl = zehnmcpAdmin.siteUrl || '';
			var proxyPath = zehnmcpAdmin.proxyPath || '';
			var rawUsername = username.value.trim();
			var rawAppPassword = appPassword.value.trim();

			// Proxy configs
			var proxyConfigsDiv = document.getElementById( 'zehnmcp-proxy-configs' );
			if ( proxyConfigsDiv ) {
				proxyConfigsDiv.style.display = '';
			}

			var fullProxyPath = proxyPath;
			var isWindows = fullProxyPath.indexOf( '\\' ) !== -1 || fullProxyPath.match( /^[A-Z]:/i );
			var logFilePath = isWindows ? 'C:\\tmp\\zehnmcp-debug.log' : '/tmp/zehnmcp-debug.log';

			// Claude Code proxy
			var claudeCodeProxyConfig = {
				mcpServers: {
					'zehnmcp': {
						type: 'stdio',
						command: 'node',
						args: [ fullProxyPath ],
						env: {
							WP_URL: siteUrl,
							WP_USERNAME: rawUsername,
							WP_APP_PASSWORD: rawAppPassword,
							MCP_PROTOCOL_VERSION: '2024-11-05',
							MCP_LOG_FILE: logFilePath
						}
					}
				}
			};
			setConfigBlock(
				'zehnmcp-claude-code-proxy-code',
				'claude-code-proxy',
				JSON.stringify( claudeCodeProxyConfig, null, 4 )
			);

			// Claude Desktop proxy
			var claudeDesktopProxyConfig = {
				mcpServers: {
					'zehnmcp': {
						command: 'node',
						args: [ fullProxyPath ],
						env: {
							WP_URL: siteUrl,
							WP_USERNAME: rawUsername,
							WP_APP_PASSWORD: rawAppPassword,
							MCP_PROTOCOL_VERSION: '2024-11-05',
							MCP_LOG_FILE: logFilePath
						}
					}
				}
			};
			setConfigBlock(
				'zehnmcp-claude-desktop-proxy-code',
				'claude-desktop-proxy',
				JSON.stringify( claudeDesktopProxyConfig, null, 4 )
			);

			// HTTP configs
			var configsDiv = document.getElementById( 'zehnmcp-http-configs' );
			if ( configsDiv ) {
				configsDiv.style.display = '';
			}

			// Claude Code HTTP
			var claudeCodeConfig = {
				mcpServers: {
					'zehnmcp': {
						type: 'http',
						url: endpoint,
						headers: {
							Authorization: headerValue
						}
					}
				}
			};
			setConfigBlock( 'zehnmcp-claude-code-http-code', 'claude-code-http', JSON.stringify( claudeCodeConfig, null, 4 ) );
			setConfigBlock( 'zehnmcp-claude-desktop-http-code', 'claude-desktop-http', JSON.stringify( claudeCodeConfig, null, 4 ) );

			// Cursor
			var cursorConfig = {
				mcpServers: {
					'zehnmcp': {
						url: endpoint,
						headers: { Authorization: headerValue }
					}
				}
			};
			setConfigBlock( 'zehnmcp-cursor-code', 'cursor-config', JSON.stringify( cursorConfig, null, 4 ) );

			// Windsurf
			var windsurfConfig = {
				mcpServers: {
					'zehnmcp': {
						serverUrl: endpoint,
						headers: { Authorization: headerValue }
					}
				}
			};
			setConfigBlock( 'zehnmcp-windsurf-code', 'windsurf-config', JSON.stringify( windsurfConfig, null, 4 ) );

			// npx mcp-remote
			var mcpRemoteConfig = {
				mcpServers: {
					'zehnmcp': {
						command: 'npx',
						args: [
							'-y',
							'mcp-remote',
							endpoint,
							'--header',
							'Authorization: ' + headerValue
						]
					}
				}
			};
			setConfigBlock( 'zehnmcp-mcp-remote-code', 'mcp-remote-config', JSON.stringify( mcpRemoteConfig, null, 4 ) );
		} );
	}

	function copyToClipboard( text ) {
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			return navigator.clipboard.writeText( text );
		}

		return new Promise( function ( resolve ) {
			var textarea = document.createElement( 'textarea' );
			textarea.value = text;
			textarea.style.position = 'fixed';
			textarea.style.opacity = '0';
			document.body.appendChild( textarea );
			textarea.select();
			document.execCommand( 'copy' );
			document.body.removeChild( textarea );
			resolve();
		} );
	}

	function initCopyButtons() {
		document.querySelectorAll( '.zehnmcp-copy-btn' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				var targetId = this.getAttribute( 'data-target' );
				var source = document.getElementById( targetId );
				if ( ! source ) {
					return;
				}

				var copiedText = ( typeof zehnmcpAdmin !== 'undefined' && zehnmcpAdmin.copied ) ? zehnmcpAdmin.copied : 'Copied!';

				copyToClipboard( source.value ).then( function () {
					var original = btn.textContent;
					btn.textContent = copiedText;
					setTimeout( function () {
						btn.textContent = original;
					}, 2000 );
				} );
			} );
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', function () {
			initToolsForm();
			initBase64Generator();
			initCopyButtons();
		} );
	} else {
		initToolsForm();
		initBase64Generator();
		initCopyButtons();
	}
})();
