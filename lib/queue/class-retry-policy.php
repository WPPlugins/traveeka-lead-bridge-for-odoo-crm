<?php
/**
 * Exponential backoff policy.
 *
 * @package Traveeka\LeadBridge\Core
 */

namespace Traveeka\LeadBridge\Core\Queue;

/**
 * Delay = base * 2^(attempt-1), capped, with optional +/- jitter.
 */
final class Retry_Policy {

	/**
	 * Constructor.
	 *
	 * @param int   $max_attempts Total attempts including the first one.
	 * @param int   $base_delay   Delay after the first failure, in seconds.
	 * @param int   $max_delay    Upper bound for a single delay, in seconds.
	 * @param float $jitter       Relative jitter (0.2 = +/-20%).
	 */
	public function __construct(
		public readonly int $max_attempts = 10,
		public readonly int $base_delay = 60,
		public readonly int $max_delay = 21600,
		public readonly float $jitter = 0.2
	) {
	}

	/**
	 * Whether another attempt is allowed after $attempts attempts.
	 *
	 * @param int $attempts Attempts made so far.
	 *
	 * @return bool
	 */
	public function can_retry( int $attempts ): bool {
		return $attempts < $this->max_attempts;
	}

	/**
	 * Delay before the next attempt.
	 *
	 * @param int $attempts Attempts made so far (>= 1).
	 *
	 * @return int Seconds.
	 */
	public function delay_for( int $attempts ): int {
		$exponent = max( 0, min( 30, $attempts - 1 ) );
		$delay    = (int) min( $this->max_delay, $this->base_delay * ( 2 ** $exponent ) );

		if ( $this->jitter > 0 ) {
			$spread = (int) round( $delay * $this->jitter );
			if ( $spread > 0 ) {
				$delay += random_int( -$spread, $spread );
			}
		}

		return max( 1, $delay );
	}
}
