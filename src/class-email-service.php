<?php
/**
 * Sends leads by e-mail to the alias of an Odoo sales team.
 *
 * @package Traveeka\LeadBridge\WP
 */

namespace Traveeka\LeadBridge\WP;

use Traveeka\LeadBridge\Core\Attribution;
use Traveeka\LeadBridge\Core\Lead_Data;
use Traveeka\LeadBridge\Core\Lead_Email;
use Traveeka\LeadBridge\Core\Odoo_Exception;
use Traveeka\LeadBridge\Core\Submit_Result;

defined( 'ABSPATH' ) || exit;

/**
 * For Odoo plans without the external API. A sent e-mail is no proof that Odoo
 * created a lead, so the result has no lead id.
 */
final class Email_Service {

	/**
	 * Send a lead.
	 *
	 * @param Lead_Data $data Payload.
	 *
	 * @return Submit_Result
	 *
	 * @throws Odoo_Exception When the alias is missing or WordPress cannot send the e-mail.
	 */
	public function send( Lead_Data $data ): Submit_Result {
		$to = (string) Settings::get( 'alias_email' );
		if ( ! is_email( $to ) ) {
			throw new Odoo_Exception( esc_html__( 'The e-mail address of the Odoo sales team is not configured.', 'traveeka-lead-bridge-for-odoo-crm' ) );
		}

		$email   = new Lead_Email(
			$data,
			array(
				'contact_name' => __( 'Contact name', 'traveeka-lead-bridge-for-odoo-crm' ),
				'email_from'   => __( 'E-mail', 'traveeka-lead-bridge-for-odoo-crm' ),
				'phone'        => __( 'Phone', 'traveeka-lead-bridge-for-odoo-crm' ),
				'partner_name' => __( 'Company name', 'traveeka-lead-bridge-for-odoo-crm' ),
			)
		);
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );

		$visitor = sanitize_email( $data->get( 'email_from' ) );
		if ( is_email( $visitor ) ) {
			$name      = $email->visitor_name();
			$address   = '' === $name ? $visitor : $name . ' <' . $visitor . '>';
			$headers[] = 'Reply-To: ' . $address;
			if ( 'visitor' === Settings::get( 'email_sender' ) ) {
				$headers[] = 'From: ' . $address;
			}
		}

		$error   = '';
		$capture = static function ( $wp_error ) use ( &$error ): void {
			$error = $wp_error->get_error_message();
		};
		add_action( 'wp_mail_failed', $capture );
		$sent = wp_mail( $to, $email->subject(), $email->body(), $headers );
		remove_action( 'wp_mail_failed', $capture );

		if ( ! $sent ) {
			/* translators: %s: error message of the mail system. */
			throw new Odoo_Exception( esc_html( sprintf( __( 'WordPress could not send the e-mail. %s', 'traveeka-lead-bridge-for-odoo-crm' ), $error ) ), true );
		}

		return new Submit_Result( 0 );
	}

	/**
	 * Send a test lead.
	 *
	 * @return void
	 */
	public function test(): void {
		$this->send(
			new Lead_Data(
				array(
					/* translators: %s: site name. */
					'name'        => sprintf( __( 'Lead Bridge test from %s', 'traveeka-lead-bridge-for-odoo-crm' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
					'description' => __( 'This is a test. You can delete this lead.', 'traveeka-lead-bridge-for-odoo-crm' ),
				),
				new Attribution()
			)
		);
	}
}
