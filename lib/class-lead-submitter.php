<?php
/**
 * Sends a lead to Odoo.
 *
 * @package Traveeka\LeadBridge\Core
 */

namespace Traveeka\LeadBridge\Core;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CMS-agnostic library: exception messages are never echoed here; the WordPress adapter escapes them on output (esc_html in the log screen and admin notices).

use Traveeka\LeadBridge\Core\Odoo\Odoo_Client;

/**
 * Partner de-duplication, UTM resolution and crm.lead creation.
 */
final class Lead_Submitter {

	/**
	 * UTM attribution key => [crm.lead field, utm model].
	 */
	private const UTM_FIELDS = array(
		'utm_source'   => array( 'source_id', 'utm.source' ),
		'utm_medium'   => array( 'medium_id', 'utm.medium' ),
		'utm_campaign' => array( 'campaign_id', 'utm.campaign' ),
	);

	/**
	 * Constructor.
	 *
	 * @param Odoo_Client    $client  Odoo client.
	 * @param Submit_Options $options Options.
	 */
	public function __construct(
		private readonly Odoo_Client $client,
		private readonly Submit_Options $options = new Submit_Options()
	) {
	}

	/**
	 * Send the lead.
	 *
	 * @param Lead_Data $data Payload.
	 *
	 * @return Submit_Result
	 *
	 * @throws Odoo_Exception When the lead cannot be created.
	 * @throws Uncertain_Lead_Exception When no complete answer came while creating the lead.
	 */
	public function submit( Lead_Data $data ): Submit_Result {
		$warnings = array();
		$vals     = array();

		foreach ( $data->lead as $field => $value ) {
			if ( '' !== $value ) {
				$vals[ $field ] = $value;
			}
		}
		$vals['type'] = 'opportunity' === $this->options->lead_type ? 'opportunity' : 'lead';
		if ( $this->options->team_id > 0 ) {
			$vals['team_id'] = $this->options->team_id;
		}

		// Partner de-duplication on e-mail.
		$partner_id      = 0;
		$partner_created = false;
		$email           = $data->get( 'email_from' );
		if ( '' !== $email ) {
			$partner    = $this->find_partner( $email );
			$partner_id = $partner['id'];
			if ( 0 === $partner_id && $this->options->create_partner ) {
				$partner_id      = $this->create_partner( $data );
				$partner_created = true;
			}
			if ( $partner_id > 0 ) {
				$vals['partner_id'] = $partner_id;
			}

			// Odoo copies the phone of a lead to its contact. Anyone who knows the e-mail address could
			// change the number that way, so a different number only goes into the notes.
			if ( isset( $vals['phone'] ) && '' !== $partner['phone'] && $vals['phone'] !== $partner['phone'] ) {
				$vals['description'] = trim( ( $vals['description'] ?? '' ) . "\n\n" . 'Phone (from form): ' . $vals['phone'] );
				unset( $vals['phone'] );
			}
		}

		// UTM attribution.
		$attribution = $data->attribution;
		$unresolved  = array();
		foreach ( self::UTM_FIELDS as $key => [ $lead_field, $model ] ) {
			$name = $attribution->get( $key );
			if ( '' === $name ) {
				continue;
			}
			if ( ! $this->options->resolve_utm ) {
				$unresolved[] = $key;
				continue;
			}
			try {
				$vals[ $lead_field ] = $this->resolve_utm( $model, $name );
			} catch ( Odoo_Exception $e ) {
				if ( $e->is_retryable() ) {
					throw $e;
				}
				$unresolved[] = $key;
				$warnings[]   = sprintf( 'Could not link %s "%s": %s', $model, $name, $e->getMessage() );
			}
		}

		$gclid = $attribution->get( 'gclid' );
		if ( '' !== $gclid && '' !== $this->options->gclid_field ) {
			$vals[ $this->options->gclid_field ] = $gclid;
		}

		$block = $this->attribution_block( $attribution, $unresolved );
		if ( '' !== $block ) {
			$vals['description'] = trim( ( $vals['description'] ?? '' ) . "\n\n" . $block );
		}

		if ( isset( $vals['description'] ) ) {
			$vals['description'] = self::text_to_html( $vals['description'] );
		}

		try {
			$lead_id = $this->client->create( 'crm.lead', $vals );
		} catch ( Unreadable_Response_Exception $e ) {
			// Odoo has probably created the lead. An automatic retry would create it again.
			throw new Odoo_Exception( 'The lead may already exist in Odoo: check this before you try again. Odoo reported success, but its answer could not be read: ' . $e->getMessage(), false, $e->get_http_code(), '', $e );
		} catch ( Odoo_Exception $e ) {
			// HTTP 504 is a timeout of a proxy in front of Odoo.
			if ( $e instanceof Timeout_Exception || 504 === $e->get_http_code() ) {
				throw new Uncertain_Lead_Exception( $e );
			}
			throw $e;
		}

		return new Submit_Result( $lead_id, $partner_id, $partner_created, $warnings );
	}

	/**
	 * Find an existing partner by e-mail (case-insensitive, exact).
	 *
	 * @param string $email E-mail.
	 *
	 * @return array{id: int, phone: string} Id is 0 when there is no such partner.
	 */
	private function find_partner( string $email ): array {
		$rows = $this->client->search_read(
			'res.partner',
			array( array( 'email', '=ilike', self::escape_like( $email ) ) ),
			array( 'id', 'phone' ),
			1
		);

		// Odoo returns false for an empty field.
		return array(
			'id'    => (int) ( $rows[0]['id'] ?? 0 ),
			'phone' => trim( (string) ( $rows[0]['phone'] ?? '' ) ),
		);
	}

	/**
	 * Create a partner from the lead data.
	 *
	 * @param Lead_Data $data Payload.
	 *
	 * @return int
	 *
	 * @throws Odoo_Exception When the partner cannot be created.
	 */
	private function create_partner( Lead_Data $data ): int {
		$name = $data->get( 'contact_name' );
		if ( '' === $name ) {
			$name = '' !== $data->get( 'partner_name' ) ? $data->get( 'partner_name' ) : $data->get( 'email_from' );
		}

		$vals = array(
			'name'  => $name,
			'email' => $data->get( 'email_from' ),
		);
		if ( '' !== $data->get( 'phone' ) ) {
			$vals['phone'] = $data->get( 'phone' );
		}
		if ( '' !== $data->get( 'partner_name' ) && '' !== $data->get( 'contact_name' ) ) {
			$vals['company_name'] = $data->get( 'partner_name' );
		}

		try {
			return $this->client->create( 'res.partner', $vals );
		} catch ( Odoo_Exception $e ) {
			// Odoo 20 removed res.partner.company_name. Its replacement (parent_name) would create a
			// company record for every submission, so the company name then only stays on the lead.
			if ( ! isset( $vals['company_name'] ) || ! str_contains( $e->getMessage(), "Invalid field 'company_name'" ) ) {
				throw $e;
			}
			unset( $vals['company_name'] );
			return $this->client->create( 'res.partner', $vals );
		}
	}

	/**
	 * Find or create a utm.* record by name.
	 *
	 * @param string $model utm.source|utm.medium|utm.campaign.
	 * @param string $name  Name.
	 *
	 * @return int
	 */
	private function resolve_utm( string $model, string $name ): int {
		$rows = $this->client->search_read( $model, array( array( 'name', '=ilike', self::escape_like( $name ) ) ), array( 'id' ), 1 );
		if ( isset( $rows[0]['id'] ) ) {
			return (int) $rows[0]['id'];
		}
		return $this->client->create( $model, array( 'name' => $name ) );
	}

	/**
	 * Human readable attribution summary for the description.
	 *
	 * @param Attribution $attribution Attribution.
	 * @param string[]    $unresolved  UTM keys that could not be linked.
	 *
	 * @return string
	 */
	private function attribution_block( Attribution $attribution, array $unresolved ): string {
		$lines = array();
		foreach ( Attribution::KEYS as $key ) {
			$value = $attribution->get( $key );
			if ( '' === $value ) {
				continue;
			}
			// Linked UTM records are visible in Odoo already.
			if ( isset( self::UTM_FIELDS[ $key ] ) && ! in_array( $key, $unresolved, true ) ) {
				continue;
			}
			$lines[] = $key . ': ' . $value;
		}

		return array() === $lines ? '' : "Attribution:\n" . implode( "\n", $lines );
	}

	/**
	 * Convert plain text to HTML: crm.lead.description is an HTML field since
	 * Odoo 15, so unescaped text loses its line breaks and anything tag-like.
	 *
	 * @param string $text Plain text.
	 *
	 * @return string
	 */
	public static function text_to_html( string $text ): string {
		$text = trim( str_replace( array( "\r\n", "\r" ), "\n", $text ) );
		if ( '' === $text ) {
			return '';
		}

		$html       = '';
		$paragraphs = explode( "\n\n", (string) preg_replace( '/\n{3,}/', "\n\n", $text ) );
		foreach ( $paragraphs as $paragraph ) {
			$html .= '<p>' . str_replace( "\n", '<br>', htmlspecialchars( $paragraph, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8' ) ) . '</p>';
		}

		return $html;
	}

	/**
	 * Escape LIKE wildcards so =ilike behaves as a case-insensitive equality.
	 *
	 * @param string $value Value.
	 *
	 * @return string
	 */
	public static function escape_like( string $value ): string {
		return str_replace( array( '\\', '%', '_' ), array( '\\\\', '\\%', '\\_' ), $value );
	}
}
