<?php
/**
 * Lead payload.
 *
 * @package Traveeka\LeadBridge\Core
 */

namespace Traveeka\LeadBridge\Core;

/**
 * Serializable lead payload as stored in the queue/log.
 */
final class Lead_Data {

	/**
	 * Constructor.
	 *
	 * @param array<string, string> $lead        crm.lead values (only Field_Mapping::LEAD_FIELDS).
	 * @param Attribution           $attribution Attribution data.
	 * @param string                $form_key    Origin form key.
	 */
	public function __construct(
		public readonly array $lead,
		public readonly Attribution $attribution,
		public readonly string $form_key = ''
	) {
	}

	/**
	 * Lead value or empty string.
	 *
	 * @param string $field Field.
	 *
	 * @return string
	 */
	public function get( string $field ): string {
		return $this->lead[ $field ] ?? '';
	}

	/**
	 * Export for storage.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'version'     => 1,
			'form_key'    => $this->form_key,
			'lead'        => $this->lead,
			'attribution' => $this->attribution->to_array(),
		);
	}

	/**
	 * Restore from storage.
	 *
	 * @param array<string, mixed> $data Stored data.
	 *
	 * @return self
	 */
	public static function from_array( array $data ): self {
		$lead = array();
		if ( isset( $data['lead'] ) && is_array( $data['lead'] ) ) {
			foreach ( $data['lead'] as $key => $value ) {
				if ( is_scalar( $value ) ) {
					$lead[ (string) $key ] = (string) $value;
				}
			}
		}

		return new self(
			$lead,
			new Attribution( isset( $data['attribution'] ) && is_array( $data['attribution'] ) ? $data['attribution'] : array() ),
			isset( $data['form_key'] ) ? (string) $data['form_key'] : ''
		);
	}
}
