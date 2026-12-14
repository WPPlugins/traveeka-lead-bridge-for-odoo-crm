<?php
/**
 * Base exception for Odoo errors.
 *
 * @package Traveeka\LeadBridge\Core
 */

namespace Traveeka\LeadBridge\Core;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CMS-agnostic library: exception messages are never echoed here; the WordPress adapter escapes them on output (esc_html in the log screen and admin notices).

/**
 * Raised when Odoo returns an error or cannot be reached.
 *
 * The "retryable" flag tells the queue whether a later attempt may succeed
 * (network trouble, 5xx, rate limiting) or not (validation, access rights).
 */
class Odoo_Exception extends \RuntimeException {

	/**
	 * Constructor.
	 *
	 * @param string          $message    Human readable message.
	 * @param bool            $retryable  Whether a retry might succeed.
	 * @param int             $http_code  HTTP status code if known, 0 otherwise.
	 * @param string          $odoo_error Odoo exception class name if known.
	 * @param \Throwable|null $previous   Previous exception.
	 */
	public function __construct(
		string $message,
		private readonly bool $retryable = false,
		private readonly int $http_code = 0,
		private readonly string $odoo_error = '',
		?\Throwable $previous = null
	) {
		parent::__construct( $message, $http_code, $previous );
	}

	/**
	 * Whether a later attempt might succeed.
	 *
	 * @return bool
	 */
	public function is_retryable(): bool {
		return $this->retryable;
	}

	/**
	 * HTTP status code (0 when not applicable).
	 *
	 * @return int
	 */
	public function get_http_code(): int {
		return $this->http_code;
	}

	/**
	 * Odoo exception name, e.g. "odoo.exceptions.AccessError".
	 *
	 * @return string
	 */
	public function get_odoo_error(): string {
		return $this->odoo_error;
	}

	/**
	 * Decide retryability from an HTTP status code.
	 *
	 * @param int $status HTTP status.
	 *
	 * @return bool
	 */
	public static function is_retryable_status( int $status ): bool {
		return 0 === $status || 408 === $status || 425 === $status || 429 === $status || $status >= 500;
	}
}
