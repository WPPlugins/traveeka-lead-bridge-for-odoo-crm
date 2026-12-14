<?php
/**
 * Queued job.
 *
 * @package Traveeka\LeadBridge\Core
 */

namespace Traveeka\LeadBridge\Core\Queue;

use Traveeka\LeadBridge\Core\Lead_Data;

/**
 * A stored lead waiting to be sent.
 */
final class Job {

	/**
	 * Constructor.
	 *
	 * @param int       $id       Job id.
	 * @param string    $status   Job_Store::STATUS_*.
	 * @param int       $attempts Attempts so far.
	 * @param Lead_Data $data     Payload.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $status,
		public readonly int $attempts,
		public readonly Lead_Data $data
	) {
	}
}
