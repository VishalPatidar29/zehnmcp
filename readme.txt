=== WordPress Website MCP ===
Contributors: zehntech
Tags: mcp, ai, elementor, wordpress, automation
Requires at least: 6.9
Tested up to: 6.9
Requires PHP: 8.0
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI-powered WordPress and Elementor management tools via Model Context Protocol (MCP). Built by Zehntech.

== Description ==

WordPress Website MCP exposes your WordPress site as an MCP server, allowing AI agents (Claude, Cursor, Windsurf, etc.) to manage content, media, menus, users, taxonomies, site settings, and Elementor page designs programmatically.

**WordPress Core Tools (always available):**

* Content Management — full CRUD for posts, pages, and custom post types
* Media Library — list, upload (sideload), get, and delete media attachments
* Navigation Menus — create and manage menus and menu items
* Site Settings — get site info, read/update options, list plugins, get theme info
* Taxonomies & Terms — manage categories, tags, and custom taxonomy terms
* User Management — list, get, create, and update WordPress users

**Elementor Tools (when Elementor is active):**

* Query & Discovery — list widgets, get schemas, page structure, templates
* Page Management — create pages, update settings, import/export templates
* Layout & Structure — containers, element operations, batch updates
* Widget Tools — universal add/update + 50+ convenience shortcuts
* Templates — save, apply, theme builder templates, dynamic tags, popups
* Global Settings — colors and typography
* Composite — build entire pages from declarative structures
* Stock Images — search and sideload from Openverse
* SVG Icons — upload SVGs for use in Elementor
* Custom Code — CSS, JS, and code snippets

== Requirements ==

* WordPress 6.9+ (for the Abilities API)
* MCP Adapter plugin (required)
* Elementor (optional — for page builder tools)
* PHP 8.0+

== Installation ==

1. Install and activate the MCP Adapter plugin
2. Upload the `zehnmcp` folder to `/wp-content/plugins/`
3. Activate the plugin through the 'Plugins' menu
4. Go to Settings > WP MCP Tools to configure

== Configuration ==

1. Create an Application Password at Users > Profile > Application Passwords
2. Go to Settings > WP MCP Tools > Connection tab
3. Enter your credentials and click "Generate Configs"
4. Copy the config for your AI client (Claude, Cursor, Windsurf, etc.)

== Changelog ==

= 1.0.0 =
* Initial release
* WordPress core management tools (content, media, menus, options, taxonomy, users)
* Full Elementor integration (when Elementor is active)
* Admin settings page with tool toggles
* Connection tab with auto-generated configs for all major AI clients
* Node.js stdio-to-HTTP proxy for Claude Desktop/Code
