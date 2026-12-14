<?php
/**
 * HTTP response value object.
 *
 * @package Traveeka\LeadBridge\Core
 */

namespace Traveeka\LeadBridge\Core;

/**
 * Immutable HTTP response.
 */
final class Http_Response {

	/**
	 * Constructor.
	 *
	 * @param int    $status HTTP status code.
	 * @param string $body   Raw response body.
	 */
	public function __construct(
		public readonly int $status,
		public readonly string $body
	) {
	}

	/**
	 * Whether the status code is 2xx.
	 *
	 * @return bool
	 */
	public function is_success(): bool {
		return $this->status >= 200 && $this->status < 300;
	}
}
