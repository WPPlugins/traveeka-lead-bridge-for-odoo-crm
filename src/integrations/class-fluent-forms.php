<?php
/**
 * Fluent Forms adapter.
 *
 * @package Traveeka\LeadBridge\WP
 */

namespace Traveeka\LeadBridge\WP\Integrations;

use Traveeka\LeadBridge\Core\Form_Submission;
use Traveeka\LeadBridge\Core\Mapping\Sensitive_Fields;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only lookups in Fluent Forms' own table, admin screens only.

/**
 * Listens to fluentform/submission_inserted. Nested inputs (name, address) are
 * flattened to dotted keys such as "names.first_name".
 */
final class Fluent_Forms implements Form_Integration {

	/**
	 * Implements the interface method of the same name.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'fluentforms';
	}

	/**
	 * Implements the interface method of the same name.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return 'Fluent Forms';
	}

	/**
	 * Implements the interface method of the same name.
	 *
	 * @return bool
	 */
	public function is_available(): bool {
		return defined( 'FLUENTFORM' ) || defined( 'FLUENTFORM_VERSION' );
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
			'fluentform/submission_inserted',
			function ( $entry_id, $form_data, $form ) use ( $handler ) {
				if ( ! is_array( $form_data ) || ! is_object( $form ) ) {
					return;
				}

				$labels    = array();
				$sensitive = array();
				$this->describe_fields( (string) ( $form->form_fields ?? '' ), $labels, $sensitive );

				$values = array();
				$this->flatten( $form_data, '', $values, $sensitive, $labels );

				$handler(
					new Form_Submission(
						$this->get_id(),
						(string) ( $form->id ?? '' ),
						(string) ( $form->title ?? '' ),
						$values,
						$labels,
						(string) wp_get_referer()
					)
				);
			},
			10,
			3
		);
	}

	/**
	 * Implements the interface method of the same name.
	 *
	 * @return array
	 */
	public function get_forms(): array {
		global $wpdb;

		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT id, title FROM %i ORDER BY title ASC LIMIT 200', $wpdb->prefix . 'fluentform_forms' ) );
		$forms = array();
		foreach ( (array) $rows as $row ) {
			$forms[ (string) $row->id ] = (string) $row->title;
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
		global $wpdb;

		$json      = $wpdb->get_var( $wpdb->prepare( 'SELECT form_fields FROM %i WHERE id = %d', $wpdb->prefix . 'fluentform_forms', (int) $form_id ) );
		$labels    = array();
		$sensitive = array();
		$this->describe_fields( (string) $json, $labels, $sensitive );
		return $labels;
	}

	/**
	 * Flatten nested submission data, dropping internal keys and password fields.
	 *
	 * @param array<string, mixed>  $data      Data.
	 * @param string                $prefix    Key prefix.
	 * @param array<string, string> $out       Output.
	 * @param array<string, bool>   $sensitive Keys to drop.
	 * @param array<string, string> $labels    Labels of the usable fields.
	 *
	 * @return void
	 */
	private function flatten( array $data, string $prefix, array &$out, array $sensitive, array $labels ): void {
		foreach ( $data as $key => $value ) {
			$key = (string) $key;
			if ( '' === $prefix && ( str_starts_with( $key, '_' ) || str_starts_with( $key, '__' ) ) ) {
				continue;
			}
			$full = '' === $prefix ? $key : $prefix . '.' . $key;
			if ( isset( $sensitive[ $full ] ) ) {
				continue;
			}
			if ( is_array( $value ) && ! array_is_list( $value ) ) {
				if ( isset( $labels[ $full ] ) ) {
					// One field with an answer per row (checkable grid).
					$rows = array();
					foreach ( $value as $row => $answer ) {
						$rows[] = $row . ': ' . Form_Submission::stringify( $answer );
					}
					$out[ $full ] = implode( '; ', $rows );
					continue;
				}
				$this->flatten( $value, $full, $out, $sensitive, $labels );
				continue;
			}
			$out[ $full ] = Form_Submission::stringify( $value );
		}
	}

	/**
	 * Read labels and password fields from the form_fields JSON.
	 *
	 * @param string                $json      form_fields column.
	 * @param array<string, string> $out       Labels of the usable fields.
	 * @param array<string, bool>   $sensitive Keys of password/payment card fields.
	 *
	 * @return void
	 */
	private function describe_fields( string $json, array &$out, array &$sensitive ): void {
		$data = json_decode( $json, true );
		if ( is_array( $data ) && isset( $data['fields'] ) && is_array( $data['fields'] ) ) {
			$this->walk( $data['fields'], $out, $sensitive );
		}
	}

	/**
	 * Walk fields recursively (containers, name/address groups).
	 *
	 * @param array<int|string, mixed> $fields    Fields.
	 * @param array<string, string>    $out       Output.
	 * @param array<string, bool>      $sensitive Keys of password/payment card fields.
	 * @param string                   $prefix    Parent input name.
	 *
	 * @return void
	 */
	private function walk( array $fields, array &$out, array &$sensitive, string $prefix = '' ): void {
		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$name = (string) ( $field['attributes']['name'] ?? '' );
			$key  = '' === $prefix ? $name : $prefix . '.' . $name;

			// A group with its own name can arrive as rows without field names, so one sensitive field excludes all of it.
			$excluded = $this->is_excluded( $field );
			if ( $excluded && '' !== $name ) {
				$sensitive[ $key ] = true;
			}

			if ( isset( $field['columns'] ) && is_array( $field['columns'] ) ) {
				// The values in layout columns arrive outside the group, under their own name.
				foreach ( $field['columns'] as $column ) {
					$this->walk( (array) ( $column['fields'] ?? array() ), $out, $sensitive, $prefix );
				}
				continue;
			}

			if ( '' === $name || $excluded ) {
				continue;
			}

			if ( isset( $field['fields'] ) && is_array( $field['fields'] ) ) {
				$this->walk( $field['fields'], $out, $sensitive, $key );
				continue;
			}

			$label       = (string) ( $field['settings']['label'] ?? $field['settings']['admin_field_label'] ?? '' );
			$out[ $key ] = '' !== $label ? wp_strip_all_tags( $label ) : $key;
		}
	}

	/**
	 * Whether a field is a password or payment card field, or a group with one in it.
	 *
	 * @param mixed $field Field definition.
	 *
	 * @return bool
	 */
	private function is_excluded( mixed $field ): bool {
		if ( ! is_array( $field ) ) {
			return false;
		}
		if ( Sensitive_Fields::is_sensitive( (string) ( $field['element'] ?? '' ) ) || Sensitive_Fields::is_sensitive( (string) ( $field['attributes']['type'] ?? '' ) ) ) {
			return true;
		}

		$children = (array) ( $field['fields'] ?? array() );
		foreach ( (array) ( $field['columns'] ?? array() ) as $column ) {
			$children = array_merge( $children, array_values( (array) ( $column['fields'] ?? array() ) ) );
		}
		foreach ( $children as $child ) {
			if ( $this->is_excluded( $child ) ) {
				return true;
			}
		}
		return false;
	}
}
