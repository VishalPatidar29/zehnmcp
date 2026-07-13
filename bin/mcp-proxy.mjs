#!/usr/bin/env node
/**
 * ZehnMCP — stdio-to-HTTP proxy
 *
 * Bridges the MCP stdio transport (used by Claude Desktop, Claude Code, etc.)
 * to the WordPress MCP Adapter HTTP endpoint.
 *
 * Environment variables:
 *   WP_URL               (required) WordPress site URL, e.g. http://mysite.test
 *   WP_USERNAME          (required) WordPress username
 *   WP_APP_PASSWORD      (required) WordPress Application Password
 *   MCP_LOG_FILE         (optional) Path to a log file for debugging
 *   MCP_PROTOCOL_VERSION (optional) Override protocolVersion in initialize responses.
 *                                   Set to "2024-11-05" if your client doesn't support "2025-06-18".
 *
 * Usage:
 *   node bin/mcp-proxy.mjs
 *
 * @package ZehnMCP
 * @since   1.0.0
 */

import { createInterface } from 'node:readline';
import { request as httpRequest } from 'node:http';
import { request as httpsRequest } from 'node:https';
import { appendFileSync } from 'node:fs';

// ---------------------------------------------------------------------------
// Configuration
// ---------------------------------------------------------------------------

const WP_URL = process.env.WP_URL?.replace(/\/+$/, '') || '';
const WP_USERNAME = process.env.WP_USERNAME || '';
const WP_APP_PASSWORD = process.env.WP_APP_PASSWORD || '';
const MCP_LOG_FILE = process.env.MCP_LOG_FILE || '';
const MCP_PROTOCOL_VERSION = process.env.MCP_PROTOCOL_VERSION || '';
const MCP_REST_PATH = '/mcp/zehnmcp-server';

if (!WP_URL) {
  logStderr('ERROR: WP_URL environment variable is required.');
  process.exit(1);
}

if (!WP_USERNAME || !WP_APP_PASSWORD) {
  logStderr('ERROR: WP_USERNAME and WP_APP_PASSWORD environment variables are required.');
  logStderr('Create an Application Password at: WordPress Admin > Users > Profile > Application Passwords');
  process.exit(1);
}

// ---------------------------------------------------------------------------
// State
// ---------------------------------------------------------------------------

let sessionId = null;
let usePrettyPermalinks = null;
let pendingRequests = 0;

// ---------------------------------------------------------------------------
// Logging
// ---------------------------------------------------------------------------

function logStderr(message) {
  const ts = new Date().toISOString();
  const line = `[${ts}] ${message}`;
  process.stderr.write(line + '\n');

  if (MCP_LOG_FILE) {
    try {
      appendFileSync(MCP_LOG_FILE, line + '\n');
    } catch { /* ignore log write failures */ }
  }
}

function logFileOnly(message) {
  if (!MCP_LOG_FILE) return;
  const ts = new Date().toISOString();
  const line = `[${ts}] ${message}`;
  try {
    appendFileSync(MCP_LOG_FILE, line + '\n');
  } catch { /* ignore log write failures */ }
}

// ---------------------------------------------------------------------------
// SSL handling for local development
// ---------------------------------------------------------------------------

const parsedWpUrl = new URL(WP_URL);
const isLocalDev = /\.(test|local|localhost|dev|invalid)$/.test(parsedWpUrl.hostname)
  || parsedWpUrl.hostname === 'localhost'
  || parsedWpUrl.hostname === '127.0.0.1';

// ---------------------------------------------------------------------------
// HTTP transport
// ---------------------------------------------------------------------------

function doHttpRequest(options, payload) {
  return new Promise((resolve, reject) => {
    const isHttps = parsedWpUrl.protocol === 'https:';
    const doRequest = isHttps ? httpsRequest : httpRequest;

    if (isHttps && isLocalDev) {
      options.rejectUnauthorized = false;
    }

    const req = doRequest(options, (res) => {
      let body = '';
      res.on('data', (chunk) => { body += chunk; });
      res.on('end', () => {
        resolve({ body, headers: res.headers, statusCode: res.statusCode });
      });
    });

    req.on('error', (err) => reject(err));
    req.setTimeout(30000, () => req.destroy(new Error('Request timeout')));
    req.write(payload);
    req.end();
  });
}

async function detectPermalinks() {
  try {
    const isHttps = parsedWpUrl.protocol === 'https:';
    const options = {
      hostname: parsedWpUrl.hostname,
      port: parsedWpUrl.port || (isHttps ? 443 : 80),
      path: '/wp-json/',
      method: 'HEAD',
      headers: { 'Accept': 'application/json' },
    };
    if (isHttps && isLocalDev) {
      options.rejectUnauthorized = false;
    }

    const { statusCode } = await doHttpRequest(options, '');
    return statusCode !== 404;
  } catch {
    return false;
  }
}

function getMcpPath() {
  if (usePrettyPermalinks) {
    return '/wp-json' + MCP_REST_PATH;
  }
  return '/?rest_route=' + encodeURIComponent(MCP_REST_PATH);
}

async function sendToWordPress(jsonRpcMessage) {
  if (usePrettyPermalinks === null) {
    usePrettyPermalinks = await detectPermalinks();
    logStderr(`Permalink detection: ${usePrettyPermalinks ? 'pretty (/wp-json/)' : 'plain (?rest_route=)'}`);
  }

  const auth = Buffer.from(`${WP_USERNAME}:${WP_APP_PASSWORD}`).toString('base64');

  const headers = {
    'Content-Type': 'application/json',
    'Accept': 'application/json',
    'Authorization': `Basic ${auth}`,
  };

  if (sessionId) {
    headers['Mcp-Session-Id'] = sessionId;
  }

  const payload = JSON.stringify(jsonRpcMessage);
  const isHttps = parsedWpUrl.protocol === 'https:';

  const options = {
    hostname: parsedWpUrl.hostname,
    port: parsedWpUrl.port || (isHttps ? 443 : 80),
    path: getMcpPath(),
    method: 'POST',
    headers: {
      ...headers,
      'Content-Length': Buffer.byteLength(payload),
    },
  };

  return doHttpRequest(options, payload);
}

// ---------------------------------------------------------------------------
// Message handling
// ---------------------------------------------------------------------------

async function handleMessage(line) {
  let message;

  try {
    message = JSON.parse(line);
  } catch {
    logStderr(`Parse error: ${line.substring(0, 200)}`);
    const errorResponse = {
      jsonrpc: '2.0',
      error: { code: -32700, message: 'Parse error' },
      id: null,
    };
    process.stdout.write(JSON.stringify(errorResponse) + '\n');
    return;
  }

  const method = message.method || '';
  const id = message.id ?? null;

  logStderr(`→ ${method} (id=${id})`);
  pendingRequests++;

  try {
    const { body, headers, statusCode } = await sendToWordPress(message);

    if (method === 'initialize' && headers['mcp-session-id']) {
      sessionId = headers['mcp-session-id'];
      logStderr(`Session established: ${sessionId}`);
    }

    if (id === null && !method.startsWith('initialize')) {
      logStderr(`← notification acknowledged (${statusCode})`);
      return;
    }

    if (statusCode >= 400) {
      logStderr(`← HTTP ${statusCode}: ${body.substring(0, 500)}`);

      try {
        const parsed = JSON.parse(body);
        if (parsed.error || parsed.jsonrpc) {
          process.stdout.write(JSON.stringify(parsed) + '\n');
          return;
        }
      } catch { /* not JSON */ }

      const errorResponse = {
        jsonrpc: '2.0',
        error: {
          code: -32603,
          message: `HTTP ${statusCode}`,
          data: { body: body.substring(0, 1000) },
        },
        id,
      };
      process.stdout.write(JSON.stringify(errorResponse) + '\n');
      return;
    }

    const trimmed = body.trim();
    if (trimmed) {
      let output = trimmed;

      try {
        const parsed = JSON.parse(trimmed);

        if (method === 'initialize' && MCP_PROTOCOL_VERSION && parsed.result?.protocolVersion) {
          const original = parsed.result.protocolVersion;
          parsed.result.protocolVersion = MCP_PROTOCOL_VERSION;
          output = JSON.stringify(parsed);
          logStderr(`Protocol version override: ${original} → ${MCP_PROTOCOL_VERSION}`);
        }

        if (method === 'initialize' && parsed.result) {
          logStderr(`Server: ${parsed.result.serverInfo?.name || 'unknown'} v${parsed.result.serverInfo?.version || '?'}`);
          logStderr(`Protocol: ${parsed.result.protocolVersion || 'unknown'}`);
        }

        if (method === 'tools/list' && parsed.result?.tools) {
          logStderr(`Tools discovered: ${parsed.result.tools.length}`);
        }
      } catch {
        // Forward as-is.
      }

      if (MCP_LOG_FILE) {
        const maxLog = method === 'tools/call' ? 500 : output.length;
        logFileOnly(`← ${method} response: ${output.substring(0, maxLog)}`);
      }

      process.stdout.write(output + '\n');
      logStderr(`← response (${output.length} bytes)`);
    }
  } catch (err) {
    logStderr(`← error: ${err.message}`);

    const errorResponse = {
      jsonrpc: '2.0',
      error: {
        code: -32603,
        message: 'Proxy error',
        data: { details: err.message },
      },
      id,
    };
    process.stdout.write(JSON.stringify(errorResponse) + '\n');
  } finally {
    pendingRequests--;
  }
}

// ---------------------------------------------------------------------------
// Main loop
// ---------------------------------------------------------------------------

logStderr(`ZehnMCP proxy starting`);
logStderr(`WordPress URL: ${WP_URL}`);
logStderr(`REST path: ${MCP_REST_PATH}`);
logStderr(`User: ${WP_USERNAME}`);
if (MCP_PROTOCOL_VERSION) {
  logStderr(`Protocol version override: ${MCP_PROTOCOL_VERSION}`);
}

const rl = createInterface({
  input: process.stdin,
  terminal: false,
});

rl.on('line', (line) => {
  const trimmed = line.trim();
  if (!trimmed) return;
  handleMessage(trimmed);
});

rl.on('close', async () => {
  logStderr('stdin closed, waiting for pending requests...');
  while (pendingRequests > 0) {
    await new Promise((r) => setTimeout(r, 50));
  }
  logStderr('shutting down');
  process.exit(0);
});

process.on('SIGINT', () => {
  logStderr('SIGINT received, shutting down');
  process.exit(0);
});

process.on('SIGTERM', () => {
  logStderr('SIGTERM received, shutting down');
  process.exit(0);
});

process.on('uncaughtException', (err) => {
  logStderr(`Uncaught exception: ${err.message}`);
  process.exit(1);
});
