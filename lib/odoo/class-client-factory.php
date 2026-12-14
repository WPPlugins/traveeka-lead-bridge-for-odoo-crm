<?php
/**
 * Builds the right Odoo client for a configuration.
 *
 * @package Traveeka\LeadBridge\Core
 */

namespace Traveeka\LeadBridge\Core\Odoo;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CMS-agnostic library: exception messages are never echoed here; the WordPress adapter escapes them on output (esc_html in the log screen and admin notices).

use Traveeka\LeadBridge\Core\Http_Client;
use Traveeka\LeadBridge\Core\Odoo_Exception;

/**
 * Client factory with Odoo version detection.
 */
final class Client_Factory {

	/**
	 * First Odoo major version that ships the JSON-2 API.
	 */
	public const JSON2_MIN_VERSION = 19;

	/**
	 * Constructor.
	 *
	 * @param Http_Client $http Transport.
	 */
	public function __construct( private readonly Http_Client $http ) {
	}

	/**
	 * Create a client. With protocol "auto" the caller may pass a previously
	 * detected major version to avoid an extra request.
	 *
	 * @param Connection_Config $config        Settings.
	 * @param int|null          $known_version Cached major version, if any.
	 *
	 * @return Odoo_Client
	 *
	 * @throws Odoo_Exception When the configuration is invalid or detection fails.
	 */
	public function create( Connection_Config $config, ?int $known_version = null ): Odoo_Client {
		$protocol = $this->resolve_protocol( $config, $known_version );
		$config   = $config->with_protocol( $protocol );

		$errors = $config->validate();
		if ( array() !== $errors ) {
			throw new Odoo_Exception( 'Invalid Odoo configuration: ' . implode( ', ', $errors ) );
		}

		if ( Connection_Config::PROTOCOL_XMLRPC === $protocol ) {
			return new Xmlrpc_Client( $config, $this->http );
		}

		return new Json2_Client( $config, $this->http );
	}

	/**
	 * Decide which protocol to use.
	 *
	 * @param Connection_Config $config        Settings.
	 * @param int|null          $known_version Cached major version.
	 *
	 * @return string
	 */
	public function resolve_protocol( Connection_Config $config, ?int $known_version = null ): string {
		if ( Connection_Config::PROTOCOL_AUTO !== $config->protocol ) {
			return $config->protocol;
		}

		$major = $known_version ?? $this->detect_major_version( $config );

		return $major >= self::JSON2_MIN_VERSION ? Connection_Config::PROTOCOL_JSON2 : Connection_Config::PROTOCOL_XMLRPC;
	}

	/**
	 * Ask the server for its version (public, unauthenticated route).
	 *
	 * Uses the JSON-RPC route /web/webclient/version_info which exists on
	 * every supported Odoo version.
	 *
	 * @param Connection_Config $config Settings.
	 *
	 * @return int Major version, e.g. 18 or 19.
	 *
	 * @throws Odoo_Exception When the version cannot be determined.
	 */
	public function detect_major_version( Connection_Config $config ): int {
		$body = json_encode( // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- CMS-agnostic library.
			array(
				'jsonrpc' => '2.0',
				'method'  => 'call',
				'params'  => new \stdClass(),
				'id'      => 1,
			)
		);

		$response = $this->http->post(
			$config->url . '/web/webclient/version_info',
			(string) $body,
			array( 'Content-Type' => 'application/json' ),
			$config->timeout
		);

		if ( ! $response->is_success() ) {
			throw new Odoo_Exception(
				sprintf( 'Could not detect Odoo version (HTTP %d).', $response->status ),
				Odoo_Exception::is_retryable_status( $response->status ),
				$response->status
			);
		}

		$data = json_decode( $response->body, true );
		$info = is_array( $data ) && isset( $data['result'] ) && is_array( $data['result'] ) ? $data['result'] : array();

		if ( isset( $info['server_version_info'][0] ) && is_numeric( $info['server_version_info'][0] ) ) {
			return (int) $info['server_version_info'][0];
		}
		if ( isset( $info['server_version'] ) && preg_match( '/(\d+)/', (string) $info['server_version'], $m ) ) {
			return (int) $m[1];
		}

		throw new Odoo_Exception( 'Could not detect Odoo version: unexpected response.' );
	}
}
