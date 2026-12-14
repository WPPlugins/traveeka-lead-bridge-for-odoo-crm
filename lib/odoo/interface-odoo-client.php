<?php
/**
 * Odoo client contract.
 *
 * @package Traveeka\LeadBridge\Core
 */

namespace Traveeka\LeadBridge\Core\Odoo;

use Traveeka\LeadBridge\Core\Odoo_Exception;

/**
 * High level ORM operations used by the bridge.
 *
 * Implementations hide whether JSON-2 (Odoo 19+) or XML-RPC (Odoo <= 18)
 * is used on the wire.
 */
interface Odoo_Client {

	/**
	 * Search records and read fields.
	 *
	 * @param string            $model  Model name, e.g. res.partner.
	 * @param array<int, mixed> $domain Odoo domain.
	 * @param string[]          $fields Field names to read.
	 * @param int               $limit  Max records (0 = no limit).
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws Odoo_Exception On error.
	 */
	public function search_read( string $model, array $domain, array $fields, int $limit = 0 ): array;

	/**
	 * Count records matching a domain.
	 *
	 * @param string            $model  Model name.
	 * @param array<int, mixed> $domain Odoo domain.
	 *
	 * @return int
	 *
	 * @throws Odoo_Exception On error.
	 */
	public function search_count( string $model, array $domain ): int;

	/**
	 * Create one record.
	 *
	 * @param string               $model Model name.
	 * @param array<string, mixed> $vals  Field values.
	 *
	 * @return int New record id.
	 *
	 * @throws Odoo_Exception On error.
	 */
	public function create( string $model, array $vals ): int;

	/**
	 * Protocol identifier, see Connection_Config::PROTOCOL_*.
	 *
	 * @return string
	 */
	public function get_protocol(): string;
}
