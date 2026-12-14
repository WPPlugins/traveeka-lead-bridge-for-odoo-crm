<?php
/**
 * Activation, deactivation and schema upgrades.
 *
 * @package Traveeka\LeadBridge\WP
 */

namespace Traveeka\LeadBridge\WP;

defined( 'ABSPATH' ) || exit;

/**
 * Creates the log table and cleans up scheduled actions.
 */
final class Installer {

	public const DB_VERSION        = '1.0.0';
	public const DB_VERSION_OPTION = 'lead_bridge_odoo_db_version';
	public const REQUEUE_OPTION    = 'lead_bridge_odoo_requeue';

	/**
	 * Activation hook.
	 *
	 * @return void
	 */
	public static function activate(): void {
		self::install_schema();
		add_option( Settings::OPTION, Settings::defaults(), '', true );
		// Unsent jobs were unscheduled on deactivation; re-queue them once Action Scheduler is ready.
		update_option( self::REQUEUE_OPTION, 1, false );
	}

	/**
	 * Deactivation hook: stop background work (data is kept until uninstall).
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), Action_Scheduler_Queue::GROUP );
		}
	}

	/**
	 * Run dbDelta when the stored schema version differs.
	 *
	 * @return void
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) {
			self::install_schema();
		}
	}

	/**
	 * Create/update the log table.
	 *
	 * @return void
	 */
	private static function install_schema(): void {
		global $wpdb;

		$table           = Log_Repository::table();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	created_at datetime NOT NULL,
	updated_at datetime NOT NULL,
	source varchar(32) NOT NULL DEFAULT '',
	form_id varchar(64) NOT NULL DEFAULT '',
	form_title varchar(191) NOT NULL DEFAULT '',
	email varchar(191) NOT NULL DEFAULT '',
	status varchar(20) NOT NULL DEFAULT 'pending',
	attempts smallint(5) unsigned NOT NULL DEFAULT 0,
	payload longtext NOT NULL,
	odoo_lead_id bigint(20) unsigned NOT NULL DEFAULT 0,
	odoo_partner_id bigint(20) unsigned NOT NULL DEFAULT 0,
	last_error text NULL,
	next_attempt_at datetime NULL,
	PRIMARY KEY  (id),
	KEY status (status),
	KEY created_at (created_at),
	KEY email (email)
) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, true );
	}
}
