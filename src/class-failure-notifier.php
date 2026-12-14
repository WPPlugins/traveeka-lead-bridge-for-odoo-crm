<?php
/**
 * E-mail notification for leads that could not be sent.
 *
 * @package Traveeka\LeadBridge\WP
 */

namespace Traveeka\LeadBridge\WP;

use Traveeka\LeadBridge\WP\Admin\Log_Page;

defined( 'ABSPATH' ) || exit;

/**
 * Sends an e-mail when a lead has definitively failed: at most one per hour,
 * so an outage does not cause a flood. The message has no visitor data.
 */
final class Failure_Notifier {

	public const THROTTLE = 'lead_bridge_odoo_failure_notified';

	/**
	 * Hook into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'lead_bridge_odoo_job_processed', array( $this, 'maybe_notify' ), 10, 2 );
	}

	/**
	 * Send the notification for a failed job.
	 *
	 * @param int    $job_id Job id.
	 * @param string $status Status after processing.
	 *
	 * @return void
	 */
	public function maybe_notify( $job_id, $status ): void {
		$to = (string) Settings::get( 'failure_email' );
		if ( 'failed' !== $status || ! is_email( $to ) || get_transient( self::THROTTLE ) ) {
			return;
		}

		set_transient( self::THROTTLE, 1, HOUR_IN_SECONDS );

		$site = wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
		/* translators: %s: site name. */
		$subject = sprintf( __( '[%s] A lead was not sent to Odoo', 'traveeka-lead-bridge-for-odoo-crm' ), $site );
		$lines   = array(
			/* translators: %d: log entry number. */
			sprintf( __( 'Lead Bridge could not send log entry #%d to Odoo and has stopped trying.', 'traveeka-lead-bridge-for-odoo-crm' ), (int) $job_id ),
			__( 'Open the log to see the error, fix the problem and retry the failed entries:', 'traveeka-lead-bridge-for-odoo-crm' ),
			admin_url( 'admin.php?page=' . Log_Page::SLUG ),
			__( 'You receive at most one of these e-mails per hour, so more leads may have failed.', 'traveeka-lead-bridge-for-odoo-crm' ),
		);

		if ( ! wp_mail( $to, $subject, implode( "\n\n", $lines ) ) ) {
			// Not sent: let the next failure try again.
			delete_transient( self::THROTTLE );
		}
	}
}
