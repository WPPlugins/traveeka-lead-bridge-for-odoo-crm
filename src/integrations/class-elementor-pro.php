<?php
/**
 * Elementor Pro Forms adapter.
 *
 * @package Traveeka\LeadBridge\WP
 */

namespace Traveeka\LeadBridge\WP\Integrations;

use Traveeka\LeadBridge\Core\Form_Submission;
use Traveeka\LeadBridge\Core\Mapping\Sensitive_Fields;
use Traveeka\LeadBridge\WP\Field_Discovery;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Elementor stores widgets in post meta JSON; there is no API to list form widgets. Results are cached in a transient.

/**
 * Listens to elementor_pro/forms/new_record. Elementor forms are widgets inside
 * pages, identified by their element id; they are discovered by scanning
 * Elementor page data and from earlier submissions.
 */
final class Elementor_Pro implements Form_Integration {

	private const CACHE = 'lead_bridge_odoo_elementor_forms';

	/**
	 * Field types without a submitted value.
	 */
	private const SKIP_TYPES = array( 'html', 'step', 'recaptcha', 'recaptcha_v3', 'honeypot' );

	/**
	 * Implements the interface method of the same name.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'elementor';
	}

	/**
	 * Implements the interface method of the same name.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return 'Elementor Pro Forms';
	}

	/**
	 * Implements the interface method of the same name.
	 *
	 * @return bool
	 */
	public function is_available(): bool {
		return defined( 'ELEMENTOR_PRO_VERSION' );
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
			'elementor_pro/forms/new_record',
			function ( $record ) use ( $handler ) {
				if ( ! is_object( $record ) || ! method_exists( $record, 'get' ) ) {
					return;
				}

				$values = array();
				$labels = array();
				foreach ( (array) $record->get( 'fields' ) as $key => $field ) {
					if ( ! is_array( $field ) || $this->is_skipped( (string) ( $field['type'] ?? '' ) ) ) {
						continue;
					}
					$key            = (string) ( $field['id'] ?? $key );
					$values[ $key ] = $field['raw_value'] ?? $field['value'] ?? '';
					$labels[ $key ] = '' !== (string) ( $field['title'] ?? '' ) ? (string) $field['title'] : $key;
				}

				$meta = (array) $record->get( 'meta' );

				$handler(
					new Form_Submission(
						$this->get_id(),
						(string) $record->get_form_settings( 'id' ),
						(string) $record->get_form_settings( 'form_name' ),
						$values,
						$labels,
						(string) ( $meta['page_url']['value'] ?? '' )
					)
				);
			},
			10,
			1
		);
	}

	/**
	 * Implements the interface method of the same name.
	 *
	 * @return array
	 */
	public function get_forms(): array {
		$forms = array();
		foreach ( $this->scan() as $id => $form ) {
			$forms[ $id ] = $form['title'];
		}
		return $forms + Field_Discovery::forms_for( $this->get_id() );
	}

	/**
	 * Implements the interface method of the same name.
	 *
	 * @param string $form_id Form id.
	 *
	 * @return array
	 */
	public function get_fields( string $form_id ): array {
		$scanned = $this->scan();
		return $scanned[ $form_id ]['fields'] ?? array();
	}

	/**
	 * Whether fields of this type are ignored (no value, or a password).
	 *
	 * @param string $type Field type.
	 *
	 * @return bool
	 */
	private function is_skipped( string $type ): bool {
		return in_array( $type, self::SKIP_TYPES, true ) || Sensitive_Fields::is_sensitive( $type );
	}

	/**
	 * Find form widgets in Elementor page data.
	 *
	 * @return array<string, array{title: string, fields: array<string, string>}>
	 */
	private function scan(): array {
		$cached = get_transient( self::CACHE );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT pm.post_id, pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND pm.meta_value LIKE %s AND p.post_status IN ('publish', 'private', 'draft') LIMIT 200",
				'_elementor_data',
				'%' . $wpdb->esc_like( '"widgetType":"form"' ) . '%'
			)
		);

		$forms = array();
		foreach ( (array) $rows as $row ) {
			$data = json_decode( (string) $row->meta_value, true );
			if ( is_array( $data ) ) {
				$this->collect( $data, $forms, (int) $row->post_id );
			}
		}

		set_transient( self::CACHE, $forms, 10 * MINUTE_IN_SECONDS );
		return $forms;
	}

	/**
	 * Recursively collect form widgets.
	 *
	 * @param array<int|string, mixed>                                           $elements Elements.
	 * @param array<string, array{title: string, fields: array<string, string>}> $forms    Collected forms.
	 * @param int                                                                $post_id  Post id.
	 *
	 * @return void
	 */
	private function collect( array $elements, array &$forms, int $post_id ): void {
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}
			if ( 'form' === ( $element['widgetType'] ?? '' ) && isset( $element['id'] ) ) {
				$settings = (array) ( $element['settings'] ?? array() );
				$fields   = array();
				foreach ( (array) ( $settings['form_fields'] ?? array() ) as $field ) {
					$key = (string) ( $field['custom_id'] ?? '' );
					if ( '' === $key || $this->is_skipped( (string) ( $field['field_type'] ?? 'text' ) ) ) {
						continue;
					}
					$label          = (string) ( $field['field_label'] ?? '' );
					$fields[ $key ] = '' !== $label ? $label : $key;
				}
				$name = (string) ( $settings['form_name'] ?? '' );

				$forms[ (string) $element['id'] ] = array(
					'title'  => ( '' !== $name ? $name : 'Form' ) . ' — ' . get_the_title( $post_id ),
					'fields' => $fields,
				);
			}
			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$this->collect( $element['elements'], $forms, $post_id );
			}
		}
	}
}
