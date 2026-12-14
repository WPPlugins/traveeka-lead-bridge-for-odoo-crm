<?php
/**
 * Lead as an e-mail for the alias of an Odoo sales team.
 *
 * @package Traveeka\LeadBridge\Core
 */

namespace Traveeka\LeadBridge\Core;

/**
 * Builds the subject and HTML body. Odoo uses the subject as lead title and
 * shows the body in the chatter; it does not fill in separate lead fields.
 */
final class Lead_Email {

	/**
	 * Constructor.
	 *
	 * @param Lead_Data             $data   Payload.
	 * @param array<string, string> $labels Labels for contact_name, email_from, phone and partner_name.
	 */
	public function __construct(
		private readonly Lead_Data $data,
		private readonly array $labels = array()
	) {
	}

	/**
	 * Subject on one line.
	 *
	 * @return string
	 */
	public function subject(): string {
		return self::one_line( $this->data->get( 'name' ) );
	}

	/**
	 * Sender name for the visitor, safe for use in a mail header.
	 *
	 * @return string
	 */
	public function visitor_name(): string {
		return trim( str_replace( array( '"', '<', '>', ',', ';', ':', '@', '\\' ), ' ', self::one_line( $this->data->get( 'contact_name' ) ) ) );
	}

	/**
	 * HTML body: contact details, message and attribution.
	 *
	 * @return string
	 */
	public function body(): string {
		$contact = array();
		foreach ( array( 'contact_name', 'email_from', 'phone', 'partner_name' ) as $field ) {
			$value = self::one_line( $this->data->get( $field ) );
			if ( '' !== $value ) {
				$contact[] = ( $this->labels[ $field ] ?? $field ) . ': ' . $value;
			}
		}

		$attribution = array();
		foreach ( $this->data->attribution->to_array() as $key => $value ) {
			$attribution[] = $key . ': ' . $value;
		}

		$blocks = array(
			implode( "\n", $contact ),
			$this->data->get( 'description' ),
			array() === $attribution ? '' : "Attribution:\n" . implode( "\n", $attribution ),
		);

		return Lead_Submitter::text_to_html( implode( "\n\n", array_filter( $blocks, static fn( string $block ): bool => '' !== $block ) ) );
	}

	/**
	 * Collapse whitespace and control characters (no header injection).
	 *
	 * @param string $value Value.
	 *
	 * @return string
	 */
	private static function one_line( string $value ): string {
		return trim( (string) preg_replace( '/[\x00-\x20\x7F]+/', ' ', $value ) );
	}
}
