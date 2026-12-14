<?php
/**
 * Result of sending a lead.
 *
 * @package Traveeka\LeadBridge\Core
 */

namespace Traveeka\LeadBridge\Core;

/**
 * Ids created/linked in Odoo plus non-fatal warnings.
 */
final class Submit_Result {

	/**
	 * Constructor.
	 *
	 * @param int      $lead_id         crm.lead id.
	 * @param int      $partner_id      res.partner id (0 = none).
	 * @param bool     $partner_created Whether the partner was created now.
	 * @param string[] $warnings        Non-fatal problems.
	 */
	public function __construct(
		public readonly int $lead_id,
		public readonly int $partner_id = 0,
		public readonly bool $partner_created = false,
		public readonly array $warnings = array()
	) {
	}
}
