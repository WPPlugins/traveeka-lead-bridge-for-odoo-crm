<?php
/**
 * Gravity Forms adapter.
 *
 * @package Traveeka\LeadBridge\WP
 */

namespace Traveeka\LeadBridge\WP\Integrations;

use Traveeka\LeadBridge\Core\Form_Submission;
use Traveeka\LeadBridge\Core\Mapping\Sensitive_Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Listens to gform_after_submission. Multi-input fields (name, address,
 * checkboxes) are exposed per input, e.g. "1.3" (first name) and "1.6" (last name),
 * except when Gravity Forms stores them as one value (date, time, confirmed e-mail).
 */
final class Gravity_Forms implements Form_Integration {

	/**
	 * Field types without a submitted value.
	 */
	private const SKIP_TYPES = array( 'html', 'section', 'page', 'captcha' );

	/**
	 * Implements the interface method of the same name.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'gf';
	}

	/**
	 * Implements the interface method of the same name.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return 'Gravity Forms';
	}

	/**
	 * Implements the interface method of the same name.
	 *
	 * @return bool
	 */
	public function is_available(): bool {
		return class_exists( '\GFAPI' );
	}

	/**
	 * Implements the interface method of the same name.
	 *
	 * @param callable $handler Handler.
	 *
	 * @return void
	 */
	public function register( callable $handler ): void {
		add_action(
			'gform_after_submission',
			function ( $entry, $form ) use ( $handler ) {
				if ( ! is_array( $entry ) || ! is_array( $form ) || 'spam' === ( $entry['status'] ?? '' ) ) {
					return;
				}

				$values = array();
				$labels = array();
				foreach ( (array) ( $form['fields'] ?? array() ) as $field ) {
					foreach ( $this->describe_field( $field ) as $key => $label ) {
						$values[ $key ] = $this->readable_value( $field, $entry[ $key ] ?? '' );
						$labels[ $key ] = $label;
					}
				}

				$handler(
					new Form_Submission(
						$this->get_id(),
						(string) ( $form['id'] ?? '' ),
						(string) ( $form['title'] ?? '' ),
						$values,
						$labels,
						(string) ( $entry['source_url'] ?? '' )
					)
				);
			},
			10,
			2
		);
	}

	/**
	 * Implements the interface method of the same name.
	 *
	 * @return array
	 */
	public function get_forms(): array {
		$forms = array();
		foreach ( (array) \GFAPI::get_forms() as $form ) {
			$forms[ (string) $form['id'] ] = (string) $form['title'];
		}
		return $forms;
	}

	/**
	 * Implements the interface method of the same name.
	 *
	 * @param string $form_id Form id.
	 *
	 * @return array
	 */
	public function get_fields( string $form_id ): array {
		$form = \GFAPI::get_form( (int) $form_id );
		return is_array( $form ) ? $this->describe_fields( $form ) : array();
	}

	/**
	 * Field/input keys and labels of a form.
	 *
	 * @param array<string, mixed> $form Form array.
	 *
	 * @return array<string, string>
	 */
	private function describe_fields( array $form ): array {
		$out = array();
		foreach ( (array) ( $form['fields'] ?? array() ) as $field ) {
			$out += $this->describe_field( $field );
		}
		return $out;
	}

	/**
	 * Keys and labels under which the entry holds the value(s) of one field.
	 *
	 * @param mixed $field GF_Field object or array.
	 *
	 * @return array<string, string>
	 */
	private function describe_field( mixed $field ): array {
		if ( $this->is_excluded( $field ) ) {
			return array();
		}

		$label = (string) $this->prop( $field, 'label' );
		// Null when the value is stored under the field id, although the field shows several inputs.
		$inputs = is_object( $field ) && method_exists( $field, 'get_entry_inputs' ) ? $field->get_entry_inputs() : $this->prop( $field, 'inputs' );
		if ( ! is_array( $inputs ) || array() === $inputs ) {
			return array( (string) $this->prop( $field, 'id' ) => $label );
		}

		$out = array();
		foreach ( $inputs as $input ) {
			if ( empty( $input['isHidden'] ) ) {
				$out[ (string) $input['id'] ] = $label . ' (' . ( $input['label'] ?? $input['id'] ) . ')';
			}
		}
		return $out;
	}

	/**
	 * Whether a field has no value, or one that must never be sent. A repeater
	 * is stored as one value, so one sensitive field in it excludes all of it.
	 *
	 * @param mixed $field GF_Field object or array.
	 *
	 * @return bool
	 */
	private function is_excluded( mixed $field ): bool {
		$type = (string) $this->prop( $field, 'type' );
		// A field can be displayed as another type, e.g. a post custom field.
		if ( in_array( $type, self::SKIP_TYPES, true ) || Sensitive_Fields::is_sensitive( $type ) || Sensitive_Fields::is_sensitive( (string) $this->prop( $field, 'inputType' ) ) ) {
			return true;
		}

		$children = $this->prop( $field, 'fields' );
		foreach ( is_array( $children ) ? $children : array() as $child ) {
			$child_type = (string) $this->prop( $child, 'type' );
			if ( ! in_array( $child_type, self::SKIP_TYPES, true ) && $this->is_excluded( $child ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Turn the stored value into what the visitor entered: Gravity Forms keeps
	 * lists serialised, multiple choices and files as JSON, and choices as HTML.
	 *
	 * @param mixed $field GF_Field object or array.
	 * @param mixed $value Value from the entry.
	 *
	 * @return mixed
	 */
	private function readable_value( mixed $field, mixed $value ): mixed {
		if ( ! is_string( $value ) || '' === $value ) {
			return $value;
		}

		$input_type = (string) $this->prop( $field, 'inputType' );
		$type       = '' !== $input_type ? $input_type : (string) $this->prop( $field, 'type' );

		if ( 'list' === $type ) {
			$rows = @unserialize( $value, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Format of Gravity Forms; objects are not allowed.
			return is_array( $rows ) ? $this->decode( $this->format_rows( $rows ) ) : $this->decode( $value );
		}

		if ( in_array( $type, array( 'multiselect', 'fileupload' ), true ) && str_starts_with( $value, '[' ) ) {
			$items = json_decode( $value, true );
			return is_array( $items ) ? array_map( fn( $item ) => is_string( $item ) ? $this->decode( $item ) : $item, $items ) : $value;
		}

		$choices = $this->prop( $field, 'choices' );
		return is_array( $choices ) && array() !== $choices ? $this->decode( $value ) : $value;
	}

	/**
	 * Rows of a list field as text: "a, b", or "Name: a, Number: 1; Name: b, Number: 2" with columns.
	 *
	 * @param array<mixed> $rows Rows.
	 *
	 * @return string
	 */
	private function format_rows( array $rows ): string {
		$has_columns = false;
		$out         = array();
		foreach ( $rows as $row ) {
			if ( is_array( $row ) ) {
				$has_columns = true;
				$cells       = array();
				foreach ( $row as $column => $cell ) {
					if ( is_scalar( $cell ) && '' !== trim( (string) $cell ) ) {
						$cells[] = $column . ': ' . trim( (string) $cell );
					}
				}
				$row = implode( ', ', $cells );
			}
			if ( is_scalar( $row ) && '' !== trim( (string) $row ) ) {
				$out[] = trim( (string) $row );
			}
		}
		return implode( $has_columns ? '; ' : ', ', $out );
	}

	/**
	 * Undo the HTML escaping of a stored choice. The value is escaped again for Odoo.
	 *
	 * @param string $value Value.
	 *
	 * @return string
	 */
	private function decode( string $value ): string {
		return htmlspecialchars_decode( $value, ENT_QUOTES );
	}

	/**
	 * Read a property of a field.
	 *
	 * @param mixed  $field GF_Field object or array.
	 * @param string $name  Property.
	 *
	 * @return mixed
	 */
	private function prop( mixed $field, string $name ): mixed {
		return is_object( $field ) ? ( $field->$name ?? null ) : ( $field[ $name ] ?? null );
	}
}
