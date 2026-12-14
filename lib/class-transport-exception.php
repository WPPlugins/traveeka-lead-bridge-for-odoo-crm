<?php
/**
 * Transport level failure.
 *
 * @package Traveeka\LeadBridge\Core
 */

namespace Traveeka\LeadBridge\Core;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CMS-agnostic library: exception messages are never echoed here; the WordPress adapter escapes them on output (esc_html in the log screen and admin notices).

/**
 * Network/transport failure: always retryable.
 */
class Transport_Exception extends Odoo_Exception {

	/**
	 * Constructor.
	 *
	 * @param string          $message  Message.
	 * @param \Throwable|null $previous Previous exception.
	 */
	public function __construct( string $message, ?\Throwable $previous = null ) {
		parent::__construct( $message, true, 0, '', $previous );
	}
}
