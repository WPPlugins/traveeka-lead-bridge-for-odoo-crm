<?php
/**
 * Field types that must never leave the website.
 *
 * @package Traveeka\LeadBridge\Core
 */

namespace Traveeka\LeadBridge\Core\Mapping;

/**
 * Recognises password and payment card fields by their form plugin field type.
 *
 * These fields are never offered for mapping, logged or sent to Odoo.
 */
final class Sensitive_Fields {

	/**
	 * Field types, as named by the supported form plugins.
	 */
	public const TYPES = array(
		// Elementor Pro, WPForms, Gravity Forms and Contact Form 7 add-ons.
		'password',
		// Fluent Forms.
		'input_password',
		// WPForms card and payment gateway fields.
		'credit-card',
		'stripe-credit-card',
		'authorize_net',
		'mercado_pago',
		'paypal-commerce',
		'square',
		// Gravity Forms, including its payment add-ons.
		'creditcard',
		'stripe_creditcard',
		'square_creditcard',
		'2checkout_creditcard',
		'paypal',
	);

	/**
	 * Whether a field of this type holds a password or payment card data.
	 *
	 * @param string $type Field type; the "required" asterisk of Contact Form 7 is ignored.
	 *
	 * @return bool
	 */
	public static function is_sensitive( string $type ): bool {
		$type = strtolower( rtrim( trim( $type ), '*' ) );

		// Third-party card fields for Gravity Forms follow the same "…_creditcard" naming.
		return in_array( $type, self::TYPES, true ) || str_ends_with( $type, '_creditcard' );
	}
}
