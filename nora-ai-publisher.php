<?php
/**
 * Plugin Name:       Nora AI Publisher
 * Description:       Automated, multi-language blog content: trending topics, AI-written SEO articles, AI cover images, and daily publishing, all handled for you. Requires connecting to the Nora AI Publisher API (see the "External services" section of the readme).
 * Version:           1.0.0
 * Requires at least: 5.6
 * Requires PHP:      7.4
 * Author:            Nora Coaching
 * Author URI:        https://www.noracoaching.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       nora-ai-publisher
 * Domain Path:       /languages
 *
 * @package Nora_AI_Publisher
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Disallow direct access.
}

define( 'NORAP_PLUGIN_FILE', __FILE__ );
define( 'NORAP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'NORAP_VERSION', '1.0.0' );

require_once NORAP_PLUGIN_DIR . 'includes/class-norap-api-client.php';
require_once NORAP_PLUGIN_DIR . 'includes/class-norap-activation.php';
require_once NORAP_PLUGIN_DIR . 'includes/class-norap-deactivation.php';
require_once NORAP_PLUGIN_DIR . 'includes/class-norap-admin-page.php';

register_activation_hook( NORAP_PLUGIN_FILE, 'norap_activate' );
register_deactivation_hook( NORAP_PLUGIN_FILE, 'norap_deactivate' );

// No manual load_plugin_textdomain() call. WordPress.org-hosted plugins have
// their translations auto-loaded since WP 4.6; a manual call is discouraged.

new Norap_Admin_Page();
