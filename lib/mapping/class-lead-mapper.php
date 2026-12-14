<?php
/**
 * Mapping engine.
 *
 * @package Traveeka\LeadBridge\Core
 */

namespace Traveeka\LeadBridge\Core\Mapping;

use Traveeka\LeadBridge\Core\Attribution;
use Traveeka\LeadBridge\Core\Form_Submission;
use Traveeka\LeadBridge\Core\Lead_Data;

/**
 * Turns a form submission + mapping into a crm.lead payload.
 */
final class Lead_Mapper {

	/**
	 * Max lengths per field (Odoo char fields are unbounded, but sane caps
	 * keep spam/abuse out of the CRM).
	 */
	private const MAX_LENGTH = array(
		'name'         => 255,
		'contact_name' => 255,
		'email_from'   => 254,
		'phone'        => 64,
		'partner_name' => 255,
		'description'  => 20000,
	);

	private const MAX_LABEL_LENGTH = 200;
	private const MAX_URL_LENGTH   = 2000;

	/**
	 * Constructor.
	 *
	 * @param string $default_title Title pattern used when "name" is not mapped.
	 *                              Placeholders: {form}, {contact}, {email}.
	 */
	public function __construct( private readonly string $default_title = '{form}: {contact}' ) {
	}

	/**
	 * Map a submission.
	 *
	 * @param Form_Submission $submission  Submission.
	 * @param Field_Mapping   $mapping     Mapping.
	 * @param Attribution     $attribution Attribution.
	 *
	 * @return Lead_Data
	 */
	public function map( Form_Submission $submission, Field_Mapping $mapping, Attribution $attribution ): Lead_Data {
		$lead = array();

		foreach ( Field_Mapping::LEAD_FIELDS as $field ) {
			$keys = $mapping->keys_for( $field );
			if ( array() === $keys ) {
				continue;
			}

			$parts = array();
			foreach ( $keys as $key ) {
				$value = $submission->get( $key );
				if ( '' === $value ) {
					continue;
				}
				// Multiple fields mapped to the description keep their labels.
				$parts[] = ( 'description' === $field && count( $keys ) > 1 ) ? $this->label( $submission, $key ) . ': ' . $value : $value;
			}

			$value = implode( 'description' === $field ? "\n" : ' ', $parts );
			$value = $this->clean( $value, 'description' === $field );
			if ( '' !== $value ) {
				$lead[ $field ] = $value;
			}
		}

		if ( isset( $lead['email_from'] ) ) {
			$email = strtolower( $lead['email_from'] );
			if ( false === filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
				unset( $lead['email_from'] );
			} else {
				$lead['email_from'] = $email;
			}
		}

		if ( $mapping->append_unmapped ) {
			$extra  = array();
			$mapped = $mapping->mapped_keys();
			foreach ( $submission->fields as $key => $value ) {
				$key = (string) $key;
				if ( '' === $value || in_array( $key, $mapped, true ) ) {
					continue;
				}
				$extra[] = $this->label( $submission, $key ) . ': ' . $this->clean( $value, true );
			}
			if ( array() !== $extra ) {
				$lead['description'] = trim( ( $lead['description'] ?? '' ) . "\n\n" . implode( "\n", $extra ) );
			}
		}

		$page_url = $this->clean_url( $submission->page_url );
		if ( '' !== $page_url ) {
			$lead['description'] = trim( ( $lead['description'] ?? '' ) . "\n\n" . 'Page: ' . $page_url );
		}

		if ( empty( $lead['name'] ) ) {
			$lead['name'] = $this->default_title( $submission, $lead );
		}

		foreach ( $lead as $field => $value ) {
			$max = self::MAX_LENGTH[ $field ] ?? 255;
			if ( mb_strlen( $value ) > $max ) {
				$lead[ $field ] = mb_substr( $value, 0, $max );
			}
		}

		return new Lead_Data( $lead, $attribution, $submission->form_key() );
	}

	/**
	 * Build the fallback lead title.
	 *
	 * @param Form_Submission       $submission Submission.
	 * @param array<string, string> $lead       Mapped values so far.
	 *
	 * @return string
	 */
	private function default_title( Form_Submission $submission, array $lead ): string {
		$contact = $lead['contact_name'] ?? $lead['partner_name'] ?? $lead['email_from'] ?? $lead['phone'] ?? '';
		$title   = strtr(
			$this->default_title,
			array(
				'{form}'    => '' !== $submission->form_title ? $submission->form_title : $submission->form_key(),
				'{contact}' => $contact,
				'{email}'   => $lead['email_from'] ?? '',
			)
		);
		$title   = trim( $title, " \t\n\r\0\x0B:-" );

		return '' !== $title ? $title : 'Website lead';
	}

	/**
	 * Field label for the notes: one line of plain text with a sane length.
	 *
	 * @param Form_Submission $submission Submission.
	 * @param string          $key        Field key.
	 *
	 * @return string
	 */
	private function label( Form_Submission $submission, string $key ): string {
		$label = $this->clean( $submission->label( $key ), false );
		return '' !== $label ? mb_substr( $label, 0, self::MAX_LABEL_LENGTH ) : 'Field';
	}

	/**
	 * Accept only plain http(s) URLs and keep the address of the page alone.
	 *
	 * The user name, password, query string and fragment can hold secrets (invitation
	 * or order links), so they are removed. Only a numeric p or page_id stays: that is
	 * the address of a page on a site without pretty permalinks.
	 *
	 * @param string $url URL as reported by the form plugin or the browser.
	 *
	 * @return string The URL, or "" when it is not usable.
	 */
	private function clean_url( string $url ): string {
		$url = trim( $url );
		if ( strlen( $url ) > self::MAX_URL_LENGTH || ! preg_match( '#^https?://[^\s/?\#<>"\x00-\x1F\x7F][^\s<>"\x00-\x1F\x7F]*$#iD', $url ) ) {
			return '';
		}

		$parts = explode( '?', explode( '#', $url, 2 )[0], 2 );
		$page  = (string) preg_replace( '#^(https?://)[^/]*@#i', '$1', $parts[0] );
		if ( ! preg_match( '#^https?://[^/:]#i', $page ) ) {
			return ''; // Only a user name, no host.
		}

		if ( preg_match( '/(?:^|&)((?:p|page_id)=[0-9]+)(?:&|$)/D', $parts[1] ?? '', $match ) ) {
			$page .= '?' . $match[1];
		}
		return $page;
	}

	/**
	 * Remove HTML tags, but keep a "<" that is just text ("budget <5000 euro").
	 * strip_tags() alone would drop everything after it. The result is plain
	 * text: it is escaped wherever it is used in HTML.
	 *
	 * @param string $value Value.
	 *
	 * @return string
	 */
	private function strip_markup( string $value ): string {
		// WordPress and some form plugins store a lone "<" as an entity.
		$value = str_replace( '&lt;', '<', $value );

		// Removing a tag can join the parts of another one, so repeat a few times.
		for ( $i = 0; $i < 5; $i++ ) {
			$stripped = (string) preg_replace( '#<[a-z/!?][^<>]*>#i', '', $value );
			if ( $stripped === $value ) {
				return $value;
			}
			$value = $stripped;
		}

		return strip_tags( $value ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- CMS-agnostic library.
	}

	/**
	 * Strip markup/control chars and trim.
	 *
	 * @param string $value     Value.
	 * @param bool   $multiline Keep newlines.
	 *
	 * @return string
	 */
	private function clean( string $value, bool $multiline ): string {
		$value = $this->strip_markup( $value );
		$value = str_replace( array( "\r\n", "\r" ), "\n", $value );
		$value = (string) preg_replace( $multiline ? '/[\x00-\x09\x0B-\x1F\x7F]+/u' : '/[\x00-\x1F\x7F]+/u', ' ', $value );
		return trim( $value );
	}
}
