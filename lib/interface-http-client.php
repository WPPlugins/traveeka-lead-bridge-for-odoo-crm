<?php
/**
 * HTTP transport abstraction.
 *
 * @package Traveeka\LeadBridge\Core
 */

namespace Traveeka\LeadBridge\Core;

/**
 * Minimal HTTP client contract so the core library never depends on a CMS.
 */
interface Http_Client {

	/**
	 * Send a POST request.
	 *
	 * @param string                $url     Absolute URL.
	 * @param string                $body    Raw request body.
	 * @param array<string, string> $headers Request headers.
	 * @param int                   $timeout Timeout in seconds.
	 *
	 * @return Http_Response
	 *
	 * @throws Transport_Exception When the request could not be completed (DNS, TLS, timeout...).
	 */
	public function post( string $url, string $body, array $headers, int $timeout ): Http_Response;
}
