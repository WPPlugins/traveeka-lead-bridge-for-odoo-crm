<?php
/**
 * Job persistence contract.
 *
 * @package Traveeka\LeadBridge\Core
 */

namespace Traveeka\LeadBridge\Core\Queue;

use Traveeka\LeadBridge\Core\Submit_Result;

/**
 * Stores jobs and their status (the WordPress adapter uses a log table).
 */
interface Job_Store {

	public const STATUS_PENDING  = 'pending';
	public const STATUS_RETRYING = 'retrying';
	public const STATUS_SUCCESS  = 'success';
	public const STATUS_FAILED   = 'failed';

	/**
	 * Reserve a job for this process, without waiting.
	 *
	 * @param int $job_id Job id.
	 *
	 * @return bool False when another process is working on it.
	 */
	public function lock( int $job_id ): bool;

	/**
	 * Release a job after lock().
	 *
	 * @param int $job_id Job id.
	 *
	 * @return void
	 */
	public function unlock( int $job_id ): void;

	/**
	 * Load a job.
	 *
	 * @param int $job_id Job id.
	 *
	 * @return Job|null
	 */
	public function get_job( int $job_id ): ?Job;

	/**
	 * Mark a job as sent.
	 *
	 * @param int           $job_id   Job id.
	 * @param int           $attempts Attempts so far.
	 * @param Submit_Result $result   Result.
	 *
	 * @return void
	 */
	public function mark_success( int $job_id, int $attempts, Submit_Result $result ): void;

	/**
	 * Mark a job for a later retry.
	 *
	 * @param int    $job_id     Job id.
	 * @param int    $attempts   Attempts so far.
	 * @param string $error      Last error.
	 * @param int    $next_at    Unix timestamp of next attempt.
	 *
	 * @return void
	 */
	public function mark_retrying( int $job_id, int $attempts, string $error, int $next_at ): void;

	/**
	 * Mark a job as permanently failed.
	 *
	 * @param int    $job_id   Job id.
	 * @param int    $attempts Attempts so far.
	 * @param string $error    Last error.
	 *
	 * @return void
	 */
	public function mark_failed( int $job_id, int $attempts, string $error ): void;
}
