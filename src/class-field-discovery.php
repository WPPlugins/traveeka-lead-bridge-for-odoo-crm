<?php
/**
 * Remembers which fields a form submits.
 *
 * @package Traveeka\LeadBridge\WP
 */

namespace Traveeka\LeadBridge\WP;

use Traveeka\LeadBridge\Core\Form_Submission;

defined( 'ABSPATH' ) || exit;

/**
 * Stores field keys + labels (never values) per form so the mapping screen can
 * offer them even when a form plugin cannot list its fields up front.
 */
final class Field_Discovery {

	public const OPTION = 'lead_bridge_odoo_seen_fields';

	/**
	 * Max number of forms remembered.
	 */
	private const MAX_FORMS = 200;

	/**
	 * Record a submission's field structure.
	 *
	 * @param Form_Submission $submission Submission.
	 *
	 * @return void
	 */
	public static function remember( Form_Submission $submission ): void {
		$all = self::all();
		$key = $submission->form_key();

		$fields = array();
		foreach ( array_keys( $submission->fields ) as $field_key ) {
			$fields[ (string) $field_key ] = $submission->label( (string) $field_key );
		}

		$entry = array(
			'source' => $submission->source,
			'id'     => $submission->form_id,
			'title'  => $submission->form_title,
			'fields' => $fields,
		);

		if ( isset( $all[ $key ] ) && $all[ $key ] === $entry ) {
			return;
		}

		unset( $all[ $key ] );
		$all[ $key ] = $entry;
		if ( count( $all ) > self::MAX_FORMS ) {
			$all = array_slice( $all, -self::MAX_FORMS, null, true );
		}

		update_option( self::OPTION, $all, false );
	}

	/**
	 * All remembered forms.
	 *
	 * @return array<string, array{source: string, id: string, title: string, fields: array<string, string>}>
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * Remembered forms of one integration.
	 *
	 * @param string $source Integration id.
	 *
	 * @return array<string, string> Form id => title.
	 */
	public static function forms_for( string $source ): array {
		$forms = array();
		foreach ( self::all() as $entry ) {
			if ( ( $entry['source'] ?? '' ) === $source ) {
				$forms[ (string) $entry['id'] ] = (string) $entry['title'];
			}
		}
		return $forms;
	}

	/**
	 * Remembered fields of one form.
	 *
	 * @param string $form_key Form key.
	 *
	 * @return array<string, string>
	 */
	public static function fields_for( string $form_key ): array {
		$all = self::all();
		return isset( $all[ $form_key ]['fields'] ) && is_array( $all[ $form_key ]['fields'] ) ? $all[ $form_key ]['fields'] : array();
	}
}
