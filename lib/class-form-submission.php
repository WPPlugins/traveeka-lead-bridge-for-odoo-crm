<?php
/**
 * Normalised form submission.
 *
 * @package Traveeka\LeadBridge\Core
 */

namespace Traveeka\LeadBridge\Core;

/**
 * A CMS/form-plugin independent representation of one submission.
 */
final class Form_Submission {

	/**
	 * Field values keyed by field key. Nested values are flattened to strings.
	 *
	 * @var array<string, string>
	 */
	public readonly array $fields;

	/**
	 * Constructor.
	 *
	 * @param string                $source     Integration id, e.g. "cf7".
	 * @param string                $form_id    Form identifier within that integration.
	 * @param string                $form_title Human readable form title.
	 * @param array<string, mixed>  $fields     Raw field values keyed by field key.
	 * @param array<string, string> $labels     Field labels keyed by field key.
	 * @param string                $page_url   URL the form was submitted from.
	 */
	public function __construct(
		public readonly string $source,
		public readonly string $form_id,
		public readonly string $form_title,
		array $fields,
		public readonly array $labels = array(),
		public readonly string $page_url = ''
	) {
		$flat = array();
		foreach ( $fields as $key => $value ) {
			$flat[ (string) $key ] = self::stringify( $value );
		}
		$this->fields = $flat;
	}

	/**
	 * Key that identifies the form across integrations.
	 *
	 * @return string
	 */
	public function form_key(): string {
		return self::make_form_key( $this->source, $this->form_id );
	}

	/**
	 * Build a form key.
	 *
	 * @param string $source  Integration id.
	 * @param string $form_id Form id.
	 *
	 * @return string
	 */
	public static function make_form_key( string $source, string $form_id ): string {
		return $source . ':' . $form_id;
	}

	/**
	 * Value of a field, or empty string.
	 *
	 * @param string $key Field key.
	 *
	 * @return string
	 */
	public function get( string $key ): string {
		return $this->fields[ $key ] ?? '';
	}

	/**
	 * Label of a field, falling back to the key.
	 *
	 * @param string $key Field key.
	 *
	 * @return string
	 */
	public function label( string $key ): string {
		return isset( $this->labels[ $key ] ) && '' !== $this->labels[ $key ] ? $this->labels[ $key ] : $key;
	}

	/**
	 * Convert any field value to a flat string.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @return string
	 */
	public static function stringify( mixed $value ): string {
		if ( is_array( $value ) ) {
			$parts = array();
			array_walk_recursive(
				$value,
				static function ( $item ) use ( &$parts ) {
					if ( is_scalar( $item ) && '' !== trim( (string) $item ) ) {
						$parts[] = trim( (string) $item );
					}
				}
			);
			return implode( ', ', $parts );
		}
		if ( is_bool( $value ) ) {
			return $value ? '1' : '0';
		}
		if ( is_scalar( $value ) ) {
			return trim( (string) $value );
		}
		return '';
	}
}
