<?php
/**
 * Plugin Name:       Traveeka Lead Bridge for Odoo CRM
 * Plugin URI:        https://www.traveeka.be/lead-bridge
 * Description:       Sends Contact Form 7, WPForms, Gravity Forms, Elementor Pro and Fluent Forms submissions to Odoo CRM as leads.
 * Version:           1.0.1
 * Requires at least: 6.9
 * Requires PHP:      8.1
 * Author:            Traveeka
 * Author URI:        https://www.traveeka.be/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       traveeka-lead-bridge-for-odoo-crm
 * Domain Path:       /languages
 *
 * @package Traveeka\LeadBridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LEAD_BRIDGE_ODOO_VERSION', '1.0.1' );
define( 'LEAD_BRIDGE_ODOO_FILE', __FILE__ );
define( 'LEAD_BRIDGE_ODOO_DIR', plugin_dir_path( __FILE__ ) );
define( 'LEAD_BRIDGE_ODOO_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

if ( ! is_readable( LEAD_BRIDGE_ODOO_DIR . 'vendor/autoload.php' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Traveeka Lead Bridge for Odoo CRM is incomplete: the vendor directory is missing. Please reinstall the plugin from the release zip.', 'traveeka-lead-bridge-for-odoo-crm' ) . '</p></div>';
		}
	);
	return;
}

require_once LEAD_BRIDGE_ODOO_DIR . 'vendor/autoload.php';

// Action Scheduler must be loaded while plugins are being included; it resolves
// the newest bundled copy across all active plugins by itself.
require_once LEAD_BRIDGE_ODOO_DIR . 'vendor/woocommerce/action-scheduler/action-scheduler.php';

register_activation_hook( __FILE__, array( \Traveeka\LeadBridge\WP\Installer::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \Traveeka\LeadBridge\WP\Installer::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( \Traveeka\LeadBridge\WP\Plugin::instance(), 'boot' ), 20 );
