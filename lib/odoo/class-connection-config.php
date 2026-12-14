<?php
/**
 * Odoo connection settings.
 *
 * @package Traveeka\LeadBridge\Core
 */

namespace Traveeka\LeadBridge\Core\Odoo;

/**
 * Immutable connection configuration.
 */
final class Connection_Config {

	public const PROTOCOL_AUTO   = 'auto';
	public const PROTOCOL_JSON2  = 'json2';
	public const PROTOCOL_XMLRPC = 'xmlrpc';

	/**
	 * Base URL without trailing slash.
	 *
	 * @var string
	 */
	public readonly string $url;

	/**
	 * Constructor.
	 *
	 * @param string $url      Odoo base URL, e.g. https://example.odoo.com.
	 * @param string $database Database name.
	 * @param string $api_key  API key.
	 * @param string $username Login (only needed for XML-RPC).
	 * @param string $protocol One of the PROTOCOL_* constants.
	 * @param int    $timeout  Request timeout in seconds.
	 */
	public function __construct(
		string $url,
		public readonly string $database,
		public readonly string $api_key,
		public readonly string $username = '',
		public readonly string $protocol = self::PROTOCOL_AUTO,
		public readonly int $timeout = 15
	) {
		$this->url = rtrim( trim( $url ), '/' );
	}

	/**
	 * Normalised origin (scheme, host and port) of a URL.
	 *
	 * An API key belongs to one origin: it must not be reused for another.
	 *
	 * @param string $url URL.
	 *
	 * @return string E.g. "https://example.odoo.com:443", or "" when it is not an http(s) URL.
	 */
	public static function origin( string $url ): string {
		$parts  = parse_url( trim( $url ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- CMS-agnostic library.
		$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
		$host   = strtolower( (string) ( $parts['host'] ?? '' ) );
		if ( '' === $host || ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return '';
		}
		return $scheme . '://' . $host . ':' . ( $parts['port'] ?? ( 'https' === $scheme ? 443 : 80 ) );
	}

	/**
	 * Return a list of configuration problems (empty when valid).
	 *
	 * @return string[] Machine readable problem codes.
	 */
	public function validate(): array {
		$errors = array();

		if ( '' === $this->url || ! preg_match( '#^https?://[^\s/]+#i', $this->url ) ) {
			$errors[] = 'invalid_url';
		}
		if ( '' === $this->api_key ) {
			$errors[] = 'missing_api_key';
		}
		if ( self::PROTOCOL_XMLRPC === $this->protocol && '' === $this->username ) {
			$errors[] = 'missing_username';
		}
		if ( self::PROTOCOL_XMLRPC === $this->protocol && '' === $this->database ) {
			$errors[] = 'missing_database';
		}
		if ( ! in_array( $this->protocol, array( self::PROTOCOL_AUTO, self::PROTOCOL_JSON2, self::PROTOCOL_XMLRPC ), true ) ) {
			$errors[] = 'invalid_protocol';
		}

		return $errors;
	}

	/**
	 * Whether the configuration is complete enough to try a connection.
	 *
	 * @return bool
	 */
	public function is_valid(): bool {
		return array() === $this->validate();
	}

	/**
	 * Copy with an explicit protocol (used after auto-detection).
	 *
	 * @param string $protocol Protocol constant.
	 *
	 * @return self
	 */
	public function with_protocol( string $protocol ): self {
		return new self( $this->url, $this->database, $this->api_key, $this->username, $protocol, $this->timeout );
	}
}
