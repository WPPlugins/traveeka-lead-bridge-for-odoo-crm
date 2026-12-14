<?php
/**
 * WPForms adapter.
 *
 * @package Traveeka\LeadBridge\WP
 */

namespace Traveeka\LeadBridge\WP\Integrations;

use Traveeka\LeadBridge\Core\Form_Submission;
use Traveeka\LeadBridge\Core\Mapping\Sensitive_Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Listens to wpforms_process_complete (fires after validation and spam checks).
 */
final class WPForms implements Form_Integration {

	/**
	 * Field types without a submitted value.
	 */
	private const SKIP_TYPES = array( 'divider', 'html', 'pagebreak', 'captcha', 'content', 'entry-preview', 'layout', 'repeater', 'internal-information' );

	/**
	 * Field types with several choices.
	 */
	private const CHOICE_TYPES = array( 'select', 'checkbox' );

	/**
	 * Implements the interface method of the same name.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'wpforms';
	}

	/**
	 * Implements the interface method of the same name.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return 'WPForms';
	}

	/**
	 * Implements the interface method of the same name.
	 *
	 * @return bool
	 */
	public function is_available(): bool {
		return function_exists( 'wpforms' ) && defined( 'WPFORMS_VERSION' );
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
			'wpforms_process_complete',
			function ( $fields, $entry, $form_data ) use ( $handler ) {
				$values = array();
				$labels = array();
				foreach ( (array) $fields as $field ) {
					if ( ! is_array( $field ) || ! isset( $field['id'] ) || $this->is_skipped( (string) ( $field['type'] ?? '' ) ) ) {
						continue;
					}
					$key            = (string) $field['id'];
					$values[ $key ] = $field['value'] ?? '';
					// WPForms puts every selected choice on its own line.
					if ( is_string( $values[ $key ] ) && in_array( $field['type'] ?? '', self::CHOICE_TYPES, true ) ) {
						$values[ $key ] = str_replace( array( "\r\n", "\n" ), ', ', trim( $values[ $key ] ) );
					}
					$labels[ $key ] = (string) ( $field['name'] ?? $key );
				}

				$handler(
					new Form_Submission(
						$this->get_id(),
						(string) ( $form_data['id'] ?? '' ),
						(string) ( $form_data['settings']['form_title'] ?? '' ),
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
		$forms = array();
		$posts = get_posts(
			array(
				'post_type'      => 'wpforms',
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		foreach ( $posts as $post ) {
			$forms[ (string) $post->ID ] = $post->post_title;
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
		$post = get_post( (int) $form_id );
		if ( ! $post || 'wpforms' !== $post->post_type ) {
			return array();
		}

		$data   = json_decode( $post->post_content, true );
		$fields = array();
		foreach ( (array) ( $data['fields'] ?? array() ) as $field ) {
			if ( ! is_array( $field ) || ! isset( $field['id'] ) || $this->is_skipped( (string) ( $field['type'] ?? '' ) ) ) {
				continue;
			}
			$fields[ (string) $field['id'] ] = (string) ( $field['label'] ?? $field['id'] ) . ' [' . ( $field['type'] ?? '' ) . ']';
		}
		return $fields;
	}

	/**
	 * Whether fields of this type are ignored (no value, or a password/payment card).
	 *
	 * @param string $type Field type.
	 *
	 * @return bool
	 */
	private function is_skipped( string $type ): bool {
		return in_array( $type, self::SKIP_TYPES, true ) || Sensitive_Fields::is_sensitive( $type );
	}
}
