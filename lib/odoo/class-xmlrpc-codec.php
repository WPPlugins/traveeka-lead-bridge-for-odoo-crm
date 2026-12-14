<?php
/**
 * Minimal XML-RPC encoder/decoder.
 *
 * PHP 8 no longer bundles ext/xmlrpc, so the bridge carries its own small,
 * dependency-free implementation based on ext/dom.
 *
 * @package Traveeka\LeadBridge\Core
 */

namespace Traveeka\LeadBridge\Core\Odoo;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CMS-agnostic library: exception messages are never echoed here; the WordPress adapter escapes them on output (esc_html in the log screen and admin notices).

use Traveeka\LeadBridge\Core\Odoo_Exception;
use Traveeka\LeadBridge\Core\Unreadable_Response_Exception;

/**
 * XML-RPC (de)serialisation.
 */
final class Xmlrpc_Codec {

	/**
	 * Build a <methodCall> document.
	 *
	 * @param string            $method Method name.
	 * @param array<int, mixed> $params Positional parameters.
	 *
	 * @return string XML.
	 */
	public static function encode_request( string $method, array $params ): string {
		$doc  = new \DOMDocument( '1.0', 'UTF-8' );
		$call = $doc->createElement( 'methodCall' );
		$doc->appendChild( $call );

		$name = $doc->createElement( 'methodName' );
		$name->appendChild( $doc->createTextNode( $method ) );
		$call->appendChild( $name );

		$params_el = $doc->createElement( 'params' );
		$call->appendChild( $params_el );
		foreach ( $params as $param ) {
			$param_el = $doc->createElement( 'param' );
			$param_el->appendChild( self::encode_value( $doc, $param ) );
			$params_el->appendChild( $param_el );
		}

		return (string) $doc->saveXML();
	}

	/**
	 * Encode a PHP value into a <value> element.
	 *
	 * @param \DOMDocument $doc   Owner document.
	 * @param mixed        $value Value.
	 *
	 * @return \DOMElement
	 */
	private static function encode_value( \DOMDocument $doc, mixed $value ): \DOMElement {
		$wrapper = $doc->createElement( 'value' );

		if ( null === $value ) {
			$wrapper->appendChild( $doc->createElement( 'nil' ) );
		} elseif ( is_bool( $value ) ) {
			$wrapper->appendChild( $doc->createElement( 'boolean', $value ? '1' : '0' ) );
		} elseif ( is_int( $value ) ) {
			$wrapper->appendChild( $doc->createElement( 'int', (string) $value ) );
		} elseif ( is_float( $value ) ) {
			$wrapper->appendChild( $doc->createElement( 'double', (string) $value ) );
		} elseif ( is_array( $value ) && array_is_list( $value ) ) {
			$array = $doc->createElement( 'array' );
			$data  = $doc->createElement( 'data' );
			foreach ( $value as $item ) {
				$data->appendChild( self::encode_value( $doc, $item ) );
			}
			$array->appendChild( $data );
			$wrapper->appendChild( $array );
		} elseif ( is_array( $value ) ) {
			$struct = $doc->createElement( 'struct' );
			foreach ( $value as $key => $item ) {
				$member = $doc->createElement( 'member' );
				$name   = $doc->createElement( 'name' );
				$name->appendChild( $doc->createTextNode( (string) $key ) );
				$member->appendChild( $name );
				$member->appendChild( self::encode_value( $doc, $item ) );
				$struct->appendChild( $member );
			}
			$wrapper->appendChild( $struct );
		} else {
			$string = $doc->createElement( 'string' );
			$string->appendChild( $doc->createTextNode( (string) $value ) );
			$wrapper->appendChild( $string );
		}

		return $wrapper;
	}

	/**
	 * Decode a <methodResponse> document.
	 *
	 * @param string $xml Response body.
	 *
	 * @return mixed Decoded return value.
	 *
	 * @throws Odoo_Exception On faults.
	 * @throws Unreadable_Response_Exception On malformed XML or a DOCTYPE.
	 */
	public static function decode_response( string $xml ): mixed {
		if ( '' === trim( $xml ) ) {
			throw new Unreadable_Response_Exception( 'Empty XML-RPC response.' );
		}

		$doc      = new \DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$loaded   = $doc->loadXML( $xml, LIBXML_NONET | LIBXML_NOCDATA );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		if ( ! $loaded || null === $doc->documentElement || 'methodResponse' !== $doc->documentElement->nodeName ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
			throw new Unreadable_Response_Exception( 'Malformed XML-RPC response.' );
		}

		// Odoo never sends a DOCTYPE. Its entities are only expanded when a value is read, so refuse it before that.
		if ( null !== $doc->doctype ) {
			throw new Unreadable_Response_Exception( 'Malformed XML-RPC response.' );
		}

		$root  = $doc->documentElement; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
		$fault = self::first_child( $root, 'fault' );
		if ( null !== $fault ) {
			$value   = self::first_child( $fault, 'value' );
			$decoded = null !== $value ? self::decode_value( $value ) : array();
			$string  = is_array( $decoded ) && isset( $decoded['faultString'] ) ? (string) $decoded['faultString'] : 'Unknown XML-RPC fault.';

			throw new Odoo_Exception( self::summarise_fault( $string ), false, 0, self::fault_name( $string ) );
		}

		$params = self::first_child( $root, 'params' );
		$param  = null !== $params ? self::first_child( $params, 'param' ) : null;
		$value  = null !== $param ? self::first_child( $param, 'value' ) : null;

		if ( null === $value ) {
			throw new Unreadable_Response_Exception( 'XML-RPC response contains no value.' );
		}

		return self::decode_value( $value );
	}

	/**
	 * Decode a <value> element.
	 *
	 * @param \DOMElement $value Element.
	 *
	 * @return mixed
	 */
	private static function decode_value( \DOMElement $value ): mixed {
		$type = null;
		foreach ( $value->childNodes as $child ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
			if ( $child instanceof \DOMElement ) {
				$type = $child;
				break;
			}
		}

		// A <value> without a type element is a string.
		if ( null === $type ) {
			return $value->textContent; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
		}

		$text = $type->textContent; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.

		switch ( $type->nodeName ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
			case 'int':
			case 'i4':
			case 'i8':
				return (int) $text;
			case 'boolean':
				return '1' === trim( $text );
			case 'double':
				return (float) $text;
			case 'nil':
				return null;
			case 'base64':
				return base64_decode( $text, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- XML-RPC base64 type.
			case 'array':
				$out  = array();
				$data = self::first_child( $type, 'data' );
				if ( null !== $data ) {
					foreach ( $data->childNodes as $item ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
						if ( $item instanceof \DOMElement && 'value' === $item->nodeName ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
							$out[] = self::decode_value( $item );
						}
					}
				}
				return $out;
			case 'struct':
				$out = array();
				foreach ( $type->childNodes as $member ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
					if ( ! $member instanceof \DOMElement || 'member' !== $member->nodeName ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
						continue;
					}
					$name  = self::first_child( $member, 'name' );
					$inner = self::first_child( $member, 'value' );
					if ( null !== $name && null !== $inner ) {
						$out[ $name->textContent ] = self::decode_value( $inner ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
					}
				}
				return $out;
			default:
				return $text;
		}
	}

	/**
	 * First child element with the given name.
	 *
	 * @param \DOMElement $parent_el Parent.
	 * @param string      $name      Tag name.
	 *
	 * @return \DOMElement|null
	 */
	private static function first_child( \DOMElement $parent_el, string $name ): ?\DOMElement {
		foreach ( $parent_el->childNodes as $child ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
			if ( $child instanceof \DOMElement && $name === $child->nodeName ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
				return $child;
			}
		}
		return null;
	}

	/**
	 * Odoo puts a full Python traceback in faultString; keep the last line.
	 *
	 * @param string $fault Fault string.
	 *
	 * @return string
	 */
	private static function summarise_fault( string $fault ): string {
		$lines = array_values( array_filter( array_map( 'trim', explode( "\n", $fault ) ) ) );
		if ( array() === $lines ) {
			return 'Unknown XML-RPC fault.';
		}
		return (string) end( $lines );
	}

	/**
	 * Extract an exception class name like "odoo.exceptions.AccessError".
	 *
	 * @param string $fault Fault string.
	 *
	 * @return string
	 */
	private static function fault_name( string $fault ): string {
		if ( preg_match( '/\b(odoo\.exceptions\.[A-Za-z]+)/', $fault, $m ) ) {
			return $m[1];
		}
		return '';
	}
}
