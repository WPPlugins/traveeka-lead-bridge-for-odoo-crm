<?php
/**
 * Timeout exception.
 *
 * @package Traveeka\LeadBridge\Core
 */

namespace Traveeka\LeadBridge\Core;

/**
 * The request was sent, but no complete answer came: a timeout or a lost
 * connection. The server may still have handled the request.
 */
class Timeout_Exception extends Transport_Exception {
}
