<?php
/**
 * Action Scheduler queue.
 *
 * @package Traveeka\LeadBridge\WP
 */

namespace Traveeka\LeadBridge\WP;

use Traveeka\LeadBridge\Core\Queue\Queue;

defined( 'ABSPATH' ) || exit;

/**
 * Queue implementation on top of Action Scheduler.
 */
final class Action_Scheduler_Queue implements Queue {

	public const SEND_HOOK  = 'lead_bridge_odoo_send_lead';
	public const PURGE_HOOK = 'lead_bridge_odoo_purge_log';
	public const GROUP      = 'lead_bridge_odoo';

	/**
	 * Implements the interface method of the same name.
	 *
	 * Deliberately not "unique": Action Scheduler then also looks at the running
	 * action, so a job could never schedule its own retry. Versions before 4 even
	 * ignore the arguments, so one waiting lead would block all others.
	 *
	 * @param int $job_id        Job id.
	 * @param int $delay_seconds Delay seconds.
	 *
	 * @return void
	 */
	public function enqueue( int $job_id, int $delay_seconds = 0 ): void {
		$args = array( $job_id );

		if ( $delay_seconds <= 0 ) {
			as_enqueue_async_action( self::SEND_HOOK, $args, self::GROUP );
			return;
		}

		as_schedule_single_action( time() + $delay_seconds, self::SEND_HOOK, $args, self::GROUP );
	}

	/**
	 * Remove pending actions for a job (used before a manual retry).
	 *
	 * @param int $job_id Job id.
	 *
	 * @return void
	 */
	public function cancel( int $job_id ): void {
		as_unschedule_all_actions( self::SEND_HOOK, array( $job_id ), self::GROUP );
	}

	/**
	 * Make sure the daily log purge is scheduled.
	 *
	 * @return void
	 */
	public static function schedule_maintenance(): void {
		if ( ! as_has_scheduled_action( self::PURGE_HOOK, array(), self::GROUP ) ) {
			as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, self::PURGE_HOOK, array(), self::GROUP );
		}
	}
}
