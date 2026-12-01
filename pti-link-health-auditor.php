<?php
/**
 * Plugin Name:       PTI Link Health Auditor
 * Description:       Discovers, extracts, normalizes, and deduplicates URLs from published WordPress posts and pages, verifies live HTTP status, and enables in-dashboard link repair, redirect updating, and unlinking.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            ptiwebtech2025
 * Author URI:        https://www.ptiwebtech.com/
 * License:           GPL-2.0+
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       pti-link-health-auditor
 * Domain Path:       /languages
 *
 * @package           PTI_Link_Health_Auditor
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Define plugin constants.
if ( ! defined( 'PTIWEBTECH2025_LHA_VERSION' ) ) {
	define( 'PTIWEBTECH2025_LHA_VERSION', '1.0.0' );
}

if ( ! defined( 'PTIWEBTECH2025_LHA_PLUGIN_DIR' ) ) {
	define( 'PTIWEBTECH2025_LHA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
}

if ( ! defined( 'PTIWEBTECH2025_LHA_PLUGIN_URL' ) ) {
	define( 'PTIWEBTECH2025_LHA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
}

if ( ! defined( 'PTIWEBTECH2025_LHA_PLUGIN_BASENAME' ) ) {
	define( 'PTIWEBTECH2025_LHA_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
}

/**
 * Load core plugin class.
 */
require_once PTIWEBTECH2025_LHA_PLUGIN_DIR . 'includes/class-ptiwebtech2025-lha-plugin.php';

/**
 * The code that runs during plugin activation.
 *
 * @since 1.0.0
 * @param bool $network_wide Whether the plugin is being network-activated.
 */
function ptiwebtech2025_lha_activate_plugin( $network_wide = false ) {
	PTIWEBTECH2025_LHA_Plugin::activate( $network_wide );
}
register_activation_hook( __FILE__, 'ptiwebtech2025_lha_activate_plugin' );

/**
 * The code that runs during plugin deactivation.
 *
 * @since 1.0.0
 * @param bool $network_wide Whether the plugin is being network-deactivated.
 */
function ptiwebtech2025_lha_deactivate_plugin( $network_wide = false ) {
	PTIWEBTECH2025_LHA_Plugin::deactivate( $network_wide );
}
register_deactivation_hook( __FILE__, 'ptiwebtech2025_lha_deactivate_plugin' );

/**
 * Retrieve the singleton plugin instance.
 *
 * @since  1.0.0
 * @return PTIWEBTECH2025_LHA_Plugin
 */
function ptiwebtech2025_lha_get_plugin() {
	return PTIWEBTECH2025_LHA_Plugin::get_instance();
}

/**
 * Begins execution of the plugin.
 *
 * @since 1.0.0
 */
function ptiwebtech2025_lha_run() {
	$plugin = ptiwebtech2025_lha_get_plugin();
	$plugin->run();
}

// Hook into plugins_loaded to initialize plugin after all plugins are loaded.
add_action( 'plugins_loaded', 'ptiwebtech2025_lha_run' );
