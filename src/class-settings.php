<?php
/**
 * Settings storage.
 *
 * @package Traveeka\LeadBridge\WP
 */

namespace Traveeka\LeadBridge\WP;

use Traveeka\LeadBridge\Core\Mapping\Field_Mapping;
use Traveeka\LeadBridge\Core\Odoo\Connection_Config;
use Traveeka\LeadBridge\Core\Queue\Retry_Policy;
use Traveeka\LeadBridge\Core\Submit_Options;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes plugin options.
 */
final class Settings {

	public const OPTION          = 'lead_bridge_odoo_settings';
	public const MAPPINGS_OPTION = 'lead_bridge_odoo_mappings';
	public const VERSION_CACHE   = 'lead_bridge_odoo_odoo_version';

	/**
	 * Default values.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'delivery'            => 'api',
			'alias_email'         => '',
			'email_sender'        => 'site',
			'url'                 => '',
			'database'            => '',
			'username'            => '',
			'api_key'             => '',
			'protocol'            => Connection_Config::PROTOCOL_AUTO,
			'lead_type'           => 'lead',
			'team_id'             => 0,
			'create_partner'      => true,
			'resolve_utm'         => true,
			'gclid_field'         => '',
			'capture_attribution' => false,
			'max_attempts'        => 10,
			'failure_email'       => (string) get_option( 'admin_email' ),
			'log_retention_days'  => 90,
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	/**
	 * A single setting.
	 *
	 * @param string $key Key.
	 *
	 * @return mixed
	 */
	public static function get( string $key ): mixed {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	/**
	 * Whether leads are sent by e-mail instead of the API.
	 *
	 * @return bool
	 */
	public static function uses_email(): bool {
		return 'email' === self::get( 'delivery' );
	}

	/**
	 * Whether the Odoo URL is defined in wp-config.php.
	 *
	 * @return bool
	 */
	public static function url_from_constant(): bool {
		return defined( 'LEAD_BRIDGE_ODOO_URL' ) && '' !== trim( (string) constant( 'LEAD_BRIDGE_ODOO_URL' ) );
	}

	/**
	 * Odoo URL (constant wins over the stored option).
	 *
	 * @return string
	 */
	public static function url(): string {
		$url = self::url_from_constant() ? (string) constant( 'LEAD_BRIDGE_ODOO_URL' ) : (string) self::get( 'url' );
		return untrailingslashit( trim( $url ) );
	}

	/**
	 * Whether an API key is defined in wp-config.php, used or not.
	 *
	 * @return bool
	 */
	public static function has_api_key_constant(): bool {
		return defined( 'LEAD_BRIDGE_ODOO_API_KEY' ) && '' !== (string) constant( 'LEAD_BRIDGE_ODOO_API_KEY' );
	}

	/**
	 * Whether the API key from wp-config.php is used.
	 *
	 * On multisite the constant is shared by all sites, while each site
	 * administrator can change the stored URL. The shared key is therefore only
	 * used together with a URL that is defined in wp-config.php as well.
	 *
	 * @return bool
	 */
	public static function api_key_from_constant(): bool {
		return self::has_api_key_constant() && ( ! is_multisite() || self::url_from_constant() );
	}

	/**
	 * API key (constant wins over the stored option).
	 *
	 * @return string
	 */
	public static function api_key(): string {
		if ( self::api_key_from_constant() ) {
			return (string) constant( 'LEAD_BRIDGE_ODOO_API_KEY' );
		}
		return (string) self::get( 'api_key' );
	}

	/**
	 * Connection configuration for the core library.
	 *
	 * @return Connection_Config
	 */
	public static function connection_config(): Connection_Config {
		$all = self::all();

		/**
		 * Filters the HTTP timeout (seconds) for Odoo requests.
		 *
		 * @param int $timeout Timeout.
		 */
		$timeout = (int) apply_filters( 'lead_bridge_odoo_http_timeout', 15 );

		return new Connection_Config(
			self::url(),
			(string) $all['database'],
			self::api_key(),
			(string) $all['username'],
			(string) $all['protocol'],
			max( 3, $timeout )
		);
	}

	/**
	 * Options for the lead submitter.
	 *
	 * @return Submit_Options
	 */
	public static function submit_options(): Submit_Options {
		$all = self::all();
		return new Submit_Options(
			(bool) $all['create_partner'],
			(string) $all['lead_type'],
			(string) $all['gclid_field'],
			(bool) $all['resolve_utm'],
			(int) $all['team_id']
		);
	}

	/**
	 * Retry policy.
	 *
	 * @return Retry_Policy
	 */
	public static function retry_policy(): Retry_Policy {
		/**
		 * Filters the base retry delay in seconds (doubled after every failure).
		 *
		 * @param int $seconds Base delay.
		 */
		$base = (int) apply_filters( 'lead_bridge_odoo_retry_base_delay', MINUTE_IN_SECONDS );

		return new Retry_Policy( max( 1, (int) self::get( 'max_attempts' ) ), max( 1, $base ), 6 * HOUR_IN_SECONDS );
	}

	/**
	 * All stored mappings keyed by form key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function mappings(): array {
		$stored = get_option( self::MAPPINGS_OPTION, array() );
		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * Mapping for one form.
	 *
	 * @param string $form_key Form key.
	 *
	 * @return Field_Mapping|null
	 */
	public static function mapping( string $form_key ): ?Field_Mapping {
		$all = self::mappings();
		return isset( $all[ $form_key ] ) && is_array( $all[ $form_key ] ) ? Field_Mapping::from_array( $all[ $form_key ] ) : null;
	}

	/**
	 * Store a mapping.
	 *
	 * @param string        $form_key Form key.
	 * @param Field_Mapping $mapping  Mapping.
	 *
	 * @return void
	 */
	public static function save_mapping( string $form_key, Field_Mapping $mapping ): void {
		$all              = self::mappings();
		$all[ $form_key ] = $mapping->to_array();
		update_option( self::MAPPINGS_OPTION, $all, false );
	}
}
