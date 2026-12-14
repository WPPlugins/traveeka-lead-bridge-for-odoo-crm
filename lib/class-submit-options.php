<?php
/**
 * Options for sending a lead.
 *
 * @package Traveeka\LeadBridge\Core
 */

namespace Traveeka\LeadBridge\Core;

/**
 * Behaviour switches for Lead_Submitter.
 */
final class Submit_Options {

	/**
	 * Custom Odoo field for the gclid ("" = description only).
	 *
	 * @var string
	 */
	public readonly string $gclid_field;

	/**
	 * Constructor.
	 *
	 * @param bool   $create_partner Create a res.partner when none matches the e-mail.
	 * @param string $lead_type      "lead" or "opportunity".
	 * @param string $gclid_field    Custom field name, e.g. x_gclid.
	 * @param bool   $resolve_utm    Link utm.source/medium/campaign records.
	 * @param int    $team_id        Sales team id (0 = Odoo default).
	 */
	public function __construct(
		public readonly bool $create_partner = true,
		public readonly string $lead_type = 'lead',
		string $gclid_field = '',
		public readonly bool $resolve_utm = true,
		public readonly int $team_id = 0
	) {
		$this->gclid_field = preg_match( '/^x_[a-z0-9_]+$/', $gclid_field ) ? $gclid_field : '';
	}
}
