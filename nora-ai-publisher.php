<?php
/**
 * Plugin Name:       Nora AI Publisher: AI Blog Writer & Auto Publishing
 * Plugin URI:        https://noraaipublisher.com
 * Description:       Write and publish blog posts automatically with AI. No API key needed. Articles built to be quoted by Google and AI assistants. Requires connecting to the Nora AI Publisher API (see the "External services" section of the readme).
 * Version:           1.4.1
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
define( 'NORAP_VERSION', '1.4.1' );

require_once NORAP_PLUGIN_DIR . 'includes/class-norap-api-client.php';
require_once NORAP_PLUGIN_DIR . 'includes/class-norap-activation.php';
require_once NORAP_PLUGIN_DIR . 'includes/class-norap-deactivation.php';
require_once NORAP_PLUGIN_DIR . 'includes/class-norap-admin-page.php';
require_once NORAP_PLUGIN_DIR . 'includes/class-norap-multilingual.php';

register_activation_hook( NORAP_PLUGIN_FILE, 'norap_activate' );
register_deactivation_hook( NORAP_PLUGIN_FILE, 'norap_deactivate' );

// No manual load_plugin_textdomain() call. WordPress.org-hosted plugins have
// their translations auto-loaded since WP 4.6; a manual call is discouraged.

new Norap_Admin_Page();
new Norap_Multilingual();
