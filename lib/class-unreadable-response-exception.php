<?php
/**
 * Unreadable response exception.
 *
 * @package Traveeka\LeadBridge\Core
 */

namespace Traveeka\LeadBridge\Core;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CMS-agnostic library: exception messages are never echoed here; the WordPress adapter escapes them on output (esc_html in the log screen and admin notices).

/**
 * The server reported success, but the answer cannot be read. A lookup can be
 * repeated. A create cannot: the record may exist already.
 */
class Unreadable_Response_Exception extends Odoo_Exception {

	/**
	 * Constructor.
	 *
	 * @param string $message   Message.
	 * @param int    $http_code HTTP status code if known, 0 otherwise.
	 */
	public function __construct( string $message, int $http_code = 0 ) {
		parent::__construct( $message, true, $http_code );
	}
}
