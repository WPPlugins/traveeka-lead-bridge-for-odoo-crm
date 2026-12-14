<?php
/**
 * Processes queued jobs.
 *
 * @package Traveeka\LeadBridge\Core
 */

namespace Traveeka\LeadBridge\Core\Queue;

use Traveeka\LeadBridge\Core\Odoo_Exception;
use Traveeka\LeadBridge\Core\Submit_Result;
use Traveeka\LeadBridge\Core\Uncertain_Lead_Exception;

/**
 * Loads a job, sends it and records the outcome (with backoff on failure).
 */
final class Job_Processor {

	/**
	 * Sender callable: fn( Lead_Data ): Submit_Result.
	 *
	 * @var callable
	 */
	private $sender;

	/**
	 * Clock callable: fn(): int.
	 *
	 * @var callable
	 */
	private $clock;

	/**
	 * Constructor.
	 *
	 * @param Job_Store     $store  Store.
	 * @param Queue         $queue  Queue for retries.
	 * @param Retry_Policy  $policy Backoff policy.
	 * @param callable      $sender fn( Lead_Data ): Submit_Result. A callable so the
	 *                              Odoo client is only built when a job actually runs.
	 * @param callable|null $clock  fn(): int, defaults to time().
	 */
	public function __construct(
		private readonly Job_Store $store,
		private readonly Queue $queue,
		private readonly Retry_Policy $policy,
		callable $sender,
		?callable $clock = null
	) {
		$this->sender = $sender;
		$this->clock  = $clock ?? 'time';
	}

	/**
	 * Process one job. The queue can start the same job twice at the same time;
	 * only one of them may send it, or Odoo gets two leads.
	 *
	 * @param int $job_id Job id.
	 *
	 * @return string Resulting status (Job_Store::STATUS_*), or "" when the job was skipped.
	 */
	public function process( int $job_id ): string {
		if ( ! $this->store->lock( $job_id ) ) {
			return '';
		}
		try {
			return $this->send( $job_id );
		} finally {
			$this->store->unlock( $job_id );
		}
	}

	/**
	 * Send one job and record the outcome.
	 *
	 * @param int $job_id Job id.
	 *
	 * @return string See process().
	 */
	private function send( int $job_id ): string {
		$job = $this->store->get_job( $job_id );
		if ( null === $job || Job_Store::STATUS_SUCCESS === $job->status ) {
			return '';
		}

		$attempts  = $job->attempts + 1;
		$min_delay = 0;

		try {
			$result = ( $this->sender )( $job->data );
			if ( $result instanceof Submit_Result ) {
				$this->store->mark_success( $job_id, $attempts, $result );
				return Job_Store::STATUS_SUCCESS;
			}
			$retryable = false;
			$message   = 'Sender returned no result.';
		} catch ( Odoo_Exception $e ) {
			$retryable = $e->is_retryable();
			$min_delay = $e instanceof Uncertain_Lead_Exception ? Uncertain_Lead_Exception::RETRY_DELAY : 0;
			$message   = $e->getMessage();
		} catch ( \Throwable $e ) {
			$retryable = false;
			$message   = get_class( $e ) . ': ' . $e->getMessage();
		}

		if ( $retryable && $this->policy->can_retry( $attempts ) ) {
			$delay = max( $min_delay, $this->policy->delay_for( $attempts ) );
			$this->store->mark_retrying( $job_id, $attempts, $message, ( $this->clock )() + $delay );
			$this->queue->enqueue( $job_id, $delay );
			return Job_Store::STATUS_RETRYING;
		}

		$this->store->mark_failed( $job_id, $attempts, $message );
		return Job_Store::STATUS_FAILED;
	}
}
