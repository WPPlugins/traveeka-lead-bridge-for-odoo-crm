<?php
/**
 * Uncertain lead exception.
 *
 * @package Traveeka\LeadBridge\Core
 */

namespace Traveeka\LeadBridge\Core;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CMS-agnostic library: exception messages are never echoed here; the WordPress adapter escapes them on output (esc_html in the log screen and admin notices).

/**
 * No complete answer came while creating the lead, so it may exist already. The long delay gives
 * people time to check Odoo before the next attempt creates it again.
 */
class Uncertain_Lead_Exception extends Odoo_Exception {

	/**
	 * Shortest time before the next attempt, in seconds (6 hours).
	 */
	public const RETRY_DELAY = 21600;

	/**
	 * Constructor.
	 *
	 * @param Odoo_Exception $previous Timeout.
	 */
	public function __construct( Odoo_Exception $previous ) {
		parent::__construct( 'The lead may already exist in Odoo: check this before you try again. No complete answer from Odoo: ' . $previous->getMessage(), true, $previous->get_http_code(), '', $previous );
	}
}
