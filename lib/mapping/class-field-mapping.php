<?php
/**
 * Per-form field mapping.
 *
 * @package Traveeka\LeadBridge\Core
 */

namespace Traveeka\LeadBridge\Core\Mapping;

/**
 * Maps crm.lead fields to one or more form field keys.
 */
final class Field_Mapping {

	/**
	 * Supported crm.lead target fields.
	 */
	public const LEAD_FIELDS = array( 'name', 'contact_name', 'email_from', 'phone', 'description', 'partner_name' );

	/**
	 * Map of lead field => list of form field keys.
	 *
	 * @var array<string, string[]>
	 */
	public readonly array $map;

	/**
	 * Constructor.
	 *
	 * @param bool                           $enabled         Whether submissions of this form are sent.
	 * @param array<string, string[]|string> $map             Lead field => form key(s).
	 * @param bool                           $append_unmapped Append all unmapped fields to the description.
	 */
	public function __construct(
		public readonly bool $enabled,
		array $map,
		public readonly bool $append_unmapped = true
	) {
		$clean = array();
		foreach ( self::LEAD_FIELDS as $field ) {
			if ( ! isset( $map[ $field ] ) ) {
				continue;
			}
			$keys = array_values(
				array_filter(
					array_map( 'strval', (array) $map[ $field ] ),
					static fn( string $k ): bool => '' !== trim( $k )
				)
			);
			if ( array() !== $keys ) {
				$clean[ $field ] = $keys;
			}
		}
		$this->map = $clean;
	}

	/**
	 * Restore from storage.
	 *
	 * @param array<string, mixed> $data Stored data.
	 *
	 * @return self
	 */
	public static function from_array( array $data ): self {
		return new self(
			! empty( $data['enabled'] ),
			isset( $data['map'] ) && is_array( $data['map'] ) ? $data['map'] : array(),
			! isset( $data['append_unmapped'] ) || (bool) $data['append_unmapped']
		);
	}

	/**
	 * Export for storage.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'enabled'         => $this->enabled,
			'map'             => $this->map,
			'append_unmapped' => $this->append_unmapped,
		);
	}

	/**
	 * Form keys mapped to a lead field.
	 *
	 * @param string $lead_field Lead field.
	 *
	 * @return string[]
	 */
	public function keys_for( string $lead_field ): array {
		return $this->map[ $lead_field ] ?? array();
	}

	/**
	 * All form keys used by the mapping.
	 *
	 * @return string[]
	 */
	public function mapped_keys(): array {
		$all = array();
		foreach ( $this->map as $keys ) {
			$all = array_merge( $all, $keys );
		}
		return array_values( array_unique( $all ) );
	}

	/**
	 * Whether at least an e-mail or phone is mapped (Odoo needs a way to reach the lead).
	 *
	 * @return bool
	 */
	public function is_usable(): bool {
		return $this->enabled && ( isset( $this->map['email_from'] ) || isset( $this->map['phone'] ) );
	}
}
