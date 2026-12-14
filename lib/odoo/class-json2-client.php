<?php
/**
 * Odoo JSON-2 API client (Odoo 19+).
 *
 * @package Traveeka\LeadBridge\Core
 */

namespace Traveeka\LeadBridge\Core\Odoo;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CMS-agnostic library: exception messages are never echoed here; the WordPress adapter escapes them on output (esc_html in the log screen and admin notices).

use Traveeka\LeadBridge\Core\Http_Client;
use Traveeka\LeadBridge\Core\Odoo_Exception;
use Traveeka\LeadBridge\Core\Unreadable_Response_Exception;

/**
 * Talks to POST /json/2/{model}/{method} with a bearer API key.
 *
 * Every argument is passed by name in a JSON object; the response body is the
 * JSON encoded return value of the method. Errors come back as a non-2xx
 * status with a JSON body containing "name" and "message".
 */
final class Json2_Client implements Odoo_Client {

	/**
	 * Constructor.
	 *
	 * @param Connection_Config $config Connection settings.
	 * @param Http_Client       $http   Transport.
	 */
	public function __construct(
		private readonly Connection_Config $config,
		private readonly Http_Client $http
	) {
	}

	/**
	 * Implements the interface method of the same name.
	 *
	 * @return string
	 */
	public function get_protocol(): string {
		return Connection_Config::PROTOCOL_JSON2;
	}

	/**
	 * Implements the interface method of the same name.
	 *
	 * @param string $model  Model.
	 * @param array  $domain Domain.
	 * @param array  $fields Fields.
	 * @param int    $limit  Limit.
	 *
	 * @return array
	 */
	public function search_read( string $model, array $domain, array $fields, int $limit = 0 ): array {
		$params = array(
			'domain' => $domain,
			'fields' => array_values( $fields ),
		);
		if ( $limit > 0 ) {
			$params['limit'] = $limit;
		}

		$result = $this->call( $model, 'search_read', $params );

		return is_array( $result ) ? array_values( $result ) : array();
	}

	/**
	 * Implements the interface method of the same name.
	 *
	 * @param string $model  Model.
	 * @param array  $domain Domain.
	 *
	 * @return int
	 */
	public function search_count( string $model, array $domain ): int {
		return (int) $this->call( $model, 'search_count', array( 'domain' => $domain ) );
	}

	/**
	 * Implements the interface method of the same name.
	 *
	 * @param string $model Model.
	 * @param array  $vals  Vals.
	 *
	 * @return int
	 *
	 * @throws Odoo_Exception When Odoo rejects the record or returns an unexpected value.
	 */
	public function create( string $model, array $vals ): int {
		$result = $this->call( $model, 'create', array( 'vals_list' => array( $vals ) ) );

		if ( is_array( $result ) && isset( $result[0] ) ) {
			return (int) $result[0];
		}
		if ( is_int( $result ) ) {
			return $result;
		}

		throw new Odoo_Exception( 'Unexpected response from create().' );
	}

	/**
	 * Call any model method with named parameters.
	 *
	 * @param string               $model  Model name.
	 * @param string               $method Method name.
	 * @param array<string, mixed> $params Named parameters.
	 *
	 * @return mixed Decoded JSON return value.
	 *
	 * @throws Odoo_Exception On HTTP or Odoo error.
	 * @throws Unreadable_Response_Exception When the answer is not JSON.
	 */
	public function call( string $model, string $method, array $params = array() ): mixed {
		if ( ! preg_match( '/^[a-z0-9_.]+$/', $model ) || ! preg_match( '/^[a-z_][a-z0-9_]*$/', $method ) ) {
			throw new Odoo_Exception( 'Invalid model or method name.' );
		}

		$url     = $this->config->url . '/json/2/' . $model . '/' . $method;
		$headers = array(
			'Authorization' => 'bearer ' . $this->config->api_key,
			'Content-Type'  => 'application/json; charset=utf-8',
			'Accept'        => 'application/json',
		);
		if ( '' !== $this->config->database ) {
			$headers['X-Odoo-Database'] = $this->config->database;
		}

		// Empty params must be encoded as an object, not a list.
		$body = json_encode( array() === $params ? new \stdClass() : $params ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- CMS-agnostic library.
		if ( false === $body ) {
			throw new Odoo_Exception( 'Could not encode request as JSON.' );
		}

		$response = $this->http->post( $url, $body, $headers, $this->config->timeout );
		$decoded  = json_decode( $response->body, true );

		if ( ! $response->is_success() ) {
			$message = sprintf( 'Odoo returned HTTP %d.', $response->status );
			$name    = '';
			if ( is_array( $decoded ) ) {
				$name = isset( $decoded['name'] ) ? (string) $decoded['name'] : '';
				if ( isset( $decoded['message'] ) && '' !== $decoded['message'] ) {
					$message = (string) $decoded['message'];
				}
			}

			throw new Odoo_Exception(
				$message,
				Odoo_Exception::is_retryable_status( $response->status ),
				$response->status,
				$name
			);
		}

		if ( null === $decoded && 'null' !== trim( $response->body ) ) {
			throw new Unreadable_Response_Exception( 'Odoo returned an invalid JSON response.', $response->status );
		}

		return $decoded;
	}
}
