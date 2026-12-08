<?php
/**
 * Plugin Name: Easy MCP AI Code Tools
 * Requires Plugins: easy-mcp-ai
 * Description: An add-on for Easy MCP AI, for staging, development and local sites: lets a connected AI run PHP, run SQL and write files, behind Easy MCP AI's approval, audit log and change history. Every tool is off until an administrator switches it on.
 * Version:     2.6.0
 * Requires License: yes
 * WordPress Available: no
 * Signed Updates: yes
 * Author:      Themeisle
 * License:     GPLv2 or later
 * Requires at least: 6.2
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/code-tools/bootstrap.php';

\Easy_MCP_AI_Code_Tools\Plugin::boot( __FILE__ );
