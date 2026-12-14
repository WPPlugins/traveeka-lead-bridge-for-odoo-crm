<?php
/**
 * Queue contract.
 *
 * @package Traveeka\LeadBridge\Core
 */

namespace Traveeka\LeadBridge\Core\Queue;

/**
 * Schedules background processing of a stored job.
 */
interface Queue {

	/**
	 * Schedule a job.
	 *
	 * @param int $job_id        Job id.
	 * @param int $delay_seconds Delay before processing (0 = as soon as possible).
	 *
	 * @return void
	 */
	public function enqueue( int $job_id, int $delay_seconds = 0 ): void;
}
