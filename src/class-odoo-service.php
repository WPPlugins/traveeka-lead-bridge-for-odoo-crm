<?php
/**
 * Odoo client wiring.
 *
 * @package Traveeka\LeadBridge\WP
 */

namespace Traveeka\LeadBridge\WP;

use Traveeka\LeadBridge\Core\Lead_Data;
use Traveeka\LeadBridge\Core\Lead_Submitter;
use Traveeka\LeadBridge\Core\Odoo\Client_Factory;
use Traveeka\LeadBridge\Core\Odoo\Connection_Config;
use Traveeka\LeadBridge\Core\Odoo\Odoo_Client;
use Traveeka\LeadBridge\Core\Odoo_Exception;
use Traveeka\LeadBridge\Core\Submit_Result;

defined( 'ABSPATH' ) || exit;

/**
 * Builds clients from the saved settings and caches the detected Odoo version.
 */
final class Odoo_Service {

	/**
	 * Build a client.
	 *
	 * @return Odoo_Client
	 *
	 * @throws Odoo_Exception When the configuration is incomplete or the server is unreachable.
	 */
	public function client(): Odoo_Client {
		$config  = Settings::connection_config();
		$factory = new Client_Factory( new WP_Http_Client() );

		if ( Connection_Config::PROTOCOL_AUTO !== $config->protocol ) {
			return $factory->create( $config );
		}

		$cached = get_transient( Settings::VERSION_CACHE );
		$major  = is_numeric( $cached ) ? (int) $cached : null;

		if ( null === $major ) {
			if ( '' === $config->url ) {
				throw new Odoo_Exception( esc_html__( 'The Odoo URL is not configured.', 'traveeka-lead-bridge-for-odoo-crm' ) );
			}
			$major = $factory->detect_major_version( $config );
			set_transient( Settings::VERSION_CACHE, $major, DAY_IN_SECONDS );
		}

		return $factory->create( $config, $major );
	}

	/**
	 * Send a lead.
	 *
	 * @param Lead_Data $data Payload.
	 *
	 * @return Submit_Result
	 */
	public function send( Lead_Data $data ): Submit_Result {
		return ( new Lead_Submitter( $this->client(), Settings::submit_options() ) )->submit( $data );
	}

	/**
	 * Check the connection and access to crm.lead / res.partner.
	 *
	 * @return array{protocol: string, version: int|null, leads: int, partners: int}
	 */
	public function test(): array {
		delete_transient( Settings::VERSION_CACHE );

		$client = $this->client();
		$cached = get_transient( Settings::VERSION_CACHE );

		return array(
			'protocol' => $client->get_protocol(),
			'version'  => is_numeric( $cached ) ? (int) $cached : null,
			'leads'    => $client->search_count( 'crm.lead', array() ),
			'partners' => $client->search_count( 'res.partner', array() ),
		);
	}
}
