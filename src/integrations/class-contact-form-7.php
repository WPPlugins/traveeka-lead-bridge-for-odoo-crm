<?php
/**
 * Contact Form 7 adapter.
 *
 * @package Traveeka\LeadBridge\WP
 */

namespace Traveeka\LeadBridge\WP\Integrations;

use Traveeka\LeadBridge\Core\Form_Submission;
use Traveeka\LeadBridge\Core\Mapping\Sensitive_Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Listens to wpcf7_submit; only successful (mail sent/failed) submissions are
 * forwarded, spam and validation errors are ignored.
 */
final class Contact_Form_7 implements Form_Integration {

	/**
	 * Tag types without a value worth sending.
	 */
	private const SKIP_TYPES = array( 'submit', 'quiz', 'captchac', 'captchar' );

	/**
	 * Implements the interface method of the same name.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'cf7';
	}

	/**
	 * Implements the interface method of the same name.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return 'Contact Form 7';
	}

	/**
	 * Implements the interface method of the same name.
	 *
	 * @return bool
	 */
	public function is_available(): bool {
		return defined( 'WPCF7_VERSION' ) && class_exists( '\WPCF7_ContactForm' );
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
			'wpcf7_submit',
			function ( $contact_form, $result ) use ( $handler ) {
				$status = is_array( $result ) ? ( $result['status'] ?? '' ) : '';
				if ( ! in_array( $status, array( 'mail_sent', 'mail_failed' ), true ) || ! class_exists( '\WPCF7_Submission' ) ) {
					return;
				}

				$submission = \WPCF7_Submission::get_instance();
				if ( ! $submission ) {
					return;
				}

				// The posted data holds every POST key the visitor sent; only use the form's own fields.
				$posted = (array) $submission->get_posted_data();
				$fields = array();
				foreach ( array_keys( $this->describe_fields( $contact_form ) ) as $key ) {
					if ( isset( $posted[ $key ] ) ) {
						$fields[ (string) $key ] = $posted[ $key ];
					}
				}

				$handler(
					new Form_Submission(
						$this->get_id(),
						(string) $contact_form->id(),
						(string) $contact_form->title(),
						$fields,
						array(),
						(string) $submission->get_meta( 'url' )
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
		foreach ( \WPCF7_ContactForm::find( array( 'posts_per_page' => 100 ) ) as $form ) {
			$forms[ (string) $form->id() ] = (string) $form->title();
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
		$form = \WPCF7_ContactForm::get_instance( (int) $form_id );
		return $form ? $this->describe_fields( $form ) : array();
	}

	/**
	 * Field names and labels of a form, without password fields.
	 *
	 * Contact Form 7 has no password tag of its own, but add-ons register one.
	 *
	 * @param \WPCF7_ContactForm $form Form.
	 *
	 * @return array<string, string>
	 */
	private function describe_fields( $form ): array {
		$fields    = array();
		$sensitive = array();
		foreach ( $form->scan_form_tags() as $tag ) {
			if ( '' === (string) $tag->name || in_array( $tag->basetype, self::SKIP_TYPES, true ) ) {
				continue;
			}
			if ( Sensitive_Fields::is_sensitive( (string) $tag->basetype ) ) {
				$sensitive[ (string) $tag->name ] = true;
				continue;
			}
			$fields[ (string) $tag->name ] = (string) $tag->name . ' [' . $tag->basetype . ']';
		}
		return array_diff_key( $fields, $sensitive );
	}
}
