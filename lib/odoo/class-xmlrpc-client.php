<?php
/**
 * Odoo XML-RPC client (Odoo <= 18 fallback).
 *
 * @package Traveeka\LeadBridge\Core
 */

namespace Traveeka\LeadBridge\Core\Odoo;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CMS-agnostic library: exception messages are never echoed here; the WordPress adapter escapes them on output (esc_html in the log screen and admin notices).

use Traveeka\LeadBridge\Core\Http_Client;
use Traveeka\LeadBridge\Core\Odoo_Exception;
use Traveeka\LeadBridge\Core\Timeout_Exception;
use Traveeka\LeadBridge\Core\Unreadable_Response_Exception;

/**
 * Uses /xmlrpc/2/common (authenticate) and /xmlrpc/2/object (execute_kw).
 * The API key is used as password, which Odoo supports since version 14.
 */
final class Xmlrpc_Client implements Odoo_Client {

	/**
	 * Cached user id after authentication.
	 *
	 * @var int|null
	 */
	private ?int $uid = null;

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
		return Connection_Config::PROTOCOL_XMLRPC;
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
		$kwargs = array( 'fields' => array_values( $fields ) );
		if ( $limit > 0 ) {
			$kwargs['limit'] = $limit;
		}

		$result = $this->execute_kw( $model, 'search_read', array( $domain ), $kwargs );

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
		return (int) $this->execute_kw( $model, 'search_count', array( $domain ) );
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
		// Passing a single dict returns a single id on every supported version.
		$result = $this->execute_kw( $model, 'create', array( $vals ) );

		if ( is_array( $result ) && isset( $result[0] ) ) {
			return (int) $result[0];
		}
		if ( is_int( $result ) ) {
			return $result;
		}

		throw new Odoo_Exception( 'Unexpected response from create().' );
	}

	/**
	 * Authenticate and return the user id.
	 *
	 * @return int
	 *
	 * @throws Odoo_Exception When credentials are rejected.
	 */
	public function authenticate(): int {
		if ( null !== $this->uid ) {
			return $this->uid;
		}

		try {
			$uid = $this->rpc(
				'common',
				'authenticate',
				array( $this->config->database, $this->config->username, $this->config->api_key, array() )
			);
		} catch ( Unreadable_Response_Exception | Timeout_Exception $e ) {
			// The first call of a create() can be this one: nothing exists yet, so it is an ordinary temporary error.
			throw new Odoo_Exception( $e->getMessage(), true, 0, '', $e );
		}

		if ( ! is_int( $uid ) || $uid <= 0 ) {
			throw new Odoo_Exception( 'Authentication failed: check database, username and API key.', false, 0, 'odoo.exceptions.AccessDenied' );
		}

		$this->uid = $uid;
		return $uid;
	}

	/**
	 * Call execute_kw on the object endpoint.
	 *
	 * @param string               $model  Model.
	 * @param string               $method Method.
	 * @param array<int, mixed>    $args   Positional args.
	 * @param array<string, mixed> $kwargs Keyword args.
	 *
	 * @return mixed
	 */
	public function execute_kw( string $model, string $method, array $args = array(), array $kwargs = array() ): mixed {
		$uid    = $this->authenticate();
		$params = array( $this->config->database, $uid, $this->config->api_key, $model, $method, $args );
		if ( array() !== $kwargs ) {
			$params[] = $kwargs;
		}

		return $this->rpc( 'object', 'execute_kw', $params );
	}

	/**
	 * Perform a raw XML-RPC call.
	 *
	 * @param string            $service common|object.
	 * @param string            $method  Method.
	 * @param array<int, mixed> $params  Params.
	 *
	 * @return mixed
	 *
	 * @throws Odoo_Exception On HTTP error or fault.
	 */
	private function rpc( string $service, string $method, array $params ): mixed {
		$response = $this->http->post(
			$this->config->url . '/xmlrpc/2/' . $service,
			Xmlrpc_Codec::encode_request( $method, $params ),
			array(
				'Content-Type' => 'text/xml; charset=utf-8',
				'Accept'       => 'text/xml',
			),
			$this->config->timeout
		);

		if ( ! $response->is_success() ) {
			throw new Odoo_Exception(
				sprintf( 'Odoo returned HTTP %d.', $response->status ),
				Odoo_Exception::is_retryable_status( $response->status ),
				$response->status
			);
		}

		return Xmlrpc_Codec::decode_response( $response->body );
	}
}
