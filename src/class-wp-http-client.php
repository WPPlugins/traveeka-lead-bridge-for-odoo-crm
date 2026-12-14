<?php
/**
 * WordPress HTTP transport.
 *
 * @package Traveeka\LeadBridge\WP
 */

namespace Traveeka\LeadBridge\WP;

use Traveeka\LeadBridge\Core\Http_Client;
use Traveeka\LeadBridge\Core\Http_Response;
use Traveeka\LeadBridge\Core\Odoo_Exception;
use Traveeka\LeadBridge\Core\Timeout_Exception;
use Traveeka\LeadBridge\Core\Transport_Exception;
use Traveeka\LeadBridge\Core\Unreadable_Response_Exception;

defined( 'ABSPATH' ) || exit;

/**
 * Http_Client implementation on top of the WP HTTP API.
 */
final class WP_Http_Client implements Http_Client {

	/**
	 * Largest answer to accept, in bytes. The plugin itself receives less than 1 kB per request; the largest
	 * request of an add-on, all fields of crm.lead, gives 50 to 175 kB on a standard Odoo. XML can need more
	 * than 15 times its size in memory, partly outside the PHP memory limit.
	 */
	public const MAX_RESPONSE_SIZE = 2 * 1024 * 1024;

	/**
	 * Implements the interface method of the same name.
	 *
	 * @param string $url     Url.
	 * @param string $body    Body.
	 * @param array  $headers Headers.
	 * @param int    $timeout Timeout.
	 *
	 * @return Http_Response
	 *
	 * @throws Timeout_Exception When the request was sent, but no complete answer came.
	 * @throws Transport_Exception On other network/TLS errors.
	 * @throws Odoo_Exception When the server redirects.
	 * @throws Unreadable_Response_Exception When the answer is too large.
	 */
	public function post( string $url, string $body, array $headers, int $timeout ): Http_Response {
		$args = array(
			'body'                => $body,
			'headers'             => $headers,
			'timeout'             => $timeout,
			'redirection'         => 0, // Never forward the API key to another address.
			'limit_response_size' => self::MAX_RESPONSE_SIZE + 1, // WordPress cuts off without an error; one extra byte shows it.
			'user-agent'          => 'LeadBridgeForOdooCRM/' . LEAD_BRIDGE_ODOO_VERSION . '; WordPress/' . get_bloginfo( 'version' ),
		);

		// On multisite only the network operator (wp-config.php) may choose an internal address. Leave the
		// argument out in other cases: an explicit false would override a stricter WordPress filter.
		if ( is_multisite() && ! Settings::url_from_constant() ) {
			$args['reject_unsafe_urls'] = true;
		}

		$response = wp_remote_post( $url, $args );

		if ( is_wp_error( $response ) ) {
			// WordPress has one error code for all network errors, so only the text shows whether the request was sent:
			// a lost connection (18, 52, 55, 56, 92), or a timeout (28) that is not about making the connection.
			if ( preg_match( '/cURL error (?:18|52|55|56|92):|cURL error 28: (?!Connection time|Resolving|Failed to connect|SSL connection)|fsocket timed out/i', $response->get_error_message() ) ) {
				throw new Timeout_Exception( $response->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Stored in the log and escaped on output.
			}
			throw new Transport_Exception( $response->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Stored in the log and escaped on output.
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( $status >= 300 && $status < 400 ) {
			/* translators: %d: HTTP status code. */
			throw new Odoo_Exception( esc_html( sprintf( __( 'The Odoo URL redirects to another address (HTTP %d). Enter the final URL in the settings.', 'traveeka-lead-bridge-for-odoo-crm' ), $status ) ), false, (int) $status );
		}

		$body = (string) wp_remote_retrieve_body( $response );
		if ( $status >= 200 && $status < 300 && strlen( $body ) > self::MAX_RESPONSE_SIZE ) {
			throw new Unreadable_Response_Exception( 'The answer from Odoo is too large (more than 2 MB).', (int) $status );
		}

		// The Requests library in WordPress drops a body that is exactly "0" (it checks with empty()), which
		// is what the JSON-2 API returns for a count of zero. An empty body is never valid JSON, so restore it.
		if ( '' === $body && 200 === $status
			&& '0' !== (string) wp_remote_retrieve_header( $response, 'content-length' )
			&& str_starts_with( strtolower( (string) wp_remote_retrieve_header( $response, 'content-type' ) ), 'application/json' )
		) {
			$body = '0';
		}

		return new Http_Response( $status, $body );
	}
}
