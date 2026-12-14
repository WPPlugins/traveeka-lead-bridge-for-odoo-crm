<?php
/**
 * Uninstall: remove all plugin data.
 *
 * @package Traveeka\LeadBridge
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

// Log table.
$lead_bridge_odoo_table = $wpdb->prefix . 'lead_bridge_odoo_log';
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $lead_bridge_odoo_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removing the plugin's own table on uninstall.

// Options and transients.
foreach ( array( 'lead_bridge_odoo_settings', 'lead_bridge_odoo_mappings', 'lead_bridge_odoo_seen_fields', 'lead_bridge_odoo_db_version', 'lead_bridge_odoo_requeue' ) as $lead_bridge_odoo_option ) {
	delete_option( $lead_bridge_odoo_option );
}
delete_transient( 'lead_bridge_odoo_odoo_version' );
delete_transient( 'lead_bridge_odoo_failure_notified' );
delete_transient( 'lead_bridge_odoo_elementor_forms' );

// Per-user screen option.
delete_metadata( 'user', 0, 'lead_bridge_odoo_log_per_page', '', true );

// Scheduled actions (Action Scheduler may still be loaded by another plugin, e.g. WooCommerce).
if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( '', array(), 'lead_bridge_odoo' );
}
