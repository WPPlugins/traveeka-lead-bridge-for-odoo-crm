<?php
/**
 * Timeout exception.
 *
 * @package Traveeka\LeadBridge\Core
 */

namespace Traveeka\LeadBridge\Core;

/**
 * The server did not answer in time. It may still have handled the request.
 */
class Timeout_Exception extends Transport_Exception {
}
